<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import LineChart from '../../components/LineChart.vue'
import StatCard from '../../components/StatCard.vue'
import { get, qs } from '../../api'
import { rupiah, ymd } from '../../format'
import { useUi } from '../../stores/ui'
import type { Dashboard } from '../../types'

const ui = useUi()
const periods = [
  ['today', 'Hari ini'], ['yesterday', 'Kemarin'], ['this_week', 'Minggu ini'], ['this_month', 'Bulan ini'],
  ['last_month', 'Bulan lalu'], ['last_7', '7 hari terakhir'], ['last_30', '30 hari terakhir'], ['custom', 'Rentang khusus'],
] as const
const period = ref<string>('today')
const from = ref(ymd(new Date()))
const to = ref(ymd(new Date()))
const data = ref<Dashboard | null>(null)
const loading = ref(false)
const methodNames: Record<string, string> = { cash: 'Tunai', qris: 'QRIS', transfer: 'Transfer', cod: 'COD' }

async function load(): Promise<void> {
  if (period.value === 'custom' && (!from.value || !to.value || from.value > to.value)) return
  loading.value = true
  try {
    data.value = await get<Dashboard>('/api/dashboard' + (period.value === 'custom' ? qs({ from: from.value, to: to.value }) : qs({ period: period.value })))
  } catch (e) {
    ui.error(e instanceof Error ? e.message : 'Gagal memuat dashboard')
  } finally {
    loading.value = false
  }
}
onMounted(load)
watch([period, from, to], load)

const labels = computed(() => data.value?.daily.map((d) => d.date.slice(5)) ?? [])
const series = computed(() => [
  { name: 'Omzet', values: data.value?.daily.map((d) => d.revenue) ?? [], color: '#0ea5e9' },
  { name: 'Laba kotor', values: data.value?.daily.map((d) => d.profit) ?? [], color: '#10b981' },
])
</script>

<template>
  <section class="mx-auto max-w-6xl space-y-4">
    <div class="flex flex-wrap items-end gap-2">
      <h1 class="mr-auto text-xl font-bold">Dashboard</h1>
      <div><label class="label" for="per">Periode</label>
        <select id="per" v-model="period" class="input"><option v-for="p in periods" :key="p[0]" :value="p[0]">{{ p[1] }}</option></select></div>
      <template v-if="period === 'custom'">
        <div><label class="label" for="f">Dari</label><input id="f" v-model="from" type="date" class="input" /></div>
        <div><label class="label" for="t">Sampai</label><input id="t" v-model="to" type="date" class="input" /></div>
      </template>
    </div>
    <p v-if="period === 'custom' && from > to" class="rounded-lg bg-amber-50 p-2 text-sm text-amber-800">Tanggal awal tidak boleh setelah tanggal akhir.</p>
    <p v-if="loading && !data" class="text-sm text-stone-500">Memuat data…</p>
    <template v-if="data">
      <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Omzet (setelah diskon & retur)" :value="data.current.revenue" :previous="data.previous.revenue" />
        <StatCard label="HPP (modal barang terjual)" :value="data.current.cogs" :previous="data.previous.cogs" />
        <StatCard label="Laba kotor" :value="data.current.gross_profit" :previous="data.previous.gross_profit" />
        <StatCard label="Pengeluaran operasional" :value="data.current.expenses" :previous="data.previous.expenses" />
        <StatCard label="Laba bersih" :value="data.current.net_profit" :previous="data.previous.net_profit" hint="Laba kotor − pengeluaran" />
        <StatCard label="Jumlah transaksi" :value="data.current.transactions" :previous="data.previous.transactions" :money="false" />
        <StatCard label="Rata-rata transaksi" :value="data.current.avg_transaction" :previous="data.previous.avg_transaction" />
        <StatCard label="Retur / refund" :value="data.current.refunds" />
      </div>
      <div class="card"><h2 class="mb-2 text-sm font-semibold">Penjualan & keuntungan harian</h2>
        <LineChart :labels="labels" :series="series" /></div>
      <div class="grid gap-3 md:grid-cols-2">
        <div class="card"><h2 class="mb-2 text-sm font-semibold">Produk paling menguntungkan</h2>
          <p v-if="!data.top_profit.length" class="text-sm text-stone-400">Belum ada penjualan pada periode ini.</p>
          <ul class="divide-y text-sm"><li v-for="p in data.top_profit" :key="p.product_id" class="flex justify-between py-1.5"><span>{{ p.name }}</span><b>{{ rupiah(p.profit) }}</b></li></ul></div>
        <div class="card"><h2 class="mb-2 text-sm font-semibold">Produk paling laris (jumlah transaksi)</h2>
          <p v-if="!data.top_selling.length" class="text-sm text-stone-400">Belum ada penjualan pada periode ini.</p>
          <ul class="divide-y text-sm"><li v-for="p in data.top_selling" :key="p.product_id" class="flex justify-between py-1.5"><span>{{ p.name }}</span><b>{{ p.transactions }}×</b></li></ul></div>
        <div class="card"><h2 class="mb-2 text-sm font-semibold">Stok menipis & habis</h2>
          <p v-if="!data.stock_alerts.low.length && !data.stock_alerts.out.length" class="text-sm text-stone-400">Semua stok aman.</p>
          <ul class="divide-y text-sm">
            <li v-for="p in data.stock_alerts.out" :key="'o' + p.id" class="flex justify-between py-1.5"><span>{{ p.name }}</span><span class="rounded bg-red-100 px-2 text-xs text-red-700">Habis</span></li>
            <li v-for="p in data.stock_alerts.low" :key="'l' + p.id" class="flex justify-between py-1.5"><span>{{ p.name }}</span><span class="text-amber-700">{{ Number(p.stock_base) }} {{ p.base_unit }} (min {{ Number(p.min_stock_base) }})</span></li>
          </ul></div>
        <div class="card"><h2 class="mb-2 text-sm font-semibold">Metode pembayaran</h2>
          <p v-if="!data.payment_methods.length" class="text-sm text-stone-400">Belum ada transaksi.</p>
          <ul class="divide-y text-sm"><li v-for="m in data.payment_methods" :key="m.method" class="flex justify-between py-1.5"><span>{{ methodNames[m.method] ?? m.method }} ({{ m.count }})</span><b>{{ rupiah(m.total) }}</b></li></ul></div>
      </div>
    </template>
  </section>
</template>
