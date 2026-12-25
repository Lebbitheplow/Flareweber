import type { ShippingDetails } from '../types'
import { formatMoney } from './currency'

/** Pure email builders: every value that reaches the HTML part goes through esc(). */

export type EmailContent = { subject: string; html: string; text: string }

export type OrderEmailData = {
  siteName: string
  siteUrl: string
  orderId: number
  orderUrl: string | null
  currency: string
  items: { title: string; sku: string | null; quantity: number; unit_price_cents: number }[]
  subtotalCents: number
  shippingCents: number
  taxCents: number
  discountCents: number
  totalCents: number
  shippingMethod: string | null
  shipping: ShippingDetails | null
  customerName: string | null
  customerEmail: string | null
  phone: string | null
}

export function esc(value: unknown): string {
  return String(value ?? '').replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c] ?? c
  )
}

const CELL = 'padding:8px 0;border-bottom:1px solid #e5e7eb;vertical-align:top'
const RIGHT = `${CELL};text-align:right;white-space:nowrap`

function layout(siteName: string, siteUrl: string, heading: string, body: string): string {
  return (
    '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">' +
    `<title>${esc(heading)}</title></head>` +
    '<body style="margin:0;background:#f3f4f6;font:16px/1.5 Arial,Helvetica,sans-serif;color:#111827">' +
    '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">' +
    '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px">' +
    '<tr><td style="padding:24px">' +
    `<p style="margin:0 0 16px;font-size:14px;color:#4b5563">${esc(siteName)}</p>` +
    `<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3">${esc(heading)}</h1>` +
    body +
    `</td></tr></table><p style="margin:16px 0 0;font-size:13px"><a href="${esc(siteUrl)}/" style="color:#4b5563">${esc(siteUrl.replace(/^https?:\/\//, ''))}</a></p>` +
    '</td></tr></table></body></html>'
  )
}

function button(url: string, label: string): string {
  return (
    `<p style="margin:24px 0"><a href="${esc(url)}" style="display:inline-block;padding:12px 20px;` +
    `background:#111827;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold">${esc(label)}</a></p>`
  )
}

export function addressLines(shipping: ShippingDetails | null): string[] {
  if (!shipping) return []
  const a = shipping.address
  const city = [a.city, a.state, a.postal_code].filter(Boolean).join(', ')
  return [shipping.name, a.line1, a.line2, city, a.country].filter((line): line is string => Boolean(line))
}

/** Rows for the totals block. Tax already inside the prices is labelled as such. */
export function totalRows(order: OrderEmailData): [string, string][] {
  const money = (cents: number) => formatMoney(cents, order.currency)
  const beforeTax = order.subtotalCents + order.shippingCents - order.discountCents
  const taxIncluded = order.taxCents > 0 && beforeTax === order.totalCents
  const rows: [string, string][] = [['Subtotal', money(order.subtotalCents)]]
  if (order.discountCents > 0) rows.push(['Discount', `-${money(order.discountCents)}`])
  if (order.shippingMethod || order.shippingCents > 0) {
    const label = order.shippingMethod ? `Shipping (${order.shippingMethod})` : 'Shipping'
    rows.push([label, order.shippingCents > 0 ? money(order.shippingCents) : 'Free'])
  }
  if (order.taxCents > 0) rows.push([taxIncluded ? 'Tax (included)' : 'Tax', money(order.taxCents)])
  rows.push(['Total', money(order.totalCents)])
  return rows
}

function itemsHtml(order: OrderEmailData, showSku: boolean): string {
  const items = order.items
    .map((item) => {
      const sku = showSku && item.sku ? `<br><span style="font-size:13px;color:#4b5563">SKU ${esc(item.sku)}</span>` : ''
      return (
        `<tr><td style="${CELL}">${esc(item.title)} x ${item.quantity}${sku}</td>` +
        `<td style="${RIGHT}">${esc(formatMoney(item.unit_price_cents * item.quantity, order.currency))}</td></tr>`
      )
    })
    .join('')
  const totals = totalRows(order)
    .map(([label, value]) => {
      const weight = label === 'Total' ? ';font-weight:bold' : ''
      return `<tr><td style="${CELL}${weight}">${esc(label)}</td><td style="${RIGHT}${weight}">${esc(value)}</td></tr>`
    })
    .join('')
  return `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:16px 0">${items}${totals}</table>`
}

