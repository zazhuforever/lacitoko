/**
 * Tes kontrak: menjalankan klien API asli terhadap backend sungguhan.
 * Aktif hanya bila LACI_API diisi (mis. LACI_API=http://127.0.0.1:8000 LACI_EMAIL=... LACI_PASSWORD=... npm test).
 */
import { describe, expect, it } from 'vitest'

const env = (globalThis as unknown as { process: { env: Record<string, string | undefined> } }).process.env
const BASE = env.LACI_API
const suite = BASE ? describe : describe.skip

suite('kontrak frontend ↔ backend', () => {
  let cookie = ''
  const realFetch = globalThis.fetch
  globalThis.fetch = (async (input: RequestInfo | URL, init: RequestInit = {}) => {
    const url = typeof input === 'string' && input.startsWith('/') ? BASE + input : input
    const headers = new Headers(init.headers)
    if (cookie) headers.set('Cookie', cookie)
    const res = await realFetch(url, { ...init, headers })
    for (const c of res.headers.getSetCookie()) cookie = c.split(';')[0]
    return res
  }) as typeof fetch

  it('alur login → produk → stok → kasir → struk → dashboard → pesanan', async () => {
    const { get, post, put, setCsrf, ApiError } = await import('./api')
    const { isValidQty } = await import('./format')
    const me = await get('/api/me').catch((e) => e)
    expect(me).toBeInstanceOf(ApiError)
    expect((me as InstanceType<typeof ApiError>).status).toBe(401)

    const login = await post<{ user: { role: string; permissions: string[] }; csrf: string }>('/api/auth/login', { email: env.LACI_EMAIL, password: env.LACI_PASSWORD })
    setCsrf(login.csrf)
    expect(login.user.role).toBe('owner')

    const sku = 'K' + Date.now()
    const created = await post<{ id: number }>('/api/products', { sku, name: 'Beras Kontrak', base_unit: 'gram', min_stock_base: '1000',
      units: [{ name: '1 kg', base_qty: '1000', price: 15000, is_default: true }, { name: '1 ons', base_qty: '100', price: 1500 }] })
    const detail = await get<{ units: { id: number; name: string; rules: unknown[]; is_default: number }[] }>(`/api/products/${created.id}`)
    expect(detail.units).toHaveLength(2)
    const kg = detail.units.find((u) => u.name === '1 kg')!
    await put(`/api/units/${kg.id}/price-rules`, { min_qty: '5', price: 14000 })
    await post('/api/purchases', { date: '2026-11-23', items: [{ product_id: created.id, qty_base: '50000', line_total: 600000 }] })

    const list = await get<{ items: Record<string, unknown>[]; total: number }>(`/api/products?q=${sku}&per_page=5`)
    expect(list.items[0]).toMatchObject({ name: 'Beras Kontrak', base_unit: 'gram', unit_name: '1 kg', price: 15000 })
    expect(list.items[0]).toHaveProperty('profit')
    const shop = await get<{ items: { id: number; in_stock: boolean; units: { id: number; price: number; available: boolean }[] }[] }>(`/api/shop/products?q=${sku}`)
    expect(shop.items[0].in_stock).toBe(true)
    expect(Object.keys(shop.items[0])).not.toContain('avg_cost_base')

    const sale = await post<{ id: number; total: number }>('/api/sales', { idempotency_key: crypto.randomUUID(), payment_method: 'cash', paid_amount: 100000, discount: 0,
      items: [{ product_id: created.id, unit_id: kg.id, qty: '5' }] })
    expect(sale.total).toBe(70000) // harga bertingkat dihitung server
    const receipt = await get<{ items: { line_total: number; discount: number }[]; change_amount: number }>(`/api/sales/${sale.id}/receipt`)
    expect(receipt.change_amount).toBe(30000)
    expect(receipt.items[0]).toHaveProperty('unit_price')

    const dash = await get<Record<string, unknown> & { current: Record<string, number>; daily: unknown[]; stock_alerts: { low: unknown[]; out: unknown[] } }>('/api/dashboard?period=today')
    for (const k of ['revenue', 'cogs', 'gross_profit', 'expenses', 'net_profit', 'transactions', 'avg_transaction', 'refunds']) expect(dash.current).toHaveProperty(k)
    for (const k of ['previous', 'previous_range', 'range', 'top_profit', 'top_selling', 'payment_methods']) expect(dash).toHaveProperty(k)
    expect(dash.current.revenue).toBeGreaterThanOrEqual(70000)
    expect(Array.isArray(dash.stock_alerts.low) && Array.isArray(dash.stock_alerts.out)).toBe(true)

    const mv = await get<{ type: string; qty_base: string; balance_after: string }[]>(`/api/stock/movements?product_id=${created.id}`)
    expect(mv.map((m) => m.type)).toEqual(['sale', 'purchase'])
    expect((await get<{ items: unknown[]; total: number }>('/api/orders')).items).toBeInstanceOf(Array)
    expect(await get<{ unread: number }>('/api/notifications/unread-count')).toHaveProperty('unread')
    expect(isValidQty('5')).toBe(true)

    // halaman laporan, riwayat, pengeluaran, pengaturan, pengguna, kupon
    const today = new Date().toISOString().slice(0, 10)
    const hist = await get<{ items: { id: number; invoice_no: string; status: string; cashier: string | null }[]; total: number }>(`/api/sales?from=${today}&to=${today}`)
    expect(hist.items[0]).toHaveProperty('invoice_no')
    const sd = await get<{ items: { id: number; base_qty: string; returned_base_qty: string; qty: string; unit_name: string; cogs_total: number }[]; returns: unknown[] }>(`/api/sales/${hist.items[0].id}`)
    expect(sd.items[0]).toHaveProperty('returned_base_qty')
    const ret = await post<{ return_id: number }>(`/api/sales/${hist.items[0].id}/returns`, { reason: 'Uji', items: [{ sale_item_id: sd.items[0].id, base_qty: '1000' }] })
    expect(ret.return_id).toBeGreaterThan(0)
    const cats = await get<{ id: number; name: string }[]>('/api/expense-categories')
    await post('/api/expenses', { category_id: cats[0].id, amount: 5000, date: today, note: 'uji' })
    const ex = await get<{ items: { amount: number; category: string | null }[]; total: number }>(`/api/expenses?from=${today}&to=${today}`)
    expect(ex.total).toBeGreaterThanOrEqual(5000)
    expect(ex.items[0]).toHaveProperty('category')
    const settings = await get<{ settings: Record<string, string>; zones: unknown[] }>('/api/shop/settings')
    expect(settings.settings).toHaveProperty('store_name')
    expect((await get<{ id: number; free_shipping: number }[]>('/api/shipping-zones'))[0]).toHaveProperty('free_shipping')
    expect((await get<{ role: string }[]>('/api/users'))[0]).toHaveProperty('last_login_at')
    await post('/api/coupons', { code: 'UJI' + Date.now().toString().slice(-6), type: 'percent', value: 10, max_discount: 2000, min_order: 0 })
    expect((await get<{ used: number; is_active: number }[]>('/api/coupons'))[0]).toHaveProperty('used')
    expect((await get<unknown[]>('/api/activity')).length).toBeGreaterThan(0)
    const rp = await get<{ product_id: number; revenue: number; cogs: number; profit: number }[]>('/api/reports/products?period=today')
    expect(rp[0]).toHaveProperty('profit')
    await post('/api/auth/logout')
    expect(await get('/api/me').catch((e) => (e as InstanceType<typeof ApiError>).status)).toBe(401)
  })

  it('alur toko online: pesanan tamu (QRIS + bukti) dan akun pelanggan (COD + batal)', async () => {
    const { get, post, setCsrf, ApiError } = await import('./api')
    const shop = await get<{ items: { id: number; in_stock: boolean; units: { id: number; available: boolean }[] }[] }>('/api/shop/products?per_page=10')
    const prod = shop.items.find((x) => x.in_stock)!
    const unit = prod.units.find((u) => u.available)!
    const zones = (await get<{ zones: { id: number }[] }>('/api/shop/settings')).zones
    const items = [{ product_id: prod.id, unit_id: unit.id, qty: '2' }]
    const base = { items, shipping_zone_id: zones[0].id, recipient_name: 'Budi', recipient_phone: '081234567890', address: 'Jl. Sambisari 1', latitude: -7.75, longitude: 110.4 }

    const q = await post<{ lines: { available: boolean }[]; total: number; all_available: boolean }>('/api/shop/quote', { items, shipping_zone_id: zones[0].id })
    expect(q.lines[0]).toHaveProperty('available')
    expect(q.total).toBeGreaterThan(0)

    const key = crypto.randomUUID()
    const o1 = await post<{ order_code: string; tracking_token: string; total: number }>('/api/shop/orders', { ...base, idempotency_key: key, payment_method: 'qris' })
    const o2 = await post<{ order_code: string }>('/api/shop/orders', { ...base, idempotency_key: key, payment_method: 'qris' })
    expect(o2.order_code).toBe(o1.order_code) // checkout ganda tidak membuat pesanan kedua
    const h = { 'X-Tracking-Token': o1.tracking_token }
    const tr = await get<{ payment_status: string; items: unknown[]; shipping_fee: number }>(`/api/shop/orders/${o1.order_code}`, h)
    expect(tr.payment_status).toBe('unpaid')
    expect(tr.items).toHaveLength(1)
    const bad = await get(`/api/shop/orders/${o1.order_code}`, { 'X-Tracking-Token': 'salah' }).catch((e) => e)
    expect((bad as InstanceType<typeof ApiError>).status).toBe(404)

    const png = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), (c) => c.charCodeAt(0))
    const fd = new FormData()
    fd.append('file', new Blob([png], { type: 'image/png' }), 'bukti.png')
    await post(`/api/shop/orders/${o1.order_code}/proof`, fd, h)
    expect((await get<{ payment_status: string; order_status: string }>(`/api/shop/orders/${o1.order_code}`, h)).payment_status).toBe('pending_verification')
    const fake = new FormData()
    fake.append('file', new Blob(['bukan gambar'], { type: 'image/png' }), 'x.png')
    expect(((await post(`/api/shop/orders/${o1.order_code}/proof`, fake, h).catch((e) => e)) as InstanceType<typeof ApiError>).status).toBe(422)

    const email = `siti${Date.now()}@mail.id`
    await post('/api/shop/auth/register', { name: 'Siti', email, phone: null, password: 'rahasia123' })
    const login = await post<{ customer: { id: number; name: string }; csrf: string }>('/api/shop/auth/login', { email, password: 'rahasia123' })
    setCsrf(login.csrf)
    expect((await get<{ email: string }>('/api/shop/me')).email).toBe(email)
    await post('/api/shop/addresses', { label: 'Rumah', recipient_name: 'Siti', phone: '081234567890', address: 'Jl. Sambisari 9', latitude: -7.75, longitude: 110.4, is_default: true })
    const addrs = await get<{ label: string; latitude: string }[]>('/api/shop/addresses')
    expect(addrs[0]).toMatchObject({ label: 'Rumah' })
    const cod = await post<{ order_code: string; tracking_token: string }>('/api/shop/orders', { ...base, idempotency_key: crypto.randomUUID(), payment_method: 'cod' })
    const mine = await get<{ order_code: string; tracking_token: string }[]>('/api/shop/my-orders')
    expect(mine[0].order_code).toBe(cod.order_code)
    expect(mine[0].tracking_token).toBe(cod.tracking_token)
    await post(`/api/shop/orders/${cod.order_code}/cancel`, {}, { 'X-Tracking-Token': cod.tracking_token })
    expect((await get<{ order_status: string }>(`/api/shop/orders/${cod.order_code}`, { 'X-Tracking-Token': cod.tracking_token })).order_status).toBe('cancelled')
    await post('/api/shop/auth/logout')
    expect(((await get('/api/shop/me').catch((e) => e)) as InstanceType<typeof ApiError>).status).toBe(401)
  })
})
