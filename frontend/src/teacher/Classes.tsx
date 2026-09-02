import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Klass } from './api'
import { Loading, Empty, Banner } from '../components/ui'
import { Rail, RailCard, RailStat } from '../components/Rail'

/** A row that navigates and carries its own current value. */
const LinkRow = ({ to, name, value, flag }: {
  to: string; name: string; value?: string; flag?: boolean
}) => (
  <Link className="linkrow" to={to}>
    <span className="name">{name}</span>
    {/* Always rendered, even with nothing in it: .val carries the margin-left:auto that
        pushes the chevron to the right edge, so omitting it leaves the chevron glued to
        the label. */}
    <span className={`val num${flag ? ' flag' : ''}`}>{value ?? ''}</span>
    <span className="chev" aria-hidden="true">›</span>
  </Link>
)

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

  // Only classes with somebody in them count. The API deliberately never reports an empty
  // class as fully marked, so including one would put a target in the rail that the
  // teacher can never reach — 2/3 for a day where there is genuinely nothing left to do.
  const live = d.classes.filter(c => c.students > 0)
  const done = live.filter(c => c.fully_marked).length
  const students = live.reduce((t, c) => t + c.students, 0)
  const marked = live.reduce((t, c) => t + c.marked_today, 0)
  const followups = d.classes.reduce((t, c) => t + c.followup_count, 0)
  const pending = live.filter(c => !c.fully_marked)

  const today = new Date(d.date + 'T00:00')

  return (
    <div className="with-rail">
      <div>
        {/* The date, stated plainly. A register is a record of one day and a teacher
            back-dating one needs to see which day they are looking at. */}
        <div className="hero">
          <div className="figure">
            <span className="label">{today.toLocaleDateString(undefined, { weekday: 'long' })}</span>
            <span className="value">
              {today.toLocaleDateString(undefined, { day: 'numeric', month: 'long' })}
            </span>
          </div>
        </div>

        {d.classes.map(c => (
          <section key={c.id} style={{ marginTop: 'var(--sp-5)' }}>
            <h2 style={{ marginBottom: 3 }}>{c.name}</h2>
            <p className="muted" style={{ margin: '0 0 var(--sp-4)' }}>
              {c.students} student{c.students === 1 ? '' : 's'}
            </p>

            {c.students === 0 ? (
              <div className="status">
                <span className="dot" />
                <span>Nobody is enrolled in this class yet.</span>
              </div>
            ) : (
              <div className={`status${c.fully_marked ? ' status-done' : ''}`}>
                <span className="dot" />
                <span>{c.fully_marked
                  ? 'Register taken for today'
                  : c.marked_today
                    ? `${c.marked_today} of ${c.students} marked so far`
                    : 'Register not taken yet today'}</span>
              </div>
            )}

            {/* Taking the register is the reason the app exists, so it is the one filled
                button on the screen and everything else is a row. */}
            {c.students > 0 && (
              <Link className="btn btn-primary btn-block" style={{ marginTop: 14 }}
                    to={`/class/${c.id}/register`}>
                {c.marked_today ? 'Update register' : 'Take register'}
              </Link>
            )}

            <div style={{ marginTop: 22, borderTop: '1px solid var(--border-soft)' }}>
              <LinkRow to={`/class/${c.id}/students`} name="Students"
                       value={`${c.students} current`} />
              <LinkRow to={`/class/${c.id}/records`} name="Records" />
              <LinkRow to={`/class/${c.id}/followups`} name="Follow-ups"
                       value={c.followup_count ? `${c.followup_count} waiting` : 'None waiting'}
                       flag={c.followup_count > 0} />
              <LinkRow to={`/class/${c.id}/fees`} name="Fees" />
              <LinkRow to={`/class/${c.id}/promote`} name="Promote to next term" />
            </div>
          </section>
        ))}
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
