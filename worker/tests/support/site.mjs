// Runs the real Worker bundle in workerd (Miniflare) with a local D1 built from
// schema.sql and the migrations. Outbound requests never leave the machine:
// api.stripe.com and api.resend.com are faked and every call is recorded.
import { readdirSync, readFileSync } from 'node:fs'
import { createHmac, randomUUID } from 'node:crypto'
import { fileURLToPath } from 'node:url'
import { Miniflare, convertV4MiniflareOptions, Response } from 'miniflare'

const root = fileURLToPath(new URL('../../', import.meta.url))
const WORKER = `${root}node_modules/.cache/fw-tests/worker.mjs`

export const ORIGIN = 'https://shop.test'
export const SECRET = 'c'.repeat(64)
export const WEBHOOK_SECRET = 'whsec_integration'
export const COMPATIBILITY_DATE = process.env.FW_COMPATIBILITY_DATE ?? '2026-12-01'

export function statements(file) {
  return readFileSync(`${root}${file}`, 'utf8')
    .replace(/^\s*--.*$/gm, '')
    .split(';')
    .map((sql) => sql.trim())
    .filter(Boolean)
}

export const MIGRATIONS = readdirSync(`${root}migrations`).filter((name) => name.endsWith('.sql')).sort()

export async function run(db, list) {
  for (const sql of list) await db.prepare(sql).run()
}

export const COMMERCE = {
  shipping: {
    enabled: true,
    zones: [
      {
        id: 'uk',
        name: 'United Kingdom',
        countries: ['GB'],
        rates: [
          { id: 'std', name: 'Standard', amount_cents: 500, free_over_cents: 5000, min_days: 2, max_days: 4 },
          { id: 'exp', name: 'Express', amount_cents: 1200, free_over_cents: null, min_days: null, max_days: 1 },
        ],
      },
      { id: 'eu', name: 'Europe', countries: ['DE', 'FR'], rates: [{ id: 'eu', name: 'Europe', amount_cents: 900 }] },
    ],
  },
  tax: { automatic: false, behavior: 'exclusive' },
  promotion_codes: true,
  collect_phone: false,
}

export const ONE_ZONE = { ...COMMERCE, shipping: { enabled: true, zones: [COMMERCE.shipping.zones[0]] } }

const OPTIONS = JSON.stringify([{ name: 'Size', values: ['S', 'M'] }])
export const SHIRT_S = 1000003001
export const SHIRT_M = 1000003002

/** Mug (stock 5), Ebook (unlimited, no shipping), Shirt (options), Old (inactive). */
export const CATALOG = [
  `INSERT INTO categories (id, slug, name) VALUES (1, 'kitchen', 'Kitchen')`,
  `INSERT INTO products (id, slug, title, description, image, is_active, price_cents, currency, sku, images_json, options_json, compare_at_cents, requires_shipping) VALUES
    (1, 'mug', 'Red "Mug" <b>', 'A mug for tea', '/media/default/red mug.jpg', 1, 1250, 'GBP', 'MUG', '["/media/default/red mug.jpg"]', NULL, 1500, 1),
    (2, 'ebook', 'Ebook', 'Read it', NULL, 1, 900, 'GBP', NULL, NULL, NULL, NULL, 0),
    (3, 'shirt', 'Shirt', 'Cotton', NULL, 1, 2000, 'GBP', NULL, NULL, '${OPTIONS}', NULL, 1),
    (4, 'old', 'Old thing', '', NULL, 0, 100, 'GBP', NULL, NULL, NULL, NULL, 1)`,
  `INSERT INTO product_categories (product_id, category_id) VALUES (1, 1)`,
  `INSERT INTO product_variants (id, product_id, sku, title, price_cents, currency, is_active, options_json, position) VALUES
    (10, 1, 'MUG', 'Default', 1250, 'GBP', 1, NULL, 0),
    (20, 2, NULL, 'Default', 900, 'GBP', 1, NULL, 0),
    (30, 3, NULL, 'Default', 2000, 'GBP', 0, NULL, 0),
    (${SHIRT_M}, 3, 'SH-M', 'M', 2200, 'GBP', 1, '["M"]', 1),
    (${SHIRT_S}, 3, 'SH-S', 'S', 2000, 'GBP', 1, '["S"]', 0),
    (40, 4, NULL, 'Default', 100, 'GBP', 1, NULL, 0)`,
  `INSERT INTO inventory (variant_id, quantity, synced_quantity) VALUES
    (10, 5, 5), (20, -1, -1), (30, 9, 9), (${SHIRT_S}, 3, 3), (${SHIRT_M}, 0, 0), (40, 9, 9)`,
]

