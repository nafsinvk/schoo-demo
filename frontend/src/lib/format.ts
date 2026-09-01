/** Money and dates, formatted once so every screen agrees. */

export const money = (amount: number, currency = 'BHD'): string =>
  `${currency} ${amount.toFixed(3)}`

export const shortDate = (iso: string | null): string => {
  if (!iso) return '—'
  const d = new Date(iso.replace(' ', 'T'))
  return isNaN(d.getTime()) ? '—'
    : d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })
}

export const dayMonth = (iso: string): string => {
  const d = new Date(iso.replace(' ', 'T'))
  return isNaN(d.getTime()) ? iso
    : d.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' })
}

export const initials = (name: string): string =>
  name.trim().split(/\s+/).slice(0, 2).map(w => w[0]?.toUpperCase() ?? '').join('')
