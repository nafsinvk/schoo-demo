import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api } from './api'
import { Card, Loading, Empty, Banner } from '../components/ui'

/** Class attendance over a date range, with the register-day totals and a PDF. */
export default function Records() {
  const { id } = useParams()
  const [from, setFrom] = useState(() => new Date(Date.now() - 30 * 864e5).toISOString().slice(0, 10))
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10))
  const [d, setD] = useState<any>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    setD(null)
    api<any>(`/classes/${id}/records?from=${from}&to=${to}`).then(setD).catch(e => setError(e.message))
  }, [id, from, to])

  return (
    <div className="stack">
      <Link to="/" className="tiny" style={{ textDecoration: 'none' }}>&larr; My classes</Link>
      <h2>Attendance records</h2>
      {error && <Banner>{error}</Banner>}

      <Card>
        <div className="stack">
          <div className="field"><label htmlFor="f">From</label>
            <input id="f" type="date" value={from} onChange={e => setFrom(e.target.value)} /></div>
          <div className="field"><label htmlFor="t">To</label>
            <input id="t" type="date" value={to} onChange={e => setTo(e.target.value)} /></div>
          <a className="btn btn-quiet" target="_blank" rel="noreferrer"
             href={`/teacher/attendance-view/${id}/pdf?start_date=${from}&end_date=${to}`}>
            Download PDF
          </a>
        </div>
      </Card>

      {!d ? <Loading rows={3} /> : !d.records?.length ? (
        <Card><Empty tone="none" title="Nothing in this period">
          No register was taken between these dates. Try widening the range.
        </Empty></Card>
      ) : (
        <Card pad={false}>
          <div className="scroll-x">
            <table className="rec">
              <thead>
                <tr><th>Student</th><th>Present</th><th>Late</th><th>Absent</th><th>Rate</th></tr>
              </thead>
              <tbody>
                {d.records.map((r: any) => (
                  <tr key={r.student_id}>
                    <td>
                      <div style={{ fontWeight: 600 }}>{r.name || `Student ${r.student_id}`}</div>
                      <div className="tiny">GR {r.gr_number}</div>
                    </td>
                    <td className="num">{r.present}</td>
                    <td className="num">{r.late}</td>
                    <td className="num">{r.absent}</td>
                    <td className="num">{r.rate === null ? '—' : `${r.rate}%`}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      )}
    </div>
  )
}
