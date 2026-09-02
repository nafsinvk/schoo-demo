import { useEffect, type ReactNode } from 'react'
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

/**
 * An empty state.
 *
 * `tone` is the important part. Half of these are good news — nothing outstanding, nobody
 * to follow up — and dressing them the same as "nothing here yet" tells a parent who has
 * paid everything that something is missing. A settled state gets a tick and warm
 * colour; a genuinely empty one gets a muted mark and, wherever there is one, the next
 * thing to do.
 */
export const Empty = ({ tone = 'empty', title, children, action }: {
  tone?: 'empty' | 'done' | 'none'
  title?: string
  children?: ReactNode
  action?: ReactNode
}) => (
  <div className={`empty empty-${tone}`}>
    <span className="empty-mark" aria-hidden="true">
      {tone === 'done' ? (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.4"
             strokeLinecap="round" strokeLinejoin="round"><path d="M20 6 9 17l-5-5" /></svg>
      ) : tone === 'none' ? (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"
             strokeLinecap="round"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.6-3.6" /></svg>
      ) : (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"
             strokeLinecap="round" strokeLinejoin="round">
          <rect x="3.5" y="5" width="17" height="15" rx="2.5" />
          <path d="M3.5 10h17M8 3v4M16 3v4" />
        </svg>
      )}
    </span>
    {title && <p className="empty-title">{title}</p>}
    {children && <p className="empty-body">{children}</p>}
    {action && <div className="empty-action">{action}</div>}
  </div>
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

/**
 * A confirmation that gets out of the way.
 *
 * A saved register is the most common success in the product and it needs no decision
 * from the teacher, so it should not become a banner they have to scroll past or dismiss.
 * It announces itself politely to a screen reader and then leaves.
 */
export const Toast = ({ show, children, onDone, after = 2600 }: {
  show: boolean; children: ReactNode; onDone: () => void; after?: number
}) => {
  useEffect(() => {
    if (!show) return
    const t = setTimeout(onDone, after)
    return () => clearTimeout(t)
  }, [show, after, onDone])

  return (
    <div className={`toast${show ? ' show' : ''}`} role="status" aria-live="polite">
      <i aria-hidden="true">✓</i><span>{children}</span>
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
