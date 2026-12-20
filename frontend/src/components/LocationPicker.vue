<script setup lang="ts">
import { computed, ref } from 'vue'

const m = defineModel<{ lat: number | null; lng: number | null }>({ required: true })
const busy = ref(false)
const msg = ref('')
const has = computed(() => m.value.lat !== null && m.value.lng !== null)
const embed = computed(() => {
  const { lat, lng } = m.value as { lat: number; lng: number }
  return `https://www.openstreetmap.org/export/embed.html?bbox=${lng - 0.003}%2C${lat - 0.002}%2C${lng + 0.003}%2C${lat + 0.002}&layer=mapnik&marker=${lat}%2C${lng}`
})

/** Lokasi hanya diminta saat tombol ditekan; browser akan menampilkan dialog izin. */
function locate(): void {
  msg.value = ''
  if (!('geolocation' in navigator)) { msg.value = 'Perangkat/peramban tidak mendukung lokasi. Silakan isi alamat secara manual.'; return }
  busy.value = true
  navigator.geolocation.getCurrentPosition(
    (pos) => { m.value = { lat: Math.round(pos.coords.latitude * 1e7) / 1e7, lng: Math.round(pos.coords.longitude * 1e7) / 1e7 }; busy.value = false },
    (err) => {
      busy.value = false
      msg.value = err.code === err.PERMISSION_DENIED ? 'Izin lokasi ditolak. Anda tetap bisa mengisi alamat secara manual.' : 'Lokasi tidak dapat ditentukan. Silakan isi alamat secara manual.'
    },
    { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 },
  )
}
</script>

<template>
  <div class="space-y-2">
    <div class="flex flex-wrap items-center gap-2">
      <button type="button" class="btn-ghost" :disabled="busy" @click="locate">📍 {{ busy ? 'Mencari lokasi…' : 'Gunakan Lokasi Saya' }}</button>
      <button v-if="has" type="button" class="text-sm text-red-600" @click="m = { lat: null, lng: null }">Hapus lokasi</button>
    </div>
    <p v-if="msg" class="rounded-lg bg-amber-50 p-2 text-sm text-amber-800" role="status">{{ msg }}</p>
    <template v-if="has">
      <p class="text-xs text-stone-500">Titik pengantaran: {{ m.lat }}, {{ m.lng }} — pastikan sudah sesuai dengan lokasi Anda.</p>
      <iframe :src="embed" title="Peta lokasi pengantaran" class="h-48 w-full rounded-lg border" loading="lazy" referrerpolicy="no-referrer" />
    </template>
    <p v-else class="text-xs text-stone-400">Opsional. Lokasi hanya diambil setelah Anda menekan tombol dan memberi izin.</p>
  </div>
</template>
