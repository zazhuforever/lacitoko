<script setup lang="ts">
import MoneyInput from './MoneyInput.vue'
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { del, get, patch, post, put } from '../api'
import { fileUrl, isValidQty, parseIntSafe, rupiah } from '../format'
import { costPerBase, marginPct, profitOf, unitModal } from '../margin'
import { useAuth } from '../stores/auth'
import { useUi } from '../stores/ui'
import type { AdminProduct, Category } from '../types'

interface RuleForm { min_qty: string; price: string }
interface UnitForm { id?: number; name: string; base_qty: string; price: string; is_default: boolean; rules: RuleForm[]; origRules: string[] }

const BarcodeScanner = defineAsyncComponent(() => import('./BarcodeScanner.vue'))
const props = defineProps<{ productId: number | null; categories: Category[] }>()
const emit = defineEmits<{ close: []; saved: [] }>()
const ui = useUi()
const auth = useAuth()
const router = useRouter()
const editing = computed(() => props.productId !== null)
const busy = ref(false)
const showScan = ref(false)
const f = reactive({ sku: '', name: '', barcode: '', category_id: '' as number | '', base_unit: 'pcs', min_stock_base: '0', description: '', is_active: true })
const units = ref<UnitForm[]>([{ name: '', base_qty: '1', price: '', is_default: true, rules: [], origRules: [] }])
const removed = ref<number[]>([])
const costMain = ref('')       // modal per SATUAN UTAMA (Rp)
const costOrig = ref('')
const costReason = ref('')
const costKnown = ref(true)    // false bila user tidak berhak melihat modal
const openQty = ref('')
const openUnit = ref(0)
const stockNow = ref<string | null>(null)
const currentImage = ref<string | null>(null)
const photo = ref<File | null>(null)
const photoUrl = ref<string | null>(null)

const mainUnit = computed(() => units.value.find((u) => u.is_default) ?? units.value[0])
const cpb = computed<number | null>(() => {
  const m = parseFloat(costMain.value)
  const q = parseFloat(mainUnit.value?.base_qty ?? '')
  return costMain.value.trim() !== '' && Number.isFinite(m) && m >= 0 && q > 0 ? costPerBase(m, q) : null
})
function calc(u: UnitForm): { modal: number; profit: number; pct: number } | null {
  if (cpb.value === null || !isValidQty(u.base_qty) || u.price === '') return null
  const modal = unitModal(cpb.value, parseFloat(u.base_qty))
  const price = parseIntSafe(u.price)
  return { modal, profit: profitOf(price, modal), pct: marginPct(price, modal) }
}

onMounted(async () => {
  if (props.productId === null) return
  const p = await get<AdminProduct>(`/api/products/${props.productId}`)
  Object.assign(f, { sku: p.sku, name: p.name, barcode: p.barcode ?? '', category_id: p.category_id ?? '', base_unit: p.base_unit, min_stock_base: String(Number(p.min_stock_base)), description: p.description ?? '', is_active: !!p.is_active })
  currentImage.value = p.image_path
  stockNow.value = p.stock_base
  units.value = p.units.filter((u) => u.is_active).map((u) => ({ id: u.id, name: u.name, base_qty: String(Number(u.base_qty)), price: String(u.price), is_default: !!u.is_default,
    rules: u.rules.map((r) => ({ min_qty: String(Number(r.min_qty)), price: String(r.price) })), origRules: u.rules.map((r) => String(Number(r.min_qty))) }))
  costKnown.value = p.avg_cost_base !== undefined
  if (p.avg_cost_base !== undefined && mainUnit.value) { costMain.value = String(Math.round(Number(p.avg_cost_base) * parseFloat(mainUnit.value.base_qty))); costOrig.value = costMain.value }
})
onBeforeUnmount(() => { if (photoUrl.value) URL.revokeObjectURL(photoUrl.value) })

const addUnit = (): void => { units.value.push({ name: '', base_qty: '1', price: '', is_default: false, rules: [], origRules: [] }) }
function removeUnit(i: number): void {
  const u = units.value[i]
  if (u.id) removed.value.push(u.id)
  units.value.splice(i, 1)
  if (u.is_default && units.value.length) units.value[0].is_default = true
  if (openUnit.value >= units.value.length) openUnit.value = 0
}
const setDefault = (i: number): void => units.value.forEach((u, n) => (u.is_default = n === i))
function pickPhoto(ev: Event): void {
  const file = (ev.target as HTMLInputElement).files?.[0] ?? null
  if (photoUrl.value) URL.revokeObjectURL(photoUrl.value)
  photo.value = file
  photoUrl.value = file ? URL.createObjectURL(file) : null
}
function onScan(code: string): void { f.barcode = code; showScan.value = false; ui.ok(`Barcode terisi: ${code}`) }
const goStock = (): void => { emit('close'); router.push({ path: '/admin/stock', query: { product: String(props.productId) } }) }

