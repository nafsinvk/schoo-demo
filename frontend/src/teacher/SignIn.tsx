import { useState } from 'react'
import { auth, ApiError } from './api'
import { Banner } from '../components/ui'

export default function SignIn({ onDone }: { onDone: () => void }) {
  const [username, setUsername] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true); setError(null)
    try { await auth.login(username.trim(), password); onDone() }
    catch (err) {
      setError(err instanceof ApiError ? err.message : 'Could not reach the school. Check your connection.')
    } finally { setBusy(false) }
  }

  return (
    <div className="signin">
      <div className="card">
        <div className="brand">
          <img src="/assets/brand/mark.svg" alt="" />
          <span>Teacher</span>
        </div>
        <form className="stack" onSubmit={submit}>
          {error && <Banner>{error}</Banner>}
          <div className="field">
            <label htmlFor="u">Username</label>
            <input id="u" autoComplete="username" required autoCapitalize="none"
                   value={username} onChange={e => setUsername(e.target.value)} />
          </div>
          <div className="field">
            <label htmlFor="p">Password</label>
            <input id="p" type="password" autoComplete="current-password" required
                   value={password} onChange={e => setPassword(e.target.value)} />
          </div>
          <button type="submit" className="btn btn-primary btn-block" disabled={busy}>
            {busy ? 'Signing in…' : 'Sign in'}
          </button>
        </form>
      </div>
    </div>
  )
}
