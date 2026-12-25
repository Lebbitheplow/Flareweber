import type { Context } from 'hono'
import type { Env } from '../types'
import { sha256Hex } from './crypto'
import { clientIp } from './http'

export type RateRule = { limit: number; windowSeconds: number }

/** Longest window any rule may use; older rows are purged now and then. */
const MAX_WINDOW_SECONDS = 3600

export const RATE_RULES = {
  forms: { limit: 10, windowSeconds: 600 },
  loginIp: { limit: 30, windowSeconds: 600 },
  loginEmail: { limit: 10, windowSeconds: 600 },
  registerIp: { limit: 10, windowSeconds: 3600 },
  registerEmail: { limit: 5, windowSeconds: 3600 },
  forgotIp: { limit: 10, windowSeconds: 3600 },
  forgotEmail: { limit: 3, windowSeconds: 3600 },
  resetIp: { limit: 10, windowSeconds: 3600 },
  password: { limit: 10, windowSeconds: 600 },
} satisfies Record<string, RateRule>

/** IPv6 clients usually own a whole /64, so they are counted by that prefix. */
export function rateLimitAddress(ip: string): string {
  if (!ip.includes(':') || ip.includes('.')) return ip
  const [head, tail] = ip.toLowerCase().split('::')
  const start = head ? head.split(':') : []
  const end = tail ? tail.split(':') : []
  const missing = tail === undefined ? 0 : Math.max(8 - start.length - end.length, 0)
  const groups = [...start, ...Array<string>(missing).fill('0'), ...end]
  return groups.slice(0, 4).map((group) => group.replace(/^0+(?=.)/, '')).join(':') + '::/64'
}

/** Salted hash of an address or email; raw values are never stored. */
export async function hashedKey(c: Context<Env>, value: string): Promise<string> {
  const salt = c.env.CART_SECRET ?? c.env.SITE_URL ?? ''
  return (await sha256Hex(`${salt}|${value}`)).slice(0, 32)
}

export function hashedIp(c: Context<Env>): Promise<string> {
  return hashedKey(c, rateLimitAddress(clientIp(c)))
}

/**
 * Counts one hit and reports whether the key is over its limit. Best effort:
 * when the table is missing or the query fails the request is allowed.
 */
export async function overLimit(db: D1Database, key: string, rule: RateRule): Promise<boolean> {
  const now = Math.floor(Date.now() / 1000)
  try {
    const row = await db
      .prepare(`INSERT INTO rate_limits (key, count, window_start) VALUES (?1, 1, ?2)
                ON CONFLICT(key) DO UPDATE SET
                  count = CASE WHEN rate_limits.window_start <= ?2 - ?3 THEN 1 ELSE rate_limits.count + 1 END,
                  window_start = CASE WHEN rate_limits.window_start <= ?2 - ?3 THEN ?2 ELSE rate_limits.window_start END
                RETURNING count`)
      .bind(key, now, rule.windowSeconds)
      .first<{ count: number }>()
    if (Math.random() < 0.02) {
      await db.prepare('DELETE FROM rate_limits WHERE window_start < ?1').bind(now - MAX_WINDOW_SECONDS * 2).run()
    }
    return (row?.count ?? 0) > rule.limit
  } catch (error) {
    console.error('rate limit check failed:', error instanceof Error ? error.message : String(error))
    return false
  }
}

export async function clearLimit(db: D1Database, key: string): Promise<void> {
  try {
    await db.prepare('DELETE FROM rate_limits WHERE key = ?1').bind(key).run()
  } catch {
    // Best effort, the window expires by itself.
  }
}

/** True when the caller's IP or the given email used up its attempts. */
export async function tooManyAttempts(
  c: Context<Env>,
  db: D1Database,
  action: 'login' | 'register' | 'forgot',
  email: string
): Promise<boolean> {
  const byIp = await overLimit(db, `${action}:ip:${await hashedIp(c)}`, RATE_RULES[`${action}Ip`])
  if (byIp) return true
  return overLimit(db, `${action}:email:${await hashedKey(c, email)}`, RATE_RULES[`${action}Email`])
}
