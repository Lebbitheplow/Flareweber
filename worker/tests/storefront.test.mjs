// Pure parts of the storefront scripts (module/flareweber/resources/js/store),
// loaded together in one context like the compiler joins them, without a page.
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import vm from 'node:vm'

const folder = fileURLToPath(new URL('../../module/flareweber/resources/js/store/', import.meta.url))
const source = readdirSync(folder).filter((n) => n.endsWith('.js')).sort().map((n) => readFileSync(folder + n, 'utf8')).join('\n;\n')

function load(features) {
  const window = { location: new URL('https://shop.test/mug/'), FW_FEATURES: features }
  vm.runInNewContext(source, { window, URL, URLSearchParams, console })
  return window.FWStore
}
const FW = load({ ecommerce: true, currency: 'EUR' })
// Values cross a vm context, where prototypes differ.
const plain = (value) => JSON.parse(JSON.stringify(value))

test('esc and safeUrl neutralise markup and script URLs', () => {
  assert.equal(FW.esc(`<img src=x onerror="a('b')">&`), '&lt;img src=x onerror=&quot;a(&#39;b&#39;)&quot;&gt;&amp;')
  assert.equal(FW.esc(null), '')
  assert.equal(FW.safeUrl('javascript:alert(1)'), '')
  assert.equal(FW.safeUrl(' JaVaScRiPt:alert(1)'), '')
  assert.equal(FW.safeUrl('java\nscript:alert(1)'), '')
  assert.equal(FW.safeUrl('data:text/html,x'), '')
  assert.equal(FW.safeUrl('/media/a b.jpg'), '/media/a b.jpg')
  assert.equal(FW.safeUrl('https://track.test/1'), 'https://track.test/1')
})

test('money treats amounts as price x 100 in every currency', () => {
  const digits = (text) => text.replace(/[^\d.,-]/g, '')
  assert.equal(digits(FW.money(1250, 'USD')), '12.50')
  assert.equal(digits(FW.money(120000, 'JPY')), '1,200')
  assert.match(FW.money(500), /€|EUR/)
  assert.equal(FW.money(1250, 'not a code'), '12.50 NOT A CODE')
})

test('messages are for shoppers and never raw codes', () => {
  assert.equal(FW.messageFor(409, { error: 'insufficient_stock', available: 2 }), 'Only 2 more available.')
  assert.equal(FW.messageFor(409, { error: 'insufficient_stock', available: 0 }), 'No more of this item is available.')
  assert.equal(FW.messageFor(500, { error: 'internal_error' }), 'Something went wrong. Please try again.')
  assert.equal(FW.messageFor(500, { error: 'constructor' }), 'Something went wrong. Please try again.')
  assert.match(FW.messageFor(429, {}), /Too many/)
})

const options = [{ name: 'Size', values: ['S', 'M'] }, { name: 'Color', values: ['Red', 'Blue'] }, { name: 'Fit', values: ['Slim'] }]
const variants = [
  { id: 1, options: ['S', 'Red', 'Slim'], price_cents: 1000, currency: 'EUR', quantity: -1 },
  { id: 2, options: ['S', 'Blue', 'Slim'], price_cents: 1000, currency: 'EUR', quantity: 0 },
  { id: 3, options: ['M', 'Red', 'Slim'], price_cents: 1500, currency: 'EUR', quantity: 3 },
]

test('variants are only found for a complete, existing selection', () => {
  assert.deepEqual(plain(FW.initialSelection(options)), ['', '', 'Slim'])
  assert.equal(FW.findVariant(variants, ['M', 'Red', 'Slim']).id, 3)
  assert.equal(FW.findVariant(variants, ['M', '', 'Slim']), null)
  assert.equal(FW.findVariant(variants, ['M', 'Blue', 'Slim']), null)
  assert.equal(FW.findVariant([{ id: 10, options: [] }], []).id, 10)
  assert.equal(FW.findVariant([], []), null)
})

test('option values know whether they can still be bought', () => {
  assert.equal(FW.valueState(variants, ['', '', 'Slim'], 0, 'S'), 'ok')
  assert.equal(FW.valueState(variants, ['S', '', 'Slim'], 1, 'Blue'), 'sold_out')
  assert.equal(FW.valueState(variants, ['M', '', 'Slim'], 1, 'Blue'), 'missing')
  // The first option stays free, whatever was chosen below it.
  assert.equal(FW.valueState(variants, ['S', 'Blue', 'Slim'], 0, 'M'), 'ok')
  assert.deepEqual(plain(FW.selectValue(variants, ['S', 'Blue', 'Slim'], 0, 'M')), ['M', '', 'Slim'])
  assert.deepEqual(plain(FW.selectValue(variants, ['S', 'Red', 'Slim'], 0, 'M')), ['M', 'Red', 'Slim'])
})

