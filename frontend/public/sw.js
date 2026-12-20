/* LaciToko service worker.
 * Hanya menyimpan CACHE UNTUK CANGKANG APLIKASI (HTML/JS/CSS/ikon) agar aplikasi cepat dibuka dan terpasang.
 * Data yang harus akurat — stok, harga, status pembayaran, pesanan, laporan (/api/*) — TIDAK PERNAH di-cache.
 * Permintaan selain GET (checkout, pembayaran, unggah) tidak disentuh sehingga tidak bisa "berhasil" saat offline. */
const VERSION = 'laci-v1'
const SHELL = ['/index.html', '/offline.html', '/manifest.webmanifest', '/icons/icon-192.png', '/icons/icon-512.png']
const ASSET_CACHE = VERSION + '-assets'
const MAX_ASSETS = 80

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()))
})

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('laci-') && k !== VERSION && k !== ASSET_CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim()),
  )
})

async function trim(cache) {
  const keys = await cache.keys()
  for (let i = 0; i < keys.length - MAX_ASSETS; i++) await cache.delete(keys[i])
}

self.addEventListener('fetch', (e) => {
  const req = e.request
  const url = new URL(req.url)
  if (req.method !== 'GET' || url.origin !== self.location.origin) return // biarkan jaringan
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/uploads/')) return // data akurat & gambar: selalu dari jaringan

  if (url.pathname.startsWith('/assets/')) { // file ber-hash: aman untuk cache-first
    e.respondWith(
      caches.open(ASSET_CACHE).then(async (cache) => {
        const hit = await cache.match(req.url)
        if (hit) return hit
        const res = await fetch(req)
        if (res.ok) { await cache.put(req.url, res.clone()); await trim(cache) }
        return res
      }),
    )
    return
  }

  if (req.mode === 'navigate') { // halaman: utamakan jaringan, cadangan cangkang offline
    e.respondWith(
      fetch(req)
        .then((res) => { if (res.ok && res.headers.get('content-type')?.includes('text/html')) caches.open(VERSION).then((c) => c.put('/index.html', res.clone())); return res })
        .catch(async () => (await caches.match('/index.html')) || (await caches.match('/offline.html'))),
    )
    return
  }

  if (SHELL.includes(url.pathname)) e.respondWith(caches.match(url.pathname).then((hit) => hit || fetch(req)))
})
