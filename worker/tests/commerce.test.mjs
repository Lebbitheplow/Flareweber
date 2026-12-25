import { test } from 'node:test'
import assert from 'node:assert/strict'
import * as lib from '../node_modules/.cache/fw-tests/entry.mjs'

test('COMMERCE parsing tolerates anything and drops what Stripe would reject', () => {
  const defaults = {
    shipping: { enabled: false, zones: [] },
    tax: { automatic: false, behavior: 'exclusive' },
    promotion_codes: true,
    collect_phone: false,
  }
  for (const input of [undefined, '', 'null', '[]', '{', '{"shipping":5,"tax":"x"}']) {
    assert.deepEqual(lib.parseCommerce(input), defaults, String(input))
  }
  const parsed = lib.parseCommerce(JSON.stringify({
    shipping: { enabled: true, zones: [
      { id: 'a', name: 'A', countries: ['gb', 'GB', 'KP', 'nope', 5], rates: [
        { id: 'r', name: 'R', amount_cents: 500, free_over_cents: null, min_days: 5, max_days: 2 },
        { name: 'bad', amount_cents: -1 }, { name: 'bad', amount_cents: '5' }] },
      { countries: ['KP'], rates: [] }, 'x'] },
    promotion_codes: false,
  }))
  assert.equal(parsed.shipping.zones.length, 1)
  assert.deepEqual(parsed.shipping.zones[0].countries, ['GB'])
  assert.equal(parsed.shipping.zones[0].rates.length, 1)
  assert.equal(parsed.shipping.zones[0].rates[0].max_days, 5)
  assert.equal(parsed.promotion_codes, false)
  assert.equal(lib.parseCommerce('{"shipping":{"enabled":true,"zones":[]}}').shipping.enabled, false)
})

test('at most five shipping options, free threshold is inclusive', () => {
  const rate = (i) => ({ id: `${i}`, name: `R${i}`, amount_cents: 100 * i, free_over_cents: i === 1 ? 5000 : null, min_days: null, max_days: null })
  const zone = { id: 'z', name: 'Z', countries: ['GB'], rates: [1, 2, 3, 4, 5, 6].map(rate) }
  assert.equal(lib.pricedRates(zone, 0).length, 5)
  assert.equal(lib.pricedRates(zone, 4999)[0].amount_cents, 100)
  assert.equal(lib.pricedRates(zone, 5000)[0].amount_cents, 0)
})

test('currency conversion at the Stripe boundary', () => {
  assert.equal(lib.toStripeAmount(1250, 'GBP'), 1250)
  assert.equal(lib.toStripeAmount(100000, 'jpy'), 1000)
  assert.equal(lib.fromStripeAmount(1000, 'JPY'), 100000)
  assert.equal(lib.toStripeAmount(1250, 'KWD'), 12500)
  assert.equal(lib.fromStripeAmount(12500, 'KWD'), 1250)
  assert.equal(lib.toStripeAmount(1200, 'UGX'), 1200, 'UGX is two-decimal in the API')
  assert.equal(lib.chargeableCents(1050, 'JPY'), 1100)
  assert.equal(lib.formatMoney(1250, 'GBP'), '£12.50')
  assert.equal(lib.formatMoney(100000, 'JPY'), '¥1,000')
  assert.equal(lib.formatMoney(1250, 'not-a-currency'), '12.50 not-a-currency')
})

test('email headers can not be injected and senders are parsed', () => {
  assert.equal(lib.headerSafe('Hi\r\nBcc: x@y.co\u0000'), 'Hi Bcc: x@y.co')
  assert.deepEqual(lib.parseSender('Shop <orders@example.com>'), { email: 'orders@example.com', name: 'Shop' })
  assert.deepEqual(lib.parseSender('"My, Shop" <o@example.com>'), { email: 'o@example.com', name: 'My, Shop' })
  assert.deepEqual(lib.parseSender('o@example.com'), { email: 'o@example.com', name: null })
  assert.equal(lib.parseSender('Shop <nope>'), null)
  assert.equal(lib.parseSender(''), null)
})

const ORDER = {
  siteName: 'A & B', siteUrl: 'https://x.test', orderId: 7, orderUrl: 'https://x.test/thank-you/?session_id=cs_1', currency: 'GBP',
  items: [{ title: '<img src=x onerror=alert(1)>', sku: '"S"', quantity: 2, unit_price_cents: 1000 }],
  subtotalCents: 2000, shippingCents: 0, taxCents: 333, discountCents: 0, totalCents: 2000, shippingMethod: 'Standard',
  shipping: { name: '<b>N</b>', phone: null, address: { line1: '1 St', line2: null, city: 'Leeds', state: null, postal_code: 'LS1', country: 'GB' } },
  customerName: "O'Neil", customerEmail: 'o@x.test', phone: null,
}

