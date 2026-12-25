import type { Bindings } from '../types'
import { emailConfigured, sendEmail, type EmailMessageInput } from './email'
import { merchantOrderEmail, orderConfirmationEmail, type OrderEmailData } from './email-templates'
import { loadOrderItems, ORDER_COLUMNS, parseShipping, type OrderRow } from './orders'
import { normalizeEmail } from './validate'

export function siteUrlOf(env: Bindings): string {
  return (env.SITE_URL ?? '').replace(/\/+$/, '')
}

export function siteNameOf(env: Bindings): string {
  return env.SITE_NAME || env.SITE_DOMAIN || 'Shop'
}

type Mark = 'confirmation_sent_at' | 'notified_at'

/**
 * Claims the mark before sending, so two deliveries of the same event can
 * never both send. A failed send releases it and a later replay tries again.
 */
async function sendOnce(
  env: Bindings,
  db: D1Database,
  orderId: number,
  mark: Mark,
  message: EmailMessageInput
): Promise<void> {
  const claimed = await db
    .prepare(`UPDATE orders SET ${mark} = datetime('now') WHERE id = ?1 AND ${mark} IS NULL RETURNING id`)
    .bind(orderId)
    .first()
  if (!claimed) return
  try {
    await sendEmail(env, message)
  } catch (error) {
    console.error(`order ${orderId} email failed:`, error instanceof Error ? error.message : String(error))
    await db.prepare(`UPDATE orders SET ${mark} = NULL WHERE id = ?1`).bind(orderId).run()
  }
}

/**
 * Sends the customer confirmation and the merchant notice for a paid order,
 * once each. Orders under review only notify the merchant. Never throws.
 */
export async function sendOrderEmails(env: Bindings, db: D1Database, orderId: number): Promise<void> {
  if (!emailConfigured(env)) return
  try {
    const order = await db
      .prepare(`SELECT ${ORDER_COLUMNS} FROM orders WHERE id = ?1`)
      .bind(orderId)
      .first<OrderRow>()
    if (!order || !['paid', 'review'].includes(order.status)) return

    const items = (await loadOrderItems(db, [orderId])).get(orderId) ?? []
    const siteUrl = siteUrlOf(env)
    const session = order.stripe_session_id
    const data: OrderEmailData = {
      siteName: siteNameOf(env),
      siteUrl,
      orderId,
      orderUrl: session ? `${siteUrl}/thank-you/?session_id=${encodeURIComponent(session)}` : null,
      currency: order.currency,
      items,
      subtotalCents: order.subtotal_cents ?? items.reduce((sum, i) => sum + i.unit_price_cents * i.quantity, 0),
      shippingCents: order.shipping_cents ?? 0,
      taxCents: order.tax_cents ?? 0,
      discountCents: order.discount_cents ?? 0,
      totalCents: order.total_cents,
      shippingMethod: order.shipping_method,
      shipping: parseShipping(order.shipping_json),
      customerName: order.customer_name,
      customerEmail: order.email,
      phone: order.phone,
    }

    const jobs: Promise<void>[] = []
    const customer = normalizeEmail(order.email)
    const merchant = normalizeEmail(env.EMAIL_NOTIFY)
    if (customer && order.status === 'paid') {
      jobs.push(
        sendOnce(env, db, orderId, 'confirmation_sent_at', {
          to: customer,
          ...orderConfirmationEmail(data),
          idempotencyKey: `order-confirmation-${session ?? orderId}`,
        })
      )
    }
    if (merchant) {
      jobs.push(
        sendOnce(env, db, orderId, 'notified_at', {
          to: merchant,
          replyTo: customer,
          ...merchantOrderEmail(data, order.status === 'review'),
          idempotencyKey: `order-notice-${session ?? orderId}`,
        })
      )
    }
    await Promise.all(jobs)
  } catch (error) {
    console.error(`order ${orderId} emails failed:`, error instanceof Error ? error.message : String(error))
  }
}
