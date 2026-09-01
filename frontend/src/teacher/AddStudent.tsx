import { useEffect, useState } from 'react'
import { useParams, Link, useNavigate } from 'react-router-dom'
import { api } from './api'
import { Card, Banner, Empty } from '../components/ui'

type Found = { id: number; gr_number: string | null; name: string }
type Plan = { id: number; name: string; fee: number }

/** Enrol an existing student into this class on a subscription. */
export default function AddStudent() {
  const { id } = useParams()
  const nav = useNavigate()
  const [q, setQ] = useState('')
  const [found, setFound] = useState<Found[]>([])
  const [picked, setPicked] = useState<Found | null>(null)
  const [plans, setPlans] = useState<Plan[]>([])
  const [plan, setPlan] = useState('')
  const [start, setStart] = useState(() => new Date().toISOString().slice(0, 10))
  const [end, setEnd] = useState('')
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)

  useEffect(() => { api<{ subscriptions: Plan[] }>('/subscriptions').then(r => setPlans(r.subscriptions)).catch(() => {}) }, [])

  // Debounced: a request per keystroke would hammer the server and the results would
  // arrive out of order.
  useEffect(() => {
    if (q.trim().length < 2) { setFound([]); return }
    const t = setTimeout(() => {
      api<{ students: Found[] }>(`/classes/${id}/search?q=${encodeURIComponent(q)}`)
        .then(r => setFound(r.students)).catch(() => setFound([]))
    }, 250)
    return () => clearTimeout(t)
  }, [q, id])

  async function add() {
    if (!picked || !plan) return
    setBusy(true); setNote(null)
    try {
      await api(`/classes/${id}/students`, {
        method: 'POST',
        body: JSON.stringify({ student_id: picked.id, subscription_id: Number(plan), start_date: start, end_date: end || undefined }),
      })
      nav(`/class/${id}/students`)
    } catch (e: any) { setNote({ tone: 'danger', text: e.message }) }
    finally { setBusy(false) }
  }

  return (
    <div className="stack">
      <Link to={`/class/${id}/students`} className="tiny" style={{ textDecoration: 'none' }}>&larr; Students</Link>
      <h2>Add a student</h2>
      {note && <Banner tone={note.tone}>{note.text}</Banner>}

      <Card>
        <div className="stack">
          <div className="field">
            <label htmlFor="q">Find a student</label>
            <input id="q" value={picked ? picked.name : q} placeholder="Name or GR number"
                   onChange={e => { setPicked(null); setQ(e.target.value) }} />
          </div>

          {!picked && q.trim().length >= 2 && (
            found.length ? (
              <ul className="list" style={{ border: '1px solid var(--border)', borderRadius: 'var(--r-md)' }}>
                {found.map(s => (
                  <li key={s.id}>
                    <button className="btn btn-quiet btn-block" style={{ justifyContent: 'flex-start' }}
                            onClick={() => { setPicked(s); setFound([]) }}>
                      {s.name} <span className="tiny">· GR {s.gr_number}</span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : (
              <Empty tone="none" title="No match">
                Nobody by that name is available to add — they may already be in this class.
              </Empty>
            )
          )}
        </div>
      </Card>

      {picked && (
        <Card>
          <div className="stack">
            <div className="field">
              <label htmlFor="pl">Subscription</label>
              <select id="pl" className="form-select" value={plan} onChange={e => setPlan(e.target.value)}
                      style={{ font: 'inherit', padding: '11px 12px', borderRadius: 'var(--r-md)',
                               border: '1px solid var(--border-strong)', background: 'var(--surface)', color: 'var(--text)' }}>
                <option value="">Choose a plan…</option>
                {plans.map(p => <option key={p.id} value={p.id}>{p.name} — BHD {p.fee.toFixed(3)}</option>)}
              </select>
            </div>
            <div className="field">
              <label htmlFor="sd">Starts</label>
              <input id="sd" type="date" value={start} onChange={e => setStart(e.target.value)} />
            </div>
            <div className="field">
              <label htmlFor="ed">Ends</label>
              <input id="ed" type="date" value={end} onChange={e => setEnd(e.target.value)} />
              <span className="tiny">Leave blank for the end of the academic year.</span>
            </div>
            <button className="btn btn-primary" disabled={busy || !plan} onClick={add}>
              {busy ? 'Adding…' : `Add ${picked.name}`}
            </button>
          </div>
        </Card>
      )}
    </div>
  )
}
