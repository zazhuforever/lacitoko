<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import CategoriesModal from '../../components/CategoriesModal.vue'
import ProductForm from '../../components/ProductForm.vue'
import { get, patch, post, qs } from '../../api'
import { fileUrl, rupiah } from '../../format'
import { useAuth } from '../../stores/auth'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { AdminProductRow, Category, Paged } from '../../types'

const auth = useAuth()
const ui = useUi()
const dialog = useDialog()
const rows = ref<AdminProductRow[]>([])
const total = ref(0)
const page = ref(1)
const q = ref('')
const categoryId = ref<number | ''>('')
const active = ref<'' | '1' | '0'>('')
const sort = ref('name')
const dir = ref<'asc' | 'desc'>('asc')
const categories = ref<Category[]>([])
const selected = ref<Set<number>>(new Set())
const loading = ref(false)
const form = ref<{ id: number | null } | null>(null)
const showCats = ref(false)
const perPage = 20
const canWrite = computed(() => auth.can('product.write'))
const pages = computed(() => Math.max(1, Math.ceil(total.value / perPage)))
const filters = () => ({ q: q.value, category_id: categoryId.value, active: active.value, sort: sort.value, dir: dir.value })

async function load(): Promise<void> {
  loading.value = true
  try {
    const r = await get<Paged<AdminProductRow>>('/api/products' + qs({ ...filters(), page: page.value, per_page: perPage }))
    rows.value = r.items; total.value = r.total
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal memuat produk') } finally { loading.value = false }
}
const loadCats = async (): Promise<void> => { categories.value = await get<Category[]>('/api/categories').catch(() => []) }
onMounted(() => { load(); loadCats() })
let timer: ReturnType<typeof setTimeout> | undefined
watch([q, categoryId, active, sort, dir], () => { page.value = 1; clearTimeout(timer); timer = setTimeout(load, 250) })
watch(page, load)

const sortBy = (c: string): void => { if (sort.value === c) dir.value = dir.value === 'asc' ? 'desc' : 'asc'; else { sort.value = c; dir.value = 'asc' } }
const allOnPage = computed(() => rows.value.length > 0 && rows.value.every((r) => selected.value.has(r.id)))
const toggleAll = (): void => { const s = new Set(selected.value); rows.value.forEach((r) => (allOnPage.value ? s.delete(r.id) : s.add(r.id))); selected.value = s }
const toggle = (id: number): void => { const s = new Set(selected.value); s.has(id) ? s.delete(id) : s.add(id); selected.value = s }

async function selectAllResults(): Promise<void> {
  const ids = new Set<number>()
  for (let p = 1; p <= Math.ceil(total.value / 100); p++) (await get<Paged<AdminProductRow>>('/api/products' + qs({ ...filters(), page: p, per_page: 100 }))).items.forEach((r) => ids.add(r.id))
  selected.value = ids
}
const ids = (): number[] => [...selected.value]
async function bulk(fn: () => Promise<unknown>, okMsg: string): Promise<void> {
  try { await fn(); ui.ok(okMsg); selected.value = new Set(); await load() } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
const setActive = (a: boolean): Promise<void> => bulk(() => post('/api/products/bulk/active', { ids: ids(), active: a }), a ? 'Produk diaktifkan' : 'Produk dinonaktifkan')
async function bulkCategory(): Promise<void> {
  const name = await dialog.ask({ title: 'Ubah kategori produk terpilih', input: 'Nama kategori (kosongkan = tanpa kategori)' })
  if (name === null) return
  const c = categories.value.find((x) => x.name.toLowerCase() === name.trim().toLowerCase())
  if (name.trim() && !c) return ui.error('Kategori tidak ditemukan. Buat dulu lewat "Kelola kategori".')
  await bulk(() => post('/api/products/bulk/category', { ids: ids(), category_id: c?.id ?? null }), 'Kategori diperbarui')
}
async function bulkDelete(): Promise<void> {
  const all = selected.value.size > 20
  const ok = await dialog.ask({ title: `Hapus ${selected.value.size} produk?`, danger: true, confirmText: 'Hapus', requireText: all ? 'HAPUS' : undefined,
    message: 'Produk yang sudah punya riwayat transaksi tidak dihapus permanen, tetapi diarsipkan agar laporan lama tetap utuh.' })
  if (ok === null) return
  try { const r = await post<{ deleted: number; archived: number }>('/api/products/bulk/delete', { ids: ids() }); ui.ok(`${r.deleted} dihapus, ${r.archived} diarsipkan`); selected.value = new Set(); await load() }
  catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
const toggleActive = (r: AdminProductRow): Promise<void> => bulk(() => patch(`/api/products/${r.id}`, { is_active: r.is_active ? 0 : 1 }), 'Status produk diubah')
const arrow = (c: string): string => (sort.value === c ? (dir.value === 'asc' ? ' ▲' : ' ▼') : '')
const afterSave = async (): Promise<void> => { form.value = null; await load() }
</script>

<template>
  <section class="mx-auto max-w-6xl space-y-3">
    <div class="flex flex-wrap items-center gap-2">
      <h1 class="mr-auto text-xl font-bold">Produk</h1>
      <button v-if="auth.can('category.manage')" class="btn-ghost" @click="showCats = true">Kelola kategori</button>
      <button v-if="canWrite" class="btn-primary" @click="form = { id: null }">+ Produk baru</button>
    </div>
    <div class="flex flex-wrap gap-2">
      <input v-model="q" class="input max-w-xs" type="search" placeholder="Cari nama / SKU / barcode…" data-testid="product-search" aria-label="Cari" />
      <select v-model="categoryId" class="input max-w-[12rem]" aria-label="Kategori"><option value="">Semua kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
      <select v-model="active" class="input max-w-[9rem]" aria-label="Status"><option value="">Semua status</option><option value="1">Aktif</option><option value="0">Nonaktif</option></select>
    </div>
    <div v-if="selected.size" class="card flex flex-wrap items-center gap-2 !py-2 text-sm">
      <b>{{ selected.size }} dipilih</b>
      <button v-if="selected.size < total" class="text-brand-700 underline" @click="selectAllResults">Pilih semua {{ total }} hasil</button>
      <span class="ml-auto flex flex-wrap gap-2">
        <template v-if="canWrite"><button class="btn-ghost !py-1" @click="setActive(true)">Aktifkan</button><button class="btn-ghost !py-1" @click="setActive(false)">Nonaktifkan</button><button class="btn-ghost !py-1" @click="bulkCategory">Ubah kategori</button></template>
        <button v-if="auth.can('product.delete')" class="btn-danger !py-1" @click="bulkDelete">Hapus</button>
        <button class="btn-ghost !py-1" @click="selected = new Set()">Batal pilih</button></span>
    </div>
    <div class="card overflow-x-auto !p-0">
      <table class="w-full text-left text-sm">
        <thead class="border-b bg-stone-50 text-xs text-stone-500">
          <tr><th class="p-2"><input type="checkbox" :checked="allOnPage" aria-label="Pilih semua di halaman" @change="toggleAll" /></th>
            <th class="p-2"><button @click="sortBy('name')">Produk{{ arrow('name') }}</button></th><th class="p-2">Kategori</th>
            <th class="p-2"><button @click="sortBy('stock')">Stok{{ arrow('stock') }}</button></th>
            <th class="p-2"><button @click="sortBy('price')">Harga utama{{ arrow('price') }}</button></th>
            <th v-if="auth.can('report.view')" class="p-2"><button @click="sortBy('profit')">Laba/satuan{{ arrow('profit') }}</button></th><th class="p-2">Status</th><th class="p-2" /></tr>
        </thead>
        <tbody class="divide-y">
          <tr v-if="loading && !rows.length"><td colspan="8" class="p-4 text-stone-500">Memuat…</td></tr>
          <tr v-else-if="!rows.length"><td colspan="8" class="p-4 text-stone-500">Belum ada produk yang cocok.</td></tr>
          <tr v-for="r in rows" :key="r.id" :class="!r.is_active && 'opacity-60'">
            <td class="p-2"><input type="checkbox" :checked="selected.has(r.id)" :aria-label="`Pilih ${r.name}`" @change="toggle(r.id)" /></td>
            <td class="p-2"><div class="flex items-center gap-2"><img v-if="fileUrl(r.image_path)" :src="fileUrl(r.image_path)!" :alt="r.name" loading="lazy" class="h-9 w-9 rounded object-cover" /><div v-else class="flex h-9 w-9 items-center justify-center rounded bg-stone-100 text-xs text-stone-300">{{ r.name.charAt(0) }}</div>
              <div><div class="font-medium">{{ r.name }}</div><div class="text-xs text-stone-400">{{ r.sku }}<span v-if="r.barcode"> · ▮ {{ r.barcode }}</span></div></div></div></td>
            <td class="p-2">{{ r.category_name ?? '-' }}</td>
            <td class="p-2" :class="Number(r.stock_base) <= Number(r.min_stock_base) && 'font-semibold text-red-600'">{{ Number(r.stock_base) }} {{ r.base_unit }}</td>
            <td class="p-2">{{ r.price !== null ? rupiah(r.price) : '-' }} <span class="text-xs text-stone-400">/ {{ r.unit_name }}</span></td>
            <td v-if="auth.can('report.view')" class="p-2">{{ r.profit != null ? rupiah(r.profit) : '-' }}</td>
            <td class="p-2"><button v-if="canWrite" class="rounded px-2 text-xs" :class="r.is_active ? 'bg-brand-100 text-brand-700' : 'bg-stone-200'" @click="toggleActive(r)">{{ r.is_active ? 'Aktif' : 'Nonaktif' }}</button></td>
            <td class="whitespace-nowrap p-2 text-right"><button v-if="canWrite" class="text-brand-700" @click="form = { id: r.id }">Ubah</button><router-link v-if="auth.can('stock.manage')" :to="{ path: '/admin/stock', query: { product: String(r.id) } }" class="ml-3 text-brand-700">Ubah stok</router-link></td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="flex items-center justify-between text-sm text-stone-500"><span>{{ total }} produk</span>
      <span class="flex items-center gap-2"><button class="btn-ghost !py-1" :disabled="page <= 1" @click="page--">‹</button>{{ page }} / {{ pages }}<button class="btn-ghost !py-1" :disabled="page >= pages" @click="page++">›</button></span></div>
    <ProductForm v-if="form" :product-id="form.id" :categories="categories" @close="form = null" @saved="afterSave" />
    <CategoriesModal v-if="showCats" @close="showCats = false" @changed="loadCats" />
  </section>
</template>
