import { useState } from 'react'
import { auth, ApiError } from '../lib/api'
import { Banner } from '../components/ui'

export default function SignIn({ onDone }: { onDone: () => void }) {
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [sent, setSent] = useState<string | null>(null)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true); setError(null); setSent(null)
    try {
      await auth.login(email.trim(), password)
      onDone()
    } catch (err) {
      // The server's message is already written for a person; showing our own would only
      // make the two drift. The one exception is a network failure, which has no message.
      setError(err instanceof ApiError ? err.message : 'Could not reach the school. Check your connection.')
    } finally {
      setBusy(false)
    }
  }

  async function forgot() {
    if (!email.trim()) { setError('Enter your email address first.'); return }
    setBusy(true); setError(null)
    try {
      const r = await auth.forgot(email.trim())
      setSent(r.message)
    } catch {
      setSent('If an account exists for that address, a reset link is on its way.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="signin">
      <div className="card">
        <div className="brand">
          <img src="/assets/brand/mark.svg" alt="" />
          <span>Parent Portal</span>
        </div>

        <form className="stack" onSubmit={submit}>
          {error && <Banner>{error}</Banner>}
          {sent && <Banner tone="ok">{sent}</Banner>}

          <div className="field">
            <label htmlFor="email">Email address</label>
            <input id="email" type="email" autoComplete="username" required
                   value={email} onChange={e => setEmail(e.target.value)} />
          </div>

          <div className="field">
            <label htmlFor="password">Password</label>
            <input id="password" type="password" autoComplete="current-password" required
                   value={password} onChange={e => setPassword(e.target.value)} />
          </div>

          <button type="submit" className="btn btn-primary btn-block" disabled={busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>

          <button type="button" className="btn btn-quiet btn-block" onClick={forgot} disabled={busy}>
            Forgot password
          </button>
        </form>
      </div>
    </div>
  )
}
