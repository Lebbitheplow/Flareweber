import type { Bindings } from '../types'
import { normalizeEmail } from './validate'

export type EmailMessageInput = {
  to: string
  subject: string
  html: string
  text: string
  replyTo?: string | null
  /** Lets the provider drop an accidental second send of the same message. */
  idempotencyKey?: string
}

export type SenderAddress = { email: string; name: string | null }

const RESEND_URL = 'https://api.resend.com/emails'
const SEND_TIMEOUT_MS = 10_000

/** Collapses CR, LF and other control characters so a value can not add headers. */
export function headerSafe(value: string, max = 200): string {
  return value.replace(/[\u0000-\u001f\u007f\u2028\u2029]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, max)
}

/** Parses `Shop <orders@example.com>` or a bare address. */
export function parseSender(value: string | undefined | null): SenderAddress | null {
  const clean = headerSafe(value ?? '', 400)
  const match = /^(.*?)\s*<([^<>]+)>$/.exec(clean)
  const email = normalizeEmail(match ? match[2] : clean)
  if (!email) return null
  const name = match ? match[1].replace(/["<>\\]/g, '').trim() : ''
  return { email, name: name || null }
}

function formatSender(sender: SenderAddress): string {
  if (!sender.name) return sender.email
  const name = /^[\w .-]+$/.test(sender.name) ? sender.name : `"${sender.name}"`
  return `${name} <${sender.email}>`
}

export function emailConfigured(env: Bindings): boolean {
  if (!parseSender(env.EMAIL_FROM)) return false
  if (env.EMAIL_PROVIDER === 'resend') return Boolean(env.RESEND_API_KEY)
  if (env.EMAIL_PROVIDER === 'cloudflare') return Boolean(env.EMAIL)
  return false
}

async function sendWithResend(env: Bindings, from: SenderAddress, message: EmailMessageInput): Promise<void> {
  const headers: Record<string, string> = {
    Authorization: `Bearer ${env.RESEND_API_KEY}`,
    'Content-Type': 'application/json',
  }
  if (message.idempotencyKey) headers['Idempotency-Key'] = message.idempotencyKey
  const response = await fetch(RESEND_URL, {
    method: 'POST',
    headers,
    body: JSON.stringify({
      from: formatSender(from),
      to: [message.to],
      subject: message.subject,
      html: message.html,
      text: message.text,
      ...(message.replyTo ? { reply_to: message.replyTo } : {}),
    }),
    signal: AbortSignal.timeout(SEND_TIMEOUT_MS),
  })
  if (!response.ok) {
    const detail = headerSafe(await response.text().catch(() => ''), 300)
    throw new Error(`resend HTTP ${response.status} ${detail}`)
  }
  await response.body?.cancel()
}

async function sendWithCloudflare(env: Bindings, from: SenderAddress, message: EmailMessageInput): Promise<void> {
  if (!env.EMAIL) throw new Error('EMAIL binding is missing')
  await env.EMAIL.send({
    to: message.to,
    from: from.name ? { email: from.email, name: from.name } : from.email,
    subject: message.subject,
    html: message.html,
    text: message.text,
    ...(message.replyTo ? { replyTo: message.replyTo } : {}),
  })
}

/** Sends one message through the configured provider. Throws when it fails. */
export async function sendEmail(env: Bindings, input: EmailMessageInput): Promise<void> {
  const from = parseSender(env.EMAIL_FROM)
  const to = normalizeEmail(input.to)
  if (!from || !emailConfigured(env)) throw new Error('email is not configured')
  if (!to) throw new Error('invalid recipient')

  const message: EmailMessageInput = {
    ...input,
    to,
    subject: headerSafe(input.subject),
    replyTo: normalizeEmail(input.replyTo) ?? normalizeEmail(env.EMAIL_REPLY_TO),
  }
  if (env.EMAIL_PROVIDER === 'cloudflare') return sendWithCloudflare(env, from, message)
  return sendWithResend(env, from, message)
}