function validate(): string | null {
  if (!f.name.trim() || (!editing.value && !f.base_unit.trim())) return 'Nama produk dan satuan dasar wajib diisi'
  if (!units.value.length) return 'Minimal satu satuan jual'
  for (const u of units.value) {
    if (!u.name.trim() || !isValidQty(u.base_qty) || u.price === '' || parseIntSafe(u.price) < 0) return `Satuan "${u.name || '?'}" belum lengkap (nama, isi, dan harga jual)`
    for (const r of u.rules) if (!isValidQty(r.min_qty) || r.price === '') return `Harga bertingkat pada "${u.name}" belum lengkap`
  }
  if (costMain.value.trim() !== '' && cpb.value === null) return 'Harga modal tidak valid'
  if (!editing.value && openQty.value.trim() !== '') {
    if (!isValidQty(openQty.value)) return 'Jumlah stok awal tidak valid'
    if (cpb.value === null) return 'Isi harga modal agar stok awal bisa dicatat dengan benar'
  }
  if (editing.value && costKnown.value && costMain.value !== costOrig.value && cpb.value !== null && !costReason.value.trim()) return 'Isi alasan perubahan modal'
  return null
}

async function applyRules(unitId: number, u: UnitForm): Promise<void> {
  for (const r of u.rules) await put(`/api/units/${unitId}/price-rules`, { min_qty: r.min_qty, price: parseIntSafe(r.price) })
  for (const old of u.origRules) if (!u.rules.some((r) => String(Number(r.min_qty)) === old)) await del(`/api/units/${unitId}/price-rules?min_qty=${old}`)
}
async function uploadPhoto(id: number): Promise<void> {
  if (!photo.value) return
  const fd = new FormData(); fd.append('file', photo.value)
  try { await post(`/api/uploads/products/${id}`, fd) } catch (e) { ui.error('Produk tersimpan, tetapi foto gagal diunggah: ' + (e instanceof Error ? e.message : '')) }
}

async function save(): Promise<void> {
  const err = validate()
  if (err) return ui.error(err)
  busy.value = true
  try {
    const body = { name: f.name.trim(), barcode: f.barcode.trim() || null, category_id: f.category_id === '' ? null : f.category_id, min_stock_base: f.min_stock_base || '0', description: f.description || null }
    let id: number
    if (editing.value) {
      id = props.productId as number
      await patch(`/api/products/${id}`, { ...body, is_active: f.is_active })
      for (const uid of removed.value) await del(`/api/units/${uid}`)
      for (const u of units.value) {
        const r = await put<{ id: number }>(`/api/products/${id}/units`, { name: u.name.trim(), base_qty: u.base_qty, price: parseIntSafe(u.price), is_default: u.is_default })
        await applyRules(r.id, u)
      }
      if (costKnown.value && costMain.value !== costOrig.value && cpb.value !== null) await post(`/api/products/${id}/cost`, { cost_per_base: cpb.value.toFixed(4), reason: costReason.value })
    } else {
      const open = openQty.value.trim() !== '' && cpb.value !== null ? (parseFloat(openQty.value) * parseFloat(units.value[openUnit.value].base_qty)).toFixed(3) : undefined
      const created = await post<{ id: number }>('/api/products', { ...body, sku: f.sku.trim() || undefined, base_unit: f.base_unit.trim(), cost_per_base: cpb.value !== null ? cpb.value.toFixed(4) : undefined,
        opening_stock_base: open, units: [...units.value].sort((a, b) => Number(b.is_default) - Number(a.is_default)).map((u) => ({ name: u.name.trim(), base_qty: u.base_qty, price: parseIntSafe(u.price), is_default: u.is_default })) })
      id = created.id
      if (units.value.some((u) => u.rules.length)) {
        const p = await get<AdminProduct>(`/api/products/${id}`)
        for (const u of units.value) { const m = p.units.find((x) => x.name === u.name.trim()); if (m) await applyRules(m.id, u) }
      }
    }
    await uploadPhoto(id)
    ui.ok(editing.value ? 'Produk diperbarui' : 'Produk ditambahkan')
    emit('saved')
  } catch (e) {
    ui.error(e instanceof Error ? e.message : 'Gagal menyimpan produk')
  } finally { busy.value = false }
}
</script>

