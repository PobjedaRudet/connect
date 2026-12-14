// Pomoćne funkcije za modul Treća lica.

export function formatDate(value) {
  if (!value) return '—'
  const [y, m, d] = String(value).slice(0, 10).split('-')
  return d && m && y ? `${d}.${m}.${y}.` : value
}

export const statusLabels = {
  aktivna: 'Aktivna',
  istekla: 'Istekla',
  najavljena: 'Najavljena',
}

export function statusClass(status) {
  return {
    aktivna: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    istekla: 'bg-slate-100 text-slate-600 ring-slate-200',
    najavljena: 'bg-sky-50 text-sky-700 ring-sky-200',
  }[status] ?? 'bg-slate-100 text-slate-600 ring-slate-200'
}

// Faza 2: status lica na kapiji (ThirdPartyStatusService).
export const gateStatusLabels = {
  valid: 'Obuka važi',
  expiring: 'Obuka uskoro ističe',
  training_required: 'Potrebna obuka',
  not_announced: 'Nije najavljeno',
}

export function gateStatusClass(status) {
  return {
    valid: 'bg-emerald-600 text-white',
    expiring: 'bg-amber-400 text-amber-950',
    training_required: 'bg-red-600 text-white',
    not_announced: 'bg-slate-400 text-white',
  }[status] ?? 'bg-slate-400 text-white'
}

export function gateStatusBadge(status) {
  return {
    valid: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    expiring: 'bg-amber-50 text-amber-800 ring-amber-200',
    training_required: 'bg-red-50 text-red-700 ring-red-200',
    not_announced: 'bg-slate-100 text-slate-600 ring-slate-200',
  }[status] ?? 'bg-slate-100 text-slate-600 ring-slate-200'
}

export function formatDateTime(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  const pad = (n) => String(n).padStart(2, '0')
  return `${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()}. ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function formatTime(value) {
  if (!value) return '—'
  const d = new Date(value)
  if (Number.isNaN(d.getTime())) return value
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`
}

// Funkcije korisnika za prikaz linkova (pristup se uvijek provjerava i na backendu).
export const PPZ_FUNKCIJE = ['Šef PPZ', 'PPZ']
export const KAPIJA_FUNKCIJE = ['Kapija', 'Šef PPZ', 'PPZ']
export const U_KRUGU_FUNKCIJE = ['Kapija', 'Šef PPZ', 'PPZ', 'HR', 'Šef HR']
// Faza 4: evidencija posjeta (HR samo čita) i postavke (samo Šef PPZ).
export const POSJETE_FUNKCIJE = ['Šef PPZ', 'PPZ', 'HR', 'Šef HR']
export const POSTAVKE_FUNKCIJE = ['Šef PPZ']

export function userCan(user, funkcije) {
  if (!user) return false
  if (user.isadmin || user.is_admin) return true
  return funkcije.includes(String(user.funkcija ?? '').trim())
}

// Faza 3: hitni ulaz.
export const emergencyStatusLabels = {
  pending: 'Čeka odobrenje',
  approved: 'Odobreno',
  rejected: 'Odbijeno',
}

export function emergencyStatusBadge(status) {
  return {
    pending: 'bg-amber-50 text-amber-800 ring-amber-200',
    approved: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    rejected: 'bg-red-50 text-red-700 ring-red-200',
  }[status] ?? 'bg-slate-100 text-slate-600 ring-slate-200'
}
