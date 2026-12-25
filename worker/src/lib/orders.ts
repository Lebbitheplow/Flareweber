import type { ShippingDetails } from '../types'
import { isPlainObject } from './validate'

export type OrderRow = {
  id: number
  status: string
  payment_status: string
  total_cents: number
  subtotal_cents: number | null
  shipping_cents: number | null
  tax_cents: number | null
  discount_cents: number | null
  refunded_cents: number
  currency: string
  email: string | null
  customer_name: string | null
  phone: string | null
  shipping_json: string | null
  shipping_method: string | null
  tracking_number: string | null
  tracking_url: string | null
  fulfilled_at: string | null
  stripe_session_id: string | null
  created_at: string
}

export type OrderItem = {
  variant_id: number
  title: string
  sku: string | null
  quantity: number
  unit_price_cents: number
}

export const ORDER_COLUMNS = `id, status, payment_status, total_cents, subtotal_cents, shipping_cents, tax_cents,
  discount_cents, refunded_cents, currency, email, customer_name, phone, shipping_json, shipping_method,
  tracking_number, tracking_url, fulfilled_at, stripe_session_id, created_at`

/** Readable line name: the product title plus the variant, unless it is the default one. */
export function itemTitle(productTitle: string, variantTitle: string | null): string {
  return variantTitle && variantTitle !== 'Default' ? `${productTitle} / ${variantTitle}` : productTitle
}

function nullableText(value: unknown): string | null {
  return typeof value === 'string' && value !== '' ? value : null
}

export function parseShipping(json: string | null): ShippingDetails | null {
  if (!json) return null
  try {
    const raw: unknown = JSON.parse(json)
    if (!isPlainObject(raw) || !isPlainObject(raw.address)) return null
    const a = raw.address
    return {
      name: nullableText(raw.name),
      phone: nullableText(raw.phone),
      address: {
        line1: nullableText(a.line1),
        line2: nullableText(a.line2),
        city: nullableText(a.city),
        state: nullableText(a.state),
        postal_code: nullableText(a.postal_code),
        country: nullableText(a.country),
      },
    }
  } catch {
    return null
  }
}

/** Items per order id. Uses the snapshot taken at purchase, then the live titles. */
export async function loadOrderItems(db: D1Database, orderIds: number[]): Promise<Map<number, OrderItem[]>> {
  const map = new Map<number, OrderItem[]>()
  if (orderIds.length === 0) return map
  const marks = orderIds.map((_, i) => `?${i + 1}`).join(', ')
  const { results } = await db
    .prepare(`SELECT oi.order_id, oi.variant_id, oi.quantity, oi.unit_price_cents, oi.title AS snapshot_title,
                     COALESCE(oi.sku, v.sku) AS sku, v.title AS variant_title, p.title AS product_title
              FROM order_items oi
              LEFT JOIN product_variants v ON v.id = oi.variant_id
              LEFT JOIN products p ON p.id = v.product_id
              WHERE oi.order_id IN (${marks}) ORDER BY oi.id`)
    .bind(...orderIds)
    .all<{
      order_id: number
      variant_id: number
      quantity: number
      unit_price_cents: number
      snapshot_title: string | null
      sku: string | null
      variant_title: string | null
      product_title: string | null
    }>()
  for (const row of results) {
    const list = map.get(row.order_id) ?? []
    list.push({
      variant_id: row.variant_id,
      title: row.snapshot_title ?? itemTitle(row.product_title ?? 'Item', row.variant_title),
      sku: row.sku,
      quantity: row.quantity,
      unit_price_cents: row.unit_price_cents,
    })
    map.set(row.order_id, list)
  }
  return map
}

/** Only http(s) links are ever handed to the storefront. */
function safeUrl(value: string | null): string | null {
  return value && /^https?:\/\//i.test(value) ? value : null
}

export function publicOrder(order: OrderRow, items: OrderItem[]) {
  return {
    id: order.id,
    status: order.status,
    payment_status: order.payment_status,
    total_cents: order.total_cents,
    subtotal_cents: order.subtotal_cents,
    shipping_cents: order.shipping_cents,
    tax_cents: order.tax_cents,
    discount_cents: order.discount_cents,
    refunded_cents: order.refunded_cents,
    currency: order.currency,
    email: order.email,
    created_at: order.created_at,
    shipping_method: order.shipping_method,
    shipping_address: parseShipping(order.shipping_json),
    tracking_number: order.tracking_number,
    tracking_url: safeUrl(order.tracking_url),
    fulfilled_at: order.fulfilled_at,
    items,
  }
}
