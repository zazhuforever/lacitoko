<script setup lang="ts">
import MoneyInput from '../../components/MoneyInput.vue'
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue'
import ReceiptModal from '../../components/ReceiptModal.vue'
import { ApiError, get, post, qs } from '../../api'
import { fileUrl, isValidQty, lineTotal, newKey, parseIntSafe, rupiah } from '../../format'
import { useAuth } from '../../stores/auth'
import { useUi } from '../../stores/ui'
import type { Category, Paged, Receipt, ShopProduct } from '../../types'

interface Line { key: string; product_id: number; unit_id: number; name: string; unit: string; price: number; qty: string }

const BarcodeScanner = defineAsyncComponent(() => import('../../components/BarcodeScanner.vue'))
const auth = useAuth()
const ui = useUi()
const q = ref('')
const categoryId = ref<number | ''>('')
const categories = ref<Category[]>([])
const products = ref<ShopProduct[]>([])
const loading = ref(false)
const cart = ref<Line[]>([])
const method = ref<'cash' | 'qris' | 'transfer'>('cash')
const paid = ref('')
const discount = ref('')
const idempotencyKey = ref(newKey()) // dipakai ulang saat retry agar tidak terjadi transaksi ganda
const submitting = ref(false)
const receipt = ref<Receipt | null>(null)
const storeName = ref('LaciToko')
const showScan = ref(false)
const scanFeedback = ref('')
const searchEl = ref<HTMLInputElement | null>(null)

let timer: ReturnType<typeof setTimeout> | undefined
async function loadProducts(): Promise<void> {
  loading.value = true
  try {
    products.value = (await get<Paged<ShopProduct>>('/api/shop/products' + qs({ q: q.value, category_id: categoryId.value, per_page: 40 }))).items
  } catch (e) {
    ui.error(e instanceof Error ? e.message : 'Gagal memuat produk')
  } finally {
    loading.value = false
  }
}
watch([q, categoryId], () => { clearTimeout(timer); timer = setTimeout(loadProducts, 250) })
onMounted(async () => {
  searchEl.value?.focus()
  loadProducts()
  categories.value = await get<Category[]>('/api/shop/categories').catch(() => [])
  const s = await get<{ settings: Record<string, string> }>('/api/shop/settings').catch(() => null)
  if (s?.settings.store_name) storeName.value = s.settings.store_name
})

/** Cari persis berdasarkan barcode/SKU lalu langsung masukkan satuan utama ke keranjang. Mengembalikan true bila berhasil. */
async function lookupAndAdd(code: string): Promise<boolean> {
  try {
    const p = await get<ShopProduct>('/api/pos/lookup' + qs({ code }))
    const u = p.units.find((x) => x.available)
    if (!u) { scanFeedback.value = `✗ ${p.name}: stok habis`; ui.error(`${p.name}: stok habis`); return false }
    add(p, u.id)
    scanFeedback.value = `✓ ${p.name} (${u.name}) masuk keranjang`
    return true
  } catch (e) {
    const notFound = e instanceof ApiError && e.status === 404
    scanFeedback.value = notFound ? `✗ Kode ${code} tidak ditemukan` : '✗ Gagal mencari produk'
    if (!notFound || /^\d{6,}$/.test(code)) ui.error(scanFeedback.value.slice(2))
    return false
  }
}
async function onEnter(): Promise<void> {
  const code = q.value.trim()
  if (code && (await lookupAndAdd(code))) { q.value = ''; searchEl.value?.focus() } // pemindai USB/Bluetooth mengetik kode lalu Enter
}
const onScan = (code: string): Promise<boolean> => lookupAndAdd(code)

function add(p: ShopProduct, unitId: number): void {
  const u = p.units.find((x) => x.id === unitId)
  if (!u) return
  const ex = cart.value.find((l) => l.product_id === p.id && l.unit_id === u.id)
  if (ex) ex.qty = String(Math.round((parseFloat(ex.qty || '0') + 1) * 1000) / 1000)
  else cart.value.push({ key: `${p.id}-${u.id}`, product_id: p.id, unit_id: u.id, name: p.name, unit: u.name, price: u.price, qty: '1' })
}
const remove = (key: string): void => { cart.value = cart.value.filter((l) => l.key !== key) }
const subtotal = computed(() => cart.value.reduce((s, l) => s + lineTotal(l.price, l.qty), 0))
const disc = computed(() => Math.min(parseIntSafe(discount.value), subtotal.value))
const payable = computed(() => subtotal.value - disc.value)
const change = computed(() => (method.value === 'cash' ? parseIntSafe(paid.value) - payable.value : 0))
const invalid = computed(() => cart.value.some((l) => !isValidQty(l.qty)))
const canPay = computed(() => cart.value.length > 0 && !invalid.value && (method.value !== 'cash' || change.value >= 0))

