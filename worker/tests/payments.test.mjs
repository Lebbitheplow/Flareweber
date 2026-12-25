import { after, before, describe, test } from 'node:test'
import assert from 'node:assert/strict'
import { createSite, MIGRATIONS, ONE_ZONE, paidSession, pause, run, SHIRT_S, statements, until } from './support/site.mjs'

let site
before(async () => { site = await createSite({ commerce: ONE_ZONE }) })
after(() => site.dispose())

/** Puts two mugs in a fresh cart and starts checkout. */
async function placeOrder(visitor = site.client(), items = [[10, 2]]) {
  for (const [id, quantity] of items) await visitor.post('/api/cart/items', { variant_id: id, quantity })
  const { json, status } = await visitor.post('/api/checkout', {})
  assert.equal(status, 200)
  const order = await site.order(json.order_id)
  return { visitor, orderId: json.order_id, token: json.order_token, sessionId: order.stripe_session_id }
}

const mailsFor = (id) => site.mail.sent.filter((mail) => mail.subject.includes(`#${id}`))
const restock = (id, quantity) => site.db.prepare('UPDATE inventory SET quantity = ? WHERE variant_id = ?').bind(quantity, id).run()

describe('paid webhook', () => {
  test('stores address and totals, takes stock once and mails once, even on replay', async () => {
    await restock(10, 5)
    const { visitor, orderId, token, sessionId } = await placeOrder()
    const session = paidSession(sessionId, {
      amount_total: 2900,
      total_details: { amount_discount: 100, amount_shipping: 500, amount_tax: 0 },
      metadata: { shipping_rates: '[["Standard",500],["Express",1200]]' },
    })
    const first = await site.webhook('checkout.session.completed', session, 'evt_paid_1')
    assert.deepEqual(first.json, { received: true })
    await until(async () => (await site.order(orderId)).notified_at && mailsFor(orderId).length === 2, 'both emails')

    const order = await site.order(orderId)
    assert.equal(order.status, 'paid')
    assert.equal(order.payment_status, 'paid')
    assert.deepEqual(
      [order.subtotal_cents, order.shipping_cents, order.tax_cents, order.discount_cents, order.total_cents, order.paid_cents],
      [2500, 500, 0, 100, 2900, 2900]
    )
    assert.equal(order.customer_name, 'Bo <i>Buyer</i>')
    assert.equal(order.email, 'buyer@example.com')
    assert.equal(order.phone, '+441234567890')
    assert.equal(order.shipping_method, 'Standard')
    assert.deepEqual(JSON.parse(order.shipping_json), {
      name: 'Bo Buyer',
      phone: '+441234567890',
      address: { line1: '1 High St', line2: null, city: 'Leeds', state: null, postal_code: 'LS1 1AA', country: 'GB' },
    })
    assert.equal(await site.stock(10), 3)
    assert.deepEqual((await visitor.get('/api/cart')).json.items, [])

    const [confirmation, notice] = ['buyer@example.com', 'owner@shop.test'].map((to) => mailsFor(orderId).find((m) => m.to[0] === to))
    assert.equal(confirmation.from, 'Test Shop <orders@shop.test>')
    assert.equal(confirmation.reply_to, 'help@shop.test')
    assert.match(confirmation.html, /Bo &lt;i&gt;Buyer&lt;\/i&gt;/)
    assert.match(confirmation.html, /Red &quot;Mug&quot; &lt;b&gt; x 2/)
    assert.doesNotMatch(confirmation.html, /<i>Buyer/)
    assert.match(confirmation.text, /Discount: -£1\.00/)
    assert.match(confirmation.text, /Shipping \(Standard\): £5\.00/)
    assert.equal(notice.reply_to, 'buyer@example.com')
    assert.match(notice.text, /LS1 1AA/)

    const replay = await site.webhook('checkout.session.completed', session, 'evt_paid_1')
    assert.deepEqual(replay.json, { received: true, duplicate: true })
    const other = await site.webhook('checkout.session.async_payment_succeeded', session, 'evt_paid_1b')
    assert.equal(other.json.ignored, 'already_processed')
    await pause()
    assert.equal(mailsFor(orderId).length, 2)
    assert.equal(await site.stock(10), 3)

    const bySession = (await visitor.get(`/api/orders/by-session/${sessionId}`)).json
    assert.equal(bySession.shipping_cents, 500)
    assert.equal(bySession.discount_cents, 100)
    assert.equal(bySession.shipping_address.address.city, 'Leeds')
    assert.equal(bySession.items[0].title, 'Red "Mug" <b>')
    assert.equal(bySession.tracking_number, null)
    assert.equal((await visitor.get(`/api/orders/${orderId}?token=${token}`)).json.id, orderId)
    assert.equal((await visitor.get(`/api/orders/${orderId}?token=${'0'.repeat(32)}`)).status, 404)
  })

  test('two simultaneous deliveries still take stock and mail once', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    const session = paidSession(sessionId)
    await Promise.all([
      site.webhook('checkout.session.completed', session, 'evt_race_a'),
      site.webhook('checkout.session.async_payment_succeeded', session, 'evt_race_b'),
    ])
    await until(() => mailsFor(orderId).length === 2, 'emails')
    await pause()
    assert.equal(await site.stock(10), 3)
    assert.equal(mailsFor(orderId).length, 2)
  })

  test('a failed email does not fail the webhook and is sent on replay', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    site.mail.fail = 2
    const session = paidSession(sessionId)
    assert.equal((await site.webhook('checkout.session.completed', session, 'evt_mailfail')).status, 200)
    await until(() => site.mail.fail === 0, 'failed sends')
    await until(async () => (await site.order(orderId)).notified_at === null && (await site.order(orderId)).confirmation_sent_at === null)
    assert.equal(mailsFor(orderId).length, 0)
    await site.webhook('checkout.session.completed', session, 'evt_mailfail')
    await until(() => mailsFor(orderId).length === 2, 'emails after replay')
    assert.equal(await site.stock(10), 3)
  })

  test('reads the shipping address from the older Session shape', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    const session = paidSession(sessionId, { customer_details: { email: 'x@y.co' } })
    session.shipping_details = session.collected_information.shipping_details
    delete session.collected_information
    await site.webhook('checkout.session.completed', session)
    const order = await site.order(orderId)
    assert.equal(JSON.parse(order.shipping_json).address.postal_code, 'LS1 1AA')
    assert.equal(order.customer_name, 'Bo Buyer')
  })

  test('asks Stripe for the method name when two rates cost the same', async () => {
    await restock(10, 5)
    site.stripe.rates.set('shr_two', 'Pick up in store')
    const { orderId, sessionId } = await placeOrder()
    await site.webhook('checkout.session.completed', paidSession(sessionId, {
      metadata: { shipping_rates: '[["Standard",500],["Pick up in store",500]]' },
      shipping_cost: { amount_subtotal: 500, amount_total: 500, shipping_rate: 'shr_two' },
    }))
    assert.equal((await site.order(orderId)).shipping_method, 'Pick up in store')
  })

  test('a free order completes without a payment', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    await site.webhook('checkout.session.completed', paidSession(sessionId, {
      payment_status: 'no_payment_required', payment_intent: null, amount_total: 0,
      total_details: { amount_discount: 2500, amount_shipping: 0, amount_tax: 0 },
    }))
    const order = await site.order(orderId)
    assert.equal(order.status, 'paid')
    assert.equal(order.total_cents, 0)
  })

  test('unpaid completion waits for the async payment', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    const unpaid = await site.webhook('checkout.session.completed', paidSession(sessionId, { payment_status: 'unpaid' }))
    assert.equal(unpaid.json.ignored, 'not_paid')
    assert.equal((await site.order(orderId)).status, 'pending')
    await site.webhook('checkout.session.async_payment_succeeded', paidSession(sessionId))
    assert.equal((await site.order(orderId)).status, 'paid')
  })

  test('an amount mismatch goes to review, keeps stock and only tells the merchant', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    const response = await site.webhook('checkout.session.completed', paidSession(sessionId, { amount_subtotal: 100 }))
    assert.equal(response.json.ignored, 'amount_mismatch')
    const order = await site.order(orderId)
    assert.equal(order.status, 'review')
    assert.equal(order.payment_status, 'paid')
    assert.equal(await site.stock(10), 5)
    await until(() => mailsFor(orderId).length > 0, 'merchant notice')
    await pause()
    assert.deepEqual(mailsFor(orderId).map((m) => m.to[0]), ['owner@shop.test'])
    assert.match(mailsFor(orderId)[0].subject, /needs review/)
  })

  test('expired sessions close the order; a late payment goes to review', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    await site.webhook('checkout.session.expired', { id: sessionId })
    assert.equal((await site.order(orderId)).status, 'expired')
    assert.equal(await site.stock(10), 5)
    await site.webhook('checkout.session.completed', paidSession(sessionId))
    assert.equal((await site.order(orderId)).status, 'review')
  })

  test('buying the same cart again gets a new Stripe session', async () => {
    await restock(10, 5)
    const first = await placeOrder()
    await site.webhook('checkout.session.completed', paidSession(first.sessionId))
    const second = await placeOrder(first.visitor)
    assert.notEqual(second.sessionId, first.sessionId)
    assert.notEqual(second.orderId, first.orderId)
  })

  test('refunds: partial, full, and a late partial event', async () => {
    await restock(10, 5)
    const { orderId, sessionId } = await placeOrder()
    await site.webhook('checkout.session.completed', paidSession(sessionId))
    const charge = (amount_refunded) => ({ id: 'ch_1', payment_intent: `pi_${sessionId}`, amount: 3000, amount_refunded, refunded: amount_refunded === 3000 })
    await site.webhook('charge.refunded', charge(1000))
    let order = await site.order(orderId)
    assert.deepEqual([order.status, order.payment_status, order.refunded_cents], ['paid', 'partially_refunded', 1000])
    await site.webhook('charge.refunded', charge(3000))
    await site.webhook('charge.refunded', charge(1000))
    order = await site.order(orderId)
    assert.deepEqual([order.status, order.payment_status, order.refunded_cents], ['refunded', 'refunded', 3000])
    assert.equal(await site.stock(10), 3, 'refunds do not restock')
  })

  test('rejects bad signatures and ignores unknown orders and types', async () => {
    assert.equal((await site.webhook('checkout.session.completed', paidSession('cs_x'), 'evt_bad', 'wrong')).status, 400)
    assert.equal((await site.webhook('checkout.session.completed', paidSession('cs_test_unknown1'))).json.ignored, 'unknown_order')
    assert.equal((await site.webhook('customer.created', {})).json.ignored, 'unhandled_type')
  })

  test('order titles are a snapshot', async () => {
    await restock(SHIRT_S, 3)
    const { visitor, orderId, sessionId } = await placeOrder(site.client(), [[SHIRT_S, 1]])
    await site.db.prepare(`UPDATE products SET title = 'Renamed' WHERE id = 3`).run()
    const { json } = await visitor.get(`/api/orders/by-session/${sessionId}`)
    assert.equal(json.id, orderId)
    assert.equal(json.items[0].title, 'Shirt / S')
    assert.equal(json.items[0].sku, 'SH-S')
  })
})

