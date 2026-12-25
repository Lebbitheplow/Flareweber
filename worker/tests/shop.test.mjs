import { after, before, describe, test } from 'node:test'
import assert from 'node:assert/strict'
import { COMMERCE, createSite, ONE_ZONE, ORIGIN, SHIRT_M, SHIRT_S } from './support/site.mjs'

describe('catalog and cart', () => {
  let site
  before(async () => { site = await createSite({ commerce: COMMERCE }) })
  after(() => site.dispose())

  test('health reports db and email', async () => {
    const { json, headers } = await site.client().get('/api/health')
    assert.equal(json.ok, true)
    assert.equal(json.db, true)
    assert.equal(json.email, true)
    assert.equal(json.media, false)
    assert.equal(headers.get('cache-control'), 'no-store')
  })

  test('product list hides inactive products and filters by category and text', async () => {
    const visitor = site.client()
    const all = (await visitor.get('/api/products')).json.products
    assert.deepEqual(all.map((p) => p.slug), ['shirt', 'ebook', 'mug'])
    const mug = all[2]
    assert.equal(mug.compare_at_cents, 1500)
    assert.equal(mug.requires_shipping, true)
    assert.deepEqual(mug.options, [])
    assert.equal(all[0].quantity, 3, 'inactive variants do not count as stock')

    const slugs = async (query) => (await visitor.get(`/api/products?${query}`)).json.products.map((p) => p.slug)
    assert.deepEqual(await slugs('category=kitchen'), ['mug'])
    assert.deepEqual(await slugs('category=nope'), [])
    assert.deepEqual(await slugs('q=TEA%20mug'), ['mug'])
    assert.deepEqual(await slugs('q=tea%20shirt'), [])
    assert.deepEqual(await slugs('q=%25'), [])
    assert.deepEqual(await slugs('limit=1.5&offset=1.2'), ['ebook'])
  })

  test('product detail lists active variants in position order', async () => {
    const { json } = await site.client().get('/api/products/shirt')
    assert.deepEqual(json.product.options, [{ name: 'Size', values: ['S', 'M'] }])
    assert.deepEqual(json.variants[0], {
      id: SHIRT_S, title: 'S', options: ['S'], sku: 'SH-S', price_cents: 2000, currency: 'GBP', quantity: 3, position: 0,
    })
    assert.deepEqual(json.variants.map((v) => v.id), [SHIRT_S, SHIRT_M])
    assert.equal((await site.client().get('/api/products/old')).status, 404)
  })

  test('add, minus, remove and stock limits', async () => {
    const visitor = site.client()
    let cart = await visitor.post('/api/cart/items', { variant_id: 10, quantity: 3 })
    assert.equal(cart.status, 201)
    assert.equal(cart.json.total_cents, 3750)
    assert.deepEqual(cart.json.shipping.zones, [
      { id: 'uk', name: 'United Kingdom', countries: ['GB'] },
      { id: 'eu', name: 'Europe', countries: ['DE', 'FR'] },
    ])
    assert.equal(cart.json.shipping.required, true)
    assert.equal(cart.json.promotion_codes, true)

    const tooMany = await visitor.post('/api/cart/items', { variant_id: 10, quantity: 3 })
    assert.equal(tooMany.status, 409)
    assert.deepEqual(tooMany.json, { error: 'insufficient_stock', available: 2 })

    cart = await visitor.patch('/api/cart/items/10', { quantity: 2 })
    assert.equal(cart.json.items[0].quantity_in_cart, 2)
    assert.equal((await visitor.patch('/api/cart/items/10', { quantity: 0 })).status, 400)
    assert.equal((await visitor.patch('/api/cart/items/10', { quantity: 6 })).status, 409)
    cart = await visitor.delete('/api/cart/items/10')
    assert.deepEqual(cart.json.items, [])
    assert.equal(cart.json.total_cents, 0)
  })

  test('product_id adds the only variant, and asks for a choice when there are options', async () => {
    const visitor = site.client()
    const mug = await visitor.post('/api/cart/items', { product_id: 1 })
    assert.equal(mug.json.items[0].id, 10)
    const shirt = await visitor.post('/api/cart/items', { product_id: 3 })
    assert.equal(shirt.status, 409)
    assert.deepEqual(shirt.json, { error: 'options_required', product: { id: 3, slug: 'shirt', title: 'Shirt' } })
    assert.equal((await visitor.post('/api/cart/items', { variant_id: 30 })).status, 404, 'retired default variant')
    assert.equal((await visitor.post('/api/cart/items', { product_id: 4 })).status, 404)
    assert.equal((await visitor.post('/api/cart/items', {})).json.error, 'invalid_variant_id')
    assert.equal((await visitor.post('/api/cart/items', { variant_id: SHIRT_M })).json.error, 'insufficient_stock')
    const added = await visitor.post('/api/cart/items', { variant_id: SHIRT_S })
    assert.equal(added.json.items[1].title, 'S')
  })

  test('only digital goods need no shipping', async () => {
    const visitor = site.client()
    const cart = await visitor.post('/api/cart/items', { variant_id: 20 })
    assert.equal(cart.json.shipping.required, false)
    assert.equal((await visitor.post('/api/checkout', {})).status, 200)
    assert.equal(site.stripe.requests.at(-1).body.has('shipping_address_collection[allowed_countries][0]'), false)
  })

  test('an item that became inactive stays listed, is not counted and blocks checkout', async () => {
    const visitor = site.client()
    await visitor.post('/api/cart/items', { variant_id: 20 })
    await visitor.post('/api/cart/items', { variant_id: SHIRT_S })
    await site.db.prepare('UPDATE product_variants SET is_active = 0 WHERE id = ?').bind(SHIRT_S).run()
    try {
      const cart = (await visitor.get('/api/cart')).json
      assert.deepEqual(cart.items.map((i) => i.unavailable), [false, true])
      assert.equal(cart.total_cents, 900)
      const blocked = await visitor.post('/api/checkout', { country: 'GB' })
      assert.equal(blocked.status, 409)
      assert.deepEqual(blocked.json, { error: 'item_unavailable', variant_id: SHIRT_S })
      assert.equal((await visitor.patch(`/api/cart/items/${SHIRT_S}`, { quantity: 2 })).json.error, 'item_unavailable')
      await visitor.delete(`/api/cart/items/${SHIRT_S}`)
      assert.equal((await visitor.post('/api/checkout', {})).status, 200)
    } finally {
      await site.db.prepare('UPDATE product_variants SET is_active = 1 WHERE id = ?').bind(SHIRT_S).run()
    }
  })

  test('requests from another origin are rejected, own origin and no origin pass', async () => {
    const visitor = site.client()
    const evil = { origin: 'https://evil.test' }
    for (const [method, path] of [['POST', '/api/cart/items'], ['PATCH', '/api/cart/items/10'], ['DELETE', '/api/cart'],
      ['POST', '/api/checkout'], ['POST', '/api/customers/login'], ['POST', '/api/forms']]) {
      const response = await visitor.request(method, path, method === 'DELETE' ? undefined : {}, evil)
      assert.equal(response.status, 403, `${method} ${path}`)
      assert.deepEqual(response.json, { error: 'bad_origin' })
    }
    assert.equal((await visitor.post('/api/cart/items', { variant_id: 10 }, { origin: 'null' })).status, 403)
    assert.equal((await visitor.post('/api/cart/items', { variant_id: 10 }, { origin: ORIGIN })).status, 201)
    assert.equal((await visitor.get('/api/cart', evil)).status, 200)
    assert.equal((await visitor.post('/api/webhooks/stripe', {}, evil)).json.error, 'invalid_signature')
  })
})

