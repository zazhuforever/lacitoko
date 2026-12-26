<script setup lang="ts">
import MoneyInput from '../../components/MoneyInput.vue'
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import ProductPicker from '../../components/ProductPicker.vue'
import { get, post, qs } from '../../api'
import { dateTime, isValidQty, parseIntSafe, rupiah, ymd } from '../../format'
import { useAuth } from '../../stores/auth'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { AdminProduct, AdminProductRow, Movement, PurchaseRow, Supplier } from '../../types'

interface BuyLine { product: AdminProductRow; qty: string; total: string }

const ui = useUi()
const auth = useAuth()
const dialog = useDialog()
const tab = ref<'adjust' | 'purchase' | 'history'>('adjust')
const busy = ref(false)
const typeNames: Record<string, string> = { purchase: 'Pembelian', sale: 'Penjualan', sale_void: 'Batal jual', return: 'Retur', order_reserve: 'Pesanan online', order_release: 'Pesanan batal', adjustment: 'Penyesuaian', stock_in: 'Stok masuk', stock_out: 'Stok keluar' }

const adj = reactive({ product: null as AdminProductRow | null, delta: '', reason: '' })
async function adjust(): Promise<void> {
  if (!adj.product || !/^-?\d+(\.\d{1,3})?$/.test(adj.delta) || Number(adj.delta) === 0 || !adj.reason.trim()) return ui.error('Pilih produk, isi selisih (mis. -5 atau 10), dan alasan')
  busy.value = true
  try {
    await post('/api/stock/adjust', { product_id: adj.product.id, delta: adj.delta, reason: adj.reason })
    ui.ok('Stok disesuaikan dan tercatat'); adj.product = null; adj.delta = ''; adj.reason = ''
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') } finally { busy.value = false }
}

const suppliers = ref<Supplier[]>([])
const purchases = ref<PurchaseRow[]>([])
const buy = reactive({ supplier_id: '' as number | '', date: ymd(new Date()), note: '', lines: [] as BuyLine[] })
const canBuy = (): boolean => buy.lines.length > 0 && buy.lines.every((l) => isValidQty(l.qty) && l.total !== '')
const loadBuy = async (): Promise<void> => {
  if (!auth.can('purchase.manage')) return
  suppliers.value = await get<Supplier[]>('/api/suppliers').catch(() => [])
  purchases.value = await get<PurchaseRow[]>('/api/purchases').catch(() => [])
}
const route = useRoute()
const rowOf = (p: AdminProduct): AdminProductRow => ({ id: p.id, sku: p.sku, barcode: p.barcode, name: p.name, image_path: p.image_path, base_unit: p.base_unit, stock_base: p.stock_base,
  min_stock_base: p.min_stock_base, is_active: p.is_active, category_name: null, unit_name: null, price: null })
onMounted(async () => {
  await loadBuy()
  const id = Number(route.query.product)
  if (!id) return
  try {
    const row = rowOf(await get<AdminProduct>(`/api/products/${id}`))
    adj.product = row
    if (route.query.tab === 'purchase') { tab.value = 'purchase'; addLine(row) }
  } catch { ui.error('Produk tidak ditemukan') }
})
const addLine = (p: AdminProductRow): void => { if (!buy.lines.some((l) => l.product.id === p.id)) buy.lines.push({ product: p, qty: '', total: '' }) }
async function newSupplier(): Promise<void> {
  const name = await dialog.ask({ title: 'Supplier baru', input: 'Nama supplier' })
  if (!name) return
  try { const r = await post<{ id: number }>('/api/suppliers', { name }); await loadBuy(); buy.supplier_id = r.id } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
async function savePurchase(): Promise<void> {
  if (!canBuy()) return ui.error('Lengkapi jumlah dan total harga setiap barang')
  busy.value = true
  try {
    await post('/api/purchases', { supplier_id: buy.supplier_id === '' ? null : buy.supplier_id, date: buy.date, note: buy.note || null,
      items: buy.lines.map((l) => ({ product_id: l.product.id, qty_base: l.qty, line_total: parseIntSafe(l.total) })) })
    ui.ok('Pembelian dicatat; stok dan modal rata-rata diperbarui'); buy.lines = []; buy.note = ''; await loadBuy()
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') } finally { busy.value = false }
}
const unitCost = (l: BuyLine): string => (isValidQty(l.qty) && l.total ? rupiah(Math.round(parseIntSafe(l.total) / parseFloat(l.qty))) + ` / ${l.product.base_unit}` : '-')

const hist = reactive({ product: null as AdminProductRow | null, rows: [] as Movement[] })
async function pickHistory(p: AdminProductRow): Promise<void> {
  hist.product = p
  hist.rows = await get<Movement[]>('/api/stock/movements' + qs({ product_id: p.id })).catch(() => [])
}
</script>

<template>
  <section class="mx-auto max-w-4xl space-y-3">
    <h1 class="text-xl font-bold">Stok & Pembelian</h1>
    <div class="flex gap-1 border-b text-sm">
      <button v-for="t in [['adjust', 'Penyesuaian stok'], ['purchase', 'Pembelian barang'], ['history', 'Riwayat pergerakan']] as const" :key="t[0]" class="px-3 py-2"
              :class="tab === t[0] ? 'border-b-2 border-brand-600 font-semibold text-brand-700' : 'text-slate-500'" @click="tab = t[0]">{{ t[1] }}</button>
    </div>

    <form v-if="tab === 'adjust'" class="card space-y-3" @submit.prevent="adjust">
      <p class="text-sm text-slate-500">Gunakan untuk <b>koreksi</b> stok (barang rusak, hilang, hasil hitung fisik). Setiap perubahan tercatat beserta alasannya.</p>
      <p class="rounded-lg bg-amber-50 p-2 text-xs text-amber-800">Menambah stok karena <b>baru membeli barang</b>? Gunakan tab <button type="button" class="underline" @click="tab = 'purchase'">Pembelian barang</button> agar modal (HPP) ikut tercatat. Penyesuaian tidak mengubah modal.</p>
      <ProductPicker label="Produk" @pick="(p) => (adj.product = p)" />
      <p v-if="adj.product" class="rounded-lg bg-slate-50 p-2 text-sm">Dipilih: <b>{{ adj.product.name }}</b> — stok sekarang {{ Number(adj.product.stock_base) }} {{ adj.product.base_unit }}</p>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label" for="dl">Selisih ({{ adj.product?.base_unit ?? 'satuan dasar' }}), minus untuk mengurangi</label><input id="dl" v-model="adj.delta" class="input" inputmode="decimal" placeholder="-5 atau 10" /></div>
        <div><label class="label" for="rs">Alasan (wajib)</label><input id="rs" v-model="adj.reason" class="input" placeholder="mis. barang kedaluwarsa" /></div>
      </div>
      <button class="btn-primary" :disabled="busy">Simpan penyesuaian</button>
    </form>

    <template v-if="tab === 'purchase'">
      <p v-if="!auth.can('purchase.manage')" class="card text-sm text-slate-500">Anda tidak memiliki izin mengelola pembelian.</p>
      <form v-else class="card space-y-3" @submit.prevent="savePurchase">
        <div class="grid gap-3 sm:grid-cols-3">
          <div><label class="label" for="sp">Supplier</label><div class="flex gap-1"><select id="sp" v-model="buy.supplier_id" class="input"><option value="">Tanpa supplier</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select>
            <button type="button" class="btn-ghost" aria-label="Tambah supplier" @click="newSupplier">+</button></div></div>
          <div><label class="label" for="dt">Tanggal pembelian</label><input id="dt" v-model="buy.date" type="date" class="input" required /></div>
          <div><label class="label" for="nt">Catatan</label><input id="nt" v-model="buy.note" class="input" /></div>
        </div>
        <ProductPicker label="Tambah barang yang dibeli" @pick="addLine" />
        <p v-if="!buy.lines.length" class="text-sm text-slate-400">Belum ada barang. Cari produk di atas untuk menambahkan.</p>
        <div v-for="(l, i) in buy.lines" :key="l.product.id" class="grid items-end gap-2 rounded-lg bg-slate-50 p-2 sm:grid-cols-[1fr_8rem_9rem_auto]">
          <div class="text-sm font-medium">{{ l.product.name }}<div class="text-xs font-normal text-slate-400">Modal per satuan: {{ unitCost(l) }}</div></div>
          <div><label class="label">Jumlah ({{ l.product.base_unit }})</label><input v-model="l.qty" class="input" inputmode="decimal" required /></div>
          <div><label class="label">Total harga beli (Rp)</label><MoneyInput v-model="l.total" class="input" required /></div>
          <button type="button" class="text-red-600" :aria-label="`Hapus ${l.product.name}`" @click="buy.lines.splice(i, 1)">✕</button>
        </div>
        <div class="flex items-center justify-between"><b>Total: {{ rupiah(buy.lines.reduce((s, l) => s + parseIntSafe(l.total), 0)) }}</b><button class="btn-primary" :disabled="busy || !buy.lines.length">Simpan pembelian</button></div>
        <p class="text-xs text-slate-400">Pembelian stok masuk sebagai persediaan, bukan pengeluaran operasional; biayanya menjadi HPP saat barang terjual.</p>
      </form>
      <div v-if="auth.can('purchase.manage')" class="card"><h2 class="mb-2 text-sm font-semibold">Riwayat pembelian</h2>
        <p v-if="!purchases.length" class="text-sm text-slate-400">Belum ada pembelian.</p>
        <ul class="divide-y text-sm"><li v-for="p in purchases" :key="p.id" class="flex justify-between py-1.5"><span>{{ p.purchased_at }} · {{ p.supplier ?? 'Tanpa supplier' }} · {{ p.item_count }} barang</span><b>{{ rupiah(p.total) }}</b></li></ul></div>
    </template>

    <div v-if="tab === 'history'" class="card space-y-3">
      <ProductPicker label="Pilih produk" @pick="pickHistory" />
      <p v-if="!hist.product" class="text-sm text-slate-400">Pilih produk untuk melihat seluruh riwayat perubahan stoknya.</p>
      <template v-else>
        <h2 class="font-semibold">{{ hist.product.name }}</h2>
        <p v-if="!hist.rows.length" class="text-sm text-slate-400">Belum ada pergerakan stok.</p>
        <div class="overflow-x-auto"><table v-if="hist.rows.length" class="w-full text-left text-sm">
          <thead class="text-xs text-slate-500"><tr><th class="p-1">Waktu</th><th class="p-1">Jenis</th><th class="p-1">Jumlah</th><th class="p-1">Saldo</th><th class="p-1">Keterangan</th></tr></thead>
          <tbody class="divide-y"><tr v-for="m in hist.rows" :key="m.id"><td class="p-1">{{ dateTime(m.created_at) }}</td><td class="p-1">{{ typeNames[m.type] ?? m.type }}</td>
            <td class="p-1" :class="Number(m.qty_base) < 0 ? 'text-red-600' : 'text-brand-600'">{{ Number(m.qty_base) > 0 ? '+' : '' }}{{ Number(m.qty_base) }}</td><td class="p-1">{{ Number(m.balance_after) }}</td><td class="p-1 text-slate-500">{{ m.reason ?? m.user_name ?? '' }}</td></tr></tbody></table></div>
      </template>
    </div>
  </section>
</template>
