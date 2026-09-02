import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { Card, Banner, Loading, Empty } from '../components/ui'

type Data = {
  targets: { id: number; name: string }[]
  students: { id: number; name: string; gr_number: string | null }[]
  default_start: string; default_end: string
}

/** Move a group of students into the next class on a fresh term. */
export default function Promote() {
  const { id } = useParams()
  const [d, setD] = useState<Data | null>(null)
  const [picked, setPicked] = useState<Set<number>>(new Set())
  const [target, setTarget] = useState('')
  const [start, setStart] = useState('')
  const [end, setEnd] = useState('')
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)

  useEffect(() => {
    api<Data>(`/classes/${id}/promotion`).then(r => {
      setD(r); setStart(r.default_start); setEnd(r.default_end)
    }).catch(e => setNote({ tone: 'danger', text: e.message }))
  }, [id])

  const toggle = (sid: number) => setPicked(p => {
    const n = new Set(p); n.has(sid) ? n.delete(sid) : n.add(sid); return n
  })

  async function go() {
    setBusy(true); setNote(null)
    try {
      const r = await api<{ promoted: number; skipped: Record<string, string> }>(
        `/classes/${id}/promotion`,
        { method: 'POST', body: JSON.stringify({
            student_ids: [...picked], target_class_id: Number(target), start_date: start, end_date: end }) })
      const skipped = Object.keys(r.skipped ?? {}).length
      setNote({ tone: 'ok',
        text: `Promoted ${r.promoted} student${r.promoted === 1 ? '' : 's'}.`
            + (skipped ? ` ${skipped} could not be moved — check their subscriptions.` : '') })
      setPicked(new Set())
    } catch (e: any) { setNote({ tone: 'danger', text: e.message }) }
    finally { setBusy(false) }
  }

  if (!d && !note) return <Loading rows={4} />

  return (
    <div className="stack">
      <Link to="/" className="tiny" style={{ textDecoration: 'none' }}>&larr; My classes</Link>
      <h2>Promote students</h2>
      {note && <Banner tone={note.tone}>{note.text}</Banner>}
      {!d ? null : !d.targets.length ? (
        <Card><Empty tone="none" title="Nowhere to promote to">
          No onward class is set up for this one. The office configures which classes
          follow which.
        </Empty></Card>
      ) : (
        <>
          <Card>
            <div className="stack">
              <div className="field">
                <label htmlFor="t">Promote into</label>
                <select id="t" value={target} onChange={e => setTarget(e.target.value)}
                        style={{ font: 'inherit', padding: '11px 12px', borderRadius: 'var(--r-md)',
                                 border: '1px solid var(--border-strong)', background: 'var(--surface)', color: 'var(--text)' }}>
                  <option value="">Choose a class…</option>
                  {d.targets.map(t => <option key={t.id} value={t.id}>{t.name}</option>)}
                </select>
              </div>
              <div className="field">
                <label htmlFor="s">New term starts</label>
                <input id="s" type="date" value={start} onChange={e => setStart(e.target.value)} />
              </div>
              <div className="field">
                <label htmlFor="e">and ends</label>
                <input id="e" type="date" value={end} onChange={e => setEnd(e.target.value)} />
              </div>
            </div>
          </Card>

          <div className="between">
            <strong>{picked.size} of {d.students.length} selected</strong>
            <button className="btn btn-quiet"
                    onClick={() => setPicked(picked.size === d.students.length
                      ? new Set() : new Set(d.students.map(s => s.id)))}>
              {picked.size === d.students.length ? 'Clear all' : 'Select all'}
            </button>
          </div>

          <Card pad={false}><ul className="list">
            {d.students.map(s => (
              <li key={s.id}>
                <label className="row" style={{ gap: 12, cursor: 'pointer' }}>
                  <input type="checkbox" checked={picked.has(s.id)} onChange={() => toggle(s.id)} />
                  <span style={{ flex: 1 }}>
                    <span style={{ fontWeight: 600 }}>{s.name || `Student ${s.id}`}</span>
                    <span className="tiny"> · GR {s.gr_number}</span>
                  </span>
                </label>
              </li>
            ))}
          </ul></Card>

          <div className="actionbar">
            <span className="hint num">{picked.size} selected</span>
            <button className="btn btn-primary" disabled={busy || !picked.size || !target} onClick={go}>
              {busy ? 'Promoting…' : 'Promote'}
            </button>
          </div>
        </>
      )}
    </div>
  )
}
