import { Hono } from 'hono'
import type { Env } from '../types'
import { emailConfigured, sendEmail } from '../lib/email'
import { formNoticeEmail } from '../lib/email-templates'
import { readJsonObject, requireDb, runAfter } from '../lib/http'
import { siteNameOf, siteUrlOf } from '../lib/order-mail'
import { hashedIp, overLimit, RATE_RULES } from '../lib/rate-limit'
import { normalizeEmail, validateFormSubmission } from '../lib/validate'

const forms = new Hono<Env>()

const MAX_BODY_BYTES = 64 * 1024

/** The visitor's address, taken from the first field that looks like an email field. */
export function submittedEmail(data: Record<string, string>): string | null {
  for (const [key, value] of Object.entries(data)) {
    if (/e-?mail/i.test(key)) {
      const email = normalizeEmail(value)
      if (email) return email
    }
  }
  return null
}

async function notifyMerchant(env: Env['Bindings'], form: string, data: Record<string, string>): Promise<void> {
  const to = normalizeEmail(env.EMAIL_NOTIFY)
  if (!to || !emailConfigured(env)) return
  await sendEmail(env, {
    to,
    replyTo: submittedEmail(data),
    ...formNoticeEmail(siteNameOf(env), siteUrlOf(env), form, data),
  })
}

forms.post('/', async (c) => {
  const db = requireDb(c)
  if (db instanceof Response) return db

  const length = Number(c.req.header('content-length') ?? 0)
  if (length > MAX_BODY_BYTES) return c.json({ error: 'payload_too_large' }, 413)

  const body = await readJsonObject(c)
  if (!body) return c.json({ error: 'invalid_json' }, 400)

  const validated = validateFormSubmission(body)
  if (!validated.ok) return c.json({ error: validated.error }, 400)

  // Store a salted hash of the IP, never the raw address.
  const ipHash = await hashedIp(c)
  if (await overLimit(db, `forms:${ipHash}`, RATE_RULES.forms)) return c.json({ error: 'rate_limited' }, 429)

  const userAgent = (c.req.header('user-agent') ?? '').slice(0, 255) || null
  await db
    .prepare('INSERT INTO form_entries (form, data_json, ip_hash, user_agent) VALUES (?1, ?2, ?3, ?4)')
    .bind(validated.form, JSON.stringify(validated.data), ipHash, userAgent)
    .run()

  runAfter(c, notifyMerchant(c.env, validated.form, validated.data))
  return c.json({ ok: true }, 201)
})

export default forms
