<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { get, post, qs } from '../../api'
import { dateTime, rupiah } from '../../format'
import { useAuth } from '../../stores/auth'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { OrderDetail, OrderRow, Paged } from '../../types'

const route = useRoute()
const ui = useUi()
const auth = useAuth()
const dialog = useDialog()
const rows = ref<OrderRow[]>([])
const total = ref(0)
const page = ref(1)
const orderStatus = ref('')
const paymentStatus = ref('')
const detail = ref<OrderDetail | null>(null)
const loading = ref(false)
let timer: ReturnType<typeof setInterval> | undefined

const statusLabel: Record<string, string> = { awaiting_payment: 'Menunggu pembayaran', awaiting_verification: 'Menunggu verifikasi', awaiting_processing: 'Menunggu diproses', preparing: 'Sedang disiapkan', delivering: 'Dalam pengantaran', completed: 'Selesai', cancelled: 'Dibatalkan' }
const payLabel: Record<string, string> = { unpaid: 'Belum dibayar', pending_verification: 'Menunggu verifikasi', paid: 'Lunas', rejected: 'Ditolak', refunded: 'Dikembalikan' }
const next: Record<string, [string, string]> = { awaiting_processing: ['preparing', 'Mulai siapkan'], preparing: ['delivering', 'Kirim / antar'], delivering: ['completed', 'Tandai selesai'] }
const cancellable = ['awaiting_payment', 'awaiting_verification', 'awaiting_processing', 'preparing', 'delivering']

