import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { Banner, Loading, Empty, Toast } from '../components/ui'
import { sentenceCase } from '../lib/format'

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
  const [error, setError] = useState<string | null>(null)
  const [done, setDone] = useState<string | null>(null)

  useEffect(() => {
    api<Data>(`/classes/${id}/promotion`).then(r => {
      setD(r); setStart(r.default_start); setEnd(r.default_end)
    }).catch(e => setError(e.message))
  }, [id])

  const toggle = (sid: number) => setPicked(p => {
    const n = new Set(p); n.has(sid) ? n.delete(sid) : n.add(sid); return n
  })

  const all = d?.students ?? []
  const everyone = picked.size === all.length && all.length > 0

  async function go() {
    setBusy(true); setError(null)
    try {
      const r = await api<{ promoted: number; skipped: Record<string, string> }>(
        `/classes/${id}/promotion`,
        { method: 'POST', body: JSON.stringify({
            student_ids: [...picked], target_class_id: Number(target),
            start_date: start, end_date: end }) })
      const skipped = Object.keys(r.skipped ?? {}).length
      setDone(`Promoted ${r.promoted} student${r.promoted === 1 ? '' : 's'}`
        + (skipped ? ` · ${skipped} could not be moved` : ''))
      setPicked(new Set())
    } catch (e: any) { setError(e.message) }
    finally { setBusy(false) }
  }

  if (!d && !error) return <Loading rows={4} />

  // The hint names what is missing rather than just disabling the button.
  const blocker = !target
    ? 'Choose a batch to continue'
    : !picked.size ? 'Select at least one student'
    : `Moving to ${sentenceCase(d?.targets.find(t => String(t.id) === target)?.name ?? '')}`

  return (
    <div className="stack has-actionbar" style={{ gap: 0 }}>
      <Link to="/" className="back">← My classes</Link>
      <div className="head">
        <h1>Promote students</h1>
        <p>Move students into next term's batch. Their attendance history stays with them.</p>
      </div>

      {error && <Banner tone="danger">{error}</Banner>}

      {!d ? null : !d.targets.length ? (
        <Empty tone="none" title="Nowhere to promote to">
          No onward class is set up for this one. The office configures which classes
          follow which.
        </Empty>
      ) : !all.length ? (
        <Empty tone="none" title="Nobody to promote">
          This class has no current students to move.
        </Empty>
      ) : (
        <>
          <div className="field">
            <label htmlFor="into">Promote into</label>
            <select id="into" value={target} onChange={e => setTarget(e.target.value)}>
              <option value="">Choose a batch…</option>
              {d.targets.map(t => (
                <option key={t.id} value={t.id}>{sentenceCase(t.name)}</option>
              ))}
            </select>
          </div>

          <div className="two">
            <div className="field"><label htmlFor="ts">New term starts</label>
              <input id="ts" type="date" className="num" value={start}
                     onChange={e => setStart(e.target.value)} /></div>
            <div className="field"><label htmlFor="te">and ends</label>
              <input id="te" type="date" className="num" value={end} min={start}
                     onChange={e => setEnd(e.target.value)} /></div>
          </div>

          <div className="selectall">
            <span className="num">{picked.size} of {all.length} selected</span>
            <button className="btn-text"
                    onClick={() => setPicked(everyone ? new Set() : new Set(all.map(s => s.id)))}>
              {everyone ? 'Clear all' : 'Select all'}
            </button>
          </div>

          <div className="rowlist">
            {all.map(s => {
              const on = picked.has(s.id)
              return (
                <button key={s.id} className="check" role="checkbox" aria-checked={on}
                        onClick={() => toggle(s.id)}>
                  <span className="box" aria-hidden="true">✓</span>
                  <span className="nm">{s.name}</span>
                  <span className="gr num">GR {s.gr_number ?? '—'}</span>
                </button>
              )
            })}
          </div>

          <p className="note">
            Students you leave unselected stay in this class until you move them.
          </p>

          <div className="actionbar">
            <span className="hint">{blocker}</span>
            <button className="btn btn-primary" onClick={go}
                    disabled={busy || !picked.size || !target}>
              {busy ? 'Promoting…' : `Promote ${picked.size || ''}`.trim()}
            </button>
          </div>
        </>
      )}

      <Toast show={!!done} onDone={() => setDone(null)}>{done}</Toast>
    </div>
  )
}
