import { useEffect, useState } from 'react'
import { api, auth, type Parent } from '../lib/api'
import { Card, Banner, Loading } from '../components/ui'

export default function Profile({ onSignOut }: { onSignOut: () => void }) {
  const [p, setP] = useState<Parent | null>(null)
  const [phone, setPhone] = useState('')
  const [whatsapp, setWhatsapp] = useState('')
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)

  useEffect(() => {
    auth.me().then(r => { setP(r.parent); setPhone(r.parent.phone ?? ''); setWhatsapp(r.parent.whatsapp ?? '') })
      .catch(() => setNote({ tone: 'danger', text: 'Could not load your details.' }))
  }, [])

  async function save(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true); setNote(null)
    try {
      const r = await api<{ message: string }>('/profile',
        { method: 'PATCH', body: JSON.stringify({ phone, whatsapp }) })
      setNote({ tone: 'ok', text: r.message })
    } catch (err: any) {
      setNote({ tone: 'danger', text: err.message ?? 'Could not save.' })
    } finally { setBusy(false) }
  }

  if (!p) return <Loading rows={2} />

  return (
    <div className="stack">
      <h2>Your details</h2>

      <Card>
        <div className="stack">
          <div>
            <div className="tiny">Name</div>
            <div style={{ fontWeight: 600 }}>{p.name}</div>
          </div>
          <div>
            <div className="tiny">Email</div>
            <div style={{ fontWeight: 600 }}>{p.email}</div>
            {/* Changing the sign-in address is not self-service: it is how the school
                identifies the family, and a typo would lock them out of their own account. */}
            <p className="tiny" style={{ margin: '4px 0 0' }}>
              Contact the office to change your email address.
            </p>
          </div>
        </div>
      </Card>

      <Card>
        <form className="stack" onSubmit={save}>
          {note && <Banner tone={note.tone}>{note.text}</Banner>}
          <div className="field">
            <label htmlFor="phone">Contact number</label>
            <input id="phone" inputMode="tel" value={phone} onChange={e => setPhone(e.target.value)} required />
          </div>
          <div className="field">
            <label htmlFor="wa">WhatsApp (optional)</label>
            <input id="wa" inputMode="tel" value={whatsapp} onChange={e => setWhatsapp(e.target.value)} />
          </div>
          <button type="submit" className="btn btn-primary" disabled={busy}>{busy ? 'Saving…' : 'Save changes'}</button>
        </form>
      </Card>

      <Card>
        <button className="btn btn-quiet btn-block"
                onClick={async () => { await auth.logout(); onSignOut() }}>
          Sign out
        </button>
      </Card>
    </div>
  )
}
