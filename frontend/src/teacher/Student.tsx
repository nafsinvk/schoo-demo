import { useEffect, useState } from 'react'
import { useParams, Link } from 'react-router-dom'
import { api, tokens } from './api'
import { money, shortDate, dayMonth } from '../lib/format'
import { Card, Chip, Loading, Empty, Banner } from '../components/ui'
import PhotoCapture from './PhotoCapture'

type Profile = {
  id: number; gr_number: string | null; name: string; transport: boolean; bus_stop: string | null
  parent_name: string | null; parent_email: string | null; parent_phone: string | null
  parent_whatsapp: string | null; plan_has_transport: boolean | null
  has_photo: boolean; photo_url: string
}
const TABS = ['Profile', 'Photo', 'Attendance', 'Payments'] as const
type Tab = typeof TABS[number]

export default function Student() {
  const { id, sid } = useParams()
  const [p, setP] = useState<Profile | null>(null)
  const [tab, setTab] = useState<Tab>('Profile')
  const [error, setError] = useState<string | null>(null)
  const [avatar, setAvatar] = useState<string | null>(null)

  useEffect(() => {
    api<{ student: Profile }>(`/classes/${id}/students/${sid}`)
      .then(r => setP(r.student)).catch(e => setError(e.message))
  }, [id, sid])

  // The avatar is fetched rather than linked: photographs live outside the webroot and an
  // <img> cannot carry a bearer token.
  useEffect(() => {
    if (!p?.has_photo) { setAvatar(null); return }
    let url: string | null = null
    fetch(`/api/v1/teacher/classes/${id}/students/${sid}/photo`,
          { headers: { Authorization: `Bearer ${tokens.access}` } })
      .then(r => r.ok ? r.blob() : null)
      .then(b => { if (b) { url = URL.createObjectURL(b); setAvatar(url) } })
      .catch(() => {})
    return () => { if (url) URL.revokeObjectURL(url) }
  }, [id, sid, p?.has_photo])

  if (error) return <Banner>{error}</Banner>
  if (!p) return <Loading rows={3} />

  return (
    <div className="stack">
      <Link to={`/class/${id}/students`} className="tiny" style={{ textDecoration: 'none' }}>&larr; Students</Link>

      <Card>
        <div className="row">
          {p.has_photo && avatar
            ? <img src={avatar} alt="" className="avatar" style={{ objectFit: 'cover' }} />
            : <div className="avatar">{p.name.split(' ').slice(0,2).map(w => w[0]).join('')}</div>}
          <div style={{ flex: 1, minWidth: 0 }}>
            <h3>{p.name}</h3>
            <div className="tiny">GR {p.gr_number}</div>
          </div>
          {p.transport && <Chip tone="accent">Bus</Chip>}
        </div>
      </Card>

      <div className="segments" role="tablist">
        {TABS.map(t => <button key={t} role="tab" aria-selected={tab === t} onClick={() => setTab(t)}>{t}</button>)}
      </div>

      {tab === 'Profile'    && <Edit classId={id!} student={p} onSaved={setP} />}
      {tab === 'Photo'      && (
        <Card>
          <PhotoCapture classId={id!} studentId={sid!} hasPhoto={p.has_photo}
                        onChange={has => setP({ ...p, has_photo: has })} />
        </Card>
      )}
      {tab === 'Attendance' && <Attendance classId={id!} sid={sid!} />}
      {tab === 'Payments'   && <Payments classId={id!} sid={sid!} />}
    </div>
  )
}

