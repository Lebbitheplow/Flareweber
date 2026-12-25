import { Hono } from 'hono'
import type { CartItem, Env } from '../types'
import { loadCart } from '../lib/cart'
import { chooseZone, normalizeCountry, parseCommerce, pricedRates, shippingRequired } from '../lib/commerce'
import { orderToken, sha256Hex } from '../lib/crypto'
import { chargeableCents } from '../lib/currency'
import { currentCustomer } from '../lib/customers'
import { readJsonObject, requireDbAndSecret } from '../lib/http'
import { siteUrlOf } from '../lib/order-mail'
import { itemTitle } from '../lib/orders'
import { returnUrl } from '../lib/origin'
import { getCartId } from '../lib/session'
import { buildCheckoutSessionBody, createCheckoutSession, StripeApiError } from '../lib/stripe'
import { encodeRates } from '../lib/stripe-session'
import { normalizeEmail } from '../lib/validate'

const checkout = new Hono<Env>()

/** Stripe fetches product images itself, so they must be absolute and encoded. */
function absoluteImage(siteUrl: string, image: string | null): string[] {
  if (!image || !(image.startsWith('/') || /^https?:\/\//i.test(image))) return []
  try {
    return [new URL(image, `${siteUrl}/`).href]
  } catch {
    return []
  }
}

function lineItems(siteUrl: string, items: CartItem[]) {
  return items.map((item) => ({
    variantId: item.id,
    sku: item.sku,
    name: itemTitle(item.product_title, item.title),
    images: absoluteImage(siteUrl, item.image),
    currency: item.currency,
    unitCents: chargeableCents(item.price_cents, item.currency),
    quantity: item.quantity_in_cart,
  }))
}

/**
 * Contract C: create the Stripe Checkout Session first, then insert the order
 * and its items in one D1 batch keyed by stripe_session_id. The order token is
 * HMAC(CART_SECRET, order_id + session_id) and is returned to the caller.
 *
 * Body: `{email?, country?, return_path?}`. return_path is the page the buyer
 * goes back to when they cancel at Stripe.
 */
checkout.post('/', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g
  const { db, secret } = g
  if (!c.env.STRIPE_SECRET_KEY) return c.json({ error: 'stripe_not_configured' }, 503)
  const siteUrl = siteUrlOf(c.env)
  if (!/^https?:\/\//.test(siteUrl)) return c.json({ error: 'site_url_not_configured' }, 503)

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)

  let email: string | null = null
  if (body.email !== undefined && body.email !== null && body.email !== '') {
    email = normalizeEmail(body.email)
    if (!email) return c.json({ error: 'invalid_email' }, 400)
  }

  const { id: cartId } = await getCartId(c, secret)
  const items = await loadCart(db, cartId)
  if (items.length === 0) return c.json({ error: 'cart_empty' }, 400)

  const gone = items.find((i) => i.unavailable)
  if (gone) return c.json({ error: 'item_unavailable', variant_id: gone.id }, 409)

  const currency = items[0].currency
  if (items.some((i) => i.currency !== currency)) return c.json({ error: 'currency_mismatch' }, 409)

  const short = items.find((i) => i.quantity_available !== -1 && i.quantity_in_cart > i.quantity_available)
  if (short) {
    return c.json(
      { error: 'insufficient_stock', variant_id: short.id, available: Math.max(short.quantity_available, 0) },
      409
    )
  }

  const lines = lineItems(siteUrl, items)
  const subtotal = lines.reduce((sum, line) => sum + line.unitCents * line.quantity, 0)

  const commerce = parseCommerce(c.env.COMMERCE)
  const metadata: Record<string, string> = { cart_id: cartId, site: c.env.SITE_NAME ?? '' }
  let shipping: { countries: string[]; rates: ReturnType<typeof pricedRates> } | null = null
  if (shippingRequired(commerce, items)) {
    const choice = chooseZone(commerce.shipping.zones, normalizeCountry(body.country))
    if (!choice.ok) return c.json({ error: choice.error }, 400)
    shipping = { countries: choice.zone.countries, rates: pricedRates(choice.zone, subtotal) }
    metadata.shipping_zone = choice.zone.id
    metadata.shipping_rates = encodeRates(shipping.rates)
  }

  const customer = await currentCustomer(c, db, secret)
  email = email ?? customer?.email ?? null

  const sessionBody = buildCheckoutSessionBody({
    items: lines,
    successUrl: `${siteUrl}/thank-you/?session_id={CHECKOUT_SESSION_ID}`,
    cancelUrl: returnUrl(body.return_path, siteUrl),
    clientReferenceId: cartId,
    customerEmail: email,
    metadata,
    allowPromotionCodes: commerce.promotion_codes,
    collectPhone: commerce.collect_phone,
    tax: commerce.tax,
    shipping,
  })

  // A double click reuses the open session. Stripe rejects a reused key whose
  // parameters changed, so the key covers the whole request. Finished orders
  // are counted in as well: buying the same cart again needs a new session.
  const finished = await db
    .prepare(`SELECT COUNT(*) AS n FROM orders WHERE cart_id = ?1 AND status <> 'pending'`)
    .bind(cartId)
    .first<{ n: number }>()
  const fingerprint = await sha256Hex(
    JSON.stringify([sessionBody.toString(), items.map((i) => i.id), customer?.id ?? null, finished?.n ?? 0])
  )

  let session: { id: string; url: string | null }
  try {
    session = await createCheckoutSession(
      c.env.STRIPE_SECRET_KEY,
      sessionBody,
      `fw-checkout-${fingerprint.slice(0, 48)}`
    )
  } catch (error) {
    const message = error instanceof StripeApiError ? `${error.status} ${error.message}` : String(error)
    console.error('stripe checkout session failed:', message)
    return c.json({ error: 'stripe_error' }, 502)
  }

  // Stripe idempotency can hand back the same session for a repeated request.
  const existing = await db
    .prepare('SELECT id, order_token FROM orders WHERE stripe_session_id = ?1')
    .bind(session.id)
    .first<{ id: number; order_token: string | null }>()
  if (existing) {
    const token = existing.order_token ?? (await orderToken(secret, existing.id, session.id))
    return c.json({ checkout_url: session.url, order_id: existing.id, order_token: token })
  }

  const statements = [
    db
      .prepare(`INSERT INTO orders (customer_id, email, status, payment_status, total_cents, subtotal_cents,
                                    currency, stripe_session_id, cart_id)
                VALUES (?1, ?2, 'pending', 'unpaid', ?3, ?3, ?4, ?5, ?6)`)
      .bind(customer?.id ?? null, email, subtotal, currency, session.id, cartId),
    ...lines.map((line) =>
      db
        .prepare(`INSERT INTO order_items (order_id, variant_id, quantity, unit_price_cents, title, sku)
                  SELECT id, ?2, ?3, ?4, ?5, ?6 FROM orders WHERE stripe_session_id = ?1`)
        .bind(session.id, line.variantId, line.quantity, line.unitCents, line.name, line.sku)
    ),
  ]
  const results = await db.batch(statements)
  const orderId = Number(results[0].meta.last_row_id)
  const token = await orderToken(secret, orderId, session.id)
  await db.prepare('UPDATE orders SET order_token = ?2 WHERE id = ?1').bind(orderId, token).run()

  return c.json({ checkout_url: session.url, order_id: orderId, order_token: token })
})

export default checkout
