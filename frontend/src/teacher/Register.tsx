import { useEffect, useState, useMemo } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api, type SheetRow } from './api'
import { Banner, Loading, Empty, Toast } from '../components/ui'
import { initials } from '../lib/format'

type Sheet = { date: string; class: string; editable: boolean; students: SheetRow[] }
type Status = 'present' | 'absent' | 'late'
const STATES: Status[] = ['present', 'late', 'absent']

const weekday = (iso: string) =>
  new Date(iso + 'T00:00').toLocaleDateString(undefined, { weekday: 'long' })
const longDate = (iso: string) =>
  new Date(iso + 'T00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'long', year: 'numeric' })

/**
 * Marking the register — the thing teachers open the app for, usually standing up, on a
 * phone, with a class in front of them.
 *
 * Design consequences: three big targets per student rather than a dropdown; "everyone
 * present" first, because that is the common case and it turns thirty taps into one plus
 * corrections; a running tally so the teacher can see what is left without scrolling the
 * list; and a save button that is pinned, because the register is longer than a screen.
 */
export default function Register() {
  const { id } = useParams()
  const [sheet, setSheet] = useState<Sheet | null>(null)
  const [marks, setMarks] = useState<Record<number, Status>>({})
  const [date, setDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [saved, setSaved] = useState<string | null>(null)
  const [query, setQuery] = useState('')

  useEffect(() => {
    setSheet(null); setError(null)
    api<Sheet>(`/classes/${id}/attendance?date=${date}`)
      .then(s => {
        setSheet(s)
        // Start from what is already recorded, so reopening a saved register shows it
        // rather than a blank slate a teacher might mark over.
        const existing: Record<number, Status> = {}
        s.students.forEach(r => { if (r.status) existing[r.id] = r.status })
        setMarks(existing)
      })
      .catch(e => setError(e.message))
  }, [id, date])

  const shown = useMemo(() => {
    if (!sheet) return []
    const q = query.trim().toLowerCase()
    return q
      ? sheet.students.filter(s =>
          s.name.toLowerCase().includes(q) || (s.gr_number ?? '').includes(q))
      : sheet.students
  }, [sheet, query])

  const total = sheet?.students.length ?? 0
  const count = (st: Status) => Object.values(marks).filter(v => v === st).length
  const done = Object.keys(marks).length

  async function save() {
    setBusy(true); setError(null)
    try {
      const r = await api<{ saved: number }>(`/classes/${id}/attendance`, {
        method: 'POST', body: JSON.stringify({ date, marks }),
      })
      setSaved(`Register saved for ${r.saved} student${r.saved === 1 ? '' : 's'}`)
    } catch (e: any) {
      setError(e.message)
    } finally { setBusy(false) }
  }

  if (!sheet && !error) return <Loading rows={4} />

  return (
    <div className="stack" style={{ gap: 0 }}>
      <Link to="/" className="back">← My classes</Link>

      <div className="head">
        <h1>{weekday(date)} register</h1>
        <p>{sheet?.class || 'This class'} · {longDate(date)}</p>
      </div>

      {error && <Banner tone="danger">{error}</Banner>}

      {/* The tally is above the list on purpose: a teacher checking whether they are
          finished should not have to scroll thirty rows to find out. */}
      <div className="tally">
        <div className="n-present"><b className="num">{count('present')}</b><span>Present</span></div>
        <div className="n-late"><b className="num">{count('late')}</b><span>Late</span></div>
        <div className="n-absent"><b className="num">{count('absent')}</b><span>Absent</span></div>
        <div className="n-unmarked"><b className="num">{total - done}</b><span>Not marked</span></div>
      </div>

      <div className="row" style={{ margin: '14px 0 4px' }}>
        <button className="btn btn-quiet" style={{ flex: 1 }}
                onClick={() => setMarks(Object.fromEntries(sheet!.students.map(s => [s.id, 'present'])))}>
          Everyone present
        </button>
        <button className="btn btn-quiet" style={{ flex: 1 }}
                onClick={() => setMarks({})} disabled={!done}>
          Clear marks
        </button>
      </div>

      <div className="field" style={{ marginTop: 14 }}>
        <label htmlFor="d">Register date</label>
        <input id="d" type="date" value={date} max={new Date().toISOString().slice(0, 10)}
               onChange={e => setDate(e.target.value)} />
      </div>

      {total > 8 && (
        <div className="searchbox" style={{ marginBottom: 16 }}>
          <input type="search" placeholder="Search name or GR number"
                 value={query} onChange={e => setQuery(e.target.value)} />
        </div>
      )}

      {!total ? (
        <Empty title="Nobody to mark"
               action={<Link className="btn btn-primary" to={`/class/${id}/students`}>Manage students</Link>}>
          No student is enrolled in this class on this date. Check the date above, or add
          students to the class.
        </Empty>
      ) : !shown.length ? (
        <Empty tone="none" title="No match">
          Nobody in this class matches “{query}”.
        </Empty>
      ) : (
        <div className="rowlist">
          {shown.map(s => {
            const st = marks[s.id]
            return (
              <div className="srow" key={s.id}>
                {/* The disc carries the mark, so a teacher scanning back up the list can
                    see who is done without reading three buttons per row. */}
                <div className={`disc${st ? ` disc-${st}` : ''}`}>
                  {st ? st[0].toUpperCase() : initials(s.name || '?')}
                </div>
                <div className="body">
                  <div className="name">{s.name || `Student ${s.id}`}</div>
                  <div className="sub num">GR {s.gr_number ?? '—'}</div>
                  <div className="marks">
                    {STATES.map(v => (
                      <button key={v} className={`mark mark-${v}`}
                              aria-pressed={st === v}
                              aria-label={`${s.name}: ${v}`}
                              onClick={() => setMarks(m => ({ ...m, [s.id]: v }))}>
                        {v[0].toUpperCase() + v.slice(1)}
                      </button>
                    ))}
                  </div>
                </div>
              </div>
            )
          })}
        </div>
      )}

      {total > 0 && (
        <div className="actionbar">
          <span className="hint num">
            {done === total ? 'All marked' : `${total - done} of ${total} still to mark`}
          </span>
          <button className="btn btn-primary" onClick={save} disabled={busy || !done}>
            {busy ? 'Saving…' : 'Save register'}
          </button>
        </div>
      )}

      <Toast show={!!saved} onDone={() => setSaved(null)}>{saved}</Toast>
    </div>
  )
}
