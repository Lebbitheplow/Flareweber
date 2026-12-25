import { isPlainObject } from './validate'

export type ShippingRate = {
  id: string
  name: string
  amount_cents: number
  free_over_cents: number | null
  min_days: number | null
  max_days: number | null
}

export type ShippingZone = { id: string; name: string; countries: string[]; rates: ShippingRate[] }

export type Commerce = {
  shipping: { enabled: boolean; zones: ShippingZone[] }
  tax: { automatic: boolean; behavior: 'exclusive' | 'inclusive' }
  promotion_codes: boolean
  collect_phone: boolean
}

/** Stripe accepts at most this many shipping options per Checkout Session. */
export const MAX_SHIPPING_OPTIONS = 5

/**
 * Territories Stripe Checkout can not ship to. One of them in
 * allowed_countries makes Stripe reject the whole session, so they are dropped.
 */
const STRIPE_UNSUPPORTED_COUNTRIES = new Set([
  'AS', 'CC', 'CU', 'CX', 'FM', 'HM', 'IR', 'KP', 'MH', 'MP', 'NF', 'PW', 'SY', 'UM', 'VI',
])

function cents(value: unknown): number | null {
  return typeof value === 'number' && Number.isSafeInteger(value) && value >= 0 ? value : null
}

function text(value: unknown, max: number): string {
  return typeof value === 'string' ? value.trim().slice(0, max) : ''
}

function parseRate(raw: unknown, index: number): ShippingRate | null {
  if (!isPlainObject(raw)) return null
  const amount = cents(raw.amount_cents)
  if (amount === null) return null
  const min = cents(raw.min_days)
  const max = cents(raw.max_days)
  return {
    id: text(raw.id, 60) || `rate-${index + 1}`,
    name: text(raw.name, 100) || 'Shipping',
    amount_cents: amount,
    free_over_cents: cents(raw.free_over_cents),
    min_days: min,
    max_days: max !== null && min !== null && max < min ? min : max,
  }
}

function parseZone(raw: unknown, index: number): ShippingZone | null {
  if (!isPlainObject(raw) || !Array.isArray(raw.countries)) return null
  const countries = new Set<string>()
  for (const value of raw.countries) {
    const code = normalizeCountry(value)
    if (code && !STRIPE_UNSUPPORTED_COUNTRIES.has(code)) countries.add(code)
  }
  if (countries.size === 0) return null
  const rates = Array.isArray(raw.rates) ? raw.rates : []
  return {
    id: text(raw.id, 60) || `zone-${index + 1}`,
    name: text(raw.name, 100) || 'Shipping',
    countries: [...countries],
    rates: rates.map(parseRate).filter((rate): rate is ShippingRate => rate !== null),
  }
}

export function normalizeCountry(value: unknown): string | null {
  if (typeof value !== 'string') return null
  const code = value.trim().toUpperCase()
  return /^[A-Z]{2}$/.test(code) ? code : null
}

/** Reads the COMMERCE var. Anything missing or malformed falls back to the default. */
export function parseCommerce(json: string | undefined): Commerce {
  let raw: unknown = null
  try {
    raw = json ? JSON.parse(json) : null
  } catch {
    console.error('COMMERCE is not valid JSON, using defaults')
  }
  const root = isPlainObject(raw) ? raw : {}
  const shipping = isPlainObject(root.shipping) ? root.shipping : {}
  const tax = isPlainObject(root.tax) ? root.tax : {}
  const zones = (Array.isArray(shipping.zones) ? shipping.zones : [])
    .map(parseZone)
    .filter((zone): zone is ShippingZone => zone !== null)

  return {
    shipping: { enabled: shipping.enabled === true && zones.length > 0, zones },
    tax: { automatic: tax.automatic === true, behavior: tax.behavior === 'inclusive' ? 'inclusive' : 'exclusive' },
    promotion_codes: root.promotion_codes !== false,
    collect_phone: root.collect_phone === true,
  }
}

/** Whether this cart needs an address: shipping is on and something ships. */
export function shippingRequired(commerce: Commerce, items: { requires_shipping: boolean }[]): boolean {
  return commerce.shipping.enabled && items.some((item) => item.requires_shipping)
}

export type ZoneChoice =
  | { ok: true; zone: ShippingZone }
  | { ok: false; error: 'country_required' | 'country_not_served' }

/** One zone is used as is. With several the buyer's country picks the zone. */
export function chooseZone(zones: ShippingZone[], country: string | null): ZoneChoice {
  if (zones.length === 1) return { ok: true, zone: zones[0] }
  if (!country) return { ok: false, error: 'country_required' }
  const zone = zones.find((candidate) => candidate.countries.includes(country))
  return zone ? { ok: true, zone } : { ok: false, error: 'country_not_served' }
}

export type PricedRate = { name: string; amount_cents: number; min_days: number | null; max_days: number | null }

/** Rates offered for this subtotal, with the free-over threshold applied. */
export function pricedRates(zone: ShippingZone, subtotalCents: number): PricedRate[] {
  return zone.rates.slice(0, MAX_SHIPPING_OPTIONS).map((rate) => ({
    name: rate.name,
    amount_cents: rate.free_over_cents !== null && subtotalCents >= rate.free_over_cents ? 0 : rate.amount_cents,
    min_days: rate.min_days,
    max_days: rate.max_days,
  }))
}
