import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Child } from '../lib/api'
import { money, initials } from '../lib/format'
import { Card, Chip, Loading, Empty, AttendanceBar, Banner } from '../components/ui'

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
    return <Empty>No children are linked to this account yet. Please contact the school office.</Empty>
  }

  return (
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
                  <div className="avatar">{initials(c.name)}</div>
                  <div style={{ minWidth: 0, flex: 1 }}>
                    <h3>{c.name}</h3>
                    <p className="tiny" style={{ margin: '2px 0 0' }}>
                      {c.class ?? 'Not in a class'} · GR {c.gr_number}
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
  )
}
