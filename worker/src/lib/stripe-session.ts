import type { Address, ShippingDetails } from '../types'
import type { PricedRate } from './commerce'
import { fromStripeAmount } from './currency'
import { isPlainObject, normalizeEmail } from './validate'

type Json = Record<string, unknown>

/** What a paid Checkout Session tells about the order. Amounts are in cents. */
export type SessionSummary = {
  /** Item total before discounts and tax. Must match the order. */
  subtotalCents: number | null
  totalCents: number | null
  shippingCents: number
  taxCents: number
  discountCents: number
  currency: string | null
  paymentIntent: string | null
  email: string | null
  name: string | null
  phone: string | null
  shipping: ShippingDetails | null
  shippingMethod: string | null
  /** Set when the method can only be named by asking Stripe for this rate. */
  ambiguousRateId: string | null
}

function object(value: unknown): Json {
  return isPlainObject(value) ? value : {}
}

function text(value: unknown, max = 300): string | null {
  return typeof value === 'string' && value.trim() !== '' ? value.trim().slice(0, max) : null
}

export function idOf(value: unknown): string | null {
  return text(value) ?? text(object(value).id)
}

function parseAddress(raw: Json): Address {
  return {
    line1: text(raw.line1),
    line2: text(raw.line2),
    city: text(raw.city),
    state: text(raw.state),
    postal_code: text(raw.postal_code),
    country: text(raw.country),
  }
}

/**
 * Shipping details moved over time: `collected_information.shipping_details`
 * since 2025-03-31.basil, `shipping_details` before that and `shipping` before
 * 2022-08-01. Webhooks use the endpoint's own API version, so read all three.
 */
function shippingBlock(session: Json): Json | null {
  const candidates = [object(session.collected_information).shipping_details, session.shipping_details, session.shipping]
  for (const candidate of candidates) {
    if (isPlainObject(candidate) && isPlainObject(candidate.address)) return candidate
  }
  return null
}

/** The offered rates travel in the session metadata as `[[name, cents], ...]`. */
export function encodeRates(rates: PricedRate[]): string {
  return JSON.stringify(rates.map((rate) => [rate.name.slice(0, 60), rate.amount_cents]))
}

/** Every offered rate the buyer can have picked, judging by what was charged. */
function possibleMethods(session: Json, shippingCents: number): string[] {
  // An expanded rate names itself; webhooks normally only carry its id.
  const named = text(object(object(session.shipping_cost).shipping_rate).display_name)
  if (named) return [named]
  const encoded = object(session.metadata).shipping_rates
  if (typeof encoded !== 'string') return []
  try {
    const rates: unknown = JSON.parse(encoded)
    if (!Array.isArray(rates)) return []
    return rates
      .filter((rate): rate is [string, number] => Array.isArray(rate) && typeof rate[0] === 'string')
      .filter((rate) => rates.length === 1 || rate[1] === shippingCents)
      .map((rate) => rate[0])
  } catch {
    return []
  }
}

export function summarizeSession(session: Json): SessionSummary {
  const currency = text(session.currency)?.toUpperCase() ?? null
  const cents = (value: unknown): number | null =>
    typeof value === 'number' && Number.isSafeInteger(value) ? fromStripeAmount(value, currency ?? 'USD') : null

  const totals = object(session.total_details)
  const cost = object(session.shipping_cost)
  const details = object(session.customer_details)
  const shippingCents = cents(totals.amount_shipping) ?? cents(cost.amount_subtotal) ?? 0
  const totalCents = cents(session.amount_total)
  const block = shippingBlock(session)
  const phone = text(details.phone, 50) ?? text(block?.phone, 50)
  const name = text(details.name) ?? text(block?.name)
  const methods = session.shipping_cost ? possibleMethods(session, shippingCents) : []

  return {
    subtotalCents: cents(session.amount_subtotal) ?? totalCents,
    totalCents,
    shippingCents,
    taxCents: cents(totals.amount_tax) ?? 0,
    discountCents: cents(totals.amount_discount) ?? 0,
    currency,
    paymentIntent: idOf(session.payment_intent),
    email: normalizeEmail(details.email) ?? normalizeEmail(session.customer_email),
    name,
    phone,
    shipping: block
      ? { name: text(block.name) ?? name, phone, address: parseAddress(object(block.address)) }
      : null,
    shippingMethod: methods.length > 0 ? methods.join(' or ') : null,
    ambiguousRateId: methods.length === 1 ? null : idOf(cost.shipping_rate),
  }
}
