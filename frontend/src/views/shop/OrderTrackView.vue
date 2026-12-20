<script setup lang="ts">
import { shrinkImage } from '../../imageResize'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { ApiError, get, post } from '../../api'
import { dateTime, fileUrl, rupiah } from '../../format'
import { tokenFor, useCustomer } from '../../stores/customer'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { TrackedOrder } from '../../types'

const route = useRoute()
const ui = useUi()
const dialog = useDialog()
const cust = useCustomer()
const code = String(route.params.code)
const token = String(route.query.t ?? '') || tokenFor(code)
const order = ref<TrackedOrder | null>(null)
const error = ref('')
const file = ref<File | null>(null)
const busy = ref(false)
let timer: ReturnType<typeof setInterval> | undefined

const statusLabel: Record<string, string> = { awaiting_payment: 'Menunggu pembayaran', awaiting_verification: 'Menunggu verifikasi', awaiting_processing: 'Menunggu diproses', preparing: 'Sedang disiapkan', delivering: 'Dalam pengantaran', completed: 'Selesai', cancelled: 'Dibatalkan' }
const payLabel: Record<string, string> = { unpaid: 'Belum dibayar', pending_verification: 'Menunggu verifikasi', paid: 'Lunas', rejected: 'Bukti ditolak', refunded: 'Dikembalikan' }
const steps = computed(() => (order.value?.payment_method === 'qris'
  ? ['awaiting_payment', 'awaiting_verification', 'awaiting_processing', 'preparing', 'delivering', 'completed']
  : ['awaiting_processing', 'preparing', 'delivering', 'completed']))
const stepIndex = computed(() => steps.value.indexOf(order.value?.order_status ?? ''))
const needsPayment = computed(() => order.value?.payment_method === 'qris' && order.value.order_status !== 'cancelled' && ['unpaid', 'rejected'].includes(order.value.payment_status))
const canCancel = computed(() => !!order.value && ['awaiting_payment', 'awaiting_processing'].includes(order.value.order_status) && order.value.payment_status !== 'paid')

async function load(): Promise<void> {
  try { order.value = await get<TrackedOrder>(`/api/shop/orders/${encodeURIComponent(code)}`, { 'X-Tracking-Token': token }); error.value = '' }
  catch (e) { error.value = e instanceof ApiError && e.status === 404 ? 'Pesanan tidak ditemukan. Pastikan tautan pelacakan yang Anda buka benar.' : e instanceof Error ? e.message : 'Gagal memuat pesanan' }
}
onMounted(() => { cust.loadShop().catch(() => {}); load(); timer = setInterval(() => !document.hidden && load(), 20000) })
onBeforeUnmount(() => clearInterval(timer))

