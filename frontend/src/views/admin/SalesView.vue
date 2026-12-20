<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import PeriodPicker from '../../components/PeriodPicker.vue'
import { get, post, qs } from '../../api'
import { dateTime, rupiah } from '../../format'
import { newPeriod, periodValid } from '../../period'
import { useAuth } from '../../stores/auth'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { Paged, SaleDetail, SaleItem, SaleRow } from '../../types'

const ui = useUi()
const auth = useAuth()
const dialog = useDialog()
const p = reactive(newPeriod('today'))
const rows = ref<SaleRow[]>([])
const total = ref(0)
const page = ref(1)
const detail = ref<SaleDetail | null>(null)
const retQty = ref<Record<number, string>>({})
const retReason = ref('')
const loading = ref(false)
const statusLabel: Record<string, string> = { completed: 'Selesai', voided: 'Dibatalkan', partially_returned: 'Retur sebagian', returned: 'Diretur' }
const methodNames: Record<string, string> = { cash: 'Tunai', qris: 'QRIS', transfer: 'Transfer', cod: 'COD' }

function range(): { from: string; to: string } {
  if (p.period === 'custom') return { from: p.from, to: p.to }
  const d = new Date(); const f = (x: Date): string => `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`
  if (p.period === 'yesterday') d.setDate(d.getDate() - 1)
  const to = f(d)
  const start = new Date(d)
  if (p.period === 'this_week') start.setDate(d.getDate() - ((d.getDay() + 6) % 7))
  else if (p.period === 'this_month') start.setDate(1)
  else if (p.period === 'last_7') start.setDate(d.getDate() - 6)
  else if (p.period === 'last_30') start.setDate(d.getDate() - 29)
  else if (p.period === 'last_month') { start.setMonth(d.getMonth() - 1, 1); const end = new Date(d.getFullYear(), d.getMonth(), 0); return { from: f(start), to: f(end) } }
  return { from: f(start), to }
}
async function load(): Promise<void> {
  if (!periodValid(p)) return
  loading.value = true
  try { const r = await get<Paged<SaleRow>>('/api/sales' + qs({ ...range(), page: page.value })); rows.value = r.items; total.value = r.total }
  catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal memuat transaksi') } finally { loading.value = false }
}
onMounted(load)
watch(p, () => { page.value = 1; load() })
watch(page, load)

