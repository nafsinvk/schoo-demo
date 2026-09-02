import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Klass } from './api'
import { Loading, Empty, Banner } from '../components/ui'
import { Rail, RailCard, RailStat } from '../components/Rail'
import { money, sentenceCase, timeOfDay, weekday, recentDay, dayShortMonth,
         MONTHS, DAYS_SHORT } from '../lib/format'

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

/** "7:45am–1:30pm, Sun to Thu" — when the class actually meets. */
function meets(c: Klass): string | null {
  if (!c.starts || !c.ends) return null

  const half = (h: number) => (h < 12 ? 'am' : 'pm')
  const hhmm = (s: string) => {
    const [h, m] = s.split(':').map(Number)
    return { h, text: `${h % 12 || 12}:${String(m).padStart(2, '0')}` }
  }
  const a = hhmm(c.starts)
  const b = hhmm(c.ends)
  // Both halves only when the day straddles noon. "7:45–1:30pm" reads as an afternoon
  // that starts at quarter to eight, which is not what it means.
  const time = half(a.h) === half(b.h)
    ? `${a.text}–${b.text}${half(b.h)}`
    : `${a.text}${half(a.h)}–${b.text}${half(b.h)}`

  // The schema counts 1 = Monday through 7 = Sunday; DAYS_SHORT is Sunday-first, which is
  // also the order the week is read in, so sort by that index rather than the raw column.
  const idx = (c.days ?? []).map(d => d % 7).sort((x, y) => x - y)
  if (!idx.length) return time

  const names = idx.map(i => DAYS_SHORT[i])
  // A range only when the days genuinely run consecutively — otherwise "Sun to Sat" would
  // hide the fact that Thursday is missing.
  const consecutive = idx.every((v, i) => i === 0 || v === idx[i - 1] + 1)
  const when = consecutive && names.length > 2
    ? `${names[0]} to ${names[names.length - 1]}`
    : names.length > 1
      ? `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}`
      : names[0]

  return `${time}, ${when}`
}

export default function Classes() {
  const [d, setD] = useState<{ classes: Klass[]; date: string } | null>(null)
  const [error, setError] = useState<string | null>(null)

  const [fees, setFees] = useState<Record<number, number>>({})

  useEffect(() => { api<any>('/classes').then(setD).catch(e => setError(e.message)) }, [])

  /* Outstanding fees are fetched per class after the screen is already on the page.
     The figure is one fee-engine call per student — /classes answers in 14ms and one
     class's fee list takes about a second — so folding it into the first payload would
     make the most-loaded screen in the app unusable. This way the page paints
     immediately and each Fees row fills in when its own total arrives. */
  useEffect(() => {
    if (!d) return
    let dead = false
    d.classes.filter(c => c.students > 0).forEach(c => {
      api<{ total: number }>(`/classes/${c.id}/pending`)
        .then(r => { if (!dead) setFees(f => ({ ...f, [c.id]: r.total })) })
        .catch(() => { /* a missing total just leaves the cell empty */ })
    })
    return () => { dead = true }
  }, [d])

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
                  {c.fully_marked ? "Edit today's register" : 'Take register'}
                </Link>
              )}

              <div className="rowlist">
                <LinkRow to={`/class/${c.id}/students`} name="Students"
                         value={`${c.students} current`} />
                <LinkRow to={`/class/${c.id}/records`} name="Records"
                         value={c.last_taken ? `Last taken ${recentDay(c.last_taken)}` : undefined} />
                <LinkRow to={`/class/${c.id}/followups`} name="Follow-ups"
                         value={c.followup_count ? `${c.followup_count} waiting` : 'None waiting'}
                         flag={c.followup_count > 0} />
                {/* Empty until its own request lands — an empty cell rather than a
                    placeholder, so nothing on screen is ever a guess. */}
                <LinkRow to={`/class/${c.id}/fees`} name="Fees"
                         value={fees[c.id] ? `${money(fees[c.id])} due` : undefined}
                         flag={!!fees[c.id]} />
                <LinkRow to={`/class/${c.id}/promote`} name="Promote"
                         value={c.term_ends ? `Ends ${dayShortMonth(c.term_ends)}` : undefined} />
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
