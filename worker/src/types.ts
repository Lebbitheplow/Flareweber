export type Bindings = {
  ASSETS: Fetcher
  DB?: D1Database
  MEDIA?: R2Bucket
  /** Cloudflare Email Sending binding, present when EMAIL_PROVIDER is cloudflare. */
  EMAIL?: SendEmail
  SITE_URL: string
  SITE_NAME: string
  SITE_DOMAIN: string
  CURRENCY: string
  FEATURES: string
  /** JSON, see lib/commerce.ts. Missing or invalid means the defaults. */
  COMMERCE?: string
  /** Comma separated hostnames that redirect to SITE_DOMAIN. */
  ALT_DOMAINS?: string
  EMAIL_PROVIDER?: string
  EMAIL_FROM?: string
  EMAIL_REPLY_TO?: string
  EMAIL_NOTIFY?: string
  RESEND_API_KEY?: string
  CART_SECRET?: string
  STRIPE_SECRET_KEY?: string
  STRIPE_WEBHOOK_SECRET?: string
}

export type Env = { Bindings: Bindings }

export type ProductOption = { name: string; values: string[] }

export type ProductRow = {
  id: number
  slug: string
  title: string
  description: string | null
  price_cents: number
  compare_at_cents: number | null
  currency: string
  sku: string | null
  image: string | null
  images_json: string | null
  options_json: string | null
  requires_shipping: number
}

export type Category = { id: number; name: string; slug: string }

export type VariantRow = {
  id: number
  title: string | null
  options_json: string | null
  sku: string | null
  price_cents: number
  currency: string
  quantity: number
  position: number
}

export type CartItem = {
  id: number
  product_id: number
  sku: string | null
  title: string | null
  price_cents: number
  currency: string
  product_title: string
  slug: string
  image: string | null
  quantity_in_cart: number
  quantity_available: number
  requires_shipping: boolean
  /** The product or variant was deactivated after it was added to the cart. */
  unavailable: boolean
}

export type Address = {
  line1: string | null
  line2: string | null
  city: string | null
  state: string | null
  postal_code: string | null
  country: string | null
}

/** Shape of orders.shipping_json. */
export type ShippingDetails = { name: string | null; phone: string | null; address: Address }
