import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Klass } from './api'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'
import { Rail, RailCard, RailStat } from '../components/Rail'

export default function Classes() {
  const [d, setD] = useState<{ classes: Klass[]; date: string } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<any>('/classes').then(setD).catch(e => setError(e.message)) }, [])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={3} />
  if (!d.classes.length) return (
    <Empty title="No classes assigned">
      You have not been assigned to a class yet. The office can add you to one, and it will
      appear here straight away.
    </Empty>
  )

  // Everything here is summed from the same /classes payload the cards render, so the
  // rail can never disagree with the grid beside it.
  //
  // Only classes with somebody in them count. The API deliberately never reports an empty
  // class as fully marked, so including one would put a target in the rail that the
  // teacher can never reach — 2/3 for a day where there is genuinely nothing left to do.
  const live = d.classes.filter(c => c.students > 0)
  const done = live.filter(c => c.fully_marked).length
  const students = live.reduce((t, c) => t + c.students, 0)
  const marked = live.reduce((t, c) => t + c.marked_today, 0)
  const followups = d.classes.reduce((t, c) => t + c.followup_count, 0)
  const pending = live.filter(c => !c.fully_marked)

  return (
    <div className="with-rail">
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

      <Rail>
        <RailCard title="Today">
          {live.length === 0 ? (
            <p className="tiny" style={{ margin: 0 }}>
              None of your classes has a student in it yet.
            </p>
          ) : (
            <RailStat
              label="Registers taken"
              value={`${done}/${live.length}`}
              bar={{
                pct: (done / live.length) * 100,
                tone: done === live.length ? 'ok' : done ? 'warn' : 'danger',
              }}
              sub={`${marked} of ${students} students marked`}
            />
          )}

          {/* The list only appears while there is something to act on, so a finished
              day ends with a clear statement rather than an empty container. */}
          {pending.length > 0 ? (
            <ul className="rail-list">
              {pending.map(c => (
                <li key={c.id}>
                  <span>{c.name}</span>
                  <Link className="tiny" to={`/class/${c.id}/register`}>Take it</Link>
                </li>
              ))}
            </ul>
          ) : (
            <p className="tiny" style={{ margin: 0 }}>Every register is in. Nothing left today.</p>
          )}
        </RailCard>

        <RailCard title="Needs attention">
          {followups > 0 ? (
            <RailStat
              label="Students to follow up"
              value={followups}
              sub="Absent enough days to be worth a call home"
            />
          ) : (
            <p className="tiny" style={{ margin: 0 }}>
              No one has missed enough days to need a call.
            </p>
          )}
        </RailCard>
      </Rail>
    </div>
  )
}
