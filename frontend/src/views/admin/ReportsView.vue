<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import PeriodPicker from '../../components/PeriodPicker.vue'
import { get } from '../../api'
import { rupiah } from '../../format'
import { newPeriod, periodQuery, periodValid } from '../../period'
import { useAuth } from '../../stores/auth'
import { useUi } from '../../stores/ui'
import type { Dashboard, ProductProfit } from '../../types'

const ui = useUi()
const auth = useAuth()
const p = reactive(newPeriod('this_month'))
const dash = ref<Dashboard | null>(null)
const products = ref<ProductProfit[]>([])
const loading = ref(false)
const methodNames: Record<string, string> = { cash: 'Tunai', qris: 'QRIS', transfer: 'Transfer', cod: 'COD' }
const exports = [['sales', 'Penjualan'], ['products', 'Laba per produk'], ['expenses', 'Pengeluaran'], ['purchases', 'Pembelian stok']] as const

async function load(): Promise<void> {
  if (!periodValid(p)) return
  loading.value = true
  try {
    const q = periodQuery(p)
    ;[dash.value, products.value] = await Promise.all([get<Dashboard>('/api/dashboard' + q), get<ProductProfit[]>('/api/reports/products' + q)])
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal memuat laporan') } finally { loading.value = false }
}
onMounted(load)
watch(p, load)
</script>

<template>
  <section class="mx-auto max-w-5xl space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-2"><h1 class="text-xl font-bold">Laporan keuangan</h1><PeriodPicker v-model="p" /></div>
    <p v-if="loading && !dash" class="text-sm text-stone-500">Memuat…</p>
    <template v-if="dash">
      <div class="card"><h2 class="mb-2 text-sm font-semibold">Ringkasan {{ dash.range[0] }} s.d. {{ dash.range[1] }}</h2>
        <table class="w-full text-sm"><tbody class="divide-y">
          <tr><td class="py-1.5">Penjualan kotor ({{ dash.current.transactions }} transaksi)</td><td class="text-right">{{ rupiah(dash.current.gross_sales) }}</td></tr>
          <tr><td class="py-1.5 text-stone-500">dari itu diskon yang diberikan</td><td class="text-right text-stone-500">{{ rupiah(dash.current.discounts) }}</td></tr>
          <tr><td class="py-1.5">Retur / refund</td><td class="text-right">-{{ rupiah(dash.current.refunds) }}</td></tr>
          <tr class="font-semibold"><td class="py-1.5">Omzet</td><td class="text-right">{{ rupiah(dash.current.revenue) }}</td></tr>
          <tr><td class="py-1.5">HPP (modal barang terjual)</td><td class="text-right">-{{ rupiah(dash.current.cogs) }}</td></tr>
          <tr class="font-semibold"><td class="py-1.5">Laba kotor</td><td class="text-right">{{ rupiah(dash.current.gross_profit) }}</td></tr>
          <tr><td class="py-1.5">Pengeluaran operasional</td><td class="text-right">-{{ rupiah(dash.current.expenses) }}</td></tr>
          <tr class="text-base font-bold"><td class="py-2">Laba bersih</td><td class="text-right" :class="dash.current.net_profit < 0 && 'text-red-600'">{{ rupiah(dash.current.net_profit) }}</td></tr>
        </tbody></table>
        <p class="mt-2 text-xs text-stone-400">Pembelian stok bukan pengeluaran: biayanya masuk HPP saat barang terjual. Pesanan online baru dihitung setelah pembayaran diverifikasi (QRIS) atau pesanan selesai (COD). Transaksi dibatalkan tidak dihitung.</p></div>
      <div class="grid gap-4 md:grid-cols-2">
        <div class="card overflow-x-auto"><h2 class="mb-2 text-sm font-semibold">Keuntungan per produk</h2>
          <p v-if="!products.length" class="text-sm text-stone-400">Belum ada penjualan pada periode ini.</p>
          <table v-else class="w-full text-left text-sm"><thead class="text-xs text-stone-500"><tr><th class="py-1">Produk</th><th>Omzet</th><th>HPP</th><th>Laba</th></tr></thead>
            <tbody class="divide-y"><tr v-for="r in products" :key="r.product_id"><td class="py-1.5">{{ r.name }}</td><td>{{ rupiah(r.revenue) }}</td><td>{{ rupiah(r.cogs) }}</td><td class="font-medium">{{ rupiah(r.profit) }}</td></tr></tbody></table></div>
        <div class="card"><h2 class="mb-2 text-sm font-semibold">Metode pembayaran</h2>
          <p v-if="!dash.payment_methods.length" class="text-sm text-stone-400">Belum ada transaksi.</p>
          <ul class="divide-y text-sm"><li v-for="m in dash.payment_methods" :key="m.method" class="flex justify-between py-1.5"><span>{{ methodNames[m.method] ?? m.method }} ({{ m.count }})</span><b>{{ rupiah(m.total) }}</b></li></ul></div>
      </div>
      <div v-if="auth.can('report.export')" class="card"><h2 class="mb-2 text-sm font-semibold">Ekspor CSV (dibuka di Excel)</h2>
        <div class="flex flex-wrap gap-2"><a v-for="e in exports" :key="e[0]" class="btn-ghost" :href="`/api/reports/export/${e[0]}${periodQuery(p)}`" download>{{ e[1] }}</a></div></div>
    </template>
  </section>
</template>
