import { useEffect, useMemo, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { shortDate } from '../lib/format'
import { Chip, Loading, Empty, Banner } from '../components/ui'
import { Avatar } from '../components/Avatar'

type Row = { id: number; gr_number: string | null; name: string; parent: string | null
             plan: string | null; from: string | null; to: string | null; transport: boolean
             has_photo: boolean }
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
  const [query, setQuery] = useState('')
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<Roster>(`/classes/${id}/roster/full`).then(setD).catch(e => setError(e.message)) }, [id])

  // Incoming students belong with the current roster, flagged with their start date —
  // filing them under "past" would hide the arriving cohort from the receiving teacher.
  const current = useMemo(() => d ? [...d.active, ...d.upcoming] : [], [d])
  const rows = bucket === 'current' ? current : bucket === 'past' ? (d?.expired ?? []) : []

  const shown = useMemo(() => {
    const q = query.trim().toLowerCase()
    if (!q) return rows
    return rows.filter(s =>
      s.name.toLowerCase().includes(q)
      || (s.gr_number ?? '').includes(q)
      || (s.parent ?? '').toLowerCase().includes(q))
  }, [rows, query])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={4} />

  const searchable = bucket !== 'left' && rows.length > 8

  return (
    <div className="stack" style={{ gap: 0 }}>
      <Link to="/" className="back">← My classes</Link>

      <div className="head head-row">
        <h1>Students</h1>
        <Link className="btn-text" to={`/class/${id}/add`}>Add student</Link>
      </div>

      <div className="segments" role="tablist">
        <button role="tab" aria-selected={bucket === 'current'} onClick={() => setBucket('current')}>
          Current {current.length}
        </button>
        <button role="tab" aria-selected={bucket === 'past'} onClick={() => setBucket('past')}>
          Past {d.expired.length}
        </button>
        <button role="tab" aria-selected={bucket === 'left'} onClick={() => setBucket('left')}>
          Left {d.terminated.length}
        </button>
      </div>

      {searchable && (
        <div className="searchbox" style={{ margin: '16px 0' }}>
          <input type="search" aria-label="Search students by name or GR number"
                 placeholder="Search name or GR number"
                 value={query} onChange={e => setQuery(e.target.value)} />
        </div>
      )}

      {bucket === 'left' ? (
        !d.terminated.length ? (
          <Empty tone="done" title="Nobody has left">
            No student has been withdrawn from this class.
          </Empty>
        ) : (
          <div className="rowlist" style={{ marginTop: 16 }}>
            {d.terminated.map(t => (
              <div className="srow" key={t.id}>
                <Avatar name={t.name} />
                <div className="body"><div className="name">{t.name}</div></div>
                <div className="end tiny">Left {shortDate(t.left_on)}</div>
              </div>
            ))}
          </div>
        )
      ) : !rows.length ? (
        bucket === 'current' ? (
          <Empty title="No students yet"
                 action={<Link className="btn btn-primary" to={`/class/${id}/add`}>Add a student</Link>}>
            Nobody is enrolled in this class for the selected dates.
          </Empty>
        ) : (
          <Empty tone="none" title="Nothing here">
            No student's enrolment has ended within these dates.
          </Empty>
        )
      ) : !shown.length ? (
        <Empty tone="none" title="No match">Nobody here matches “{query}”.</Empty>
      ) : (
        <div className="rowlist" style={{ marginTop: searchable ? 0 : 16 }}>
          {shown.map(s => {
            const upcoming = d.upcoming.some(u => u.id === s.id)
            const missed = d.followups[s.id]
            return (
              <Link className="srow" key={s.id} to={`/class/${id}/student/${s.id}`}
                    style={{ textDecoration: 'none', color: 'inherit' }}>
                <Avatar name={s.name} hasPhoto={s.has_photo}
                        src={`/classes/${id}/students/${s.id}/photo`} />
                <div className="body">
                  <div className="name">{s.name || `Student ${s.id}`}</div>
                  <div className="sub">
                    {s.parent ? `${s.parent} · ` : ''}<span className="num">GR {s.gr_number ?? '—'}</span>
                  </div>
                  {(missed > 0 || upcoming || s.transport) && (
                    <div className="row" style={{ gap: 6, flexWrap: 'wrap', marginTop: 8 }}>
                      {missed > 0 && <Chip tone="danger">{missed} missed</Chip>}
                      {upcoming && <Chip tone="accent">From {shortDate(s.from)}</Chip>}
                      {s.transport && <Chip>Bus</Chip>}
                    </div>
                  )}
                </div>
                <span className="chev" aria-hidden="true" style={{ color: 'var(--text-subtle)' }}>›</span>
              </Link>
            )
          })}
        </div>
      )}
    </div>
  )
}
