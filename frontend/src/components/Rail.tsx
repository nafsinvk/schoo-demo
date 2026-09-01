import type { ReactNode } from 'react'

/**
 * The desktop summary column.
 *
 * Below 1100px it does not render at all — the same figures already sit on the cards, and
 * stacking a summary above a list on a phone just pushes the list off the screen. It
 * exists to use width that would otherwise be empty, not to add information.
 */
export const Rail = ({ children }: { children: ReactNode }) => (
  <aside className="rail" aria-label="Summary">{children}</aside>
)

export const RailCard = ({ title, children }: { title: string; children: ReactNode }) => (
  <section className="rail-card">
    <h3 className="rail-title">{title}</h3>
    {children}
  </section>
)

/** A labelled figure with an optional bar underneath. */
export const RailStat = ({ label, value, sub, bar }: {
  label: string; value: ReactNode; sub?: ReactNode
  bar?: { pct: number; tone: 'ok' | 'warn' | 'danger' }
}) => (
  <div className="rail-stat">
    <div className="between">
      <span className="rail-label">{label}</span>
      <strong className="num rail-value">{value}</strong>
    </div>
    {/* A gauge of one figure, not the register meter's stacked breakdown. It gets its
        own class deliberately: on a card, red is the *absent* segment, so reusing those
        classes here would paint the days a child actually attended in the colour that
        means the opposite one card to the left. */}
    {bar && (
      <div className={`gauge gauge-${bar.tone}`} role="presentation">
        <span style={{ width: `${Math.max(0, Math.min(100, bar.pct))}%` }} />
      </div>
    )}
    {sub && <div className="tiny">{sub}</div>}
  </div>
)
