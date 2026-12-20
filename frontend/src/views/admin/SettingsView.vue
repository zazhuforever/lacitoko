<script setup lang="ts">
import { shrinkImage } from '../../imageResize'
import { onMounted, reactive, ref } from 'vue'
import { get, post, put } from '../../api'
import { fileUrl, parseIntSafe } from '../../format'
import { useUi } from '../../stores/ui'
import type { Zone } from '../../types'

const ui = useUi()
const s = reactive({ store_name: '', min_order: '0', cod_note: '', opening_hours: '' })
const images = reactive<Record<string, string | null>>({ qris_image: null, store_logo: null, store_banner: null })
const zones = ref<Zone[]>([])
const busy = ref(false)
const imageKinds = [['qris', 'qris_image', 'Gambar QRIS toko'], ['logo', 'store_logo', 'Logo toko'], ['banner', 'store_banner', 'Banner toko']] as const

async function load(): Promise<void> {
  const r = await get<{ settings: Record<string, string> }>('/api/shop/settings')
  s.store_name = r.settings.store_name ?? ''
  s.min_order = r.settings.min_order ?? '0'
  s.cod_note = r.settings.cod_note ?? ''
  s.opening_hours = r.settings.opening_hours && r.settings.opening_hours !== '{}' ? r.settings.opening_hours : ''
  for (const k of Object.keys(images)) images[k] = r.settings[k] || null
  zones.value = await get<Zone[]>('/api/shipping-zones')
}
onMounted(() => load().catch((e) => ui.error(e instanceof Error ? e.message : 'Gagal memuat pengaturan')))

async function save(): Promise<void> {
  busy.value = true
  try { await put('/api/settings', { store_name: s.store_name, min_order: String(parseIntSafe(s.min_order)), cod_note: s.cod_note, opening_hours: s.opening_hours }); ui.ok('Pengaturan toko disimpan') }
  catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') } finally { busy.value = false }
}
async function upload(kind: string, key: string, ev: Event): Promise<void> {
  const file = (ev.target as HTMLInputElement).files?.[0]
  if (!file) return
  const fd = new FormData(); fd.append('file', await shrinkImage(file, kind === 'qris' ? 1400 : 1800))
  try { images[key] = (await post<{ path: string }>(`/api/uploads/store/${kind}`, fd)).path; ui.ok('Gambar diperbarui') } catch (e) { ui.error(e instanceof Error ? e.message : 'Unggah gagal') }
}
const newZone = (): void => { zones.value.push({ id: 0, name: '', fee: 0, free_shipping: 0, min_order: 0, is_active: 1 }) }
async function saveZone(z: Zone): Promise<void> {
  const body = { name: z.name, fee: parseIntSafe(String(z.fee)), min_order: parseIntSafe(String(z.min_order)), free_shipping: !!z.free_shipping, is_active: z.is_active ? 1 : 0 }
  try {
    if (z.id) await put(`/api/shipping-zones/${z.id}`, body); else z.id = (await post<{ id: number }>('/api/shipping-zones', body)).id
    ui.ok('Wilayah disimpan')
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
</script>

<template>
  <section class="mx-auto max-w-3xl space-y-4">
    <h1 class="text-xl font-bold">Pengaturan toko</h1>
    <form class="card space-y-3" @submit.prevent="save">
      <h2 class="font-semibold">Identitas & aturan</h2>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label" for="sn">Nama toko</label><input id="sn" v-model="s.store_name" class="input" required /></div>
        <div><label class="label" for="mo">Minimum belanja online (Rp)</label><input id="mo" v-model="s.min_order" class="input" inputmode="numeric" /></div>
        <div class="sm:col-span-2"><label class="label" for="oh">Jam operasional (teks bebas, tampil di toko)</label><input id="oh" v-model="s.opening_hours" class="input" placeholder="Setiap hari 07.00 – 21.00" /></div>
        <div class="sm:col-span-2"><label class="label" for="cn">Keterangan COD (tampil ke pelanggan)</label><textarea id="cn" v-model="s.cod_note" class="input" rows="2" /></div>
      </div>
      <button class="btn-primary" :disabled="busy">Simpan pengaturan</button>
    </form>
    <div class="card space-y-3"><h2 class="font-semibold">Gambar toko</h2>
      <div v-for="k in imageKinds" :key="k[0]" class="flex items-center gap-3">
        <img v-if="fileUrl(images[k[1]])" :src="fileUrl(images[k[1]])!" :alt="k[2]" class="h-16 w-16 rounded-lg border object-cover" /><div v-else class="flex h-16 w-16 items-center justify-center rounded-lg border bg-stone-50 text-xs text-stone-400">Kosong</div>
        <div class="flex-1"><label class="label" :for="`img-${k[0]}`">{{ k[2] }} (JPG/PNG/WebP, maks 5 MB)</label><input :id="`img-${k[0]}`" type="file" accept="image/jpeg,image/png,image/webp" @change="upload(k[0], k[1], $event)" /></div>
      </div>
      <p class="text-xs text-stone-400">QRIS yang dipakai adalah QRIS statis milik toko; pembayaran diverifikasi manual oleh admin lewat bukti yang diunggah pelanggan.</p></div>
    <div class="card space-y-3"><div class="flex items-center justify-between"><h2 class="font-semibold">Wilayah pengiriman</h2><button class="btn-ghost !py-1" @click="newZone">+ Wilayah</button></div>
      <p class="text-xs text-stone-500">Atur nama wilayah, ongkir, dan apakah gratis ongkir. Pelanggan memilih wilayah saat checkout; cakupan tidak ditetapkan permanen di kode.</p>
      <div v-for="(z, i) in zones" :key="z.id || `n${i}`" class="grid items-end gap-2 rounded-lg bg-stone-50 p-2 sm:grid-cols-[1fr_6rem_6rem_auto_auto]">
        <div><label class="label">Nama wilayah</label><input v-model="z.name" class="input" /></div>
        <div><label class="label">Ongkir (Rp)</label><input v-model="z.fee" class="input" inputmode="numeric" :disabled="!!z.free_shipping" /></div>
        <div><label class="label">Min. belanja</label><input v-model="z.min_order" class="input" inputmode="numeric" /></div>
        <div class="flex flex-col gap-1 text-xs"><label class="flex items-center gap-1"><input v-model="z.free_shipping" type="checkbox" :true-value="1" :false-value="0" /> Gratis ongkir</label><label class="flex items-center gap-1"><input v-model="z.is_active" type="checkbox" :true-value="1" :false-value="0" /> Aktif</label></div>
        <button class="btn-primary !py-1" @click="saveZone(z)">Simpan</button></div>
    </div>
  </section>
</template>
