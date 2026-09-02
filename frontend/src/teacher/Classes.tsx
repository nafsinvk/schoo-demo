import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Klass } from './api'
import { Loading, Empty, Banner } from '../components/ui'
import { Rail, RailCard, RailStat } from '../components/Rail'
import { sentenceCase, timeOfDay, weekday, MONTHS, DAYS_SHORT } from '../lib/format'

/** A row that navigates and carries its own current value. */
const LinkRow = ({ to, name, value, flag }: {
  to: string; name: string; value?: string; flag?: boolean
}) => (
  <Link className="linkrow" to={to}>
    <span className="name">{name}</span>
    {/* Always rendered, even empty: .val carries the margin-left:auto that pushes the
        chevron to the right edge. */}
    <span className={`val num${flag ? ' flag' : ''}`}>{value ?? ''}</span>
    <span className="chev" aria-hidden="true">›</span>
  </Link>
)

/** "7:30–10:00, Mon and Wed" — when the class actually meets. */
function meets(c: Klass): string | null {
  if (!c.starts || !c.ends) return null
  const t = (s: string) => {
    const [h, m] = s.split(':').map(Number)
    return `${h % 12 || 12}:${String(m).padStart(2, '0')}`
  }
  // The schema counts 1 = Monday through 7 = Sunday.
  const names = (c.days ?? []).map(d => DAYS_SHORT[d % 7])
  const when = names.length === 0 ? ''
    : names.length === 1 ? names[0]
    : `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}`
  return `${t(c.starts)}–${t(c.ends)}${when ? `, ${when}` : ''}`
}

export default function Classes() {
  const [d, setD] = useState<{ classes: Klass[]; date: string } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<any>('/classes').then(setD).catch(e => setError(e.message)) }, [])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={3} />
  if (!d.classes.length) return (
    <Empty title="No classes assigned">
      You have not been assigned to a class yet. The office can add you to one, and it
      will appear here straight away.
    </Empty>
  )

  // Only classes with somebody in them count. The API deliberately never reports an empty
  // class as fully marked, so including one would put a target in the rail the teacher
  // can never reach.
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
        {/* Today, stated plainly. A register is a record of one day. */}
        <div className="hero">
          <div className="figure">
            <span className="label">{weekday(d.date)}</span>
            <span className="value">{today.getDate()} {MONTHS[today.getMonth()]}</span>
          </div>
        </div>

        {d.classes.map(c => {
          const when = meets(c)
          const taken = timeOfDay(c.marked_at)
          return (
            <section key={c.id} className="classblock">
              <h2>{sentenceCase(c.name)}</h2>
              <p className="meta">
                <span className="num">{c.students}</span> student{c.students === 1 ? '' : 's'}
                {when && <> · <span className="num">{when}</span></>}
              </p>

              {c.students === 0 ? (
                <div className="status">
                  <span className="dot" />
                  <span>Nobody is enrolled in this class yet.</span>
                </div>
              ) : (
                <div className={`status${c.fully_marked ? ' status-done' : ''}`}>
                  <span className="dot" />
                  <span>
                    {c.fully_marked
                      ? taken ? `Register taken at ${taken}` : 'Register taken for today'
                      : c.marked_today
                        ? `${c.marked_today} of ${c.students} marked so far`
                        : 'Register not taken yet today'}
                  </span>
                </div>
              )}

              {/* Taking the register is the reason the app exists, so it is the one
                  filled button on the screen and everything else is a row. */}
              {c.students > 0 && (
                <Link className="btn btn-primary btn-block" to={`/class/${c.id}/register`}>
                  {c.marked_today ? 'Update register' : 'Take register'}
                </Link>
              )}

              <div className="rowlist">
                <LinkRow to={`/class/${c.id}/students`} name="Students"
                         value={`${c.students} current`} />
                <LinkRow to={`/class/${c.id}/records`} name="Records" />
                <LinkRow to={`/class/${c.id}/followups`} name="Follow-ups"
                         value={c.followup_count ? `${c.followup_count} waiting` : 'None waiting'}
                         flag={c.followup_count > 0} />
                {/* No figure on this row, deliberately. The outstanding total is one
                    PendingService call per student: /classes answers in 11ms, and one
                    class's fee list takes 1.02s. Putting the figure here would make the
                    most-loaded screen in the app roughly 250x slower. It needs a stored
                    balance or a set-based rewrite, not a loop — see the note in the
                    handover. */}
                <LinkRow to={`/class/${c.id}/fees`} name="Fees" />
                <LinkRow to={`/class/${c.id}/promote`} name="Promote" />
              </div>
            </section>
          )
        })}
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

          {pending.length > 0 ? (
            <ul className="rail-list">
              {pending.map(c => (
                <li key={c.id}>
                  <span>{sentenceCase(c.name)}</span>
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
            <RailStat label="Students to follow up" value={followups}
                      sub="Absent enough days to be worth a call home" />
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