describe('email providers', () => {
  test('without a provider the webhook still works and nothing is marked as sent', async () => {
    const plain = await createSite({ vars: { EMAIL_PROVIDER: 'none' } })
    try {
      const visitor = plain.client()
      assert.equal((await visitor.get('/api/health')).json.email, false)
      await visitor.post('/api/cart/items', { variant_id: 10, quantity: 2 })
      const { json } = await visitor.post('/api/checkout', {})
      const { stripe_session_id: id } = await plain.order(json.order_id)
      await plain.webhook('checkout.session.completed', paidSession(id))
      await pause()
      const order = await plain.order(json.order_id)
      assert.equal(order.status, 'paid')
      assert.equal(order.confirmation_sent_at, null)
      assert.equal(plain.mail.sent.length, 0)
    } finally {
      await plain.dispose()
    }
  })

  test('the Cloudflare binding is used when it is the provider', async () => {
    const cf = await createSite({
      vars: { EMAIL_PROVIDER: 'cloudflare', RESEND_API_KEY: '' },
      email: { send_email: [{ name: 'EMAIL' }] },
    })
    try {
      const visitor = cf.client()
      assert.equal((await visitor.get('/api/health')).json.email, true)
      await visitor.post('/api/cart/items', { variant_id: 10, quantity: 2 })
      const { json } = await visitor.post('/api/checkout', {})
      const { stripe_session_id: id } = await cf.order(json.order_id)
      await cf.webhook('checkout.session.completed', paidSession(id))
      await pause(400)
      const order = await cf.order(json.order_id)
      assert.ok(order.confirmation_sent_at)
      assert.ok(order.notified_at)
      assert.equal(cf.mail.sent.length, 0)
    } finally {
      await cf.dispose()
    }
  })
})