describe('checkout request', () => {
  const sites = []
  after(() => Promise.all(sites.map((site) => site.dispose())))
  const start = async (options) => {
    const site = await createSite(options)
    sites.push(site)
    return site
  }
  const last = (site) => Object.fromEntries(site.stripe.requests.at(-1).body)

  test('several zones: the country picks the zone', async () => {
    const site = await start({ commerce: COMMERCE })
    const visitor = site.client()
    await visitor.post('/api/cart/items', { variant_id: 10, quantity: 2 })
    assert.equal((await visitor.post('/api/checkout', {})).json.error, 'country_required')
    assert.equal((await visitor.post('/api/checkout', { country: 'US' })).json.error, 'country_not_served')
    assert.equal(site.stripe.requests.length, 0)

    const ok = await visitor.post('/api/checkout', { country: 'fr', email: 'A@b.co', return_path: '/mug/?x=1' })
    assert.equal(ok.status, 200)
    const body = last(site)
    assert.equal(site.stripe.requests[0].version, '2026-12-16.endive')
    assert.equal(body['shipping_address_collection[allowed_countries][0]'], 'DE')
    assert.equal(body['shipping_address_collection[allowed_countries][1]'], 'FR')
    assert.equal(body['shipping_options[0][shipping_rate_data][fixed_amount][amount]'], '900')
    assert.equal(body['shipping_options[0][shipping_rate_data][fixed_amount][currency]'], 'gbp')
    assert.equal(body['shipping_options[1][shipping_rate_data][type]'], undefined)
    assert.equal(body.customer_email, 'a@b.co')
    assert.equal(body.cancel_url, `${ORIGIN}/mug/?x=1`)
    assert.equal(body.success_url, `${ORIGIN}/thank-you/?session_id={CHECKOUT_SESSION_ID}`)
    assert.equal(body['line_items[0][price_data][product_data][images][0]'], `${ORIGIN}/media/default/red%20mug.jpg`)
    assert.equal(body.allow_promotion_codes, 'true')
    assert.equal(body['automatic_tax[enabled]'], undefined)
    assert.equal(body['line_items[0][price_data][tax_behavior]'], undefined)
    assert.ok(!Object.keys(body).some((key) => key.startsWith('payment_method_types')))

    const order = await site.order(ok.json.order_id)
    assert.equal(order.subtotal_cents, 2500)
    assert.equal(order.status, 'pending')
    const { results } = await site.db.prepare('SELECT * FROM order_items WHERE order_id = ?').bind(order.id).all()
    assert.equal(results[0].title, 'Red "Mug" <b>')
    assert.equal(results[0].sku, 'MUG')
    assert.equal((await visitor.get('/api/cart')).json.items.length, 1, 'the cart survives until payment')

    const again = await visitor.post('/api/checkout', { country: 'fr', email: 'a@b.co', return_path: '/mug/?x=1' })
    assert.equal(again.json.order_id, ok.json.order_id, 'a double click reuses the session')
  })

  test('one zone needs no country; threshold, delivery estimate, tax, phone and promo setting', async () => {
    const site = await start({
      commerce: { ...ONE_ZONE, tax: { automatic: true, behavior: 'inclusive' }, promotion_codes: false, collect_phone: true },
    })
    const visitor = site.client()
    await visitor.post('/api/cart/items', { variant_id: 10, quantity: 3 })
    await visitor.post('/api/checkout', {})
    let body = last(site)
    assert.equal(body['shipping_options[0][shipping_rate_data][fixed_amount][amount]'], '500')
    assert.equal(body['shipping_options[0][shipping_rate_data][delivery_estimate][minimum][value]'], '2')
    assert.equal(body['shipping_options[0][shipping_rate_data][delivery_estimate][maximum][unit]'], 'business_day')
    assert.equal(body['shipping_options[1][shipping_rate_data][delivery_estimate][minimum][value]'], undefined)
    assert.equal(body['automatic_tax[enabled]'], 'true')
    assert.equal(body['line_items[0][price_data][tax_behavior]'], 'inclusive')
    assert.equal(body['shipping_options[0][shipping_rate_data][tax_behavior]'], 'inclusive')
    assert.equal(body['phone_number_collection[enabled]'], 'true')
    assert.equal(body.allow_promotion_codes, undefined)

    await visitor.patch('/api/cart/items/10', { quantity: 4 })
    await visitor.post('/api/checkout', {})
    body = last(site)
    assert.equal(body['shipping_options[0][shipping_rate_data][fixed_amount][amount]'], '0', 'free at the threshold')
    assert.equal(body['shipping_options[1][shipping_rate_data][fixed_amount][amount]'], '1200')
  })

  test('missing or broken COMMERCE means no shipping, no tax, promo codes on', async () => {
    const site = await start({ vars: { COMMERCE: '{broken' } })
    const visitor = site.client()
    const cart = await visitor.post('/api/cart/items', { variant_id: 10 })
    assert.deepEqual(cart.json.shipping, { required: false, zones: [] })
    await visitor.post('/api/checkout', { return_path: '//evil.test/' })
    const body = last(site)
    assert.equal(body['shipping_address_collection[allowed_countries][0]'], undefined)
    assert.equal(body.allow_promotion_codes, 'true')
    assert.equal(body.cancel_url, `${ORIGIN}/`)
  })

  test('zero-decimal currencies are charged in whole units and stored in cents', async () => {
    const site = await start({})
    await site.db.prepare(`UPDATE product_variants SET currency = 'JPY', price_cents = 100000 WHERE id = 10`).run()
    const visitor = site.client()
    await visitor.post('/api/cart/items', { variant_id: 10 })
    const { json } = await visitor.post('/api/checkout', {})
    assert.equal(last(site)['line_items[0][price_data][unit_amount]'], '1000')
    assert.equal((await site.order(json.order_id)).total_cents, 100000)
    const session = site.stripe.sessions.values().next().value
    await site.webhook('checkout.session.completed', {
      id: session.id, payment_status: 'paid', amount_subtotal: 1000, amount_total: 1000, currency: 'jpy', payment_intent: 'pi_jpy',
    })
    const order = await site.order(json.order_id)
    assert.equal(order.status, 'paid')
    assert.equal(order.total_cents, 100000)
  })

  test('a Stripe failure returns 502 and leaves no order behind', async () => {
    const site = await start({})
    site.stripe.fail = 'nope'
    const visitor = site.client()
    await visitor.post('/api/cart/items', { variant_id: 10 })
    const response = await visitor.post('/api/checkout', {})
    assert.equal(response.status, 502)
    assert.deepEqual(response.json, { error: 'stripe_error' })
    assert.equal((await site.db.prepare('SELECT COUNT(*) AS n FROM orders').first()).n, 0)
  })
})
