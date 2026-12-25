import { timingSafeEqual } from './crypto'

const encoder = new TextEncoder()
// workerd refuses more than 100000 PBKDF2 iterations.
const PBKDF2_ITERATIONS = 100_000
const DUMMY_SALT = btoa('flareweber-dummy')

function b64(bytes: Uint8Array): string {
  return btoa(String.fromCharCode(...bytes))
}

export async function hashPassword(password: string, salt?: string): Promise<string> {
  const keyMaterial = await crypto.subtle.importKey('raw', encoder.encode(password), 'PBKDF2', false, ['deriveBits'])
  const saltBytes = salt
    ? Uint8Array.from(atob(salt), (ch) => ch.charCodeAt(0))
    : crypto.getRandomValues(new Uint8Array(16))
  const bits = await crypto.subtle.deriveBits(
    { name: 'PBKDF2', salt: saltBytes, iterations: PBKDF2_ITERATIONS, hash: 'SHA-256' },
    keyMaterial,
    256
  )
  return `${b64(saltBytes)}:${b64(new Uint8Array(bits))}`
}

export async function verifyPassword(password: string, stored: string | null): Promise<boolean> {
  // Always derive a hash so unknown emails cost the same as wrong passwords.
  const [salt] = (stored ?? `${DUMMY_SALT}:`).split(':')
  const computed = await hashPassword(password, salt)
  return stored !== null && timingSafeEqual(computed, stored)
}

export function parsePassword(value: unknown): string | null {
  if (typeof value !== 'string' || value.length < 8 || value.length > 200) return null
  return value
}
