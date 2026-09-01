import type { ReactNode } from 'react'
import type { Attendance } from '../lib/api'

export const Card = ({ children, pad = true }: { children: ReactNode; pad?: boolean }) => (
  <div className="card">{pad ? <div className="card-pad">{children}</div> : children}</div>
)

export const Chip = ({ tone = 'neutral', children }:
  { tone?: 'ok' | 'warn' | 'danger' | 'neutral' | 'accent'; children: ReactNode }) => (
  <span className={`chip chip-${tone}`}>{children}</span>
)

export const Figure = ({ label, value }: { label: string; value: ReactNode }) => (
  <div className="figure"><span className="value num">{value}</span><span className="label">{label}</span></div>
)

export const Empty = ({ children }: { children: ReactNode }) => (
  <div className="empty">{children}</div>
)

export const Loading = ({ rows = 3 }: { rows?: number }) => (
  <div className="stack" aria-busy="true" aria-label="Loading">
    {Array.from({ length: rows }, (_, i) => (
      <div key={i} className="skeleton" style={{ height: 68 }} />
    ))}
  </div>
)

export const Banner = ({ tone = 'danger', children }:
  { tone?: 'danger' | 'ok'; children: ReactNode }) => (
  <div className={`banner banner-${tone}`} role={tone === 'danger' ? 'alert' : 'status'}>{children}</div>
)

/**
 * Attendance as a proportional bar plus the three counts.
 *
 * A single percentage hides the shape: 80% built from a run of absences in one week reads
 * very differently from 80% spread thinly, and a parent deciding whether to worry needs
 * the counts. Late sits between present and absent because that is what it is.
 */
export const AttendanceBar = ({ a }: { a: Attendance }) => {
  if (!a.total) return <p className="muted">No attendance recorded yet.</p>
  const pct = (n: number) => `${(n / a.total) * 100}%`
  return (
    <div className="stack" style={{ gap: 8 }}>
      <div className="between">
        <span className="muted">Attendance</span>
        <strong className="num">{a.rate}%</strong>
      </div>
      <div className="meter" role="img"
           aria-label={`${a.present} present, ${a.late} late, ${a.absent} absent of ${a.total}`}>
        <span className="present" style={{ width: pct(a.present) }} />
        <span className="late" style={{ width: pct(a.late) }} />
        <span className="absent" style={{ width: pct(a.absent) }} />
      </div>
      <div className="row tiny" style={{ gap: 14 }}>
        <span>{a.present} present</span>
        {a.late > 0 && <span>{a.late} late</span>}
        <span>{a.absent} absent</span>
      </div>
    </div>
  )
}

export const Icon = ({ name }: { name: 'home' | 'wallet' | 'calendar' | 'user' }) => {
  const paths: Record<string, string> = {
    home: 'M3 10.2 12 3l9 7.2V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
    wallet: 'M3 7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v1h1a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1h-1v1a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zm14 3v4h3v-4z',
    calendar: 'M7 2v2H5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2zM5 9h14v10H5z',
    user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-4 0-7 2-7 4.5V21h14v-2.5C19 16 16 14 12 14z',
  }
  return (
    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
      <path d={paths[name]} />
    </svg>
  )
}
