import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { money } from '../lib/format'
import { Loading, Empty, Banner } from '../components/ui'
import { Avatar } from '../components/Avatar'

type Row = { student_id: number; name: string; gr_number: string | null; months: number
             amount_due: number; guardian: string | null; phone: string | null; has_photo: boolean }

/** Read-only. A teacher needs to know who is behind; collecting is the office's job. */
export default function Fees() {
  const { id } = useParams()
  const [d, setD] = useState<{ students: Row[]; total: number } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<any>(`/classes/${id}/pending`).then(setD).catch(e => setError(e.message)) }, [id])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={3} />

  return (
    <div className="stack" style={{ gap: 0 }}>
      <Link to="/" className="back">← My classes</Link>
      <div className="head"><h1>Outstanding fees</h1></div>

      {!d.students.length ? (
        <Empty tone="done" title="All fees settled">
          Nobody in this class has anything outstanding.
        </Empty>
      ) : (
        <>
          <div className="hero">
            <div className="figure">
              <span className="label">Class total</span>
              <span className="value num">{money(d.total)}</span>
            </div>
            <p className="muted" style={{ margin: '6px 0 0' }}>
              Across {d.students.length} student{d.students.length === 1 ? '' : 's'}
            </p>
          </div>

          {/* The amount is a plain right-aligned figure, not a chip. Every row here is
              overdue, so a warning pill on all of them colours the whole screen and stops
              meaning anything — the ranking does the work instead. */}
          <div className="rowlist" style={{ marginTop: 18 }}>
            {d.students.map(s => (
              <div className="srow" key={s.student_id}>
                <Avatar name={s.name} hasPhoto={s.has_photo}
                        src={`/classes/${id}/students/${s.student_id}/photo`} />
                <div className="body">
                  <div className="name">{s.name || `Student ${s.student_id}`}</div>
                  <div className="sub">
                    {s.guardian ? `${s.guardian} · ` : ''}
                    <span className="num">GR {s.gr_number ?? '—'}</span>
                  </div>
                  <div className="sub num">
                    {s.months} month{s.months === 1 ? '' : 's'} outstanding
                  </div>
                </div>
                <div className="end">
                  <strong className="num" style={{ fontVariantNumeric: 'tabular-nums' }}>
                    {money(s.amount_due)}
                  </strong>
                </div>
              </div>
            ))}
          </div>
        </>
      )}
    </div>
  )
}
