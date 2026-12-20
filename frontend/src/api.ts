/** Klien API: sesi cookie + token CSRF otomatis. Semua data berasal dari server (tidak ada data lokal). */
export class ApiError extends Error {
  constructor(public status: number, message: string) {
    super(message)
  }
}

let csrf: string | null = null
let onUnauthorized: () => void = () => {}

export function setCsrf(token: string): void {
  csrf = token
}
export function setUnauthorizedHandler(fn: () => void): void {
  onUnauthorized = fn
}

async function ensureCsrf(): Promise<string> {
  if (!csrf) {
    const r = await fetch('/api/csrf', { credentials: 'same-origin' })
    csrf = (await r.json()).data.csrf as string
  }
  return csrf
}

export async function api<T>(method: string, path: string, body?: unknown, extra: Record<string, string> = {}, retried = false): Promise<T> {
  const headers: Record<string, string> = { ...extra }
  let payload: BodyInit | undefined
  if (method !== 'GET') headers['X-CSRF-Token'] = await ensureCsrf()
  if (body instanceof FormData) payload = body
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }
  let res: Response
  try {
    res = await fetch(path, { method, headers, body: payload, credentials: 'same-origin' })
  } catch {
    throw new ApiError(0, 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.')
  }
  const text = await res.text()
  let json: { data?: T; error?: { message?: string } } = {}
  try {
    json = JSON.parse(text)
  } catch {
    /* respons non-JSON */
  }
  if (!res.ok) {
    const msg = json.error?.message ?? (res.status === 413 ? 'Ukuran file terlalu besar. Pilih foto yang lebih kecil.' : `Terjadi kesalahan pada server (kode ${res.status})`)
    if (res.status === 403 && /CSRF/i.test(msg) && !retried) {
      csrf = null
      return api<T>(method, path, body, extra, true)
    }
    if (res.status === 401 && path !== '/api/me' && !path.startsWith('/api/shop/')) onUnauthorized()
    throw new ApiError(res.status, msg)
  }
  return json.data as T
}

export const get = <T>(p: string, h?: Record<string, string>) => api<T>('GET', p, undefined, h)
export const post = <T>(p: string, b?: unknown, h?: Record<string, string>) => api<T>('POST', p, b ?? {}, h)
export const put = <T>(p: string, b?: unknown) => api<T>('PUT', p, b ?? {})
export const patch = <T>(p: string, b?: unknown) => api<T>('PATCH', p, b ?? {})
export const del = <T>(p: string) => api<T>('DELETE', p)

export function qs(params: Record<string, string | number | boolean | undefined | null>): string {
  const u = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== null && v !== '') u.set(k, String(v))
  const s = u.toString()
  return s ? `?${s}` : ''
}
