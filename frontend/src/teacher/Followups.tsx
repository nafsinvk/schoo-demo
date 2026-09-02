import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api, type Followup } from './api'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'
import { initials } from '../lib/format'
import { shortDate } from '../lib/format'

/**
 * Students absent from several classes in a row.
 *
 * The flag only clears once a teacher writes what they did, because the note is the whole
 * point: it is what the office reads to know a family was contacted. Clearing it without
 * one would tidy the screen and lose the only record.
 */
export default function Followups() {
  const { id } = useParams()
  const [list, setList] = useState<Followup[] | null>(null)
  const [open, setOpen] = useState<number | null>(null)
  const [comment, setComment] = useState('')
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)

  const load = () => api<{ followups: Followup[] }>(`/classes/${id}/followups`)
    .then(r => setList(r.followups)).catch(e => setNote({ tone: 'danger', text: e.message }))

  useEffect(() => { load() }, [id])

  async function close(studentId: number) {
    setBusy(true); setNote(null)
    try {
      const r = await api<{ message: string }>(`/classes/${id}/students/${studentId}/followup`,
        { method: 'POST', body: JSON.stringify({ comment }) })
      setNote({ tone: 'ok', text: r.message })
      setOpen(null); setComment(''); await load()
    } catch (e: any) {
      setNote({ tone: 'danger', text: e.message })
    } finally { setBusy(false) }
  }

  if (!list && !note) return <Loading rows={3} />

  return (
    <div className="stack">
      <Link to="/" className="back">← My classes</Link>
      <div className="head">
        <h1>Follow-ups</h1>
        <p>{list?.length
          ? `${list.length} famil${list.length === 1 ? 'y' : 'ies'} worth contacting.`
          : 'Students who have missed several classes in a row appear here.'}</p>
      </div>
      {note && <Banner tone={note.tone}>{note.text}</Banner>}

      {!list?.length ? (
        <Empty tone="done" title="Nobody to follow up">
          Everyone in this class has been attending. Anyone who misses several classes in a
          row will appear here.
        </Empty>
      ) : list.map(f => (
        <Card key={f.student_id}>
          <div className="stack">
            <div className="row" style={{ alignItems: 'flex-start' }}>
              <div className="disc disc-absent">{initials(f.name || '?')}</div>
              <div style={{ minWidth: 0, flex: 1 }}>
                <div className="name" style={{ fontWeight: 600 }}>{f.name}</div>
                <div className="sub">
                  {f.from && f.to ? `${shortDate(f.from)} – ${shortDate(f.to)}` : `GR ${f.gr_number}`}
                </div>
              </div>
              <Chip tone="danger">{f.missed} missed</Chip>
            </div>

            {open === f.student_id ? (
              <div className="stack" style={{ gap: 8 }}>
                <div className="field">
                  <label htmlFor={`c${f.student_id}`}>What did you do?</label>
                  <input id={`c${f.student_id}`} value={comment} autoFocus
                         placeholder="Called the mother, returning Sunday"
                         onChange={e => setComment(e.target.value)} />
                </div>
                <div className="row" style={{ gap: 8 }}>
                  <button className="btn btn-primary" style={{ flex: 1 }}
                          disabled={busy || comment.trim().length < 3}
                          onClick={() => close(f.student_id)}>
                    {busy ? 'Saving…' : 'Save and clear'}
                  </button>
                  <button className="btn btn-quiet" onClick={() => { setOpen(null); setComment('') }}>
                    Cancel
                  </button>
                </div>
              </div>
            ) : (
              <button className="btn btn-quiet btn-block"
                      onClick={() => { setOpen(f.student_id); setComment('') }}>
                Log what you did
              </button>
            )}
          </div>
        </Card>
      ))}
    </div>
  )
}
