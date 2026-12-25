import { Hono } from 'hono'
import type { Env } from '../types'
import { fromStripeAmount } from '../lib/currency'
import { isUniqueViolation, requireDb, runAfter } from '../lib/http'
import { sendOrderEmails } from '../lib/order-mail'
import { fetchShippingRateName, verifyStripeSignature } from '../lib/stripe'
import { idOf, summarizeSession } from '../lib/stripe-session'
import { isPlainObject } from '../lib/validate'

const webhooks = new Hono<Env>()

const PAYMENT_EVENTS = new Set(['checkout.session.completed', 'checkout.session.async_payment_succeeded'])

const HANDLED_EVENTS = new Set([
  ...PAYMENT_EVENTS,
  'checkout.session.async_payment_failed',
  'checkout.session.expired',
  'charge.refunded',
])

type StripeEvent = { id: string; type: string; data: { object: Record<string, unknown> } }

type OrderRow = {
  id: number
  status: string
  payment_status: string
  subtotal_cents: number
  currency: string
  cart_id: string | null
}

type Outcome = { received: true; ignored?: string; duplicate?: boolean }

/** `mailOrder` is the order whose emails may still have to go out. */
type PaidOutcome = Outcome & { mailOrder?: number }

function recordEvent(db: D1Database, event: StripeEvent): D1PreparedStatement {
  return db.prepare('INSERT INTO webhook_events (id, type) VALUES (?1, ?2)').bind(event.id, event.type)
}

/** Runs the batch; a duplicate event id makes the whole batch a no-op. */
async function runOnce(db: D1Database, statements: D1PreparedStatement[]): Promise<Outcome> {
  try {
    await db.batch(statements)
    return { received: true }
  } catch (error) {
    if (isUniqueViolation(error)) return { received: true, duplicate: true }
    throw error
  }
}

async function ignore(db: D1Database, event: StripeEvent, reason: string): Promise<Outcome> {
  await db.prepare('INSERT OR IGNORE INTO webhook_events (id, type) VALUES (?1, ?2)').bind(event.id, event.type).run()
  return { received: true, ignored: reason }
}

async function orderForSession(db: D1Database, sessionId: unknown): Promise<OrderRow | null> {
  if (typeof sessionId !== 'string' || !sessionId) return null
  return db
    .prepare(`SELECT id, status, payment_status, COALESCE(subtotal_cents, total_cents) AS subtotal_cents,
                     currency, cart_id
              FROM orders WHERE stripe_session_id = ?1`)
    .bind(sessionId)
    .first<OrderRow>()
}

/** Statuses an order can still be paid from. A late payment on a closed order goes to review. */
const UNPAID = `(status = 'pending' OR (status IN ('cancelled', 'expired') AND payment_status IN ('unpaid', 'failed')))`

/**
 * Free orders (a 100% promotion code) complete without a payment, which Stripe
 * may report as `no_payment_required`.
 */
function isPaid(session: Record<string, unknown>): boolean {
  return (
    session.payment_status === 'paid' ||
    (session.payment_status === 'no_payment_required' && session.amount_total === 0)
  )
}

/**
 * Marks the order paid and decrements inventory in ONE batch. Every statement
 * is guarded by the order still being unpaid, so a second delivery (or a
 * second event type for the same session) never decrements twice.
 */
async function handlePaid(db: D1Database, event: StripeEvent, stripeKey: string | undefined): Promise<PaidOutcome> {
  const session = event.data.object
  if (!isPaid(session)) return ignore(db, event, 'not_paid')

  const order = await orderForSession(db, session.id)
  if (!order) return ignore(db, event, 'unknown_order')
  const closed = ['cancelled', 'expired'].includes(order.status) && ['unpaid', 'failed'].includes(order.payment_status)
  if (order.status !== 'pending' && !closed) {
    return { ...(await ignore(db, event, 'already_processed')), mailOrder: order.id }
  }

  const paid = summarizeSession(session)
  const currency = paid.currency ?? order.currency.toUpperCase()
  // Shipping, tax and promotion codes change the total, never the item subtotal.
  const mismatch = paid.subtotalCents !== order.subtotal_cents || currency !== order.currency.toUpperCase()
  if (mismatch) console.error(`webhook amount mismatch for order ${order.id}: ${paid.subtotalCents} ${currency}`)
  const status = mismatch || closed ? 'review' : 'paid'

  const method =
    (paid.ambiguousRateId && stripeKey ? await fetchShippingRateName(stripeKey, paid.ambiguousRateId) : null) ??
    paid.shippingMethod

  const statements: D1PreparedStatement[] = [recordEvent(db, event)]
  if (status === 'paid') {
    const { results: items } = await db
      .prepare('SELECT variant_id, quantity FROM order_items WHERE order_id = ?1')
      .bind(order.id)
      .all<{ variant_id: number; quantity: number }>()
    for (const item of items) {
      statements.push(
        db
          .prepare(`UPDATE inventory SET quantity = MAX(quantity - ?2, 0)
                    WHERE variant_id = ?1 AND quantity >= 0
                      AND EXISTS (SELECT 1 FROM orders WHERE id = ?3 AND status = 'pending')`)
          .bind(item.variant_id, item.quantity, order.id)
      )
    }
  }
  statements.push(
    db
      .prepare(`UPDATE orders SET status = ?2, payment_status = 'paid', paid_cents = ?3,
                  total_cents = COALESCE(?3, total_cents), subtotal_cents = COALESCE(subtotal_cents, total_cents),
                  shipping_cents = ?4, tax_cents = ?5, discount_cents = ?6, stripe_payment_intent_id = ?7,
                  email = COALESCE(?8, email), customer_name = ?9, phone = ?10, shipping_json = ?11,
                  shipping_method = ?12, updated_at = datetime('now')
                WHERE id = ?1 AND ${UNPAID}`)
      .bind(
        order.id,
        status,
        paid.totalCents,
        paid.shippingCents,
        paid.taxCents,
        paid.discountCents,
        paid.paymentIntent,
        paid.email,
        paid.name,
        paid.phone,
        paid.shipping ? JSON.stringify(paid.shipping) : null,
        method
      )
  )
  if (order.cart_id && status === 'paid') {
    statements.push(db.prepare('DELETE FROM cart_items WHERE cart_id = ?1').bind(order.cart_id))
  }

  const outcome = await runOnce(db, statements)
  return { ...outcome, mailOrder: order.id, ...(mismatch ? { ignored: 'amount_mismatch' } : {}) }
}

