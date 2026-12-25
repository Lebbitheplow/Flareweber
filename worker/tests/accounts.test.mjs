import { after, before, describe, test } from 'node:test'
import assert from 'node:assert/strict'
import { createHmac } from 'node:crypto'
import { createSite, ONE_ZONE, ORIGIN, paidSession, pause, SECRET, until } from './support/site.mjs'

let site
before(async () => { site = await createSite({ commerce: ONE_ZONE }) })
after(() => site.dispose())

const PASSWORD = 'correct horse'

async function register(email, password = PASSWORD) {
  const visitor = site.client()
  const response = await visitor.post('/api/customers/register', { email, password, name: 'Ann' })
  assert.equal(response.status, 201, response.text)
  return visitor
}

async function resetToken(visitor, email) {
  const before = site.mail.sent.length
  assert.deepEqual((await visitor.post('/api/customers/forgot', { email })).json, { ok: true })
  await until(() => site.mail.sent.length > before, 'reset email')
  const mail = site.mail.sent.at(-1)
  assert.equal(mail.to[0], email)
  return mail.text.match(new RegExp(`${ORIGIN}/account/\\?reset=([0-9a-f]{64})`))[1]
}

describe('customer accounts', () => {
  test('register, me, rename, logout, login', async () => {
    const visitor = await register('ann@example.com')
    assert.match(visitor.cookies.get('fw_customer'), /^\d+%3A\d+%3A\d+\.[0-9a-f]{64}$/)
    const me = (await visitor.get('/api/customers/me')).json
    assert.equal(me.email, 'ann@example.com')
    assert.equal(me.email_verified, false)
    assert.equal((await visitor.patch('/api/customers/me', { name: ' Ann\r\nLee ' })).json.name, 'Ann Lee')
    assert.equal((await visitor.patch('/api/customers/me', {})).status, 400)
    await visitor.post('/api/customers/logout')
    assert.equal((await visitor.get('/api/customers/me')).status, 401)
    assert.equal((await visitor.get('/api/customers/orders')).status, 401)

    const unknown = await visitor.post('/api/customers/login', { email: 'nobody@example.com', password: PASSWORD })
    const wrong = await visitor.post('/api/customers/login', { email: 'ann@example.com', password: 'nope nope' })
    assert.deepEqual([unknown.status, unknown.json], [wrong.status, wrong.json])
    assert.equal((await visitor.post('/api/customers/login', { email: ' ANN@example.com', password: PASSWORD })).status, 200)
    assert.equal((await visitor.post('/api/customers/register', { email: 'ann@example.com', password: PASSWORD })).status, 409)
  })

  test('orders with the same email stay hidden until the email is verified', async () => {
    const guest = site.client()
    await guest.post('/api/cart/items', { variant_id: 20 })
    const { json: placed } = await guest.post('/api/checkout', { email: 'victim@example.com' })
    const { stripe_session_id: id } = await site.order(placed.order_id)
    await site.webhook('checkout.session.completed', paidSession(id, {
      amount_subtotal: 900, amount_total: 900, customer_details: { email: 'victim@example.com', name: 'V' },
    }))

    const attacker = await register('victim@example.com')
    let listed = (await attacker.get('/api/customers/orders')).json
    assert.deepEqual(listed, { orders: [], email_verified: false })

    // Orders placed while logged in are visible right away and use the account's email.
    await attacker.post('/api/cart/items', { variant_id: 20 })
    const own = (await attacker.post('/api/checkout', {})).json
    const order = await site.order(own.order_id)
    assert.equal(order.email, 'victim@example.com')
    assert.ok(order.customer_id)
    listed = (await attacker.get('/api/customers/orders')).json
    assert.deepEqual(listed.orders.map((o) => o.id), [own.order_id])

    // The real owner proves the address through the reset link.
    const owner = site.client()
    const token = await resetToken(owner, 'victim@example.com')
    const reset = await owner.post('/api/customers/reset', { token, password: 'a new password' })
    assert.equal(reset.status, 200)
    assert.equal(reset.json.email_verified, true)
    listed = (await owner.get('/api/customers/orders')).json
    assert.deepEqual(listed.orders.map((o) => o.id), [own.order_id, placed.order_id])
    assert.equal(listed.orders[1].items[0].title, 'Ebook')
    assert.equal((await attacker.get('/api/customers/me')).status, 401, 'the old session is gone')
  })

  test('a reset link works once, expires, and is stored only as a hash', async () => {
    const visitor = await register('rita@example.com')
    const token = await resetToken(visitor, 'rita@example.com')
    const second = await resetToken(visitor, 'rita@example.com')
    const rows = (await site.db.prepare('SELECT * FROM customer_tokens').all()).results
    assert.ok(!JSON.stringify(rows).includes(token))

    assert.equal((await visitor.post('/api/customers/reset', { token, password: 'short' })).json.error, 'invalid_password')
    assert.equal((await visitor.post('/api/customers/reset', { token, password: 'brand new pass' })).status, 200)
    assert.equal((await visitor.get('/api/customers/me')).status, 200, 'reset logs in')
    assert.equal((await visitor.post('/api/customers/reset', { token, password: 'brand new pass' })).json.error, 'invalid_token')
    assert.equal((await visitor.post('/api/customers/reset', { token: second, password: 'brand new pass' })).json.error, 'invalid_token')
    assert.equal((await visitor.post('/api/customers/reset', { token: 'f'.repeat(64), password: 'brand new pass' })).json.error, 'invalid_token')

    const third = await resetToken(visitor, 'rita@example.com')
    await site.db.prepare('UPDATE customer_tokens SET expires_at = 1 WHERE used_at IS NULL').run()
    assert.equal((await visitor.post('/api/customers/reset', { token: third, password: 'brand new pass' })).json.error, 'invalid_token')
  })

  test('forgot answers the same for unknown emails and sends nothing', async () => {
    const before = site.mail.sent.length
    const response = await site.client().post('/api/customers/forgot', { email: 'ghost@example.com' })
    assert.deepEqual([response.status, response.json], [200, { ok: true }])
    await pause()
    assert.equal(site.mail.sent.length, before)
  })

  test('changing the password logs out other sessions but not this one', async () => {
    const visitor = await register('pat@example.com')
    const other = site.client()
    await other.post('/api/customers/login', { email: 'pat@example.com', password: PASSWORD })
    const wrong = await visitor.post('/api/customers/password', { current_password: 'nope', new_password: 'another pass' })
    assert.equal(wrong.status, 403)
    await visitor.post('/api/customers/password', { current_password: PASSWORD, new_password: 'another pass' })
    assert.equal((await visitor.get('/api/customers/me')).status, 200)
    assert.equal((await other.get('/api/customers/me')).status, 401)
  })

  test('cookies from before this version work until the password changes', async () => {
    const visitor = await register('old@example.com')
    const { id } = (await visitor.get('/api/customers/me')).json
    const value = `${id}:${Math.floor(Date.now() / 1000) + 1000}`
    const signed = `${value}.${createHmac('sha256', SECRET).update(value).digest('hex')}`
    const legacy = site.client()
    legacy.cookies.set('fw_customer', encodeURIComponent(signed))
    assert.equal((await legacy.get('/api/customers/me')).status, 200)
    await visitor.post('/api/customers/password', { current_password: PASSWORD, new_password: 'another pass' })
    assert.equal((await legacy.get('/api/customers/me')).status, 401)
  })

  test('login is limited per email across IPs, and per IP across emails', async () => {
    await register('lim@example.com')
    const attempt = (client, email, password = 'wrong password') => client.post('/api/customers/login', { email, password })
    for (let i = 0; i < 10; i++) assert.equal((await attempt(site.client(), 'lim@example.com')).status, 401)
    const blocked = await attempt(site.client(), 'lim@example.com', PASSWORD)
    assert.deepEqual([blocked.status, blocked.json], [429, { error: 'rate_limited' }])

    const spray = site.client('2001:db8:1:2::1')
    for (let i = 0; i < 30; i++) assert.equal((await attempt(spray, `u${i}@example.com`)).status, 401)
    assert.equal((await attempt(site.client('2001:db8:1:2:ffff::9'), 'fresh@example.com')).status, 429, 'same /64')
    assert.equal((await attempt(site.client(), 'fresh@example.com')).status, 401)
  })

  test('forgot, register and reset are limited', async () => {
    const visitor = site.client()
    for (let i = 0; i < 3; i++) assert.equal((await visitor.post('/api/customers/forgot', { email: 'g@example.com' })).status, 200)
    assert.equal((await visitor.post('/api/customers/forgot', { email: 'g@example.com' })).status, 429)
    const bot = site.client()
    for (let i = 0; i < 10; i++) assert.equal((await bot.post('/api/customers/register', { email: `b${i}@example.com`, password: PASSWORD })).status, 201)
    assert.equal((await bot.post('/api/customers/register', { email: 'b99@example.com', password: PASSWORD })).status, 429)
    const guess = site.client()
    for (let i = 0; i < 10; i++) assert.equal((await guess.post('/api/customers/reset', { token: 'a'.repeat(64), password: PASSWORD })).status, 400)
    assert.equal((await guess.post('/api/customers/reset', { token: 'a'.repeat(64), password: PASSWORD })).status, 429)
  })
})

