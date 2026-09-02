import { useEffect, useMemo, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { Loading, Empty, Banner } from '../components/ui'
import { isWeekend, MONTHS, DAYS_SHORT } from '../lib/format'

type Mark = { date: string; status: string }
type Rec = {
  student_id: number; name: string; gr_number: string | null
  present: number; absent: number; late: number; total: number; rate: number | null
  marks: Mark[]
}

/** One day of the class's history, folded across every student marked that day. */
type Day = { taken: boolean; complete: boolean }

const MONTH = (y: number, m: number) => `${MONTHS[m]} ${y}`

/**
 * Class attendance over a date range.
 *
 * The calendar is the point. A table of four numeric columns per student answers "how
 * many" but not "which days", and on a phone it wraps every name onto two lines. The
 * shape of a month — which days are solid, where the gaps fall — is what a teacher
 * actually reads, and the per-student bars underneath answer the rest.
 */
export default function Records() {
  const { id } = useParams()
  const [from, setFrom] = useState(() => new Date(Date.now() - 30 * 864e5).toISOString().slice(0, 10))
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10))
  const [d, setD] = useState<{ records: Rec[]; weekend: number[] } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    setD(null); setError(null)
    api<any>(`/classes/${id}/records?from=${from}&to=${to}`).then(setD).catch(e => setError(e.message))
  }, [id, from, to])

  /* Fold every student's marks into one entry per calendar day. A day is "complete" only
     if nobody was absent — that is the distinction worth seeing at a glance. */
  const days = useMemo(() => {
    const map = new Map<string, Day>()
    d?.records.forEach(r => r.marks.forEach(m => {
      const day = map.get(m.date) ?? { taken: true, complete: true }
      if (m.status === 'absent') day.complete = false
      map.set(m.date, day)
    }))
    return map
  }, [d])

  /* The months the range actually touches, each as a grid starting on the right weekday. */
  const months = useMemo(() => {
    if (!days.size) return []
    const keys = [...days.keys()].sort()
    const out: { key: string; label: string; taken: number; cells: (string | null)[] }[] = []
    const start = new Date(keys[0] + 'T00:00'), end = new Date(keys[keys.length - 1] + 'T00:00')
    const cur = new Date(start.getFullYear(), start.getMonth(), 1)

    while (cur <= end) {
      const y = cur.getFullYear(), m = cur.getMonth()
      const first = new Date(y, m, 1).getDay()
      const len = new Date(y, m + 1, 0).getDate()
      const cells: (string | null)[] = Array(first).fill(null)
      let taken = 0
      for (let n = 1; n <= len; n++) {
        const iso = `${y}-${String(m + 1).padStart(2, '0')}-${String(n).padStart(2, '0')}`
        if (days.has(iso)) taken++
        cells.push(iso)
      }
      out.push({ key: `${y}-${m}`, label: MONTH(y, m), taken, cells })
      cur.setMonth(m + 1)
    }
    return out
  }, [days])

  const today = new Date().toISOString().slice(0, 10)
  const sessions = days.size
  // Falls back to Friday/Saturday only if the API did not send the setting.
  const weekend = d?.weekend ?? [5, 6]

  return (
    <div className="stack has-actionbar" style={{ gap: 0 }}>
      <Link to="/" className="back">← My classes</Link>
      <div className="head">
        <h1>Records</h1>
        <p>Every register taken for this class.</p>
      </div>

      {error && <Banner>{error}</Banner>}

      <div className="two">
        <div className="field"><label htmlFor="f">From</label>
          <input id="f" type="date" value={from} max={to} onChange={e => setFrom(e.target.value)} /></div>
        <div className="field"><label htmlFor="t">To</label>
          <input id="t" type="date" value={to} min={from} max={today} onChange={e => setTo(e.target.value)} /></div>
      </div>

      {!d ? <Loading rows={3} /> : !d.records?.length ? (
        <Empty tone="none" title="Nothing in this period"
               action={<button className="btn btn-quiet"
                         onClick={() => setFrom(new Date(Date.now() - 180 * 864e5).toISOString().slice(0, 10))}>
                         Widen to six months
                       </button>}>
          No register was taken between these dates.
        </Empty>
      ) : (
        <>
          {months.map(mo => (
            <div key={mo.key} style={{ margin: '6px 0 18px' }}>
              <div className="tiny" style={{ marginBottom: 9 }}>
                {mo.label} · {mo.taken} register{mo.taken === 1 ? '' : 's'} taken
              </div>
              {/* Sunday first, because the teaching week is Sunday to Thursday. */}
              <div className="calgrid" role="grid" aria-label={mo.label}>
                {DAYS_SHORT.map(d => (
                  <span key={d} className="calhead" aria-hidden="true">{d[0]}</span>
                ))}
                {mo.cells.map((iso, i) => {
                  if (!iso) return <span key={`p${i}`} className="cell off" />
                  // No register is expected at the weekend, so the cell is left empty
                  // rather than shown as a day nobody turned up. Which days those are is
                  // the school's setting, not a constant.
                  if (isWeekend(new Date(iso + 'T00:00').getDay(), weekend))
                    return <span key={iso} className="cell weekend" aria-hidden="true" />
                  const day = days.get(iso)
                  /* A day in this month with no register keeps the default sunken cell —
                     which is what the legend promises. `off` is only for the blanks
                     before the first of the month; using it here made every non-teaching
                     day transparent and the legend a lie. */
                  const cls = !day ? '' : day.complete ? 'full' : 'part'
                  return (
                    <span key={iso}
                          className={`cell${cls ? ` ${cls}` : ''}${iso === today ? ' today' : ''}`}
                          title={`${iso}${day ? (day.complete ? ' · full attendance' : ' · someone missing') : ' · no register'}`}>
                      {Number(iso.slice(8))}
                    </span>
                  )
                })}
              </div>
            </div>
          ))}

          <div className="legend">
            <span><i style={{ background: 'var(--blue-600)' }} />Full attendance</span>
            <span><i style={{ background: 'var(--blue-100)' }} />Someone missing</span>
            <span><i style={{ background: 'var(--canvas)' }} />No register</span>
            <span><i style={{ background: 'transparent', boxShadow: 'inset 0 0 0 1px var(--line)' }} />Weekend</span>
          </div>

          <div style={{ marginTop: 26 }}>
            <h3 style={{ marginBottom: 3 }}>Attendance in this range</h3>
            <div className="tiny" style={{ marginBottom: 12 }}>
              Out of {sessions} session{sessions === 1 ? '' : 's'}
            </div>
            {d.records.map(r => (
              <div key={r.student_id} className={`sumbar${(r.rate ?? 100) < 75 ? ' low' : ''}`}>
                <div className="t">
                  <span>{r.name || `Student ${r.student_id}`}</span>
                  <span className="pct">{r.rate === null ? '—' : `${r.rate}%`}</span>
                </div>
                <div className="track" role="img"
                     aria-label={`${r.present} present, ${r.late} late, ${r.absent} absent of ${r.total}`}>
                  <span className="fill" style={{ width: `${r.rate ?? 0}%` }} />
                </div>
              </div>
            ))}
          </div>

          <div className="actionbar">
            <span className="hint num">
              {sessions} session{sessions === 1 ? '' : 's'} · {d.records.length} student{d.records.length === 1 ? '' : 's'}
            </span>
            <a className="btn btn-quiet" target="_blank" rel="noreferrer"
               href={`/teacher/attendance-view/${id}/pdf?start_date=${from}&end_date=${to}`}>
              Download PDF
            </a>
          </div>
        </>
      )}
    </div>
  )
}