test('price, stock and prompts follow the selection', () => {
  const product = { price_cents: 1000, currency: 'EUR' }
  assert.deepEqual(plain(FW.priceOf(product, variants, null)), { from: true, cents: 1000, currency: 'EUR' })
  assert.deepEqual(plain(FW.priceOf(product, variants, variants[2])), { from: false, cents: 1500, currency: 'EUR' })
  assert.equal(FW.missingOptions(options, ['', '', 'Slim']), 'Choose size and color')
  assert.equal(FW.missingOptions(options, ['S', 'Red', 'Slim']), '')
  assert.deepEqual(plain(FW.stockText(variants[1])), { text: 'Sold out', out: true })
  assert.equal(FW.stockText(variants[2]).text, 'Only 3 left')
  assert.equal(FW.stockText(variants[0]).text, 'In stock')
  assert.equal(FW.parseQuantity('-2'), 1)
  assert.equal(FW.parseQuantity('12'), 12)
  assert.deepEqual(plain(FW.optionsOf({ options: null })), [])
})

const entries = [
  { t: 'About us', u: '/about/', d: 'Who we are', x: 'We make a red mug and other pottery.', k: 'page' },
  { t: 'Mugshot stories', u: '/post/', d: 'Blog', x: 'Faces', k: 'post' },
  { t: 'Red Mug', u: '/red-mug/', d: 'A lovely mug', x: 'Stoneware', k: 'product', p: 1250 },
  { t: 'Café crème', u: '/cafe/', d: 'Kaffee', x: '', k: 'page' },
]
const urls = (query) => plain(FW.rankSearch(entries, query)).map((e) => e.u)

test('search needs every word and ranks titles first', () => {
  assert.deepEqual(urls('mug'), ['/red-mug/', '/post/', '/about/'])
  assert.deepEqual(urls('red mug'), ['/red-mug/', '/about/'])
  assert.deepEqual(urls('mug RED stoneware'), ['/red-mug/'])
  assert.deepEqual(urls('mug teapot'), [])
  assert.deepEqual(urls('cafe creme'), ['/cafe/'])
  assert.deepEqual(urls('CRÈME'), ['/cafe/'])
  assert.deepEqual(urls('  '), [])
})

test('search results are escaped and marked at the right place', () => {
  assert.equal(FW.highlight('Café <b>crème</b>', FW.searchWords('creme')), 'Café &lt;b&gt;<mark>crème</mark>&lt;/b&gt;')
  assert.equal(FW.highlight('a & b', ['b']), 'a &amp; <mark>b</mark>')
  const long = { d: 'Nothing here', x: `${'word '.repeat(60)}needle ${'more '.repeat(60)}` }
  const snippet = FW.searchSnippet(long, ['needle'])
  assert.match(snippet, /^\.\.\. .*needle.* \.\.\.$/)
  assert.ok(snippet.length < 200)
})

test('order totals show discounts, shipping, included tax and refunds', () => {
  const rows = (order) => plain(FW.orderTotals(order)).map((r) => `${r[0]}=${r[1]}`)
  assert.deepEqual(
    rows({ subtotal_cents: 2000, discount_cents: 200, shipping_cents: 500, shipping_method: 'Standard', tax_cents: 400, total_cents: 2700, refunded_cents: 100 }),
    ['Subtotal=2000', 'Discount=-200', 'Shipping (Standard)=500', 'Tax=400', 'Total=2700', 'Refunded=-100']
  )
  assert.ok(rows({ subtotal_cents: 2000, tax_cents: 333, total_cents: 2000 }).includes('Tax (included)=333'))
  assert.deepEqual(rows({ subtotal_cents: null, total_cents: 900 }), ['Total=900'])
})

test('order details escape everything a buyer or merchant typed', () => {
  const html = FW.orderHtml({
    id: 1, currency: 'EUR', total_cents: 1, items: [{ title: '<script>x</script>', quantity: 1, unit_price_cents: 1 }],
    tracking_number: '"><img>', tracking_url: 'javascript:alert(1)',
    shipping_address: { name: '<b>Ann</b>', address: { line1: '<i>', city: 'Bath', country: 'GB' } },
  })
  assert.doesNotMatch(html, /<script|<img|<b>|<i>|javascript:/)
  assert.match(html, /&lt;b&gt;Ann/)
})

test('form values and names fit the forms endpoint', () => {
  assert.deepEqual(
    plain(FW.formValues([['name', 'Ann'], ['color[]', 'red'], ['color[]', 'blue'], ['_token', 'x'], ['for_id', '7'], ['captcha', '1'], ['file', { size: 1 }]])),
    { name: 'Ann', color: 'red, blue' }
  )
  const form = (attributes, id = '') => ({ id, getAttribute: (name) => attributes[name] ?? null })
  assert.equal(FW.formName(form({ 'data-form-id': 'mw_contact_form_module-contact-form-7' })), 'contact-form-7')
  assert.equal(FW.formName(form({}, 'newsletters-form-3')), 'newsletter')
  assert.equal(FW.formName(form({ action: '/api/contact form/?x=1' })), 'contact-form')
  assert.equal(FW.formName(form({ action: '#' })), 'contact')
})

test('features default to a shop when the page does not say', () => {
  assert.equal(load(undefined).features.ecommerce, true)
  assert.equal(load({ forms: true }).features.ecommerce, false)
})
