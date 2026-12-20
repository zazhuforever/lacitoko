import { computed, ref } from 'vue'

interface InstallPromptEvent extends Event { prompt: () => Promise<void>; userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }> }

const deferred = ref<InstallPromptEvent | null>(null)
export const online = ref(typeof navigator === 'undefined' ? true : navigator.onLine)
export const canInstall = computed(() => deferred.value !== null)

export const isStandalone = (): boolean =>
  window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true
export const isIos = (): boolean => /iphone|ipad|ipod/i.test(navigator.userAgent)

export async function install(): Promise<void> {
  const e = deferred.value
  if (!e) return
  await e.prompt()
  await e.userChoice
  deferred.value = null
}

/** Dipanggil sekali di main.ts: pantau status online & event pemasangan, daftarkan service worker (hanya produksi). */
export function setupPwa(): void {
  window.addEventListener('online', () => (online.value = true))
  window.addEventListener('offline', () => (online.value = false))
  window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); deferred.value = e as InstallPromptEvent })
  window.addEventListener('appinstalled', () => (deferred.value = null))
  if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => { navigator.serviceWorker.register('/sw.js').catch(() => { /* aplikasi tetap jalan tanpa SW */ }) })
  }
}