test('migrations apply to a database that already has orders from 0001 to 0004', async () => {
  const old = await createSite({
    migrations: MIGRATIONS.slice(0, 4),
    catalog: [
      `INSERT INTO products (id, slug, title, price_cents, currency) VALUES (1, 'mug', 'Mug', 1000, 'GBP')`,
      `INSERT INTO product_variants (id, product_id, title, price_cents, currency) VALUES (10, 1, 'Default', 1000, 'GBP')`,
      `INSERT INTO inventory (variant_id, quantity) VALUES (10, 4)`,
      `INSERT INTO customers (id, email, password_hash) VALUES (1, 'a@b.co', 'x:y')`,
      `INSERT INTO orders (id, email, status, payment_status, total_cents, currency, stripe_session_id) VALUES
        (1, 'a@b.co', 'paid', 'paid', 1000, 'GBP', 'cs_test_old00001'), (2, 'a@b.co', 'pending', 'unpaid', 2000, 'GBP', 'cs_test_old00002')`,
      `INSERT INTO order_items (order_id, variant_id, quantity, unit_price_cents) VALUES (1, 10, 1, 1000), (2, 10, 2, 1000)`,
      `INSERT INTO form_entries (form, data_json) VALUES ('contact', '{}')`,
    ],
  })
  try {
    for (const name of MIGRATIONS.slice(4)) await run(old.db, statements(`migrations/${name}`))
    const paid = (await old.client().get('/api/orders/by-session/cs_test_old00001')).json
    assert.equal(paid.refunded_cents, 0)
    assert.equal(paid.subtotal_cents, null)
    assert.equal(paid.items[0].title, 'Mug')

    // An order that was pending during the upgrade can still be paid.
    await old.webhook('checkout.session.completed', paidSession('cs_test_old00002', { amount_subtotal: 2000, amount_total: 2000, total_details: {} }))
    const order = await old.order(2)
    assert.equal(order.status, 'paid')
    assert.equal(order.subtotal_cents, 2000)
    assert.equal(await old.stock(10), 2)
    const product = await old.client().get('/api/products/mug')
    assert.equal(product.json.variants[0].id, 10)
    assert.equal(product.json.product.requires_shipping, true)
  } finally {
    await old.dispose()
  }
})
