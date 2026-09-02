import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Child } from '../lib/api'
import { money, sentenceCase } from '../lib/format'
import { Card, Chip, Loading, Empty, AttendanceBar, Banner } from '../components/ui'
import { Avatar } from '../components/Avatar'
import { Rail, RailCard, RailStat } from '../components/Rail'

type Payload = { children: Child[]; total_due: number; currency: string }

export default function Home() {
  const [data, setData] = useState<Payload | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    api<Payload>('/children').then(setData).catch(e => setError(e.message))
  }, [])

  if (error) return <Banner>{error}</Banner>
  if (!data) return <Loading rows={3} />
  if (!data.children.length) {
    return (
      <Empty title="No children linked yet">
        Your account is set up, but no child is attached to it. The school office can link
        them for you.
      </Empty>
    )
  }

  // Attendance summed across every child, so a parent with three of them gets one
  // number to react to rather than three to compare. Children with nothing recorded
  // contribute nothing rather than counting as a zero and dragging the figure down.
  const seen = data.children.reduce((t, c) => t + c.attendance.total, 0)
  const here = data.children.reduce((t, c) => t + c.attendance.present + c.attendance.late, 0)
  const rate = seen ? Math.round((here / seen) * 100) : null
  const owing = data.children.filter(c => c.amount_due > 0)

  return (
    <div className="with-rail">
      <div className="stack">
        {/* The number a parent opened the app to see, before anything else. */}
        <div className="hero">
          <div className="figure">
            <span className="label">Total outstanding</span>
            <span className="value num">{money(data.total_due, data.currency)}</span>
          </div>
          {data.total_due === 0 && (
            <p style={{ margin: '10px 0 0', opacity: .85, fontSize: '.9rem' }}>
              Everything is paid up. Thank you.
            </p>
          )}
        </div>

        <h2>{data.children.length === 1 ? 'Your child' : 'Your children'}</h2>

        <div className="grid">
          {data.children.map(c => (
            <Link key={c.id} to={`/child/${c.id}`} className="child-link">
              <Card>
                <div className="stack">
                  <div className="row">
                    <Avatar name={c.name} hasPhoto={c.has_photo}
                          src={`/children/${c.id}/photo`} size={44} />
                    <div style={{ minWidth: 0, flex: 1 }}>
                      <h3>{c.name}</h3>
                      <p className="tiny" style={{ margin: '2px 0 0' }}>
                        {sentenceCase(c.class ?? '') || 'Not in a class'} · <span className="num">GR {c.gr_number}</span>
                      </p>
                    </div>
                  </div>

                  <div className="between">
                    {c.amount_due > 0
                      ? <Chip tone="warn">{money(c.amount_due)} due</Chip>
                      : <Chip tone="ok">Paid up</Chip>}
                    {c.enrolled ? <Chip tone="accent">Enrolled</Chip> : <Chip>Not enrolled</Chip>}
                  </div>

                  <AttendanceBar a={c.attendance} />
                </div>
              </Card>
            </Link>
          ))}
        </div>
      </div>

      <Rail>
        <RailCard title="Attendance so far">
          {rate === null ? (
            <p className="tiny" style={{ margin: 0 }}>Nothing recorded yet this year.</p>
          ) : (
            <RailStat
              label={data.children.length === 1 ? 'Days attended' : 'Across all children'}
              value={`${rate}%`}
              bar={{ pct: rate, tone: rate >= 90 ? 'ok' : rate >= 75 ? 'warn' : 'danger' }}
              sub={`${here} of ${seen} school days`}
            />
          )}
        </RailCard>

        <RailCard title={data.total_due > 0 ? 'What is owed' : 'Fees'}>
          {data.total_due === 0 ? (
            <p className="tiny" style={{ margin: 0 }}>
              Nothing outstanding. The next invoice will show up here.
            </p>
          ) : (
            <>
              {/* Always listed, even for a single child. The hero states the total but
                  never says whose it is, so the row earns its place — and suppressing it
                  left this card as a heading naming a debt with no amount under it. */}
              {owing.length > 0 && (
                <ul className="rail-list">
                  {owing.map(c => (
                    <li key={c.id}>
                      <span>{c.name}</span>
                      <strong className="num">{money(c.amount_due)}</strong>
                    </li>
                  ))}
                </ul>
              )}
              <Link className="btn btn-primary btn-block" to="/fees">See the breakdown</Link>
            </>
          )}
        </RailCard>
      </Rail>
    </div>
  )
}
