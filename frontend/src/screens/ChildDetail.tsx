import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api, type Attendance } from '../lib/api'
import { Avatar } from '../components/Avatar'
import { money, shortDate, dayMonth, sentenceCase } from '../lib/format'
import { Card, Chip, Loading, Empty, AttendanceBar, Banner } from '../components/ui'

type Child = {
  id: number; gr_number: string; name: string; gender: string | null
  dob: string | null; transport: boolean; bus_stop: string | null; attendance: Attendance
  has_photo: boolean
}
type FeeItem = { description: string; plan: string | null; amount: number; is_advance: boolean }
type Payment = { id: number; amount: number; for: string; method: string; paid_on: string; receipt_url: string }
type Register = { from: string; to: string; summary: Attendance; records: { date: string; status: string; class: string }[] }
type Week = { week: { day: string; periods: { period: number; from: string; to: string; subject: string; teacher: string | null }[] }[] }

const TABS = ['Fees', 'Attendance', 'Timetable', 'Payments'] as const
type Tab = typeof TABS[number]

export default function ChildDetail() {
  const { id } = useParams()
  const [child, setChild] = useState<Child | null>(null)
  const [tab, setTab] = useState<Tab>('Fees')
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    api<{ child: Child }>(`/children/${id}`).then(r => setChild(r.child)).catch(e => setError(e.message))
  }, [id])

  if (error) return <Banner>{error}</Banner>
  if (!child) return <Loading rows={2} />

  return (
    <div className="stack">
      <Link to="/" className="tiny" style={{ textDecoration: 'none' }}>&larr; All children</Link>

      <Card>
        <div className="stack">
          <div className="row">
            <Avatar name={child.name} hasPhoto={child.has_photo} src={`/children/${child.id}/photo`} size={44} />
            <div style={{ flex: 1, minWidth: 0 }}>
              <h3>{child.name}</h3>
              <p className="tiny" style={{ margin: '2px 0 0' }}>GR {child.gr_number}</p>
            </div>
            {child.transport && <Chip tone="accent">Bus</Chip>}
          </div>
          <AttendanceBar a={child.attendance} />
        </div>
      </Card>

      <div className="segments" role="tablist">
        {TABS.map(t => (
          <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)}>{t}</button>
        ))}
      </div>

      {tab === 'Fees'       && <Fees id={id!} />}
      {tab === 'Attendance' && <Register id={id!} />}
      {tab === 'Timetable'  && <Timetable id={id!} />}
      {tab === 'Payments'   && <Payments id={id!} />}
    </div>
  )
}

function Fees({ id }: { id: string }) {
  const [d, setD] = useState<{ items: FeeItem[]; total: number } | null>(null)
  useEffect(() => { api<any>(`/children/${id}/fees`).then(setD).catch(() => setD({ items: [], total: 0 })) }, [id])
  if (!d) return <Loading rows={2} />
  if (!d.items.length) return (
    <Card><Empty tone="done" title="Nothing outstanding">
      This child's fees are settled. Thank you.
    </Empty></Card>
  )

  return (
    <Card pad={false}>
      <ul className="list">
        {d.items.map((f, i) => (
          <li key={i} className="between">
            <div>
              <div style={{ fontWeight: 600 }}>{f.description}</div>
              <div className="tiny">{sentenceCase(f.plan ?? '')}</div>
            </div>
            <div className="row" style={{ gap: 8 }}>
              {/* An advance is a month paid ahead, not an arrear. Saying so stops a
                  parent reading their own good standing as a debt. */}
              {f.is_advance && <Chip tone="accent">Advance</Chip>}
              <strong className="num">{money(f.amount)}</strong>
            </div>
          </li>
        ))}
        <li className="between" style={{ background: 'var(--surface-sunken)' }}>
          <strong>Total due</strong>
          <strong className="num">{money(d.total)}</strong>
        </li>
      </ul>
    </Card>
  )
}

function Register({ id }: { id: string }) {
  const [d, setD] = useState<Register | null>(null)
  useEffect(() => { api<Register>(`/children/${id}/attendance`).then(setD).catch(() => setD(null)) }, [id])
  if (!d) return <Loading rows={3} />
  if (!d.records.length) return (
    <Card><Empty title="No attendance yet">
      Nothing has been marked for this school year. It appears here as soon as the teacher
      takes the register.
    </Empty></Card>
  )

  const tone = (s: string) => s === 'present' ? 'ok' : s === 'late' ? 'warn' : 'danger'

  // No summary bar here: the child header above the tabs already carries it, and the
  // same figure twice on one screen reads as two different numbers at a glance.
  return (
    <div className="stack">
      <Card pad={false}>
        <ul className="list">
          {d.records.map((r, i) => (
            <li key={i} className="between">
              <div>
                <div style={{ fontWeight: 600 }}>{dayMonth(r.date)}</div>
                <div className="tiny">{r.class}</div>
              </div>
              <Chip tone={tone(r.status) as any}>
                {r.status[0].toUpperCase() + r.status.slice(1)}
              </Chip>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  )
}

function Timetable({ id }: { id: string }) {
  const [d, setD] = useState<Week | null>(null)
  useEffect(() => { api<Week>(`/children/${id}/timetable`).then(setD).catch(() => setD({ week: [] })) }, [id])
  if (!d) return <Loading rows={2} />
  if (!d.week.length) return (
    <Card><Empty title="No timetable published">
      The school has not published a timetable for this class yet.
    </Empty></Card>
  )

  return (
    <div className="stack">
      {d.week.map(day => (
        <Card key={day.day} pad={false}>
          <div className="card-pad" style={{ paddingBottom: 0 }}><h3>{day.day}</h3></div>
          <ul className="list">
            {day.periods.map((p, i) => (
              <li key={i} className="between">
                <div>
                  <div style={{ fontWeight: 600 }}>{p.subject}</div>
                  {p.teacher && <div className="tiny">{p.teacher}</div>}
                </div>
                <span className="muted num">{p.from}–{p.to}</span>
              </li>
            ))}
          </ul>
        </Card>
      ))}
    </div>
  )
}

function Payments({ id }: { id: string }) {
  const [d, setD] = useState<{ payments: Payment[]; total_paid: number } | null>(null)
  useEffect(() => { api<any>(`/children/${id}/payments`).then(setD).catch(() => setD({ payments: [], total_paid: 0 })) }, [id])
  if (!d) return <Loading rows={3} />
  if (!d.payments.length) return (
    <Card><Empty title="No payments yet">
      Payments appear here once the office records them, each with a receipt you can
      download.
    </Empty></Card>
  )

  return (
    <div className="stack">
      <Card>
        <div className="figure">
          <span className="label">Paid to date</span>
          <span className="value num">{money(d.total_paid)}</span>
        </div>
      </Card>
      <Card pad={false}>
        <ul className="list">
          {d.payments.map(p => (
            <li key={p.id} className="between">
              <div>
                <div style={{ fontWeight: 600 }}>{p.for}</div>
                <div className="tiny">{shortDate(p.paid_on)} · {p.method.replace('_', ' ')}</div>
              </div>
              <div className="row" style={{ gap: 10 }}>
                <strong className="num">{money(p.amount)}</strong>
                {/* Receipts are rendered server-side, so this is a normal link out. */}
                <a className="tiny" href={p.receipt_url} target="_blank" rel="noreferrer">Receipt</a>
              </div>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  )
}