async function handleSessionStatus(
  db: D1Database,
  event: StripeEvent,
  status: string,
  paymentStatus: string | null
): Promise<Outcome> {
  const order = await orderForSession(db, event.data.object.id)
  if (!order) return ignore(db, event, 'unknown_order')
  if (order.status !== 'pending') return ignore(db, event, 'already_processed')

  return runOnce(db, [
    recordEvent(db, event),
    db
      .prepare(`UPDATE orders SET status = ?2, payment_status = COALESCE(?3, payment_status),
                updated_at = datetime('now') WHERE id = ?1 AND status = 'pending'`)
      .bind(order.id, status, paymentStatus),
  ])
}

/** Refunds do not restock inventory; merchants adjust stock in Microweber. */
async function handleRefund(db: D1Database, event: StripeEvent): Promise<Outcome> {
  const charge = event.data.object
  const intent = idOf(charge.payment_intent)
  if (!intent) return ignore(db, event, 'no_payment_intent')

  const order = await db
    .prepare('SELECT id, currency FROM orders WHERE stripe_payment_intent_id = ?1')
    .bind(intent)
    .first<{ id: number; currency: string }>()
  if (!order) return ignore(db, event, 'unknown_order')

  const amount = typeof charge.amount === 'number' ? charge.amount : 0
  const refunded = typeof charge.amount_refunded === 'number' ? charge.amount_refunded : 0
  const full = charge.refunded === true || (amount > 0 && refunded >= amount)

  return runOnce(db, [
    recordEvent(db, event),
    db
      // Events can arrive out of order: a partial refund never undoes a full one.
      .prepare(`UPDATE orders SET
                  payment_status = CASE WHEN payment_status = 'refunded' THEN 'refunded' ELSE ?2 END,
                  status = CASE WHEN ?3 = 1 AND status <> 'cancelled' THEN 'refunded' ELSE status END,
                  refunded_cents = MAX(refunded_cents, ?4),
                  updated_at = datetime('now')
                WHERE id = ?1 AND payment_status IN ('paid', 'partially_refunded', 'refunded')`)
      .bind(
        order.id,
        full ? 'refunded' : 'partially_refunded',
        full ? 1 : 0,
        fromStripeAmount(refunded, order.currency)
      ),
  ])
}

webhooks.post('/stripe', async (c) => {
  if (!c.env.STRIPE_WEBHOOK_SECRET) return c.json({ error: 'webhook_not_configured' }, 503)
  const db = requireDb(c)
  if (db instanceof Response) return db

  const signature = c.req.header('stripe-signature')
  const payload = await c.req.text()
  if (!signature || !(await verifyStripeSignature(payload, signature, c.env.STRIPE_WEBHOOK_SECRET))) {
    return c.json({ error: 'invalid_signature' }, 400)
  }

  let event: StripeEvent
  try {
    event = JSON.parse(payload) as StripeEvent
  } catch {
    return c.json({ error: 'invalid_payload' }, 400)
  }
  if (typeof event?.id !== 'string' || typeof event.type !== 'string' || !isPlainObject(event.data?.object)) {
    return c.json({ error: 'invalid_payload' }, 400)
  }

  if (!HANDLED_EVENTS.has(event.type)) return c.json(await ignore(db, event, 'unhandled_type'))

  const isPayment = PAYMENT_EVENTS.has(event.type)
  const seen = await db.prepare('SELECT 1 AS seen FROM webhook_events WHERE id = ?1').bind(event.id).first()
  // A replayed payment still runs: it changes nothing twice, but it sends an
  // order email that failed the first time.
  if (seen && !isPayment) return c.json({ received: true, duplicate: true })

  if (isPayment) {
    const { mailOrder, ...outcome } = await handlePaid(db, event, c.env.STRIPE_SECRET_KEY)
    if (mailOrder !== undefined) runAfter(c, sendOrderEmails(c.env, db, mailOrder))
    return c.json(seen ? { received: true, duplicate: true } : outcome)
  }

  switch (event.type) {
    case 'checkout.session.async_payment_failed':
      return c.json(await handleSessionStatus(db, event, 'cancelled', 'failed'))
    case 'checkout.session.expired':
      return c.json(await handleSessionStatus(db, event, 'expired', null))
    default:
      return c.json(await handleRefund(db, event))
  }
})

export default webhooks
