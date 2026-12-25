import type { PricedRate } from './commerce'
import { hmacHex, timingSafeEqual } from './crypto'
import { toStripeAmount } from './currency'

/**
 * Checked against the Stripe changelog from 2025-03-31.basil up to this
 * version. The only breaking change that touches the requests made here is that
 * payment_method_types is rejected, so it must never be sent.
 */
export const STRIPE_API_VERSION = '2026-12-16.endive'

const STRIPE_TIMEOUT_MS = 20_000

export type CheckoutLineItem = {
  name: string
  description?: string | null
  images?: string[]
  currency: string
  /** In cents, converted to the Stripe minor unit by the builder. */
  unitCents: number
  quantity: number
}

export type CheckoutSessionParams = {
  items: CheckoutLineItem[]
  successUrl: string
  cancelUrl: string
  clientReferenceId: string
  customerEmail?: string | null
  metadata?: Record<string, string>
  allowPromotionCodes: boolean
  collectPhone: boolean
  tax: { automatic: boolean; behavior: 'exclusive' | 'inclusive' }
  /** Null when nothing in the cart ships. */
  shipping: { countries: string[]; rates: PricedRate[] } | null
}

export class StripeApiError extends Error {
  status: number
  constructor(status: number, message: string) {
    super(message)
    this.name = 'StripeApiError'
    this.status = status
  }
}

function setDeliveryEstimate(body: URLSearchParams, prefix: string, rate: PricedRate): void {
  const bounds = [['minimum', rate.min_days], ['maximum', rate.max_days]] as const
  for (const [bound, days] of bounds) {
    // Stripe requires a value above zero. A missing bound means open ended.
    if (days === null || days <= 0) continue
    body.set(`${prefix}[delivery_estimate][${bound}][unit]`, 'business_day')
    body.set(`${prefix}[delivery_estimate][${bound}][value]`, String(days))
  }
}

/** Pure builder for the form-encoded Checkout Session body (testable). */
export function buildCheckoutSessionBody(params: CheckoutSessionParams): URLSearchParams {
  const body = new URLSearchParams()
  const currency = params.items[0]?.currency ?? 'USD'

  params.items.forEach((item, i) => {
    const prefix = `line_items[${i}]`
    body.set(`${prefix}[price_data][currency]`, item.currency.toLowerCase())
    body.set(`${prefix}[price_data][unit_amount]`, String(toStripeAmount(item.unitCents, item.currency)))
    if (params.tax.automatic) body.set(`${prefix}[price_data][tax_behavior]`, params.tax.behavior)
    body.set(`${prefix}[price_data][product_data][name]`, item.name.slice(0, 250))
    if (item.description) {
      body.set(`${prefix}[price_data][product_data][description]`, item.description.slice(0, 500))
    }
    ;(item.images ?? []).slice(0, 8).forEach((url, j) => {
      body.set(`${prefix}[price_data][product_data][images][${j}]`, url)
    })
    body.set(`${prefix}[quantity]`, String(item.quantity))
  })

  body.set('mode', 'payment')
  body.set('success_url', params.successUrl)
  body.set('cancel_url', params.cancelUrl)
  body.set('client_reference_id', params.clientReferenceId)
  if (params.allowPromotionCodes) body.set('allow_promotion_codes', 'true')
  if (params.collectPhone) body.set('phone_number_collection[enabled]', 'true')
  if (params.tax.automatic) body.set('automatic_tax[enabled]', 'true')

  if (params.shipping) {
    params.shipping.countries.forEach((country, i) => {
      body.set(`shipping_address_collection[allowed_countries][${i}]`, country)
    })
    params.shipping.rates.forEach((rate, i) => {
      const prefix = `shipping_options[${i}][shipping_rate_data]`
      body.set(`${prefix}[type]`, 'fixed_amount')
      body.set(`${prefix}[display_name]`, rate.name.slice(0, 100))
      body.set(`${prefix}[fixed_amount][amount]`, String(toStripeAmount(rate.amount_cents, currency)))
      body.set(`${prefix}[fixed_amount][currency]`, currency.toLowerCase())
      if (params.tax.automatic) body.set(`${prefix}[tax_behavior]`, params.tax.behavior)
      setDeliveryEstimate(body, prefix, rate)
    })
  }

  if (params.customerEmail) body.set('customer_email', params.customerEmail)
  for (const [key, value] of Object.entries(params.metadata ?? {})) {
    body.set(`metadata[${key}]`, value.slice(0, 500))
  }
  return body
}

export async function createCheckoutSession(
  secretKey: string,
  body: URLSearchParams,
  idempotencyKey: string
): Promise<{ id: string; url: string | null }> {
  const response = await fetch('https://api.stripe.com/v1/checkout/sessions', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${secretKey}`,
      'Content-Type': 'application/x-www-form-urlencoded',
      'Stripe-Version': STRIPE_API_VERSION,
      'Idempotency-Key': idempotencyKey,
    },
    body,
    signal: AbortSignal.timeout(STRIPE_TIMEOUT_MS),
  })

  if (!response.ok) {
    let message = `HTTP ${response.status}`
    try {
      const json = await response.json() as { error?: { message?: string } }
      message = json.error?.message ?? message
    } catch {
      // keep the HTTP status message
    }
    throw new StripeApiError(response.status, message)
  }

  const json = await response.json() as { id: string; url: string | null }
  return { id: json.id, url: json.url }
}

/** Name of a shipping rate, or null when Stripe does not answer in time. */
export async function fetchShippingRateName(secretKey: string, rateId: string): Promise<string | null> {
  if (!/^shr_[A-Za-z0-9]+$/.test(rateId)) return null
  try {
    const response = await fetch(`https://api.stripe.com/v1/shipping_rates/${rateId}`, {
      headers: { Authorization: `Bearer ${secretKey}`, 'Stripe-Version': STRIPE_API_VERSION },
      signal: AbortSignal.timeout(5_000),
    })
    if (!response.ok) {
      await response.body?.cancel()
      return null
    }
    const json = await response.json() as { display_name?: unknown }
    return typeof json.display_name === 'string' ? json.display_name : null
  } catch {
    return null
  }
}

/**
 * Verifies a `Stripe-Signature` header (t=...,v1=...) against the raw payload.
 * `nowSeconds` is injectable for tests.
 */
export async function verifyStripeSignature(
  payload: string,
  header: string,
  secret: string,
  nowSeconds: number = Math.floor(Date.now() / 1000),
  toleranceSeconds = 300
): Promise<boolean> {
  let timestamp: string | null = null
  const signatures: string[] = []

  for (const part of header.split(',')) {
    const eq = part.indexOf('=')
    if (eq === -1) continue
    const key = part.slice(0, eq).trim()
    const value = part.slice(eq + 1).trim()
    if (key === 't' && value) timestamp = value
    else if (key === 'v1' && value) signatures.push(value.toLowerCase())
  }

  if (!timestamp || !/^\d+$/.test(timestamp) || signatures.length === 0) return false
  if (Math.abs(nowSeconds - Number(timestamp)) > toleranceSeconds) return false

  const expected = await hmacHex(secret, `${timestamp}.${payload}`)
  let ok = false
  for (const signature of signatures) {
    if (timingSafeEqual(signature, expected)) ok = true
  }
  return ok
}