/** One visitor: keeps cookies, sends its own IP. */
export class Client {
  static nextIp = 1
  constructor(mf, ip = `203.0.113.${Client.nextIp++}`) {
    this.mf = mf
    this.ip = ip
    this.cookies = new Map()
  }

  async request(method, path, body, headers = {}) {
    const response = await this.mf.dispatchFetch(path.startsWith('http') ? path : `${ORIGIN}${path}`, {
      method,
      redirect: 'manual',
      headers: {
        'cf-connecting-ip': this.ip,
        ...(this.cookies.size ? { cookie: [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; ') } : {}),
        ...(body !== undefined ? { 'content-type': 'application/json' } : {}),
        ...headers,
      },
      body: body === undefined ? undefined : typeof body === 'string' ? body : JSON.stringify(body),
    })
    for (const cookie of response.headers.getSetCookie()) {
      const [pair] = cookie.split(';')
      const eq = pair.indexOf('=')
      if (/Max-Age=0/.test(cookie)) this.cookies.delete(pair.slice(0, eq))
      else this.cookies.set(pair.slice(0, eq), pair.slice(eq + 1))
    }
    const text = await response.text()
    let json = null
    try {
      json = JSON.parse(text)
    } catch {
      // not JSON
    }
    return { status: response.status, headers: response.headers, json, text }
  }

  get(path, headers) { return this.request('GET', path, undefined, headers) }
  post(path, body = {}, headers) { return this.request('POST', path, body, headers) }
  patch(path, body, headers) { return this.request('PATCH', path, body, headers) }
  delete(path, headers) { return this.request('DELETE', path, undefined, headers) }
}

export async function createSite({ vars = {}, commerce, catalog = CATALOG, migrations = MIGRATIONS, email, ...extra } = {}) {
  const stripe = { requests: [], sessions: new Map(), rates: new Map(), fail: null }
  const mail = { sent: [], fail: 0 }

  const outbound = async (request) => {
    const url = new URL(request.url)
    if (url.host === 'api.stripe.com') {
      const body = new URLSearchParams(await request.text())
      const key = request.headers.get('idempotency-key')
      stripe.requests.push({ path: url.pathname, body, key, version: request.headers.get('stripe-version') })
      if (stripe.fail) return Response.json({ error: { message: stripe.fail } }, { status: 400 })
      if (url.pathname.startsWith('/v1/shipping_rates/')) {
        return Response.json({ display_name: stripe.rates.get(url.pathname.split('/').pop()) })
      }
      const known = stripe.sessions.get(key)
      if (known && known.body !== body.toString()) {
        return Response.json({ error: { message: 'idempotency key reused' } }, { status: 400 })
      }
      const session = known ?? { id: `cs_test_${randomUUID().replaceAll('-', '')}`, body: body.toString() }
      stripe.sessions.set(key, session)
      return Response.json({ id: session.id, url: `https://checkout.stripe.com/c/${session.id}` })
    }
    if (url.host === 'api.resend.com') {
      if (mail.fail > 0) {
        mail.fail--
        return Response.json({ message: 'boom' }, { status: 500 })
      }
      mail.sent.push({ ...(await request.json()), key: request.headers.get('idempotency-key') })
      return Response.json({ id: randomUUID() })
    }
    return new Response('blocked', { status: 599 })
  }

  const mf = new Miniflare(
    convertV4MiniflareOptions({
      modules: true,
      scriptPath: WORKER,
      compatibilityDate: COMPATIBILITY_DATE,
      compatibilityFlags: ['nodejs_compat'],
      stripCfConnectingIp: false,
      d1Databases: { DB: `test-${randomUUID()}` },
      outboundService: outbound,
      bindings: {
        SITE_NAME: 'Test Shop',
        SITE_URL: ORIGIN,
        SITE_DOMAIN: 'shop.test',
        CURRENCY: 'GBP',
        FEATURES: '{"ecommerce":true,"forms":true,"accounts":true,"search":true}',
        CART_SECRET: SECRET,
        STRIPE_SECRET_KEY: 'sk_test_x',
        STRIPE_WEBHOOK_SECRET: WEBHOOK_SECRET,
        EMAIL_PROVIDER: 'resend',
        EMAIL_FROM: 'Test Shop <orders@shop.test>',
        EMAIL_REPLY_TO: 'help@shop.test',
        EMAIL_NOTIFY: 'owner@shop.test',
        RESEND_API_KEY: 're_x',
        ...(commerce ? { COMMERCE: JSON.stringify(commerce) } : {}),
        ...vars,
      },
      ...(email ? { email } : {}),
      ...extra,
    })
  )
  const db = await mf.getD1Database('DB')
  await run(db, statements('schema.sql'))
  for (const name of migrations) await run(db, statements(`migrations/${name}`))
  await run(db, catalog)

  return {
    mf,
    db,
    stripe,
    mail,
    client: (ip) => new Client(mf, ip),
    /** Delivers a signed Stripe event. */
    async webhook(type, object, id = `evt_${randomUUID()}`, secret = WEBHOOK_SECRET) {
      const payload = JSON.stringify({ id, type, data: { object } })
      const t = Math.floor(Date.now() / 1000)
      const v1 = createHmac('sha256', secret).update(`${t}.${payload}`).digest('hex')
      return new Client(mf).request('POST', '/api/webhooks/stripe', payload, { 'stripe-signature': `t=${t},v1=${v1}` })
    },
    order: (id) => db.prepare('SELECT * FROM orders WHERE id = ?').bind(id).first(),
    stock: async (id) => (await db.prepare('SELECT quantity FROM inventory WHERE variant_id = ?').bind(id).first()).quantity,
    dispose: () => mf.dispose(),
  }
}

export async function until(check, label = 'condition') {
  for (let i = 0; i < 100; i++) {
    const value = await check()
    if (value) return value
    await new Promise((resolve) => setTimeout(resolve, 20))
  }
  throw new Error(`timed out waiting for ${label}`)
}

export const pause = (ms = 150) => new Promise((resolve) => setTimeout(resolve, ms))

/** A paid Checkout Session as sent by current API versions. */
export function paidSession(id, overrides = {}) {
  return {
    id,
    object: 'checkout.session',
    payment_status: 'paid',
    amount_subtotal: 2500,
    amount_total: 3000,
    currency: 'gbp',
    payment_intent: `pi_${id}`,
    total_details: { amount_discount: 0, amount_shipping: 500, amount_tax: 0 },
    shipping_cost: { amount_subtotal: 500, amount_tax: 0, amount_total: 500, shipping_rate: 'shr_1' },
    customer_details: { email: 'Buyer@Example.com', name: 'Bo <i>Buyer</i>', phone: '+441234567890' },
    collected_information: {
      shipping_details: {
        name: 'Bo Buyer',
        address: { line1: '1 High St', line2: null, city: 'Leeds', state: null, postal_code: 'LS1 1AA', country: 'GB' },
      },
    },
    ...overrides,
  }
}
