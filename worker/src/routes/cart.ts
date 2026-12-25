import { Hono, type Context } from 'hono'
import type { Env } from '../types'
import { cartSummary, loadCart } from '../lib/cart'
import { getCartId } from '../lib/session'
import { readJsonObject, requireDbAndSecret } from '../lib/http'
import { isPositiveInt } from '../lib/validate'

const cart = new Hono<Env>()

const MAX_QUANTITY = 999
/** Stripe takes at most 100 line items per Checkout Session. */
const MAX_LINES = 100

function parseQuantity(value: unknown, fallback?: number): number | null {
  if (value === undefined && fallback !== undefined) return fallback
  if (!isPositiveInt(value) || value > MAX_QUANTITY) return null
  return value
}

function parseVariantParam(raw: string): number | null {
  if (!/^\d{1,15}$/.test(raw)) return null
  const id = Number(raw)
  return isPositiveInt(id) ? id : null
}

type StockRow = { id: number; currency: string; stock: number }

const STOCK_SELECT = `SELECT v.id, v.currency, COALESCE(i.quantity, 0) AS stock
  FROM product_variants v
  JOIN products p ON p.id = v.product_id AND p.is_active = 1
  LEFT JOIN inventory i ON i.variant_id = v.id
  WHERE v.is_active = 1`

/**
 * Finds what the caller wants to buy. Pages only know the product id, so
 * `product_id` is accepted for products with a single variant. A product with
 * options answers `options_required` with its slug, so the page can send the
 * buyer to where the options are.
 */
async function resolveVariant(
  c: Context<Env>,
  db: D1Database,
  body: Record<string, unknown>
): Promise<StockRow | Response> {
  if (body.variant_id !== undefined || body.product_id === undefined) {
    if (!isPositiveInt(body.variant_id)) return c.json({ error: 'invalid_variant_id' }, 400)
    const variant = await db.prepare(`${STOCK_SELECT} AND v.id = ?1`).bind(body.variant_id).first<StockRow>()
    return variant ?? c.json({ error: 'variant_not_found' }, 404)
  }

  if (!isPositiveInt(body.product_id)) return c.json({ error: 'invalid_product_id' }, 400)
  const { results } = await db
    .prepare(`${STOCK_SELECT} AND v.product_id = ?1 LIMIT 2`)
    .bind(body.product_id)
    .all<StockRow>()
  if (results.length === 0) return c.json({ error: 'variant_not_found' }, 404)
  if (results.length === 1) return results[0]
  const product = await db
    .prepare('SELECT id, slug, title FROM products WHERE id = ?1')
    .bind(body.product_id)
    .first<{ id: number; slug: string; title: string }>()
  return c.json({ error: 'options_required', product }, 409)
}

cart.get('/', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const { id, setCookie } = await getCartId(c, g.secret)
  const items = await loadCart(g.db, id)
  if (setCookie) c.header('Set-Cookie', setCookie)
  return c.json(cartSummary(c, id, items))
})

cart.post('/items', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)

  const quantity = parseQuantity(body.quantity, 1)
  if (quantity === null) return c.json({ error: 'invalid_quantity' }, 400)
  const variant = await resolveVariant(c, g.db, body)
  if (variant instanceof Response) return variant
  const variantId = variant.id

  const { id: cartId, setCookie } = await getCartId(c, g.secret)
  const existing = await loadCart(g.db, cartId)
  if (existing.some((i) => !i.unavailable && i.currency !== variant.currency)) {
    return c.json({ error: 'currency_mismatch' }, 409)
  }

  const inCart = existing.find((i) => i.id === variantId)?.quantity_in_cart ?? 0
  if (inCart === 0 && existing.length >= MAX_LINES) return c.json({ error: 'cart_full' }, 409)
  const wanted = inCart + quantity
  if (wanted > MAX_QUANTITY) return c.json({ error: 'invalid_quantity' }, 400)
  if (variant.stock !== -1 && wanted > variant.stock) {
    return c.json({ error: 'insufficient_stock', available: Math.max(variant.stock - inCart, 0) }, 409)
  }

  await g.db.batch([
    g.db.prepare('INSERT OR IGNORE INTO carts (id, currency) VALUES (?1, ?2)').bind(cartId, variant.currency),
    g.db
      .prepare(`INSERT INTO cart_items (cart_id, variant_id, quantity) VALUES (?1, ?2, ?3)
                ON CONFLICT(cart_id, variant_id) DO UPDATE SET quantity = excluded.quantity`)
      .bind(cartId, variantId, wanted),
    g.db
      .prepare(`UPDATE carts SET updated_at = datetime('now'), currency = ?2 WHERE id = ?1`)
      .bind(cartId, variant.currency),
  ])

  if (setCookie) c.header('Set-Cookie', setCookie)
  return c.json(cartSummary(c, cartId, await loadCart(g.db, cartId)), 201)
})

cart.patch('/items/:id', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const variantId = parseVariantParam(c.req.param('id'))
  if (variantId === null) return c.json({ error: 'invalid_variant_id' }, 400)

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)
  const quantity = parseQuantity(body.quantity)
  if (quantity === null) return c.json({ error: 'invalid_quantity' }, 400)

  const { id: cartId } = await getCartId(c, g.secret)
  const items = await loadCart(g.db, cartId)
  const item = items.find((i) => i.id === variantId)
  if (!item) return c.json({ error: 'not_in_cart' }, 404)
  if (item.unavailable) return c.json({ error: 'item_unavailable', variant_id: variantId }, 409)

  // Lowering the quantity is always allowed, even below what is in stock.
  if (quantity > item.quantity_in_cart && item.quantity_available !== -1 && quantity > item.quantity_available) {
    return c.json({ error: 'insufficient_stock', available: item.quantity_available }, 409)
  }

  await g.db.batch([
    g.db
      .prepare('UPDATE cart_items SET quantity = ?3 WHERE cart_id = ?1 AND variant_id = ?2')
      .bind(cartId, variantId, quantity),
    g.db.prepare(`UPDATE carts SET updated_at = datetime('now') WHERE id = ?1`).bind(cartId),
  ])

  return c.json(cartSummary(c, cartId, await loadCart(g.db, cartId)))
})

cart.delete('/items/:id', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const variantId = parseVariantParam(c.req.param('id'))
  if (variantId === null) return c.json({ error: 'invalid_variant_id' }, 400)

  const { id: cartId } = await getCartId(c, g.secret)
  await g.db
    .prepare('DELETE FROM cart_items WHERE cart_id = ?1 AND variant_id = ?2')
    .bind(cartId, variantId)
    .run()

  return c.json(cartSummary(c, cartId, await loadCart(g.db, cartId)))
})

cart.delete('/', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const { id: cartId } = await getCartId(c, g.secret)
  await g.db.prepare('DELETE FROM cart_items WHERE cart_id = ?1').bind(cartId).run()
  return c.json(cartSummary(c, cartId, []))
})

export default cart
