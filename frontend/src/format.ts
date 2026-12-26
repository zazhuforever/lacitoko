const idr = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 })

export const rupiah = (n: number): string => idr.format(n).replace(/\u00a0/g, '')

/** Kuantitas desimal valid: maksimal 3 angka di belakang koma (sama dengan aturan server). */
export const isValidQty = (s: string): boolean => /^\d+(\.\d{1,3})?$/.test(s) && parseFloat(s) > 0

/** Hanya untuk tampilan; total final selalu dihitung server. */
export const lineTotal = (price: number, qty: string): number => (isValidQty(qty) ? Math.round(parseFloat((price * parseFloat(qty)).toFixed(4))) : 0)

export function percentChange(current: number, previous: number): number | null {
  if (previous === 0) return current === 0 ? 0 : null
  return Math.round(((current - previous) / Math.abs(previous)) * 1000) / 10
}

export const ymd = (d: Date): string =>
  `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

export const parseIntSafe = (s: string): number => {
  const n = parseInt(s.replace(/[^\d]/g, ''), 10)
  return Number.isFinite(n) ? n : 0
}

export const newKey = (): string => (crypto.randomUUID ? crypto.randomUUID() : '00000000-0000-4000-8000-' + Date.now().toString(16).padStart(12, '0').slice(-12))

/** URL gambar publik; file disimpan di storage/uploads/public dan dilayani Nginx pada /uploads/. */
export const fileUrl = (path: string | null): string | null => (path ? '/uploads/' + path.replace(/^public\//, '') : null)

export const dateTime = (s: string): string => new Date(s.replace(' ', 'T')).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })

export const onlyDigits = (s: string): string => s.replace(/\D/g, '')

/** "100000" -> "100.000". Nilai desimal dari server (mis. "5000.00") dibulatkan dulu. */
export const groupDigits = (v: string | number): string => {
  const s = String(v ?? '')
  const digits = /^\d+\.\d+$/.test(s) ? String(Math.round(Number(s))) : onlyDigits(s)
  return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.')
}
