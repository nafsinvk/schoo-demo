/* Money, dates and names, formatted once so every screen agrees.
   The school is in Bahrain: dates are DD/MM/YYYY and the week runs Sunday to Thursday. */

/** Bahraini dinar, to three places. Written BD, the way it is written locally. */
export const money = (amount: number, currency = 'BD'): string =>
  `${currency} ${amount.toFixed(3)}`

const parse = (iso: string | null): Date | null => {
  if (!iso) return null
  const d = new Date(iso.length <= 10 ? iso + 'T00:00' : iso.replace(' ', 'T'))
  return isNaN(d.getTime()) ? null : d
}

const pad = (n: number) => String(n).padStart(2, '0')

/** DD/MM/YYYY. Written out rather than left to the browser's locale, which would
    render 02/09 as September 2nd for a viewer in the US. */
export const shortDate = (iso: string | null): string => {
  const d = parse(iso)
  return d ? `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}` : '—'
}

/** "2 September 2026" — for a heading, where the long form reads better. */
export const longDate = (iso: string | null): string => {
  const d = parse(iso)
  return d ? `${d.getDate()} ${MONTHS[d.getMonth()]} ${d.getFullYear()}` : '—'
}

/** "Wed 2 Sep" */
export const dayMonth = (iso: string): string => {
  const d = parse(iso)
  return d ? `${DAYS_SHORT[d.getDay()]} ${d.getDate()} ${MONTHS[d.getMonth()].slice(0, 3)}` : iso
}

export const weekday = (iso: string): string => {
  const d = parse(iso)
  return d ? DAYS[d.getDay()] : ''
}

/** "7:34 this morning" / "2:10 this afternoon" — how a person says a time. */
export const timeOfDay = (iso: string | null): string | null => {
  const d = parse(iso)
  if (!d) return null
  const h = d.getHours()
  const part = h < 12 ? 'this morning' : h < 17 ? 'this afternoon' : 'this evening'
  return `${h % 12 || 12}:${pad(d.getMinutes())} ${part}`
}

export const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December']
export const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
export const DAYS_SHORT = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']

/**
 * Whether a day is the weekend, per the school's own setting.
 *
 * Which days those are is configured per school and comes down with the records payload;
 * it used to be hard-coded to Friday and Saturday, which is right in the Gulf and wrong
 * almost everywhere else. `days` uses the JavaScript convention, 0 = Sunday, and the
 * server converts from the schema's 1 = Monday before sending it.
 */
export const isWeekend = (day: number, days: number[]): boolean => days.includes(day)

/**
 * Sentence case, for names the database stores shouting.
 *
 * Class names arrive as "5TH GRADE EVENING BATCH" because that is how they were typed
 * into the office system years ago, and ALL-CAPS in an interface reads as an alarm. This
 * lowercases and re-capitalises the first letter only.
 *
 * It deliberately does NOT title-case: "5Th Grade Evening Batch" is worse than either.
 * A genuine acronym inside a name — a "CRE" class — comes out lowercased, which is the
 * known cost. Text that is already mixed case is left alone, so it only ever touches the
 * strings that are actually shouting.
 */
export const sentenceCase = (s: string | null | undefined): string => {
  if (!s) return ''
  const t = s.trim()
  if (t !== t.toUpperCase()) return t          // already has case — leave it
  const lower = t.toLowerCase()
  return lower.charAt(0).toUpperCase() + lower.slice(1)
}

/** "30 Jun" — a term end, short enough for a list row. */
export const dayShortMonth = (iso: string | null): string => {
  const d = parse(iso)
  return d ? `${d.getDate()} ${MONTHS[d.getMonth()].slice(0, 3)}` : ''
}

/**
 * "Tuesday" if it was within the last week, otherwise the date.
 *
 * A weekday name is only meaningful while it is unambiguous — "Tuesday" for something
 * three weeks ago tells a teacher nothing about which Tuesday.
 */
export const recentDay = (iso: string | null): string => {
  const d = parse(iso)
  if (!d) return ''
  const days = Math.floor((Date.now() - d.getTime()) / 864e5)
  if (days === 0) return 'Today'
  if (days === 1) return 'Yesterday'
  return days < 7 ? DAYS[d.getDay()] : shortDate(iso)
}

export const initials = (name: string): string =>
  name.trim().split(/\s+/).slice(0, 2).map(w => w[0]?.toUpperCase() ?? '').join('')