async function open(id: number): Promise<void> { detail.value = await get<SaleDetail>(`/api/sales/${id}`); retQty.value = {}; retReason.value = '' }
const remainingBase = (i: SaleItem): number => Number(i.base_qty) - Number(i.returned_base_qty)
const maxQty = (i: SaleItem): number => Math.round((remainingBase(i) / Number(i.base_qty)) * Number(i.qty) * 1000) / 1000
const retItems = (): { sale_item_id: number; base_qty: string }[] => (detail.value?.items ?? []).flatMap((i) => {
  const q = parseFloat(retQty.value[i.id] ?? '')
  if (!(q > 0)) return []
  const base = q >= maxQty(i) ? remainingBase(i) : Math.round(((q * Number(i.base_qty)) / Number(i.qty)) * 1000) / 1000
  return [{ sale_item_id: i.id, base_qty: String(base) }]
})
async function afterAction(msg: string): Promise<void> { ui.ok(msg); if (detail.value) await open(detail.value.id); await load() }
async function doVoid(): Promise<void> {
  const reason = await dialog.ask({ title: `Batalkan ${detail.value?.invoice_no}?`, message: 'Seluruh barang dikembalikan ke stok dan transaksi tidak dihitung di laporan.', input: 'Alasan pembatalan', danger: true, confirmText: 'Batalkan transaksi' })
  if (!reason || !detail.value) return
  try { await post(`/api/sales/${detail.value.id}/void`, { reason }); await afterAction('Transaksi dibatalkan') } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
async function doReturn(): Promise<void> {
  const items = retItems()
  if (!detail.value || !items.length || !retReason.value.trim()) return ui.error('Isi jumlah retur dan alasan')
  if (!(await dialog.confirm('Proses retur?', 'Stok barang diretur dikembalikan dan omzet berkurang sebesar nilai retur.'))) return
  try { await post(`/api/sales/${detail.value.id}/returns`, { reason: retReason.value, items }); await afterAction('Retur diproses') } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
const badge = (s: string): string => (s === 'completed' ? 'bg-brand-100 text-brand-700' : s === 'voided' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800')
</script>

<template>
  <section class="mx-auto max-w-5xl space-y-3">
    <div class="flex flex-wrap items-end justify-between gap-2"><h1 class="text-xl font-bold">Riwayat penjualan</h1><PeriodPicker v-model="p" /></div>
    <div class="card overflow-x-auto !p-0"><table class="w-full text-left text-sm">
      <thead class="border-b bg-stone-50 text-xs text-stone-500"><tr><th class="p-2">Invoice</th><th class="p-2">Waktu</th><th class="p-2">Kanal</th><th class="p-2">Bayar</th><th class="p-2">Total</th><th class="p-2">Status</th></tr></thead>
      <tbody class="divide-y">
        <tr v-if="loading && !rows.length"><td colspan="6" class="p-4 text-stone-500">Memuat…</td></tr>
        <tr v-else-if="!rows.length"><td colspan="6" class="p-4 text-stone-500">Tidak ada transaksi pada periode ini.</td></tr>
        <tr v-for="r in rows" :key="r.id" class="cursor-pointer hover:bg-stone-50" @click="open(r.id)">
          <td class="p-2 font-medium">{{ r.invoice_no }}</td><td class="p-2 text-xs">{{ dateTime(r.sold_at) }}</td><td class="p-2">{{ r.channel === 'pos' ? 'Kasir' : 'Online' }}</td>
          <td class="p-2">{{ methodNames[r.payment_method] ?? r.payment_method }}</td><td class="p-2">{{ rupiah(r.total) }}</td><td class="p-2"><span class="rounded px-2 text-xs" :class="badge(r.status)">{{ statusLabel[r.status] }}</span></td></tr>
      </tbody></table></div>
    <div class="flex items-center justify-between text-sm text-stone-500"><span>{{ total }} transaksi</span>
      <span class="flex items-center gap-2"><button class="btn-ghost !py-1" :disabled="page <= 1" @click="page--">‹</button>{{ page }}<button class="btn-ghost !py-1" :disabled="page * 20 >= total" @click="page++">›</button></span></div>

    <div v-if="detail" class="fixed inset-0 z-50 overflow-auto bg-black/40 p-4" role="dialog" aria-modal="true">
      <div class="card mx-auto w-full max-w-xl space-y-3">
        <div class="flex justify-between"><h2 class="font-semibold">{{ detail.invoice_no }}</h2><button class="text-stone-500" aria-label="Tutup" @click="detail = null">✕</button></div>
        <div class="text-sm text-stone-500">{{ dateTime(detail.sold_at) }} · Kasir: {{ detail.cashier ?? '-' }} · <span class="rounded px-2 text-xs" :class="badge(detail.status)">{{ statusLabel[detail.status] }}</span></div>
        <p v-if="detail.void_reason" class="rounded-lg bg-red-50 p-2 text-sm text-red-700">Dibatalkan: {{ detail.void_reason }}</p>
        <table class="w-full text-left text-sm"><thead class="text-xs text-stone-500"><tr><th class="py-1">Barang</th><th>Qty</th><th>Total</th><th>HPP</th><th v-if="auth.can('sale.return') && ['completed','partially_returned'].includes(detail.status)">Retur</th></tr></thead>
          <tbody class="divide-y"><tr v-for="i in detail.items" :key="i.id"><td class="py-1.5">{{ i.product_name }}<div class="text-xs text-stone-400">{{ rupiah(i.unit_price) }} / {{ i.unit_name }}</div></td><td>{{ Number(i.qty) }} × {{ i.unit_name }}</td><td>{{ rupiah(i.line_total) }}</td><td>{{ rupiah(i.cogs_total) }}</td>
            <td v-if="auth.can('sale.return') && ['completed','partially_returned'].includes(detail.status)"><input v-if="remainingBase(i) > 0" v-model="retQty[i.id]" class="input !w-20 !py-1" inputmode="decimal" :placeholder="`maks ${maxQty(i)}`" :aria-label="`Jumlah retur ${i.product_name}`" /><span v-else class="text-xs text-stone-400">Sudah diretur</span></td></tr></tbody></table>
        <div class="space-y-0.5 text-right text-sm"><div>Subtotal {{ rupiah(detail.subtotal) }}</div><div v-if="detail.discount_total">Diskon -{{ rupiah(detail.discount_total) }}</div><div class="text-base font-bold">Total {{ rupiah(detail.total) }}</div></div>
        <div v-if="detail.returns.length" class="text-sm"><div class="font-semibold">Riwayat retur</div><ul class="divide-y"><li v-for="r in detail.returns" :key="r.id" class="flex justify-between py-1"><span>{{ dateTime(r.created_at) }} · {{ r.reason }}</span><span>-{{ rupiah(r.refund_total) }}</span></li></ul></div>
        <template v-if="auth.can('sale.return') && ['completed','partially_returned'].includes(detail.status)">
          <div><label class="label" for="rr">Alasan retur</label><input id="rr" v-model="retReason" class="input" /></div>
          <button class="btn-primary w-full" @click="doReturn">Proses retur barang terisi</button></template>
        <button v-if="auth.can('sale.void') && detail.status === 'completed'" class="btn-ghost w-full text-red-600" @click="doVoid">Batalkan seluruh transaksi</button>
      </div>
    </div>
  </section>
</template>