function itemsText(order: OrderEmailData, showSku: boolean): string {
  const items = order.items.map((item) => {
    const sku = showSku && item.sku ? ` [${item.sku}]` : ''
    return `${item.title}${sku} x ${item.quantity}: ${formatMoney(item.unit_price_cents * item.quantity, order.currency)}`
  })
  return [...items, '', ...totalRows(order).map(([label, value]) => `${label}: ${value}`)].join('\n')
}

function block(heading: string, lines: string[]): { html: string; text: string } {
  if (lines.length === 0) return { html: '', text: '' }
  return {
    html: `<h2 style="margin:24px 0 8px;font-size:16px">${esc(heading)}</h2><p style="margin:0">${lines.map(esc).join('<br>')}</p>`,
    text: `\n\n${heading}:\n${lines.join('\n')}`,
  }
}

export function orderConfirmationEmail(order: OrderEmailData): EmailContent {
  const greeting = order.customerName ? `Hi ${order.customerName},` : 'Hi,'
  const intro = `Thank you for your order. We received your payment for order #${order.orderId}.`
  const address = block('Shipping to', addressLines(order.shipping))
  return {
    subject: `Your ${order.siteName} order #${order.orderId}`,
    html: layout(
      order.siteName,
      order.siteUrl,
      'Thank you for your order',
      `<p style="margin:0 0 8px">${esc(greeting)}</p><p style="margin:0">${esc(intro)}</p>` +
        itemsHtml(order, false) +
        address.html +
        (order.orderUrl ? button(order.orderUrl, 'View your order') : '')
    ),
    text:
      `${greeting}\n\n${intro}\n\n${itemsText(order, false)}${address.text}` +
      (order.orderUrl ? `\n\nView your order: ${order.orderUrl}` : '') +
      `\n\n${order.siteName}\n${order.siteUrl}/\n`,
  }
}

export function merchantOrderEmail(order: OrderEmailData, needsReview: boolean): EmailContent {
  const total = formatMoney(order.totalCents, order.currency)
  const intro = needsReview
    ? 'A payment arrived that does not match the order. Check it in Stripe before you ship anything.'
    : 'You have a new paid order.'
  const contact = block('Customer', [order.customerName, order.customerEmail, order.phone].filter((v): v is string => Boolean(v)))
  const address = block('Ship to', addressLines(order.shipping))
  const heading = needsReview ? `Order #${order.orderId} needs review` : `New order #${order.orderId}`
  return {
    subject: `${heading} (${total})`,
    html: layout(
      order.siteName,
      order.siteUrl,
      heading,
      `<p style="margin:0">${esc(intro)}</p>${itemsHtml(order, true)}${contact.html}${address.html}`
    ),
    text: `${heading}\n\n${intro}\n\n${itemsText(order, true)}${contact.text}${address.text}\n`,
  }
}

export function passwordResetEmail(siteName: string, siteUrl: string, resetUrl: string): EmailContent {
  const intro = 'Someone asked to reset the password for your account. Use this link within 1 hour to choose a new one.'
  const ignore = 'If you did not ask for this, you can ignore this email. Your password stays the same.'
  return {
    subject: `Reset your ${siteName} password`,
    html: layout(
      siteName,
      siteUrl,
      'Reset your password',
      `<p style="margin:0">${esc(intro)}</p>${button(resetUrl, 'Choose a new password')}<p style="margin:0;color:#4b5563">${esc(ignore)}</p>`
    ),
    text: `${intro}\n\n${resetUrl}\n\n${ignore}\n\n${siteName}\n`,
  }
}

export function formNoticeEmail(
  siteName: string,
  siteUrl: string,
  form: string,
  data: Record<string, string>
): EmailContent {
  const rows = Object.entries(data)
  const html = rows
    .map(
      ([key, value]) =>
        `<h2 style="margin:16px 0 4px;font-size:14px;color:#4b5563">${esc(key)}</h2>` +
        `<p style="margin:0">${esc(value).replace(/\r\n|\r|\n/g, '<br>')}</p>`
    )
    .join('')
  return {
    subject: `New message from ${siteName} (${form})`,
    html: layout(siteName, siteUrl, 'New form message', html),
    text: `Form: ${form}\n\n${rows.map(([key, value]) => `${key}:\n${value}`).join('\n\n')}\n`,
  }
}
