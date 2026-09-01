import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { shortDate } from '../lib/format'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'

type Row = { id: number; gr_number: string | null; name: string; parent: string | null
             plan: string | null; from: string | null; to: string | null; transport: boolean }
type Roster = {
  from: string; to: string
  active: Row[]; upcoming: Row[]; expired: Row[]
  terminated: { id: number; name: string; left_on: string | null }[]
  followups: Record<number, number>
}
type Bucket = 'current' | 'past' | 'left'

export default function Roster() {
  const { id } = useParams()
  const [d, setD] = useState<Roster | null>(null)
  const [bucket, setBucket] = useState<Bucket>('current')
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<Roster>(`/classes/${id}/roster/full`).then(setD).catch(e => setError(e.message)) }, [id])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={4} />

  // Incoming students belong with the current roster, flagged with their start date —
  // filing them under "past" would hide the arriving cohort from the receiving teacher.
  const current = [...d.active, ...d.upcoming]
  const rows = bucket === 'current' ? current : bucket === 'past' ? d.expired : []

  return (
    <div className="stack">
      <Link to="/" className="tiny" style={{ textDecoration: 'none' }}>&larr; My classes</Link>
      <div className="between">
        <h2 style={{ margin: 0 }}>Students</h2>
        <Link className="btn btn-quiet" to={`/class/${id}/add`}>Add</Link>
      </div>

      <div className="segments" role="tablist">
        <button role="tab" aria-selected={bucket === 'current'} onClick={() => setBucket('current')}>
          Current ({current.length})
        </button>
        <button role="tab" aria-selected={bucket === 'past'} onClick={() => setBucket('past')}>
          Past ({d.expired.length})
        </button>
        <button role="tab" aria-selected={bucket === 'left'} onClick={() => setBucket('left')}>
          Left ({d.terminated.length})
        </button>
      </div>

      {bucket === 'left' ? (
        !d.terminated.length ? (
          <Card><Empty tone="done" title="Nobody has left">
            No student has been withdrawn from this class.
          </Empty></Card>
        ) : (
          <Card pad={false}><ul className="list">
            {d.terminated.map(t => (
              <li key={t.id} className="between">
                <strong>{t.name}</strong>
                <span className="tiny">Left {shortDate(t.left_on)}</span>
              </li>
            ))}
          </ul></Card>
        )
      ) : !rows.length ? (
        <Card>
          {bucket === 'current' ? (
            <Empty title="No students yet"
                   action={<Link className="btn btn-primary" to={`/class/${id}/add`}>Add a student</Link>}>
              Nobody is enrolled in this class for the selected dates.
            </Empty>
          ) : (
            <Empty tone="none" title="Nothing here">
              No student's enrolment has ended within these dates.
            </Empty>
          )}
        </Card>
      ) : (
        <Card pad={false}><ul className="list">
          {rows.map(s => {
            const upcoming = d.upcoming.some(u => u.id === s.id)
            const missed = d.followups[s.id]
            return (
              <li key={s.id}>
                <Link to={`/class/${id}/student/${s.id}`}
                      style={{ textDecoration: 'none', color: 'inherit', display: 'block' }}>
                  <div className="between">
                    <div style={{ minWidth: 0 }}>
                      <div style={{ fontWeight: 600 }}>{s.name || `Student ${s.id}`}</div>
                      <div className="tiny">
                        {s.parent ? `${s.parent} · ` : ''}GR {s.gr_number}
                      </div>
                    </div>
                    <div className="row" style={{ gap: 6, flexWrap: 'wrap', justifyContent: 'flex-end' }}>
                      {missed > 0 && <Chip tone="danger">{missed} missed</Chip>}
                      {upcoming && <Chip tone="accent">From {shortDate(s.from)}</Chip>}
                      {s.transport && <Chip>Bus</Chip>}
                    </div>
                  </div>
                </Link>
              </li>
            )
          })}
        </ul></Card>
      )}
    </div>
  )
}