describe('forms', () => {
  test('stores the entry and notifies the merchant with the visitor as Reply-To', async () => {
    const visitor = site.client()
    const response = await visitor.post('/api/forms', {
      form: 'contact', data: { name: '<script>x</script>', 'Your-Email': 'Vis@Example.com', topics: 'a, b', message: 'Hi\nthere', _hp: '' },
    })
    assert.equal(response.status, 201)
    const mail = await until(() => site.mail.sent.find((m) => m.subject.includes('(contact)')), 'form notice')
    assert.deepEqual(mail.to, ['owner@shop.test'])
    assert.equal(mail.reply_to, 'vis@example.com')
    assert.match(mail.html, /&lt;script&gt;x/)
    assert.match(mail.html, /Hi<br>there/)
    assert.match(mail.text, /topics:\na, b/)
    const row = await site.db.prepare('SELECT * FROM form_entries ORDER BY id DESC').first()
    assert.equal(JSON.parse(row.data_json).topics, 'a, b')
    assert.equal(row.read_at, null)
  })

  test('honeypot and rate limit', async () => {
    const visitor = site.client()
    assert.equal((await visitor.post('/api/forms', { form: 'c', data: { a: 'x', _hp: 'bot' } })).json.error, 'rejected')
    for (let i = 0; i < 10; i++) assert.equal((await visitor.post('/api/forms', { form: 'c', data: { a: 'x' } })).status, 201)
    assert.equal((await visitor.post('/api/forms', { form: 'c', data: { a: 'x' } })).status, 429)
  })
})

test('forgot without an email provider answers 503', async () => {
  const plain = await createSite({ vars: { EMAIL_PROVIDER: 'none' } })
  try {
    const response = await plain.client().post('/api/customers/forgot', { email: 'a@b.co' })
    assert.deepEqual([response.status, response.json], [503, { error: 'email_not_configured' }])
  } finally {
    await plain.dispose()
  }
})