async function load(): Promise<void> {
  loading.value = true
  try {
    const r = await get<Paged<OrderRow>>('/api/orders' + qs({ order_status: orderStatus.value, payment_status: paymentStatus.value, page: page.value }))
    rows.value = r.items; total.value = r.total
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal memuat pesanan') } finally { loading.value = false }
}
const open = async (id: number): Promise<void> => { detail.value = await get<OrderDetail>(`/api/orders/${id}`) }
onMounted(() => { load(); if (route.query.open) open(Number(route.query.open)); timer = setInterval(() => !document.hidden && load(), 30000) })
onBeforeUnmount(() => clearInterval(timer))
watch([orderStatus, paymentStatus], () => { page.value = 1; load() })
watch(page, load)
watch(() => route.query.open, (v) => v && open(Number(v)))

async function act(fn: () => Promise<unknown>, okMsg: string): Promise<void> {
  try { await fn(); ui.ok(okMsg); if (detail.value) await open(detail.value.id); await load() } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
const approve = (o: OrderDetail): Promise<void> => act(() => post(`/api/orders/${o.id}/verify`, { approve: true }), 'Pembayaran disetujui; penjualan tercatat')
async function reject(o: OrderDetail): Promise<void> {
  const reason = await dialog.ask({ title: 'Tolak bukti pembayaran', input: 'Alasan (dikirim ke catatan pesanan)', danger: true, confirmText: 'Tolak' })
  if (reason) await act(() => post(`/api/orders/${o.id}/verify`, { approve: false, reason }), 'Bukti pembayaran ditolak')
}
async function advance(o: OrderDetail, to: string): Promise<void> {
  if (to === 'completed' && o.payment_method === 'cod' && !(await dialog.confirm('Tandai selesai?', 'Pembayaran tunai (COD) akan dicatat sebagai diterima dan penjualan masuk laporan.'))) return
  await act(() => post(`/api/orders/${o.id}/status`, { to }), 'Status diperbarui')
}
async function cancel(o: OrderDetail): Promise<void> {
  const reason = await dialog.ask({ title: `Batalkan ${o.order_code}?`, message: 'Stok dikembalikan. Bila sudah dibayar, pembayaran ditandai dikembalikan (refund dilakukan manual).', input: 'Alasan pembatalan', danger: true, confirmText: 'Batalkan pesanan' })
  if (reason) await act(() => post(`/api/orders/${o.id}/cancel`, { reason }), 'Pesanan dibatalkan')
}
const badge = (s: string): string => (s === 'completed' || s === 'paid' ? 'bg-brand-100 text-brand-700' : s === 'cancelled' || s === 'rejected' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800')
</script>

<template>
  <section class="mx-auto max-w-6xl space-y-3">
    <div class="flex flex-wrap items-center gap-2"><h1 class="mr-auto text-xl font-bold">Pesanan online</h1>
      <select v-model="orderStatus" class="input max-w-[14rem]" aria-label="Status pesanan"><option value="">Semua status pesanan</option><option v-for="(l, k) in statusLabel" :key="k" :value="k">{{ l }}</option></select>
      <select v-model="paymentStatus" class="input max-w-[12rem]" aria-label="Status pembayaran"><option value="">Semua pembayaran</option><option v-for="(l, k) in payLabel" :key="k" :value="k">{{ l }}</option></select>
      <button class="btn-ghost" @click="load">Muat ulang</button></div>
    <div class="card overflow-x-auto !p-0"><table class="w-full text-left text-sm">
      <thead class="border-b bg-stone-50 text-xs text-stone-500"><tr><th class="p-2">Kode</th><th class="p-2">Penerima</th><th class="p-2">Total</th><th class="p-2">Bayar</th><th class="p-2">Status pesanan</th><th class="p-2">Waktu</th></tr></thead>
      <tbody class="divide-y">
        <tr v-if="loading && !rows.length"><td colspan="6" class="p-4 text-stone-500">Memuat…</td></tr>
        <tr v-else-if="!rows.length"><td colspan="6" class="p-4 text-stone-500">Belum ada pesanan.</td></tr>
        <tr v-for="r in rows" :key="r.id" class="cursor-pointer hover:bg-stone-50" @click="open(r.id)">
          <td class="p-2 font-medium">{{ r.order_code }}</td><td class="p-2">{{ r.recipient_name }}</td><td class="p-2">{{ rupiah(r.total) }}</td>
          <td class="p-2"><span class="rounded px-2 text-xs" :class="badge(r.payment_status)">{{ r.payment_method.toUpperCase() }} · {{ payLabel[r.payment_status] }}</span></td>
          <td class="p-2"><span class="rounded px-2 text-xs" :class="badge(r.order_status)">{{ statusLabel[r.order_status] }}</span></td><td class="p-2 text-xs text-stone-500">{{ dateTime(r.created_at) }}</td></tr>
      </tbody></table></div>
    <div class="flex items-center justify-between text-sm text-stone-500"><span>{{ total }} pesanan</span>
      <span class="flex items-center gap-2"><button class="btn-ghost !py-1" :disabled="page <= 1" @click="page--">‹</button>{{ page }}<button class="btn-ghost !py-1" :disabled="page * 20 >= total" @click="page++">›</button></span></div>

    <div v-if="detail" class="fixed inset-0 z-50 overflow-auto bg-black/40 p-4" role="dialog" aria-modal="true">
      <div class="card mx-auto w-full max-w-xl space-y-3">
        <div class="flex justify-between"><h2 class="font-semibold">{{ detail.order_code }}</h2><button class="text-stone-500" aria-label="Tutup" @click="detail = null">✕</button></div>
        <div class="flex flex-wrap gap-2 text-xs"><span class="rounded px-2 py-0.5" :class="badge(detail.order_status)">{{ statusLabel[detail.order_status] }}</span><span class="rounded px-2 py-0.5" :class="badge(detail.payment_status)">{{ detail.payment_method.toUpperCase() }} · {{ payLabel[detail.payment_status] }}</span></div>
        <div class="text-sm"><b>{{ detail.recipient_name }}</b> · <a :href="`tel:${detail.recipient_phone}`" class="text-brand-700">{{ detail.recipient_phone }}</a><div>{{ detail.address }}</div>
          <a v-if="detail.latitude" class="text-brand-700 underline" :href="`https://www.openstreetmap.org/?mlat=${detail.latitude}&mlon=${detail.longitude}#map=17/${detail.latitude}/${detail.longitude}`" target="_blank" rel="noopener">Lihat lokasi di peta</a>
          <div v-if="detail.note" class="text-stone-500">Catatan: {{ detail.note }}</div></div>
        <ul class="divide-y text-sm"><li v-for="(i, n) in detail.items" :key="n" class="flex justify-between py-1"><span>{{ i.product_name }} — {{ Number(i.qty) }} × {{ i.unit_name }}</span><span>{{ rupiah(i.line_total) }}</span></li></ul>
        <div class="space-y-0.5 text-right text-sm"><div>Subtotal {{ rupiah(detail.subtotal) }}</div><div v-if="detail.discount_total">Diskon -{{ rupiah(detail.discount_total) }}</div><div>Ongkir {{ rupiah(detail.shipping_fee) }}</div><div class="text-base font-bold">Total {{ rupiah(detail.total) }}</div></div>
        <div v-if="detail.proofs.length" class="space-y-2"><div class="text-sm font-semibold">Bukti pembayaran</div>
          <a v-for="p in detail.proofs" :key="p.id" :href="`/api/proofs/${p.id}`" target="_blank" rel="noopener"><img :src="`/api/proofs/${p.id}`" :alt="`Bukti ${dateTime(p.uploaded_at)}`" class="max-h-72 rounded-lg border" /></a></div>
        <p v-if="detail.payment_status === 'pending_verification'" class="rounded-lg bg-amber-50 p-2 text-xs text-amber-800">Periksa bukti di aplikasi bank/QRIS Anda sebelum menyetujui. Mengunggah gambar belum berarti pembayaran berhasil.</p>
        <div class="flex flex-wrap justify-end gap-2">
          <template v-if="detail.payment_status === 'pending_verification' && auth.can('payment.verify')"><button class="btn-danger" @click="reject(detail)">Tolak</button><button class="btn-primary" @click="approve(detail)">Setujui pembayaran</button></template>
          <button v-if="next[detail.order_status]" class="btn-primary" @click="advance(detail, next[detail.order_status][0])">{{ next[detail.order_status][1] }}</button>
          <button v-if="cancellable.includes(detail.order_status)" class="btn-ghost text-red-600" @click="cancel(detail)">Batalkan pesanan</button>
        </div>
      </div>
    </div>
  </section>
</template>
