import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Klass } from './api'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'

export default function Classes() {
  const [d, setD] = useState<{ classes: Klass[]; date: string } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<any>('/classes').then(setD).catch(e => setError(e.message)) }, [])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={3} />
  if (!d.classes.length) return <Empty>You are not assigned to any classes yet.</Empty>

  return (
    <div className="stack">
      <h2>My classes</h2>
      <div className="grid">
        {d.classes.map(c => (
          <Card key={c.id}>
            <div className="stack">
              <div>
                <h3>{c.name}</h3>
                <p className="tiny" style={{ margin: '2px 0 0' }}>
                  {c.students} student{c.students === 1 ? '' : 's'}
                </p>
              </div>

              <div className="row" style={{ flexWrap: 'wrap', gap: 8 }}>
                {c.fully_marked
                  ? <Chip tone="ok">Register done</Chip>
                  : <Chip tone="warn">{c.marked_today
                      ? `${c.marked_today} of ${c.students} marked`
                      : 'Not taken today'}</Chip>}
                {c.followup_count > 0 && (
                  <Chip tone="danger">{c.followup_count} to follow up</Chip>
                )}
              </div>

              {/* Taking the register is the reason the app exists, so it is the one
                  full-width button and everything else is secondary. */}
              <Link className="btn btn-primary btn-block" to={`/class/${c.id}/register`}>
                {c.marked_today ? 'Update register' : 'Take register'}
              </Link>

              <div className="actions">
                <Link className="btn btn-quiet" to={`/class/${c.id}/students`}>Students</Link>
                <Link className="btn btn-quiet" to={`/class/${c.id}/records`}>Records</Link>
                <Link className="btn btn-quiet" to={`/class/${c.id}/followups`}>Follow-ups</Link>
                <Link className="btn btn-quiet" to={`/class/${c.id}/fees`}>Fees</Link>
                <Link className="btn btn-quiet" to={`/class/${c.id}/promote`}>Promote</Link>
              </div>
            </div>
          </Card>
        ))}
      </div>
    </div>
  )
}