async function checkout(): Promise<void> {
  if (!canPay.value || submitting.value) return
  submitting.value = true
  try {
    const sale = await post<{ id: number }>('/api/sales', {
      idempotency_key: idempotencyKey.value, payment_method: method.value, paid_amount: parseIntSafe(paid.value), discount: disc.value,
      items: cart.value.map((l) => ({ product_id: l.product_id, unit_id: l.unit_id, qty: l.qty })),
    })
    receipt.value = await get<Receipt>(`/api/sales/${sale.id}/receipt`)
    cart.value = []; paid.value = ''; discount.value = ''; idempotencyKey.value = newKey()
    ui.ok('Transaksi berhasil disimpan')
    loadProducts()
  } catch (e) {
    ui.error(e instanceof Error ? e.message : 'Transaksi gagal')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <section class="mx-auto grid max-w-6xl gap-4 lg:grid-cols-[1fr_22rem]">
    <div class="space-y-3">
      <div class="flex gap-2">
        <input ref="searchEl" v-model="q" class="input" type="search" placeholder="Cari nama / SKU, atau scan barcode lalu Enter" aria-label="Cari produk" data-testid="pos-search" @keydown.enter.prevent="onEnter" />
        <button class="btn-ghost shrink-0" data-testid="pos-scan" @click="scanFeedback = ''; showScan = true">📷 Scan</button>
        <select v-model="categoryId" class="input max-w-[11rem]" aria-label="Kategori"><option value="">Semua kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select>
      </div>
      <p v-if="loading && !products.length" class="text-sm text-slate-500">Memuat produk…</p>
      <p v-else-if="!products.length" class="card text-sm text-slate-500">Tidak ada produk ditemukan.</p>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        <article v-for="p in products" :key="p.id" class="card flex flex-col gap-2">
          <div class="flex items-start gap-2"><img v-if="fileUrl(p.image_path)" :src="fileUrl(p.image_path)!" :alt="p.name" loading="lazy" class="h-12 w-12 shrink-0 rounded-lg object-cover" />
            <div v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-lg text-slate-300">{{ p.name.charAt(0) }}</div>
            <h3 class="text-sm font-semibold leading-tight">{{ p.name }}</h3></div>
          <span v-if="!p.in_stock" class="w-fit rounded bg-red-100 px-2 text-xs text-red-700">Stok habis</span>
          <div class="mt-auto flex flex-wrap gap-1.5">
            <button v-for="u in p.units" :key="u.id" class="btn-ghost !px-2 !py-1 text-xs" :disabled="!u.available" @click="add(p, u.id)">{{ u.name }} · {{ rupiah(u.price) }}</button>
          </div>
        </article>
      </div>
    </div>

    <aside class="card h-fit space-y-3 lg:sticky lg:top-4">
      <h2 class="font-semibold">Keranjang</h2>
      <p v-if="!cart.length" class="text-sm text-slate-400">Pilih produk dan satuan untuk memulai transaksi.</p>
      <ul class="divide-y">
        <li v-for="l in cart" :key="l.key" class="space-y-1 py-2 text-sm">
          <div class="flex justify-between"><span>{{ l.name }} <span class="text-slate-400">({{ l.unit }})</span></span>
            <button class="text-red-600" :aria-label="`Hapus ${l.name}`" @click="remove(l.key)">✕</button></div>
          <div class="flex items-center justify-between gap-2">
            <input v-model="l.qty" class="input !w-24 !py-1" :class="!isValidQty(l.qty) && '!border-red-500'" inputmode="decimal" :aria-label="`Jumlah ${l.name}`" />
            <span>{{ rupiah(lineTotal(l.price, l.qty)) }}</span>
          </div>
        </li>
      </ul>
      <div v-if="cart.length" class="space-y-2 border-t pt-3 text-sm">
        <div v-if="auth.can('sale.discount')"><label class="label" for="disc">Diskon (Rp)</label><MoneyInput id="disc" v-model="discount" class="input" /></div>
        <div class="flex justify-between"><span>Subtotal</span><span>{{ rupiah(subtotal) }}</span></div>
        <div v-if="disc" class="flex justify-between"><span>Diskon</span><span>-{{ rupiah(disc) }}</span></div>
        <div class="flex justify-between text-lg font-bold"><span>Total</span><span>{{ rupiah(payable) }}</span></div>
        <div><label class="label" for="m">Metode pembayaran</label>
          <select id="m" v-model="method" class="input"><option value="cash">Tunai</option><option value="qris">QRIS</option><option value="transfer">Transfer</option></select></div>
        <template v-if="method === 'cash'">
          <div><label class="label" for="paid">Uang diterima (Rp)</label><MoneyInput id="paid" v-model="paid" class="input" /></div>
          <div class="flex flex-wrap gap-1.5">
            <button class="btn-ghost !px-2 !py-1 text-xs" @click="paid = String(payable)">Uang pas</button>
            <button v-for="n in [20000, 50000, 100000]" :key="n" class="btn-ghost !px-2 !py-1 text-xs" @click="paid = String(n)">{{ rupiah(n) }}</button>
          </div>
          <div class="flex justify-between" :class="change < 0 ? 'text-red-600' : ''"><span>{{ change < 0 ? 'Kurang' : 'Kembalian' }}</span><b>{{ rupiah(Math.abs(change)) }}</b></div>
        </template>
        <p class="text-xs text-slate-400">Harga final dihitung ulang oleh server.</p>
        <button class="btn-primary w-full" :disabled="!canPay || submitting" @click="checkout">{{ submitting ? 'Menyimpan…' : 'Selesaikan transaksi' }}</button>
        <button class="btn-ghost w-full" :disabled="submitting" @click="cart = []">Kosongkan</button>
      </div>
    </aside>
    <BarcodeScanner v-if="showScan" continuous title="Pindai barcode barang" :feedback="scanFeedback" @detected="onScan" @close="showScan = false" />
    <ReceiptModal v-if="receipt" :receipt="receipt" :store-name="storeName" @close="receipt = null" />
  </section>
</template>
