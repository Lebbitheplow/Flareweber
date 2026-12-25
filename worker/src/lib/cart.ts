import type { CartItem, Env } from '../types'
import type { Context } from 'hono'
import { parseCommerce, shippingRequired } from './commerce'

type CartRow = Omit<CartItem, 'requires_shipping' | 'unavailable'> & { requires_shipping: number; is_active: number }

export async function loadCart(db: D1Database, cartId: string): Promise<CartItem[]> {
  const { results } = await db
    .prepare(`SELECT v.id, v.product_id, v.sku, v.title, v.price_cents, v.currency,
                     p.title AS product_title, p.slug, p.image, p.requires_shipping,
                     (p.is_active = 1 AND v.is_active = 1) AS is_active,
                     ci.quantity AS quantity_in_cart,
                     COALESCE(i.quantity, 0) AS quantity_available
              FROM cart_items ci
              JOIN product_variants v ON v.id = ci.variant_id
              JOIN products p ON p.id = v.product_id
              LEFT JOIN inventory i ON i.variant_id = v.id
              WHERE ci.cart_id = ?1
              ORDER BY ci.rowid`)
    .bind(cartId)
    .all<CartRow>()
  return results.map(({ is_active, requires_shipping, ...item }) => ({
    ...item,
    requires_shipping: requires_shipping === 1,
    unavailable: is_active !== 1,
  }))
}

/** Cart JSON. Unavailable items stay listed but never count towards the total. */
export function cartSummary(c: Context<Env>, cartId: string, items: CartItem[]) {
  const commerce = parseCommerce(c.env.COMMERCE)
  const buyable = items.filter((item) => !item.unavailable)
  return {
    cart_id: cartId,
    items,
    total_cents: buyable.reduce((sum, item) => sum + item.price_cents * item.quantity_in_cart, 0),
    currency: (buyable[0] ?? items[0])?.currency ?? null,
    shipping: {
      required: shippingRequired(commerce, buyable),
      zones: commerce.shipping.enabled
        ? commerce.shipping.zones.map(({ id, name, countries }) => ({ id, name, countries }))
        : [],
    },
    promotion_codes: commerce.promotion_codes,
  }
}
