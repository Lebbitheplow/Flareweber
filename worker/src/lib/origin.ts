import type { MiddlewareHandler } from 'hono'
import type { Bindings, Env } from '../types'

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS'])

function originOf(url: string | undefined): string | null {
  try {
    return url ? new URL(url).origin : null
  } catch {
    return null
  }
}

/** The site's own origin: the one this request came in on, or SITE_URL. */
export function isOwnOrigin(origin: string, requestUrl: string, siteUrl: string | undefined): boolean {
  return origin === originOf(requestUrl) || origin === originOf(siteUrl)
}

/**
 * Rejects state-changing requests that a browser sent from another site.
 * Clients that send no Origin header (curl, servers) are not browsers acting
 * on behalf of a visitor and are allowed. Stripe webhooks are signed instead.
 */
export const rejectForeignOrigin: MiddlewareHandler<Env> = async (c, next) => {
  const origin = c.req.header('origin')
  if (
    origin !== undefined &&
    !SAFE_METHODS.has(c.req.method) &&
    !c.req.path.startsWith('/api/webhooks/') &&
    !isOwnOrigin(origin, c.req.url, c.env.SITE_URL)
  ) {
    return c.json({ error: 'bad_origin' }, 403)
  }
  await next()
}

/** Target URL when the request came in on one of ALT_DOMAINS, else null. */
export function altDomainRedirect(url: URL, env: Pick<Bindings, 'ALT_DOMAINS' | 'SITE_DOMAIN'>): string | null {
  const target = (env.SITE_DOMAIN ?? '').trim().toLowerCase()
  if (!env.ALT_DOMAINS || !target) return null
  const host = url.hostname.toLowerCase()
  if (host === target) return null
  const alternatives = env.ALT_DOMAINS.split(',').map((name) => name.trim().toLowerCase())
  return alternatives.includes(host) ? `https://${target}${url.pathname}${url.search}` : null
}

/**
 * Turns the page the buyer came from into an absolute URL on this site.
 * Anything that is not a plain same-origin path becomes the home page.
 */
export function returnUrl(path: unknown, siteUrl: string): string {
  const home = `${siteUrl}/`
  if (typeof path !== 'string' || path.length > 1000) return home
  if (!/^\/(?![/\\])/.test(path) || /[\u0000-\u0020\\]/.test(path)) return home
  try {
    const url = new URL(path, home)
    return url.origin === new URL(home).origin && !url.username ? url.href : home
  } catch {
    return home
  }
}
