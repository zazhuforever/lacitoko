<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import ProductDetailModal from '../../components/ProductDetailModal.vue'
import { get, qs } from '../../api'
import { ALL_LOOK, categoryLook, displayStoreName } from '../../categoryStyle'
import { fileUrl, rupiah } from '../../format'
import { useCart } from '../../stores/cart'
import { useCustomer } from '../../stores/customer'
import { useUi } from '../../stores/ui'
import type { Category, Paged, PublicCoupon, ShopProduct, ShopUnit } from '../../types'

const cart = useCart()
const cust = useCustomer()
const ui = useUi()
const q = ref('')
const categoryId = ref<number | ''>('')
const categories = ref<Category[]>([])
const products = ref<ShopProduct[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(false)
const detail = ref<ShopProduct | null>(null)
const coupons = ref<PublicCoupon[]>([])
const chosen = ref<Record<number, number>>({})

async function load(reset: boolean): Promise<void> {
  if (reset) { page.value = 1; products.value = [] }
  loading.value = true
  try {
    const r = await get<Paged<ShopProduct>>('/api/shop/products' + qs({ q: q.value, category_id: categoryId.value, page: page.value, per_page: 24 }))
    products.value = reset ? r.items : [...products.value, ...r.items]; total.value = r.total
    // satuan terpilih awal = satuan utama yang tersedia (agar <select> tidak tampil kosong)
    for (const p of r.items) chosen.value[p.id] ??= (p.units.find((u) => u.available) ?? p.units[0])?.id
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal memuat produk') } finally { loading.value = false }
}
let timer: ReturnType<typeof setTimeout> | undefined
watch([q, categoryId], () => { clearTimeout(timer); timer = setTimeout(() => load(true), 300) })
onMounted(async () => {
  load(true)
  categories.value = await get<Category[]>('/api/shop/categories').catch(() => [])
  coupons.value = await get<PublicCoupon[]>('/api/shop/coupons').catch(() => [])
})
const unitOf = (p: ShopProduct): ShopUnit | undefined => p.units.find((u) => u.id === chosen.value[p.id]) ?? p.units.find((u) => u.available) ?? p.units[0]
function add(p: ShopProduct, u: ShopUnit, qty = 1): void { cart.add(p, u, qty); ui.ok(`${p.name} (${u.name}) masuk keranjang`); detail.value = null }
const couponText = (c: PublicCoupon): string => (c.type === 'percent' ? `${c.value}%` : rupiah(c.value)) + (c.min_order ? ` min. belanja ${rupiah(c.min_order)}` : '')
const storeName = computed(() => displayStoreName(cust.shop?.settings.store_name))
const hours = computed(() => { const h = cust.shop?.settings.opening_hours; return h && h !== '{}' ? h : '' })
const freeZones = computed(() => (cust.shop?.zones ?? []).filter((z) => z.free_shipping).map((z) => z.name))
const hasCod = computed(() => !!cust.shop?.settings.cod_note?.trim())
const hasQris = computed(() => !!cust.shop?.settings.qris_image?.trim())
const inCart = (p: ShopProduct): number => cart.lines.filter((l) => l.product_id === p.id).reduce((n, l) => n + (parseFloat(l.qty) || 0), 0)
const fmtQty = (n: number): string => String(Math.round(n * 1000) / 1000).replace('.', ',')
const bannerUrl = computed(() => fileUrl(cust.shop?.settings.store_banner ?? null))
const selectedName = computed(() => categories.value.find((c) => c.id === categoryId.value)?.name ?? 'Semua Produk')
const firstLine = (t?: string | null): string => (t ?? '').split(/\r?\n/)[0].trim()
</script>

<template>
  <section class="space-y-6">
    <!-- Hero -->
    <div class="relative isolate overflow-hidden rounded-[28px] bg-brand-700 text-white shadow-lg shadow-brand-800/20">
      <img v-if="bannerUrl" :src="bannerUrl" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover" />
      <div class="absolute inset-0 -z-10" :class="bannerUrl ? 'bg-gradient-to-r from-brand-800/95 via-brand-800/75 to-brand-800/20' : 'bg-gradient-to-br from-brand-600 via-brand-700 to-brand-800'"></div>
      <svg v-if="!bannerUrl" class="absolute -bottom-10 -right-6 -z-10 h-64 w-64 text-leaf-500/25" viewBox="0 0 100 100" fill="currentColor" aria-hidden="true"><path d="M10 90C10 40 40 10 90 10c0 50-30 80-80 80z"/><path d="M10 90C35 65 55 45 75 25" stroke="#0F4F20" stroke-width="2" fill="none"/></svg>
      <div class="flex items-center gap-4 p-5 sm:p-8">
        <div class="flex-1">
          <span class="inline-block rounded-full bg-sun-500 px-3 py-1 text-[11px] font-extrabold uppercase tracking-wider text-brand-800">Pesan online · diantar ke rumah</span>
          <h1 class="mt-3 text-[28px] font-extrabold leading-[1.05] sm:text-5xl">Belanja kebutuhan<br />dapur, <span class="text-sun-500">lengkap</span> &amp; segar.</h1>
          <p class="mt-2 max-w-md text-sm text-white/85 sm:text-base">Sembako, sayur, ikan &amp; daging, gas dan galon di {{ storeName }}.</p>
          <div class="hide-scroll mt-4 flex gap-2 overflow-x-auto text-xs font-bold">
            <span v-if="freeZones.length" class="shrink-0 rounded-full bg-white/15 px-3 py-1.5 backdrop-blur">🚚 Gratis ongkir {{ freeZones.join(', ') }}</span>
            <span v-if="hours" class="shrink-0 rounded-full bg-white/15 px-3 py-1.5 backdrop-blur">🕒 {{ hours }}</span>
            <span v-if="hasCod" class="shrink-0 rounded-full bg-white/15 px-3 py-1.5 backdrop-blur">💵 Bayar di tempat</span>
            <span v-if="hasQris" class="shrink-0 rounded-full bg-white/15 px-3 py-1.5 backdrop-blur">📱 QRIS</span></div>
          <a href="#produk" class="mt-5 inline-flex items-center gap-2 rounded-full bg-sun-500 px-6 py-3 text-sm font-extrabold text-brand-800 shadow-md transition hover:bg-yellow-400 active:scale-95">Mulai belanja <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
        </div>
        <div v-if="!bannerUrl" class="hidden h-44 w-44 shrink-0 items-center justify-center rounded-full bg-white shadow-xl sm:flex"><img src="/brand/logo.png" alt="" class="h-36 w-auto" /></div>
      </div>
      <div class="awning-stripe !h-2" aria-hidden="true"></div>
    </div>

    <div v-if="!cust.me" class="flex flex-wrap items-center gap-3 rounded-2xl border border-sun-500/40 bg-sun-50 p-4">
      <div class="text-3xl">🎁</div>
      <div class="min-w-[200px] flex-1 text-sm"><b class="text-brand-800">Punya akun, dapat promo!</b><div class="text-stone-600">Kupon diskon &amp; promo khusus untuk pelanggan terdaftar. Belanja tanpa akun tetap bisa.</div></div>
      <router-link to="/akun" class="btn-primary !rounded-full">Masuk / Daftar</router-link></div>
    <div v-if="coupons.length" class="hide-scroll flex gap-2 overflow-x-auto pb-1"><div v-for="c in coupons" :key="c.code" class="shrink-0 rounded-xl border border-dashed border-awning-500 bg-awning-50 px-3 py-2 text-xs">
      <div class="font-mono text-sm font-bold text-awning-600">{{ c.code }}</div><div class="text-stone-700">Diskon {{ couponText(c) }}</div><div v-if="c.members_only" class="font-semibold text-sun-700">Khusus member</div></div></div>

    <!-- Kategori -->
    <div id="produk" class="scroll-mt-24">
      <h2 class="mb-3 text-xl font-extrabold text-brand-800">Belanja per kategori</h2>
      <div class="grid grid-cols-4 gap-2.5 sm:grid-cols-5 md:grid-cols-8 lg:grid-cols-10" role="tablist" aria-label="Kategori">
        <button class="flex flex-col items-center gap-1.5 rounded-2xl p-2 transition active:scale-95" :class="categoryId === '' ? 'bg-brand-600 text-white shadow-md' : 'bg-white ring-1 ring-stone-200 hover:ring-brand-500'" role="tab" :aria-selected="categoryId === ''" @click="categoryId = ''">
          <span class="flex h-11 w-11 items-center justify-center rounded-full text-2xl" :class="categoryId === '' ? 'bg-white/20' : ALL_LOOK.tint">{{ ALL_LOOK.icon }}</span>
          <span class="text-[11px] font-bold leading-tight">Semua</span></button>
        <button v-for="c in categories" :key="c.id" class="flex flex-col items-center gap-1.5 rounded-2xl p-2 transition active:scale-95" :class="categoryId === c.id ? 'bg-brand-600 text-white shadow-md' : 'bg-white ring-1 ring-stone-200 hover:ring-brand-500'" role="tab" :aria-selected="categoryId === c.id" @click="categoryId = c.id">
          <span class="flex h-11 w-11 items-center justify-center rounded-full text-2xl" :class="categoryId === c.id ? 'bg-white/20' : categoryLook(c.name).tint">{{ categoryLook(c.name).icon }}</span>
          <span class="line-clamp-2 text-center text-[11px] font-bold leading-tight">{{ c.name }}</span></button></div>
    </div>

    <div class="relative"><svg viewBox="0 0 24 24" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-brand-600" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
      <input v-model="q" class="w-full rounded-full border-0 bg-white py-3.5 pl-12 pr-4 text-sm shadow-sm ring-1 ring-stone-200 focus:outline-none focus:ring-2 focus:ring-brand-600" type="search" placeholder="Cari beras, sayur, ikan, gas…" aria-label="Cari produk" /></div>

    <div class="flex items-end justify-between"><h2 class="text-xl font-extrabold text-brand-800">{{ q ? `Hasil “${q}”` : selectedName }}</h2><span v-if="total" class="text-xs font-semibold text-stone-500">{{ total }} produk</span></div>

    <p v-if="loading && !products.length" class="text-sm text-stone-500">Memuat produk…</p>
    <p v-else-if="!products.length" class="card text-center text-sm text-stone-500">Produk tidak ditemukan. Coba kata kunci atau kategori lain.</p>
    <div class="grid grid-cols-2 gap-3.5 md:grid-cols-3 lg:grid-cols-4">
      <article v-for="p in products" :key="p.id" class="group flex flex-col overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-stone-200/80 transition hover:shadow-md">
        <button class="relative block aspect-[4/3] w-full overflow-hidden" :class="categoryLook(p.category_name).tint" :aria-label="`Detail ${p.name}`" @click="detail = p">
          <img v-if="fileUrl(p.image_path)" :src="fileUrl(p.image_path)!" :alt="p.name" loading="lazy" class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
          <span v-else class="flex h-full items-center justify-center text-5xl">{{ categoryLook(p.category_name).icon }}</span>
          <span v-if="p.category_name" class="absolute left-2 top-2 rounded-full bg-white/90 px-2 py-0.5 text-[10px] font-bold text-stone-600 backdrop-blur">{{ categoryLook(p.category_name).icon }} {{ p.category_name }}</span>
          <span v-if="inCart(p)" class="absolute right-2 top-2 rounded-full bg-awning-500 px-2 py-0.5 text-[10px] font-extrabold text-white shadow">{{ fmtQty(inCart(p)) }} di keranjang</span>
          <span v-if="!p.units.some((u) => u.available)" class="absolute inset-0 flex items-center justify-center bg-stone-900/55 text-sm font-extrabold text-white">Stok habis</span></button>
        <div class="flex flex-1 flex-col p-3">
          <h3 class="line-clamp-2 text-[15px] font-extrabold leading-tight text-stone-800">{{ p.name }}</h3>
          <p v-if="firstLine(p.description)" class="mt-0.5 line-clamp-1 text-[11px] text-stone-500">{{ firstLine(p.description) }}</p>
          <template v-if="unitOf(p)">
            <div v-if="p.units.length > 1" class="mt-2 flex flex-wrap gap-1" role="radiogroup" :aria-label="`Satuan ${p.name}`">
              <button v-for="u in p.units" :key="u.id" type="button" role="radio" :aria-checked="u.id === chosen[p.id]" :disabled="!u.available" class="rounded-full px-2.5 py-1 text-[11px] font-bold transition disabled:cursor-not-allowed disabled:line-through disabled:opacity-40" :class="u.id === chosen[p.id] ? 'bg-brand-600 text-white' : 'bg-stone-100 text-stone-600 hover:bg-brand-50'" @click="chosen[p.id] = u.id">{{ u.name }}</button></div>
            <div class="mt-auto flex items-end justify-between gap-2 pt-3">
              <div><div class="text-lg font-extrabold leading-none text-brand-700">{{ rupiah(unitOf(p)!.price) }}</div><div class="mt-0.5 text-[11px] font-semibold text-stone-400">/ {{ unitOf(p)!.name }}</div></div>
              <button class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-600 text-white shadow-md transition hover:bg-brand-700 active:scale-90 disabled:bg-stone-300 disabled:shadow-none" :disabled="!unitOf(p)!.available" :aria-label="`Tambah ${p.name} ke keranjang`" @click="add(p, unitOf(p)!)"><svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></button></div>
          </template></div></article>
    </div>
    <div v-if="products.length < total" class="text-center"><button class="btn-ghost !rounded-full" :disabled="loading" @click="page++; load(false)">{{ loading ? 'Memuat…' : 'Muat lebih banyak' }}</button></div>
    <ProductDetailModal v-if="detail" :product="detail" @close="detail = null" @add="(u, n) => add(detail!, u, n)" />

    <!-- Bar keranjang melayang -->
    <div v-if="cart.count && !detail" class="pointer-events-none fixed inset-x-0 bottom-[calc(4.25rem+env(safe-area-inset-bottom))] z-30 flex justify-center px-4 md:bottom-4">
      <router-link to="/keranjang" class="pointer-events-auto flex w-full max-w-md items-center gap-3 rounded-full bg-brand-700 py-2 pl-2 pr-5 text-white shadow-xl shadow-brand-800/40 transition hover:bg-brand-800 active:scale-[0.99]">
        <span class="flex h-10 min-w-[40px] items-center justify-center rounded-full bg-awning-500 px-2 text-sm font-extrabold">{{ cart.count }}</span>
        <span class="flex-1 text-sm font-bold">Lihat keranjang</span>
        <span class="text-sm font-extrabold">{{ rupiah(cart.localSubtotal) }}</span></router-link></div>
  </section>
</template>
