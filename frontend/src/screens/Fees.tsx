import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api, type Child } from '../lib/api'
import { money, sentenceCase } from '../lib/format'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'

/** Every child's balance on one screen, so a parent can see the family total at a glance. */
export default function Fees() {
  const [d, setD] = useState<{ children: Child[]; total_due: number } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => { api<any>('/children').then(setD).catch(e => setError(e.message)) }, [])

  if (error) return <Banner>{error}</Banner>
  if (!d) return <Loading rows={3} />

  const owing = d.children.filter(c => c.amount_due > 0)

  return (
    <div className="stack">
      <h2>Fees</h2>
      <div className="hero">
        <div className="figure">
          <span className="label">Total outstanding</span>
          <span className="value num">{money(d.total_due)}</span>
        </div>
      </div>

      {!owing.length
        ? <Card><Empty tone="done" title="All paid up"
                       action={<Link className="btn btn-quiet" to="/">See your children</Link>}>
            Nothing is outstanding. Receipts stay available under each child's Payments tab.
          </Empty></Card>
        : owing.map(c => (
            <Link key={c.id} to={`/child/${c.id}`} className="child-link">
              <Card>
                <div className="between">
                  <div>
                    <h3>{c.name}</h3>
                    <p className="tiny" style={{ margin: '2px 0 0' }}>{sentenceCase(c.class ?? '') || '—'}</p>
                  </div>
                  <Chip tone="warn">{money(c.amount_due)}</Chip>
                </div>
              </Card>
            </Link>
          ))}

      <p className="tiny">
        To pay, open a child and use the payment option, or contact the school office.
      </p>
    </div>
  )
}
