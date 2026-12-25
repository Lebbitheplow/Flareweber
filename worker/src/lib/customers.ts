import type { Context } from 'hono'
import type { Env } from '../types'
import { customerSessionFromRequest, sessionStillValid } from './session'

export type CustomerRow = {
  id: number
  email: string
  name: string | null
  password_hash: string | null
  email_verified_at: string | null
  password_changed_at: string | null
}

export const CUSTOMER_COLUMNS = 'id, email, name, password_hash, email_verified_at, password_changed_at'

/** The logged in customer, or null when the session is missing, expired or revoked. */
export async function currentCustomer(c: Context<Env>, db: D1Database, secret: string): Promise<CustomerRow | null> {
  const session = await customerSessionFromRequest(c, secret)
  if (!session) return null
  const row = await db
    .prepare(`SELECT ${CUSTOMER_COLUMNS} FROM customers WHERE id = ?1`)
    .bind(session.id)
    .first<CustomerRow>()
  return row && sessionStillValid(session, row.password_changed_at) ? row : null
}

export function publicCustomer(row: Pick<CustomerRow, 'id' | 'email' | 'name' | 'email_verified_at'>) {
  return { id: row.id, email: row.email, name: row.name, email_verified: row.email_verified_at !== null }
}
