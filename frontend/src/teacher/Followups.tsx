import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api, type Followup } from './api'
import { Loading, Empty, Banner, Toast } from '../components/ui'
import { Avatar } from '../components/Avatar'
import { shortDate } from '../lib/format'

/**
 * Students absent from several classes in a row.
 *
 * The flag only clears once a teacher writes what they did, because the note is the whole
 * point: it is what the office reads to know a family was contacted. Clearing it without
 * one would tidy the screen and lose the only record.
 *
 * Every row carries the guardian's number and a Call action — the screen exists so a
 * teacher can make contact, and a row without a number sends them to the office to look
 * one up.
 */
export default function Followups() {
  const { id } = useParams()
  const [list, setList] = useState<Followup[] | null>(null)
  const [open, setOpen] = useState<number | null>(null)
  const [comment, setComment] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [done, setDone] = useState<string | null>(null)

  const load = () => api<{ followups: Followup[] }>(`/classes/${id}/followups`)
    .then(r => setList(r.followups)).catch(e => setError(e.message))

  useEffect(() => { load() }, [id])

  async function close(studentId: number) {
    setBusy(true); setError(null)
    try {
      await api(`/classes/${id}/students/${studentId}/followup`,
        { method: 'POST', body: JSON.stringify({ comment }) })
      setDone('Follow-up logged')
      setOpen(null); setComment(''); await load()
    } catch (e: any) {
      setError(e.message)
    } finally { setBusy(false) }
  }

  if (!list && !error) return <Loading rows={3} />

  return (
    <div className="stack" style={{ gap: 0 }}>
      <Link to="/" className="back">← My classes</Link>
      <div className="head">
        <h1>Follow-ups</h1>
        <p>{list?.length
          ? `${list.length} famil${list.length === 1 ? 'y' : 'ies'} to contact.`
          : 'Students who miss several classes in a row appear here.'}</p>
      </div>

      {error && <Banner tone="danger">{error}</Banner>}

      {!list?.length ? (
        <Empty tone="done" title="Nobody to follow up">
          Everyone in this class has been attending. Anyone who misses several classes in
          a row will appear here.
        </Empty>
      ) : (
        <div className="rowlist">
          {list.map(f => (
            <div className="srow" key={f.student_id}>
              {/* Severity by absence: three or more in a row is the point at which the
                  school expects a call, so those discs go red and the rest amber. */}
              <Avatar name={f.name} state={f.missed >= 3 ? 'absent' : 'late'} />
              <div className="body">
                <div className="name">{f.name}</div>
                {/* The reason is why the row exists, so it carries more weight than the
                    guardian's name under it — set identically they read as one block and
                    the teacher has to parse both to find the one that matters. */}
                <div className="reason">
                  Absent <span className="num">{f.missed}</span> session{f.missed === 1 ? '' : 's'} running
                  {f.from && f.to && <> · <span className="num">{shortDate(f.from)}–{shortDate(f.to)}</span></>}
                </div>
                {f.guardian && <div className="sub">{f.guardian}</div>}

                <div className="callrow">
                  {f.phone
                    ? <span className="phone num">{f.phone}</span>
                    : <span className="phone">No number on file</span>}
                  {f.phone && (
                    <a className="btn btn-pill" href={`tel:${f.phone.replace(/\s+/g, '')}`}>Call</a>
                  )}
                </div>

                {open === f.student_id ? (
                  <div className="stack" style={{ gap: 8, marginTop: 12 }}>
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
                      <button className="btn btn-pill"
                              onClick={() => { setOpen(null); setComment('') }}>
                        Cancel
                      </button>
                    </div>
                  </div>
                ) : (
                  <button className="btn btn-pill btn-block" style={{ marginTop: 10 }}
                          onClick={() => { setOpen(f.student_id); setComment('') }}>
                    Log what you did
                  </button>
                )}
              </div>
            </div>
          ))}
        </div>
      )}

      <Toast show={!!done} onDone={() => setDone(null)}>{done}</Toast>
    </div>
  )
}