test('email templates escape HTML and explain included tax', () => {
  for (const mail of [lib.templates.orderConfirmationEmail(ORDER), lib.templates.merchantOrderEmail(ORDER, false),
    lib.templates.formNoticeEmail('A & B', 'https://x.test', 'contact', { '<k>': '<img src=x>\nline' })]) {
    assert.doesNotMatch(mail.html, /<img|<b>|<k>/)
    assert.match(mail.html, /A &amp; B/)
    assert.ok(mail.text.length > 0)
  }
  const rows = Object.fromEntries(lib.templates.totalRows(ORDER))
  assert.equal(rows['Tax (included)'], '£3.33')
  assert.equal(rows['Shipping (Standard)'], 'Free')
  assert.equal(Object.fromEntries(lib.templates.totalRows({ ...ORDER, totalCents: 2333 })).Tax, '£3.33')
  const reset = lib.templates.passwordResetEmail('S', 'https://x.test', 'https://x.test/account/?reset=ab')
  assert.match(reset.html, /href="https:\/\/x\.test\/account\/\?reset=ab"/)
})

test('origins, alternative domains and return paths', () => {
  assert.equal(lib.isOwnOrigin('https://a.test', 'https://a.test/api/x', 'https://b.test'), true)
  assert.equal(lib.isOwnOrigin('https://b.test', 'https://a.test/api/x', 'https://b.test/'), true)
  assert.equal(lib.isOwnOrigin('https://a.test.evil.co', 'https://a.test/api/x', 'https://b.test'), false)
  assert.equal(lib.isOwnOrigin('null', 'https://a.test/', undefined), false)

  const alt = (url, env) => lib.altDomainRedirect(new URL(url), env)
  assert.equal(alt('https://www.a.test/x?y=1', { ALT_DOMAINS: 'www.a.test', SITE_DOMAIN: 'a.test' }), 'https://a.test/x?y=1')
  assert.equal(alt('https://a.test/x', { ALT_DOMAINS: 'a.test', SITE_DOMAIN: 'a.test' }), null, 'never loops')
  assert.equal(alt('https://www.a.test/x', { ALT_DOMAINS: 'www.a.test', SITE_DOMAIN: '' }), null)
  assert.equal(alt('https://www.a.test/x', { SITE_DOMAIN: 'a.test' }), null)

  const home = 'https://a.test/'
  assert.equal(lib.returnUrl('/mug/?a=b#c', 'https://a.test'), 'https://a.test/mug/?a=b#c')
  for (const bad of ['//evil.test', '/\\evil.test', 'https://evil.test', 'javascript:alert(1)', '/a\nb', '', null, 5, '/' + 'x'.repeat(1001)]) {
    assert.equal(lib.returnUrl(bad, 'https://a.test'), home, String(bad))
  }
})

test('Checkout Session parsing handles old, middle and new shapes', () => {
  const address = { line1: '1 St', city: 'X', postal_code: '1', country: 'GB', state: '' }
  const base = { currency: 'gbp', amount_subtotal: 1000, amount_total: 1500, shipping_cost: { amount_subtotal: 500 }, metadata: { shipping_rates: '[["Std",500]]' } }
  for (const shape of [
    { collected_information: { shipping_details: { name: 'N', address } } },
    { collected_information: null, shipping_details: { name: 'N', address } },
    { shipping: { name: 'N', address } },
  ]) {
    const parsed = lib.summarizeSession({ ...base, ...shape })
    assert.equal(parsed.shipping.name, 'N')
    assert.equal(parsed.shipping.address.state, null)
    assert.equal(parsed.shippingCents, 500)
    assert.equal(parsed.shippingMethod, 'Std')
  }
  const bare = lib.summarizeSession({ currency: 'usd', amount_total: 100, customer_email: 'A@b.co', metadata: { shipping_rates: '{' } })
  assert.equal(bare.shipping, null)
  assert.equal(bare.shippingMethod, null)
  assert.equal(bare.subtotalCents, 100)
  assert.equal(bare.email, 'a@b.co')
  assert.ok(lib.encodeRates(Array.from({ length: 5 }, () => ({ name: 'x'.repeat(100), amount_cents: 99999999 }))).length <= 500)
})

test('sessions are revoked by a later password change', () => {
  assert.equal(lib.sessionStillValid({ id: 1, issuedAt: null }, null), true)
  assert.equal(lib.sessionStillValid({ id: 1, issuedAt: null }, '2026-01-01T00:00:00.000Z'), false)
  const at = Date.parse('2026-01-01T00:00:00.500Z')
  assert.equal(lib.sessionStillValid({ id: 1, issuedAt: at }, '2026-01-01T00:00:00.500Z'), true)
  assert.equal(lib.sessionStillValid({ id: 1, issuedAt: at - 1 }, '2026-01-01T00:00:00.500Z'), false)
  assert.equal(lib.sessionStillValid({ id: 1, issuedAt: at }, '2026-01-01 00:00:00'), true)
  assert.equal(lib.sessionStillValid({ id: 1, issuedAt: at }, 'garbage'), false)
})

test('rate limit keys and submitted email', () => {
  assert.equal(lib.rateLimitAddress('203.0.113.9'), '203.0.113.9')
  assert.equal(lib.rateLimitAddress('2001:db8:1:2::1'), lib.rateLimitAddress('2001:0db8:0001:0002:ffff:1:2:3'))
  assert.notEqual(lib.rateLimitAddress('2001:db8:1:2::1'), lib.rateLimitAddress('2001:db8:1:3::1'))
  assert.equal(lib.submittedEmail({ name: 'a@b.co', 'E-mail': 'x', email2: ' C@d.co' }), 'c@d.co')
  assert.equal(lib.submittedEmail({ name: 'x' }), null)
})
