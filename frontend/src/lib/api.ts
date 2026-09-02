/**
 * The one place the app talks to the server.
 *
 * Access tokens last fifteen minutes, so a session that outlives one has to be renewed
 * mid-use. That is handled here rather than in the screens: a component asking for a
 * child's fees should not have to know that tokens expire.
 *
 * Concurrent 401s are coalesced onto a single refresh — otherwise a screen that loads
 * fees, attendance and payments at once fires three refreshes, and the last two race
 * against a rotated token and sign the parent out.
 */

const ACCESS = 'schoo.access'
const REFRESH = 'schoo.refresh'

export type Tokens = { access_token: string; refresh_token: string; parent: Parent }
export type Parent = { id: number; name: string; email: string; phone: string; whatsapp: string }

export type Attendance = {
  present: number; absent: number; late: number; total: number; rate: number | null
}
export type Child = {
  id: number; gr_number: string; name: string; class: string | null; plan: string | null
  enrolled: boolean; transport: boolean; amount_due: number; attendance: Attendance
  has_photo: boolean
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
  constructor(public code: string, message: string, public status: number) {
    super(message)
  }
}

let refreshing: Promise<boolean> | null = null

async function renew(): Promise<boolean> {
  // One refresh at a time, shared by everyone waiting.
  if (!refreshing) {
    refreshing = (async () => {
      const rt = tokens.refresh
      if (!rt) return false
      const res = await fetch('/api/v1/auth/refresh', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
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
  const access = tokens.access
  if (access) headers.set('Authorization', `Bearer ${access}`)

  const res = await fetch(`/api/v1${path}`, { ...init, headers })

  if (res.status === 401 && retry) {
    const body = await res.clone().json().catch(() => null)
    // token_expired means the credential aged out and a refresh will fix it. no_token
    // means there was never one, and refreshing would just fail again.
    if (body?.error?.code === 'token_expired' && await renew()) {
      return api<T>(path, init, false)
    }
    tokens.clear()
  }

  if (res.status === 204) return undefined as T

  const data = await res.json().catch(() => null)
  if (!res.ok) {
    throw new ApiError(
      data?.error?.code ?? 'unknown',
      data?.error?.message ?? 'Something went wrong. Please try again.',
      res.status,
    )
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
  return fetch(`/api/v1${path}`, { headers })
}

export const auth = {
  async login(email: string, password: string) {
    const res = await fetch('/api/v1/auth/login', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password }),
    })
    const data = await res.json().catch(() => null)
    if (!res.ok) {
      throw new ApiError(data?.error?.code ?? 'unknown',
        data?.error?.message ?? 'Could not sign in.', res.status)
    }
    tokens.set(data)
    return data as Tokens
  },
  async logout() {
    await api('/auth/logout', { method: 'POST' }).catch(() => {})
    tokens.clear()
  },
  forgot: (email: string) =>
    api<{ message: string }>('/auth/forgot', { method: 'POST', body: JSON.stringify({ email }) }),
  me: () => api<{ parent: Parent }>('/auth/me'),
}
