import { Hono } from 'hono'
import type { Env } from '../types'
import { randomHex, sha256Hex } from '../lib/crypto'
import { CUSTOMER_COLUMNS, currentCustomer, publicCustomer, type CustomerRow } from '../lib/customers'
import { emailConfigured, sendEmail } from '../lib/email'
import { passwordResetEmail } from '../lib/email-templates'
import { isUniqueViolation, readJsonObject, requireDbAndSecret, runAfter } from '../lib/http'
import { siteNameOf, siteUrlOf } from '../lib/order-mail'
import { loadOrderItems, ORDER_COLUMNS, publicOrder, type OrderRow } from '../lib/orders'
import { hashPassword, parsePassword, verifyPassword } from '../lib/password'
import { clearLimit, hashedIp, hashedKey, overLimit, RATE_RULES, tooManyAttempts } from '../lib/rate-limit'
import { clearCustomerCookie, customerSessionCookie } from '../lib/session'
import { normalizeEmail } from '../lib/validate'

const customers = new Hono<Env>()

const RESET_TTL_SECONDS = 3600
const MAX_ORDERS = 100

function parseName(value: unknown): string | null {
  return typeof value === 'string' ? value.replace(/[\u0000-\u001f]+/g, ' ').trim().slice(0, 100) || null : null
}

customers.post('/register', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)

  const email = normalizeEmail(body.email)
  if (!email) return c.json({ error: 'invalid_email' }, 400)
  const password = parsePassword(body.password)
  if (!password) return c.json({ error: 'invalid_password' }, 400)
  if (await tooManyAttempts(c, g.db, 'register', email)) return c.json({ error: 'rate_limited' }, 429)

  const name = parseName(body.name)
  const passwordHash = await hashPassword(password)
  let id: number
  try {
    const result = await g.db
      .prepare('INSERT INTO customers (email, name, password_hash) VALUES (?1, ?2, ?3)')
      .bind(email, name, passwordHash)
      .run()
    id = Number(result.meta.last_row_id)
  } catch (error) {
    if (isUniqueViolation(error)) return c.json({ error: 'email_taken' }, 409)
    throw error
  }

  c.header('Set-Cookie', await customerSessionCookie(c, g.secret, id))
  return c.json(publicCustomer({ id, email, name, email_verified_at: null }), 201)
})

customers.post('/login', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)

  const email = normalizeEmail(body.email)
  const password = typeof body.password === 'string' ? body.password.slice(0, 1000) : ''
  if (!email || !password) return c.json({ error: 'invalid_credentials' }, 401)
  if (await tooManyAttempts(c, g.db, 'login', email)) return c.json({ error: 'rate_limited' }, 429)

  const row = await g.db
    .prepare(`SELECT ${CUSTOMER_COLUMNS} FROM customers WHERE email = ?1`)
    .bind(email)
    .first<CustomerRow>()

  const ok = await verifyPassword(password, row?.password_hash ?? null)
  if (!row || !ok) return c.json({ error: 'invalid_credentials' }, 401)

  await clearLimit(g.db, `login:email:${await hashedKey(c, email)}`)
  c.header('Set-Cookie', await customerSessionCookie(c, g.secret, row.id))
  return c.json(publicCustomer(row))
})

customers.post('/logout', async (c) => {
  c.header('Set-Cookie', clearCustomerCookie(c))
  return c.json({ ok: true })
})

customers.get('/me', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g

  const customer = await currentCustomer(c, g.db, g.secret)
  if (!customer) return c.json({ error: 'unauthenticated' }, 401)
  return c.json(publicCustomer(customer))
})

customers.patch('/me', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g
  const customer = await currentCustomer(c, g.db, g.secret)
  if (!customer) return c.json({ error: 'unauthenticated' }, 401)

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)
  if (typeof body.name !== 'string') return c.json({ error: 'invalid_name' }, 400)

  const name = parseName(body.name)
  await g.db.prepare('UPDATE customers SET name = ?2 WHERE id = ?1').bind(customer.id, name).run()
  return c.json(publicCustomer({ ...customer, name }))
})

/**
 * Orders placed while logged in, plus guest orders with the same email once
 * the customer proved that the address is theirs. Without that check anyone
 * could register with someone else's email and read their orders.
 */
customers.get('/orders', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g
  const customer = await currentCustomer(c, g.db, g.secret)
  if (!customer) return c.json({ error: 'unauthenticated' }, 401)

  const verifiedEmail = customer.email_verified_at !== null ? customer.email : null
  const { results } = await g.db
    .prepare(`SELECT ${ORDER_COLUMNS} FROM orders
              WHERE (customer_id = ?1 OR (?2 IS NOT NULL AND customer_id IS NULL AND email = ?2))
                AND status <> 'expired'
              ORDER BY id DESC LIMIT ?3`)
    .bind(customer.id, verifiedEmail, MAX_ORDERS)
    .all<OrderRow>()

  const items = await loadOrderItems(g.db, results.map((order) => order.id))
  return c.json({
    orders: results.map((order) => publicOrder(order, items.get(order.id) ?? [])),
    email_verified: verifiedEmail !== null,
  })
})

