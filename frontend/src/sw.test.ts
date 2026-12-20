import { readFileSync } from 'node:fs'
import { runInNewContext } from 'node:vm'
import { describe, expect, it } from 'vitest'

type Handler = (e: Record<string, unknown>) => void
const SW = readFileSync(new URL('../public/sw.js', import.meta.url), 'utf8')

function makeEnv(fetchImpl: (req: { url: string }) => Promise<Response>) {
  const stores = new Map<string, Map<string, Response>>()
  const keyOf = (k: unknown): string => (typeof k === 'string' ? k : (k as { url: string }).url)
  const cacheOf = (name: string) => {
    if (!stores.has(name)) stores.set(name, new Map())
    const m = stores.get(name)!
    return {
      match: async (k: unknown) => m.get(keyOf(k))?.clone(), put: async (k: unknown, r: Response) => { m.set(keyOf(k), r) },
      keys: async () => [...m.keys()].map((url) => ({ url })), delete: async (k: unknown) => m.delete(keyOf(k)),
      addAll: async (urls: string[]) => { for (const u of urls) m.set(u, new Response('shell ' + u, { headers: { 'content-type': 'text/html' } })) },
    }
  }
  const caches = {
    open: async (n: string) => cacheOf(n), keys: async () => [...stores.keys()], delete: async (n: string) => stores.delete(n),
    match: async (k: unknown) => { for (const m of stores.values()) { const h = m.get(keyOf(k)); if (h) return h.clone() } },
  }
  const handlers: Record<string, Handler> = {}
  const calls = { fetch: 0, skipWaiting: 0, claim: 0 }
  const self = { location: { origin: 'https://toko.test' }, addEventListener: (t: string, f: Handler) => { handlers[t] = f }, skipWaiting: () => { calls.skipWaiting++ }, clients: { claim: () => { calls.claim++ } } }
  runInNewContext(SW, { self, caches, fetch: (r: { url: string }) => { calls.fetch++; return fetchImpl(r) }, URL, Response, Promise })
  const fire = async (type: string, extra: Record<string, unknown> = {}) => {
    const waits: Promise<unknown>[] = []
    let responded: Promise<Response> | undefined
    handlers[type]({ ...extra, waitUntil: (p: Promise<unknown>) => waits.push(p), respondWith: (p: Promise<Response>) => { responded = Promise.resolve(p) } })
    await Promise.all(waits)
    return responded
  }
  const req = (url: string, method = 'GET', mode = 'cors') => ({ request: { url, method, mode } })
  return { stores, caches, calls, fire, req }
}
const ok = (body = 'x', type = 'text/plain') => Promise.resolve(new Response(body, { headers: { 'content-type': type } }))

describe('service worker', () => {
  it('install: menyimpan cangkang aplikasi dan langsung aktif', async () => {
    const env = makeEnv(() => ok())
    await env.fire('install')
    expect([...env.stores.get('laci-v1')!.keys()]).toContain('/index.html')
    expect(env.calls.skipWaiting).toBe(1)
  })

  it('activate: menghapus cache versi lama milik LaciToko saja', async () => {
    const env = makeEnv(() => ok())
    await env.caches.open('laci-v0'); await env.caches.open('milik-lain'); await env.caches.open('laci-v1')
    await env.fire('activate')
    expect(await env.caches.keys()).toEqual(expect.arrayContaining(['milik-lain', 'laci-v1']))
    expect(await env.caches.keys()).not.toContain('laci-v0')
    expect(env.calls.claim).toBe(1)
  })

  it('TIDAK menyentuh data akurat: /api, /uploads, POST, dan lintas-origin', async () => {
    const env = makeEnv(() => ok())
    for (const r of [env.req('https://toko.test/api/products'), env.req('https://toko.test/api/shop/orders/ORD-1'), env.req('https://toko.test/uploads/products/a.png'),
      env.req('https://toko.test/api/sales', 'POST'), env.req('https://toko.test/assets/app.js', 'POST'), env.req('https://cdn.lain/x.js')]) {
      expect(await env.fire('fetch', r)).toBeUndefined() // tanpa respondWith = langsung ke jaringan
    }
    expect(env.calls.fetch).toBe(0)
    expect([...env.stores.keys()].length).toBe(0) // tidak ada yang tersimpan
  })

  it('aset ber-hash: cache-first', async () => {
    const env = makeEnv(() => ok('js', 'text/javascript'))
    const r = env.req('https://toko.test/assets/index-abc123.js')
    expect(await (await env.fire('fetch', r))!.text()).toBe('js')
    expect(await (await env.fire('fetch', r))!.text()).toBe('js')
    expect(env.calls.fetch).toBe(1) // permintaan kedua dari cache
  })

  it('navigasi: jaringan dulu, offline memakai cangkang tersimpan', async () => {
    let offline = false
    const env = makeEnv(() => (offline ? Promise.reject(new Error('offline')) : ok('<html>baru</html>', 'text/html; charset=utf-8')))
    const nav = env.req('https://toko.test/admin/pos', 'GET', 'navigate')
    expect(await (await env.fire('fetch', nav))!.text()).toBe('<html>baru</html>')
    await new Promise((r) => setTimeout(r, 0))
    offline = true
    expect(await (await env.fire('fetch', nav))!.text()).toBe('<html>baru</html>') // dari cache saat offline
  })

  it('navigasi offline tanpa cache: halaman offline', async () => {
    const env = makeEnv(() => Promise.reject(new Error('offline')))
    await env.fire('install')
    env.stores.get('laci-v1')!.delete('/index.html')
    expect(await (await env.fire('fetch', env.req('https://toko.test/', 'GET', 'navigate')))!.text()).toContain('/offline.html')
  })
})
