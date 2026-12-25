import { Hono } from 'hono'
import type { Env } from '../types'
import { orderToken, timingSafeEqual } from '../lib/crypto'
import { requireDb, requireDbAndSecret } from '../lib/http'
import { loadOrderItems, ORDER_COLUMNS, publicOrder, type OrderRow } from '../lib/orders'

const orders = new Hono<Env>()

async function serialize(db: D1Database, order: OrderRow) {
  const items = await loadOrderItems(db, [order.id])
  return publicOrder(order, items.get(order.id) ?? [])
}

/** Thank-you page lookup: the Stripe session id is unguessable. */
orders.get('/by-session/:sessionId', async (c) => {
  const db = requireDb(c)
  if (db instanceof Response) return db

  const sessionId = c.req.param('sessionId')
  if (!/^cs_[A-Za-z0-9_]{8,200}$/.test(sessionId)) return c.json({ error: 'not_found' }, 404)

  const order = await db
    .prepare(`SELECT ${ORDER_COLUMNS} FROM orders WHERE stripe_session_id = ?1`)
    .bind(sessionId)
    .first<OrderRow>()
  if (!order) return c.json({ error: 'not_found' }, 404)

  return c.json(await serialize(db, order))
})

/** Order lookup by id requires the order token (constant-time compare). */
orders.get('/:id', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const rawId = c.req.param('id')
  const token = c.req.query('token') ?? ''
  if (!/^\d{1,12}$/.test(rawId)) return c.json({ error: 'not_found' }, 404)
  if (!/^[0-9a-f]{32}$/.test(token)) return c.json({ error: 'token_required' }, 401)

  const order = await g.db
    .prepare(`SELECT ${ORDER_COLUMNS} FROM orders WHERE id = ?1`)
    .bind(Number(rawId))
    .first<OrderRow>()
  if (!order || !order.stripe_session_id) return c.json({ error: 'not_found' }, 404)

  const expected = await orderToken(g.secret, order.id, order.stripe_session_id)
  if (!timingSafeEqual(token, expected)) return c.json({ error: 'not_found' }, 404)

  return c.json(await serialize(g.db, order))
})

export default orders