<template>
  <div class="fixed inset-0 z-50 overflow-y-auto overflow-x-hidden bg-black/40 p-2 sm:p-4" role="dialog" aria-modal="true">
    <form class="card mx-auto w-full min-w-0 max-w-3xl space-y-4 !p-3 sm:!p-4" @submit.prevent="save">
      <div class="flex justify-between"><h2 class="text-lg font-semibold">{{ editing ? 'Ubah produk' : 'Produk baru' }}</h2><button type="button" class="text-slate-500" aria-label="Tutup" @click="emit('close')">✕</button></div>

      <fieldset class="space-y-3 rounded-lg border p-3"><legend class="px-1 text-sm font-semibold">1 · Identitas produk</legend>
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="sm:col-span-2"><label class="label" for="nm">Nama produk</label><input id="nm" v-model="f.name" class="input" required /></div>
          <div><label class="label" for="bc">Barcode (dari kemasan)</label>
            <div class="flex gap-1"><input id="bc" v-model="f.barcode" class="input flex-1" inputmode="numeric" placeholder="Ketik atau scan" /><button type="button" class="btn-ghost shrink-0" data-testid="scan-barcode" @click="showScan = true">📷 Scan</button></div>
            <p class="mt-1 text-xs text-slate-400">Kasir dapat menambah barang ini hanya dengan memindai barcode.</p></div>
          <div><label class="label" for="sku">SKU / kode internal <span class="text-slate-400">(opsional)</span></label><input id="sku" v-model="f.sku" class="input" :disabled="editing" placeholder="Kosongkan = dibuat otomatis" />
            <p v-if="editing" class="mt-1 text-xs text-slate-400">SKU tidak dapat diubah setelah produk dibuat.</p></div>
          <div><label class="label" for="ct">Kategori</label><select id="ct" v-model="f.category_id" class="input"><option value="">Tanpa kategori</option><option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select></div>
          <div><label class="label" for="bu">Satuan dasar stok (mis. gram, pcs, ml)</label><input id="bu" v-model="f.base_unit" class="input" :disabled="editing" required /></div>
          <div class="sm:col-span-2"><label class="label" for="ds">Deskripsi (tampil di toko online)</label><textarea id="ds" v-model="f.description" class="input" rows="2" /></div>
        </div>
        <div class="flex flex-col items-start gap-3 sm:flex-row sm:items-center"><img v-if="photoUrl || fileUrl(currentImage)" :src="photoUrl ?? fileUrl(currentImage)!" alt="Foto produk" class="h-20 w-20 rounded-lg border object-cover" />
          <div v-else class="flex h-20 w-20 items-center justify-center rounded-lg border bg-slate-50 text-xs text-slate-400">Belum ada foto</div>
          <div class="w-full min-w-0 sm:flex-1"><label class="label" for="img">Foto produk (JPG/PNG/WebP, maks 5 MB)</label><input id="img" type="file" accept="image/jpeg,image/png,image/webp" data-testid="photo-input" @change="pickPhoto" />
            <p v-if="photo" class="mt-1 text-xs text-brand-700">Foto akan diunggah saat Anda menekan Simpan.</p></div></div>
        <label v-if="editing" class="flex items-center gap-2 text-sm"><input v-model="f.is_active" type="checkbox" /> Produk aktif (tampil di kasir dan toko online)</label>
      </fieldset>

      <fieldset class="space-y-3 rounded-lg border p-3"><legend class="px-1 text-sm font-semibold">2 · Harga jual & modal</legend>
        <div class="rounded-lg bg-slate-50 p-2 text-xs text-slate-600">
          <b>Harga jual</b> = yang dibayar pembeli. <b>Modal (HPP)</b> = harga beli barang tersebut. <b>Untung per satuan</b> = harga jual − modal (dihitung otomatis).
          <b>Laba bersih</b> toko = untung semua penjualan − biaya operasional (lihat menu Laporan).
        </div>
        <div v-if="costKnown" class="grid gap-3 sm:grid-cols-2">
          <div><label class="label" for="cm">Harga modal per “{{ mainUnit?.name || 'satuan utama' }}” (Rp)</label><MoneyInput id="cm" v-model="costMain" class="input" placeholder="mis. 12.000" data-testid="cost-main" /></div>
          <div v-if="editing && costMain !== costOrig && cpb !== null"><label class="label" for="cr">Alasan mengubah modal (wajib)</label><input id="cr" v-model="costReason" class="input" placeholder="mis. kenaikan harga supplier" /></div>
        </div>
        <p class="text-xs text-slate-500">“Isi” = jumlah satuan dasar ({{ f.base_unit || '…' }}) dalam satu satuan jual. Stok selalu berkurang dalam satuan dasar; harga jual tiap satuan diatur manual.</p>
        <div v-for="(u, i) in units" :key="i" class="space-y-2 rounded-lg bg-slate-50 p-2" data-testid="unit-row">
          <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <div class="col-span-2 sm:col-span-1"><label class="label">Nama satuan</label><input v-model="u.name" class="input" placeholder="mis. 1 kg / renteng" required /></div>
            <div><label class="label">Isi ({{ f.base_unit }})</label><input v-model="u.base_qty" class="input" inputmode="decimal" required /></div>
            <div><label class="label">Harga jual (Rp)</label><MoneyInput v-model="u.price" class="input" required data-testid="unit-price" /></div>
            <div class="col-span-2 flex items-center justify-between gap-2 sm:col-span-1 sm:items-end"><label class="flex items-center gap-1 text-xs"><input type="radio" name="def" :checked="u.is_default" @change="setDefault(i)" /> Satuan utama</label>
              <button v-if="units.length > 1" type="button" class="text-xs text-red-600" @click="removeUnit(i)">Hapus</button></div>
          </div>
          <p v-if="calc(u)" class="text-xs" :class="calc(u)!.profit < 0 ? 'font-medium text-red-600' : 'text-slate-600'" data-testid="unit-calc">
            Modal ≈ {{ rupiah(calc(u)!.modal) }} · <b>{{ calc(u)!.profit < 0 ? 'RUGI' : 'Untung' }} {{ rupiah(Math.abs(calc(u)!.profit)) }}</b> per {{ u.name || 'satuan' }} ({{ calc(u)!.pct }}% dari harga jual)</p>
          <div v-for="(r, j) in u.rules" :key="j" class="flex flex-wrap items-center gap-2 text-sm">
            <span>Beli ≥</span><input v-model="r.min_qty" class="input !w-20 !py-1" inputmode="decimal" /><span>harga</span><MoneyInput v-model="r.price" class="input !w-28 !py-1" />
            <span class="text-slate-400">{{ r.price ? rupiah(parseIntSafe(r.price)) : '' }} / {{ u.name || 'satuan' }}</span><button type="button" class="text-red-600" @click="u.rules.splice(j, 1)">✕</button>
          </div>
          <button type="button" class="text-xs text-brand-700" @click="u.rules.push({ min_qty: '', price: '' })">+ Harga bertingkat (jumlah minimum)</button>
        </div>
        <button type="button" class="btn-ghost !py-1 text-xs" @click="addUnit">+ Tambah satuan jual</button>
      </fieldset>

      <fieldset class="space-y-3 rounded-lg border p-3"><legend class="px-1 text-sm font-semibold">3 · Stok</legend>
        <template v-if="!editing">
          <p class="text-xs text-slate-500">Isi bila barang sudah ada di toko. Dicatat sebagai pembelian “Stok awal” sehingga modal ikut terhitung. Boleh dikosongkan dan diisi nanti lewat <b>Stok & Pembelian</b>.</p>
          <div class="grid gap-3 sm:grid-cols-3">
            <div><label class="label" for="oq">Jumlah stok awal</label><input id="oq" v-model="openQty" class="input" inputmode="decimal" placeholder="0" data-testid="open-qty" /></div>
            <div><label class="label" for="ou">Dalam satuan</label><select id="ou" v-model="openUnit" class="input"><option v-for="(u, i) in units" :key="i" :value="i">{{ u.name || `Satuan ${i + 1}` }}</option></select></div>
            <div class="flex items-end text-xs text-slate-500"><span v-if="isValidQty(openQty) && units[openUnit] && isValidQty(units[openUnit].base_qty)">= {{ Number((parseFloat(openQty) * parseFloat(units[openUnit].base_qty)).toFixed(3)) }} {{ f.base_unit }}</span></div>
          </div>
        </template>
        <div v-else class="flex flex-wrap items-center gap-3 text-sm"><span>Stok saat ini: <b>{{ Number(stockNow) }} {{ f.base_unit }}</b></span>
          <button v-if="auth.can('stock.manage')" type="button" class="btn-ghost !py-1" @click="goStock">Ubah stok…</button></div>
        <div class="sm:w-1/2"><label class="label" for="ms">Peringatkan bila stok ≤ (satuan dasar)</label><input id="ms" v-model="f.min_stock_base" class="input" inputmode="decimal" />
          <p class="mt-1 text-xs text-slate-400">Ini hanya <b>batas peringatan</b> “stok menipis”, bukan jumlah stok.</p></div>
      </fieldset>

      <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" @click="emit('close')">Batal</button><button class="btn-primary" :disabled="busy" data-testid="save-product">{{ busy ? 'Menyimpan…' : 'Simpan' }}</button></div>
    </form>
    <BarcodeScanner v-if="showScan" title="Pindai barcode produk" @detected="onScan" @close="showScan = false" />
  </div>
</template>
