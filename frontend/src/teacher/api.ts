/**
 * The teacher app's client. Same token handling as the parent app, pointed at the
 * teacher endpoints and storing under its own keys — so a device used by someone who
 * is both a parent and a teacher keeps the two sessions apart instead of one silently
 * replacing the other.
 */
const ACCESS = 'schoo.t.access'
const REFRESH = 'schoo.t.refresh'

export type Klass = {
  id: number; name: string; students: number
  marked_today: number; fully_marked: boolean; followup_count: number
  /** When today's register was last written, so home can say "taken at 7:34". */
  marked_at: string | null
  /** When the class meets. days uses the schema's 1 = Monday … 7 = Sunday. */
  starts: string | null; ends: string | null; days: number[]
  /** The last day a register was taken, and when the current term ends. */
  last_taken: string | null; term_ends: string | null
}
export type SheetRow = {
  id: number; gr_number: string | null; name: string
  status: 'present' | 'absent' | 'late' | null; remark: string | null
  has_photo: boolean
}
export type Followup = {
  student_id: number; name: string; gr_number: string | null
  missed: number; from: string | null; to: string | null
  guardian: string | null; phone: string | null; has_photo: boolean
}

export const tokens = {
  get access() { return localStorage.getItem(ACCESS) },
  get refresh() { return localStorage.getItem(REFRESH) },
  set(t: { access_token: string; refresh_token: string }) {
    localStorage.setItem(ACCESS, t.access_token)
    localStorage.setItem(REFRESH, t.refresh_token)
  },
  clear() { localStorage.removeItem(ACCESS); localStorage.removeItem(REFRESH) },
}

export class ApiError extends Error {
  constructor(public code: string, message: string, public status: number) { super(message) }
}

let refreshing: Promise<boolean> | null = null

async function renew(): Promise<boolean> {
  if (!refreshing) {
    refreshing = (async () => {
      const rt = tokens.refresh
      if (!rt) return false
      const res = await fetch('/api/v1/teacher/auth/refresh', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ refresh_token: rt }),
      })
      if (!res.ok) { tokens.clear(); return false }
      tokens.set(await res.json())
      return true
    })().finally(() => { refreshing = null })
  }
  return refreshing
}

export async function api<T>(path: string, init: RequestInit = {}, retry = true): Promise<T> {
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  if (init.body) headers.set('Content-Type', 'application/json')
  const a = tokens.access
  if (a) headers.set('Authorization', `Bearer ${a}`)

  const res = await fetch(`/api/v1/teacher${path}`, { ...init, headers })

  if (res.status === 401 && retry) {
    const body = await res.clone().json().catch(() => null)
    if (body?.error?.code === 'token_expired' && await renew()) return api<T>(path, init, false)
    tokens.clear()
  }
  if (res.status === 204) return undefined as T

  const data = await res.json().catch(() => null)
  if (!res.ok) {
    throw new ApiError(data?.error?.code ?? 'unknown',
      data?.error?.message ?? 'Something went wrong.', res.status)
  }
  return data as T
}

/**
 * An authenticated request that returns the raw Response.
 *
 * api<T>() parses JSON, so it cannot fetch a photograph. This is the same auth, without
 * the parse — used by <Avatar> to pull an image the browser could not request itself,
 * because an <img> tag sends no Authorization header.
 */
export async function apiBlob(path: string): Promise<Response> {
  const headers = new Headers()
  const t = tokens.access
  if (t) headers.set('Authorization', `Bearer ${t}`)
  return fetch(`/api/v1/teacher${path}`, { headers })
}

export const auth = {
  async login(username: string, password: string) {
    const res = await fetch('/api/v1/teacher/auth/login', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ username, password }),
    })
    const d = await res.json().catch(() => null)
    if (!res.ok) throw new ApiError(d?.error?.code ?? 'unknown', d?.error?.message ?? 'Could not sign in.', res.status)
    tokens.set(d)
    return d
  },
  signOut() { tokens.clear() },
}
