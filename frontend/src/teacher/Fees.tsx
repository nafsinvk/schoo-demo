import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { money } from '../lib/format'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'

type Row = { student_id: number; name: string; gr_number: string | null; months: number; amount_due: number }

/** Read-only. A teacher needs to know who is behind; collecting is the office's job. */
export default function Fees() {
  const { id } = useParams()
  const [d, setD] = useState<{ students: Row[]; total: number } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<any>(`/classes/${id}/pending`).then(setD).catch(e => setError(e.message)) }, [id])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={3} />

  return (
    <div className="stack">
      <Link to="/" className="tiny" style={{ textDecoration: 'none' }}>&larr; My classes</Link>
      <h2>Outstanding fees</h2>

      {!d.students.length ? (
        <Card><Empty tone="done" title="All fees settled">
          Nobody in this class has anything outstanding.
        </Empty></Card>
      ) : (
        <>
          <Card>
            <div className="figure">
              <span className="label">Class total</span>
              <span className="value num">{money(d.total)}</span>
            </div>
          </Card>
          <Card pad={false}>
            <ul className="list">
              {d.students.map(s => (
                <li key={s.student_id} className="between">
                  <div>
                    <div style={{ fontWeight: 600 }}>{s.name || `Student ${s.student_id}`}</div>
                    <div className="tiny">{s.months} month{s.months === 1 ? '' : 's'} · GR {s.gr_number}</div>
                  </div>
                  <Chip tone="warn">{money(s.amount_due)}</Chip>
                </li>
              ))}
            </ul>
          </Card>
        </>
      )}
    </div>
  )
}
