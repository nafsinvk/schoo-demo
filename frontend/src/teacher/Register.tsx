import { useEffect, useState, useMemo } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api, type SheetRow } from './api'
import { Card, Banner, Loading, Empty } from '../components/ui'

type Sheet = { date: string; editable: boolean; students: SheetRow[] }
type Status = 'present' | 'absent' | 'late'

/**
 * Marking the register — the thing teachers open the app for, usually standing up, on a
 * phone, with a class in front of them.
 *
 * Design consequences: three big targets per student rather than a dropdown; "all
 * present" first, because that is the common case and it turns thirty taps into one plus
 * corrections; and the save button carries a count, so a teacher can see at a glance
 * whether they have finished before dismissing the screen.
 */
export default function Register() {
  const { id } = useParams()
  const [sheet, setSheet] = useState<Sheet | null>(null)
  const [marks, setMarks] = useState<Record<number, Status>>({})
  const [date, setDate] = useState(() => new Date().toISOString().slice(0, 10))
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)
  const [query, setQuery] = useState('')

  useEffect(() => {
    setSheet(null); setNote(null)
    api<Sheet>(`/classes/${id}/attendance?date=${date}`)
      .then(s => {
        setSheet(s)
        // Start from what is already recorded, so reopening a saved register shows it
        // rather than a blank slate a teacher might mark over.
        const existing: Record<number, Status> = {}
        s.students.forEach(r => { if (r.status) existing[r.id] = r.status })
        setMarks(existing)
      })
      .catch(e => setNote({ tone: 'danger', text: e.message }))
  }, [id, date])

  const shown = useMemo(() => {
    if (!sheet) return []
    const q = query.trim().toLowerCase()
    return q ? sheet.students.filter(s => s.name.toLowerCase().includes(q)) : sheet.students
  }, [sheet, query])

  const done = Object.keys(marks).length
  const total = sheet?.students.length ?? 0

  async function save() {
    setBusy(true); setNote(null)
    try {
      const r = await api<{ saved: number }>(`/classes/${id}/attendance`, {
        method: 'POST', body: JSON.stringify({ date, marks }),
      })
      setNote({ tone: 'ok', text: `Saved for ${r.saved} student${r.saved === 1 ? '' : 's'}.` })
    } catch (e: any) {
      setNote({ tone: 'danger', text: e.message })
    } finally { setBusy(false) }
  }

  if (!sheet && !note) return <Loading rows={4} />

  return (
    <div className="stack">
      <Link to="/" className="tiny" style={{ textDecoration: 'none' }}>&larr; My classes</Link>

      {note && <Banner tone={note.tone}>{note.text}</Banner>}

      <Card>
        <div className="stack">
          <div className="field">
            <label htmlFor="d">Date</label>
            <input id="d" type="date" value={date} max={new Date().toISOString().slice(0, 10)}
                   onChange={e => setDate(e.target.value)} />
          </div>
          <button className="btn btn-quiet"
                  onClick={() => setMarks(Object.fromEntries(sheet!.students.map(s => [s.id, 'present'])))}>
            Mark everyone present
          </button>
        </div>
      </Card>

      {total > 8 && (
        <div className="field">
          <input placeholder="Find a student…" value={query} onChange={e => setQuery(e.target.value)} />
        </div>
      )}

      {!total ? (
        <Card><Empty title="Nobody to mark"
                     action={<Link className="btn btn-primary" to={`/class/${id}/students`}>Manage students</Link>}>
          No student is enrolled in this class on this date. Check the date above, or add
          students to the class.
        </Empty></Card>
      ) : (
        <div className="stack" style={{ gap: 8 }}>
          {shown.map(s => (
            <Card key={s.id} pad={false}>
              <div className="card-pad" style={{ paddingBottom: 10 }}>
                <strong>{s.name || `Student ${s.id}`}</strong>
                <div className="tiny">GR {s.gr_number}</div>
              </div>
              <div className="marks">
                {(['present', 'late', 'absent'] as Status[]).map(st => (
                  <button key={st}
                          className={`mark mark-${st}`}
                          aria-pressed={marks[s.id] === st}
                          onClick={() => setMarks(m => ({ ...m, [s.id]: st }))}>
                    {st[0].toUpperCase() + st.slice(1)}
                  </button>
                ))}
              </div>
            </Card>
          ))}
        </div>
      )}

      {/* Sticky, because the register is longer than a screen and a teacher should never
          have to scroll to the bottom to find out how to save. */}
      {total > 0 && (
        <div className="save-bar">
          <span className="tiny num">{done} of {total} marked</span>
          <button className="btn btn-primary" onClick={save} disabled={busy || !done}>
            {busy ? 'Saving…' : 'Save attendance'}
          </button>
        </div>
      )}
    </div>
  )
}
