/**
 * FlareWeber stores every amount as "cents": the decimal price times 100, for
 * every currency. Stripe wants the currency's own minor unit, which has no
 * decimals for JPY and three for KWD, so amounts are converted on the way in
 * and out. ISK and UGX stay two-decimal in the Stripe API.
 */
const ZERO_DECIMAL = new Set([
  'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
])
const THREE_DECIMAL = new Set(['BHD', 'JOD', 'KWD', 'OMR', 'TND'])

export function toStripeAmount(cents: number, currency: string): number {
  const code = currency.toUpperCase()
  if (ZERO_DECIMAL.has(code)) return Math.round(cents / 100)
  if (THREE_DECIMAL.has(code)) return cents * 10
  return cents
}

export function fromStripeAmount(amount: number, currency: string): number {
  const code = currency.toUpperCase()
  if (ZERO_DECIMAL.has(code)) return amount * 100
  if (THREE_DECIMAL.has(code)) return Math.round(amount / 10)
  return amount
}

/** The amount Stripe can really charge for this price (whole yen for JPY). */
export function chargeableCents(cents: number, currency: string): number {
  return fromStripeAmount(toStripeAmount(cents, currency), currency)
}

export function formatMoney(cents: number, currency: string): string {
  const value = cents / 100
  try {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency }).format(value)
  } catch {
    return `${value.toFixed(2)} ${currency}`
  }
}