/**
 * Stores the new password and drops every open reset link. Sessions issued
 * before `changedAtMs` stop working, so the caller gets a fresh cookie.
 */
async function savePassword(db: D1Database, customerId: number, password: string, viaEmail: boolean): Promise<number> {
  const passwordHash = await hashPassword(password)
  const changedAtMs = Date.now()
  const changedAt = new Date(changedAtMs).toISOString()
  await db.batch([
    db
      .prepare(`UPDATE customers SET password_hash = ?2, password_changed_at = ?3,
                  email_verified_at = CASE WHEN ?4 = 1 THEN COALESCE(email_verified_at, ?3) ELSE email_verified_at END
                WHERE id = ?1`)
      .bind(customerId, passwordHash, changedAt, viaEmail ? 1 : 0),
    db
      .prepare(`UPDATE customer_tokens SET used_at = COALESCE(used_at, ?2) WHERE customer_id = ?1 AND purpose = 'reset'`)
      .bind(customerId, changedAt),
  ])
  return changedAtMs
}

customers.post('/password', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g
  const customer = await currentCustomer(c, g.db, g.secret)
  if (!customer) return c.json({ error: 'unauthenticated' }, 401)

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)
  const next = parsePassword(body.new_password)
  if (!next) return c.json({ error: 'invalid_password' }, 400)
  if (await overLimit(g.db, `password:${customer.id}`, RATE_RULES.password)) {
    return c.json({ error: 'rate_limited' }, 429)
  }
  const current = typeof body.current_password === 'string' ? body.current_password.slice(0, 1000) : ''
  if (!(await verifyPassword(current, customer.password_hash))) {
    return c.json({ error: 'invalid_credentials' }, 403)
  }

  const changedAt = await savePassword(g.db, customer.id, next, false)
  c.header('Set-Cookie', await customerSessionCookie(c, g.secret, customer.id, changedAt))
  return c.json({ ok: true })
})

/** Same answer and same timing whether or not the email has an account. */
customers.post('/forgot', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g
  if (!emailConfigured(c.env)) return c.json({ error: 'email_not_configured' }, 503)

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)
  const email = normalizeEmail(body.email)
  if (!email) return c.json({ error: 'invalid_email' }, 400)
  if (await tooManyAttempts(c, g.db, 'forgot', email)) return c.json({ error: 'rate_limited' }, 429)

  runAfter(c, sendResetLink(c.env, g.db, email))
  return c.json({ ok: true })
})

async function sendResetLink(env: Env['Bindings'], db: D1Database, email: string): Promise<void> {
  const customer = await db.prepare('SELECT id FROM customers WHERE email = ?1').bind(email).first<{ id: number }>()
  if (!customer) return

  const now = Math.floor(Date.now() / 1000)
  const token = randomHex(32)
  await db.batch([
    db.prepare('DELETE FROM customer_tokens WHERE expires_at < ?1').bind(now - 86_400),
    db
      .prepare(`INSERT INTO customer_tokens (token_hash, customer_id, purpose, expires_at) VALUES (?1, ?2, 'reset', ?3)`)
      .bind(await sha256Hex(token), customer.id, now + RESET_TTL_SECONDS),
  ])
  const siteUrl = siteUrlOf(env)
  await sendEmail(env, {
    to: email,
    ...passwordResetEmail(siteNameOf(env), siteUrl, `${siteUrl}/account/?reset=${token}`),
  })
}

customers.post('/reset', async (c) => {
  const g = requireDbAndSecret(c)
  if (g instanceof Response) return g
  if (await overLimit(g.db, `reset:ip:${await hashedIp(c)}`, RATE_RULES.resetIp)) {
    return c.json({ error: 'rate_limited' }, 429)
  }

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)
  const password = parsePassword(body.password)
  if (!password) return c.json({ error: 'invalid_password' }, 400)
  const token = typeof body.token === 'string' ? body.token : ''
  if (!/^[0-9a-f]{64}$/.test(token)) return c.json({ error: 'invalid_token' }, 400)

  // Claiming the token is atomic, so a link can only ever be used once.
  const claimed = await g.db
    .prepare(`UPDATE customer_tokens SET used_at = datetime('now')
              WHERE token_hash = ?1 AND purpose = 'reset' AND used_at IS NULL AND expires_at > ?2
              RETURNING customer_id`)
    .bind(await sha256Hex(token), Math.floor(Date.now() / 1000))
    .first<{ customer_id: number }>()
  if (!claimed) return c.json({ error: 'invalid_token' }, 400)

  const changedAt = await savePassword(g.db, claimed.customer_id, password, true)
  const customer = await g.db
    .prepare(`SELECT ${CUSTOMER_COLUMNS} FROM customers WHERE id = ?1`)
    .bind(claimed.customer_id)
    .first<CustomerRow>()
  if (!customer) return c.json({ error: 'invalid_token' }, 400)

  await clearLimit(g.db, `login:email:${await hashedKey(c, customer.email)}`)
  c.header('Set-Cookie', await customerSessionCookie(c, g.secret, customer.id, changedAt))
  return c.json(publicCustomer(customer))
})

export default customers