function Edit({ classId, student, onSaved }:
  { classId: string; student: Profile; onSaved: (p: Profile) => void }) {
  const [f, setF] = useState(student)
  const [busy, setBusy] = useState(false)
  const [note, setNote] = useState<{ tone: 'ok' | 'danger'; text: string } | null>(null)
  const set = (k: keyof Profile) => (e: any) => setF({ ...f, [k]: e.target.value })

  // A student billed on a transport plan cannot be recorded as not using transport — the
  // family is paying for the bus. Disabled rather than allowed-and-rejected, so nobody
  // fills the form in and then discovers the rule.
  const locked = student.plan_has_transport === true

  async function save(e: React.FormEvent) {
    e.preventDefault(); setBusy(true); setNote(null)
    try {
      await api(`/classes/${classId}/students/${student.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          name: f.name, transport: f.transport, bus_stop: f.bus_stop,
          parent_email: f.parent_email, parent_phone: f.parent_phone, parent_whatsapp: f.parent_whatsapp,
        }),
      })
      onSaved(f); setNote({ tone: 'ok', text: 'Profile updated.' })
    } catch (err: any) { setNote({ tone: 'danger', text: err.message }) }
    finally { setBusy(false) }
  }

  async function remind() {
    setNote(null)
    try {
      const r = await api<{ whatsapp_url: string }>(`/classes/${classId}/students/${student.id}/reminder`)
      // Opened rather than sent: the message goes from the teacher's own number and they
      // can read it before it leaves.
      window.open(r.whatsapp_url, '_blank', 'noopener')
    } catch (err: any) { setNote({ tone: 'danger', text: err.message }) }
  }

  return (
    <Card>
      <form className="stack" onSubmit={save}>
        {note && <Banner tone={note.tone}>{note.text}</Banner>}

        <div className="field">
          <label htmlFor="n">Student name</label>
          <input id="n" value={f.name} onChange={set('name')} required />
        </div>

        <div className="field">
          <label htmlFor="pe">Parent email</label>
          <input id="pe" type="email" value={f.parent_email ?? ''} onChange={set('parent_email')} />
        </div>
        <div className="field">
          <label htmlFor="pp">Parent phone</label>
          <input id="pp" inputMode="tel" value={f.parent_phone ?? ''} onChange={set('parent_phone')} />
        </div>
        <div className="field">
          <label htmlFor="pw">WhatsApp</label>
          <input id="pw" inputMode="tel" value={f.parent_whatsapp ?? ''} onChange={set('parent_whatsapp')} />
        </div>

        <label className="row" style={{ gap: 10 }}>
          <input type="checkbox" checked={!!f.transport} disabled={locked}
                 onChange={e => setF({ ...f, transport: e.target.checked })} />
          <span>Uses school transport</span>
        </label>
        {locked && (
          <p className="tiny" style={{ margin: 0 }}>
            This student is on a plan that includes transport, so it cannot be switched off here.
            Ask the office to change their plan first.
          </p>
        )}

        <div className="field">
          <label htmlFor="bs">Bus stop</label>
          <input id="bs" value={f.bus_stop ?? ''} onChange={set('bus_stop')} />
        </div>

        <button type="submit" className="btn btn-primary" disabled={busy}>
          {busy ? 'Saving…' : 'Save changes'}
        </button>
        <button type="button" className="btn btn-quiet" onClick={remind}>
          Send fee reminder on WhatsApp
        </button>
      </form>
    </Card>
  )
}

function Attendance({ classId, sid }: { classId: string; sid: string }) {
  const [d, setD] = useState<any>(null)
  useEffect(() => { api<any>(`/classes/${classId}/students/${sid}/attendance`).then(setD).catch(() => setD({ records: [] })) }, [classId, sid])
  if (!d) return <Loading rows={3} />
  if (!d.records?.length) return (
    <Card><Empty title="No attendance yet">
      Nothing has been marked for this student this year.
    </Empty></Card>
  )

  const s = d.stats ?? {}
  const tone = (x: string) => x === 'present' ? 'ok' : x === 'late' ? 'warn' : 'danger'

  return (
    <div className="stack">
      <Card>
        <div className="row" style={{ gap: 20, flexWrap: 'wrap' }}>
          <div className="figure"><span className="value num">{s.total_present ?? 0}</span><span className="label">Present</span></div>
          <div className="figure"><span className="value num">{s.total_late ?? 0}</span><span className="label">Late</span></div>
          <div className="figure"><span className="value num">{s.total_absent ?? 0}</span><span className="label">Absent</span></div>
        </div>
      </Card>
      <a className="btn btn-quiet" href={d.pdf_url} target="_blank" rel="noreferrer">Download PDF</a>
      <Card pad={false}><ul className="list">
        {d.records.map((r: any, i: number) => (
          <li key={i} className="between">
            <span>{dayMonth(r.attendance_date ?? r.date)}</span>
            <Chip tone={tone(String(r.status).toLowerCase()) as any}>{r.status}</Chip>
          </li>
        ))}
      </ul></Card>
    </div>
  )
}

function Payments({ classId, sid }: { classId: string; sid: string }) {
  const [d, setD] = useState<any>(null)
  useEffect(() => { api<any>(`/classes/${classId}/students/${sid}/payments`).then(setD).catch(() => setD({ payments: [] })) }, [classId, sid])
  if (!d) return <Loading rows={3} />
  if (!d.payments?.length) return (
    <Card><Empty title="No payments yet">
      The office has not recorded any payments for this student.
    </Empty></Card>
  )

  return (
    <div className="stack">
      <Card>
        <div className="figure"><span className="label">Paid to date</span><span className="value num">{money(d.total)}</span></div>
      </Card>
      <a className="btn btn-quiet" href={d.pdf_url} target="_blank" rel="noreferrer">Download PDF</a>
      <Card pad={false}><ul className="list">
        {d.payments.map((p: any) => (
          <li key={p.id} className="between">
            <div>
              <div style={{ fontWeight: 600 }}>{p.for}</div>
              <div className="tiny">{shortDate(p.paid_on)} · {String(p.method).replace('_', ' ')}</div>
            </div>
            <strong className="num">{money(p.amount)}</strong>
          </li>
        ))}
      </ul></Card>
    </div>
  )
}