async function upload(): Promise<void> {
  if (!file.value) return
  const fd = new FormData(); fd.append('file', await shrinkImage(file.value, 1600))
  busy.value = true
  try { await post(`/api/shop/orders/${encodeURIComponent(code)}/proof`, fd, { 'X-Tracking-Token': token }); ui.ok('Bukti pembayaran terkirim. Menunggu verifikasi toko.'); file.value = null; await load() }
  catch (e) { ui.error(e instanceof Error ? e.message : 'Unggah gagal') } finally { busy.value = false }
}
async function cancel(): Promise<void> {
  if (!(await dialog.confirm('Batalkan pesanan ini?', 'Pesanan yang dibatalkan tidak dapat diaktifkan kembali.', true))) return
  try { await post(`/api/shop/orders/${encodeURIComponent(code)}/cancel`, {}, { 'X-Tracking-Token': token }); ui.ok('Pesanan dibatalkan'); await load() } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
</script>

<template>
  <section class="mx-auto max-w-2xl space-y-3">
    <p v-if="error" class="card text-sm text-red-700" role="alert">{{ error }}</p>
    <p v-else-if="!order" class="text-sm text-stone-500">Memuat pesanan…</p>
    <template v-else>
      <div v-if="route.query.baru" class="rounded-2xl bg-brand-50 p-3 text-sm text-brand-700"><b>Pesanan berhasil dibuat.</b> Simpan halaman ini (atau tautannya) untuk memantau status pesanan Anda.</div>
      <div class="card space-y-1"><div class="flex flex-wrap items-center justify-between gap-2"><h1 class="text-lg font-bold">{{ order.order_code }}</h1><span class="rounded px-2 py-0.5 text-xs" :class="order.order_status === 'cancelled' ? 'bg-red-100 text-red-700' : order.order_status === 'completed' ? 'bg-brand-100 text-brand-700' : 'bg-amber-100 text-amber-800'">{{ statusLabel[order.order_status] }}</span></div>
        <div class="text-xs text-stone-500">{{ dateTime(order.created_at) }} · {{ order.payment_method.toUpperCase() }} · {{ payLabel[order.payment_status] }}</div></div>
      <ol v-if="order.order_status !== 'cancelled'" class="card flex justify-between text-center text-[11px]" aria-label="Tahapan pesanan">
        <li v-for="(s, i) in steps" :key="s" class="flex-1" :class="i <= stepIndex ? 'font-semibold text-brand-700' : 'text-stone-400'"><div class="mx-auto mb-1 h-2 w-2 rounded-full" :class="i <= stepIndex ? 'bg-brand-600' : 'bg-stone-300'" />{{ statusLabel[s] }}</li></ol>

      <div v-if="needsPayment" class="card space-y-3 text-sm"><h2 class="font-semibold">Pembayaran QRIS</h2>
        <p v-if="order.payment_status === 'rejected'" class="rounded-lg bg-red-50 p-2 text-red-700">Bukti pembayaran sebelumnya ditolak oleh toko. Silakan periksa nominal lalu unggah bukti yang benar.</p>
        <ol class="list-decimal space-y-1 pl-5 text-stone-600"><li>Scan QRIS di bawah menggunakan aplikasi pembayaran Anda.</li><li>Bayar <b>tepat {{ rupiah(order.total) }}</b>.</li><li>Unggah bukti pembayaran. Pesanan baru diproses setelah toko memverifikasi pembayaran.</li></ol>
        <img v-if="fileUrl(cust.shop?.settings.qris_image ?? null)" :src="fileUrl(cust.shop?.settings.qris_image ?? null)!" alt="QRIS toko" class="mx-auto max-h-80 rounded-xl border" />
        <p v-else class="rounded-lg bg-amber-50 p-2 text-amber-800">Gambar QRIS belum diatur toko. Silakan hubungi toko untuk melakukan pembayaran.</p>
        <div><label class="label" for="pf">Bukti pembayaran (JPG/PNG/WebP, maks 5 MB)</label><input id="pf" type="file" accept="image/jpeg,image/png,image/webp" @change="file = ($event.target as HTMLInputElement).files?.[0] ?? null" /></div>
        <button class="btn-primary w-full" :disabled="!file || busy" @click="upload">{{ busy ? 'Mengunggah…' : 'Kirim bukti pembayaran' }}</button></div>
      <p v-else-if="order.payment_status === 'pending_verification'" class="card text-sm text-amber-800">Bukti pembayaran Anda sudah diterima dan sedang diverifikasi toko. Mengunggah bukti belum berarti pembayaran berhasil sampai toko mengonfirmasi.</p>
      <p v-else-if="order.payment_method === 'cod' && order.order_status !== 'cancelled' && order.payment_status !== 'paid'" class="card text-sm">Bayar tunai saat barang diterima sebesar <b>{{ rupiah(order.total) }}</b>. Mohon siapkan uang pas.</p>

      <div class="card space-y-2 text-sm"><h2 class="font-semibold">Rincian</h2>
        <ul class="divide-y"><li v-for="(i, n) in order.items" :key="n" class="flex justify-between gap-2 py-1"><span>{{ i.product_name }} — {{ Number(i.qty) }} × {{ i.unit_name }}</span><span>{{ rupiah(i.line_total) }}</span></li></ul>
        <div class="space-y-0.5 border-t pt-2 text-right"><div>Subtotal {{ rupiah(order.subtotal) }}</div><div v-if="order.discount_total">Diskon -{{ rupiah(order.discount_total) }}</div><div>Ongkir {{ order.shipping_fee ? rupiah(order.shipping_fee) : 'Gratis' }}</div><div class="text-base font-bold">Total {{ rupiah(order.total) }}</div></div>
        <div class="border-t pt-2 text-stone-600"><b>{{ order.recipient_name }}</b><br />{{ order.address }}</div></div>
      <button v-if="canCancel" class="btn-ghost w-full text-red-600" @click="cancel">Batalkan pesanan</button>
    </template>
  </section>
</template>
