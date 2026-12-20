<script setup lang="ts">
import { BrowserMultiFormatReader, type IScannerControls } from '@zxing/browser'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { makeHints } from '../barcode'

const props = defineProps<{ continuous?: boolean; title?: string; feedback?: string }>()
const emit = defineEmits<{ detected: [code: string]; close: [] }>()

const video = ref<HTMLVideoElement | null>(null)
const status = ref('Mengaktifkan kamera…')
const error = ref('')
const last = ref('')
const manual = ref('')
let controls: IScannerControls | undefined
let lastCode = ''
let lastSeenAt = 0
const reader = new BrowserMultiFormatReader(makeHints() as never, { delayBetweenScanAttempts: 120 })

/**
 * Satu barcode dihitung SEKALI selama masih terlihat kamera; baru dihitung lagi setelah menjauh (>1 dtk tak terbaca).
 * Input manual/foto selalu diproses (force) karena itu tindakan disengaja.
 */
function handle(code: string, force = false): void {
  const now = Date.now()
  const stillInView = code === lastCode && now - lastSeenAt < 1000
  lastSeenAt = now
  if (stillInView && !force) return
  lastCode = code; last.value = code
  emit('detected', code)
  if (!props.continuous) controls?.stop()
}

function friendly(e: unknown): string {
  const n = (e as { name?: string }).name
  if (n === 'NotAllowedError') return 'Izin kamera ditolak. Izinkan kamera di pengaturan browser, atau gunakan foto/ketik kode.'
  if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'Kamera tidak ditemukan di perangkat ini. Gunakan foto atau ketik kode.'
  if (n === 'NotReadableError') return 'Kamera sedang dipakai aplikasi lain.'
  return 'Kamera tidak dapat diaktifkan. Gunakan foto atau ketik kode.'
}

onMounted(async () => {
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
    error.value = 'Kamera hanya bisa dipakai lewat HTTPS (atau localhost). Gunakan "Ambil foto barcode" atau ketik kodenya.'
    return
  }
  try {
    controls = await reader.decodeFromConstraints({ video: { facingMode: { ideal: 'environment' } } }, video.value ?? undefined, (result) => { if (result) handle(result.getText()) })
    status.value = 'Arahkan kamera ke barcode…'
  } catch (e) { error.value = friendly(e) }
})
onBeforeUnmount(() => controls?.stop())

async function onPhoto(ev: Event): Promise<void> {
  const input = ev.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (!file) return
  const url = URL.createObjectURL(file)
  try { handle((await reader.decodeFromImageUrl(url)).getText(), true); error.value = '' }
  catch { error.value = 'Barcode tidak terbaca pada foto. Foto lebih dekat, terang, dan tegak lurus — atau ketik kodenya.' }
  finally { URL.revokeObjectURL(url) }
}
const useManual = (): void => { const c = manual.value.trim(); if (c) { handle(c, true); manual.value = '' } }
</script>

<template>
  <div class="fixed inset-0 z-[70] flex items-end justify-center bg-black/60 sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="Pindai barcode">
    <div class="max-h-[95vh] w-full max-w-md space-y-3 overflow-auto rounded-t-2xl bg-white p-4 sm:rounded-2xl">
      <div class="flex justify-between"><h2 class="font-semibold">{{ title ?? 'Pindai barcode' }}</h2><button class="text-stone-500" aria-label="Tutup" @click="emit('close')">✕</button></div>
      <div class="relative overflow-hidden rounded-xl bg-black">
        <video ref="video" class="aspect-[4/3] w-full object-cover" playsinline muted autoplay data-testid="scanner-video" />
        <div class="pointer-events-none absolute inset-x-6 top-1/2 h-0.5 -transtone-y-1/2 bg-red-500/80" />
      </div>
      <p v-if="!error" class="text-center text-sm text-stone-500" role="status">{{ status }}</p>
      <p v-else class="rounded-lg bg-amber-50 p-2 text-sm text-amber-800" role="alert">{{ error }}</p>
      <p v-if="feedback" class="rounded-lg bg-brand-50 p-2 text-center text-sm font-medium text-brand-700" role="status">{{ feedback }}</p>
      <p v-if="last" class="text-center text-xs text-stone-400">Kode terakhir: <span class="font-mono">{{ last }}</span></p>
      <div class="flex flex-wrap gap-2">
        <label class="btn-ghost flex-1 cursor-pointer">📷 Ambil / pilih foto barcode<input type="file" accept="image/*" capture="environment" class="sr-only" @change="onPhoto" /></label>
      </div>
      <form class="flex gap-2" @submit.prevent="useManual"><input v-model="manual" class="input" inputmode="text" placeholder="Atau ketik kode barcode / SKU" aria-label="Kode manual" /><button class="btn-primary">Pakai</button></form>
      <button v-if="continuous" class="btn-primary w-full" @click="emit('close')">Selesai memindai</button>
    </div>
  </div>
</template>
