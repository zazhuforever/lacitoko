<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import InstallButton from '../../components/InstallButton.vue'
import NotificationBell from '../../components/NotificationBell.vue'
import { adminNav } from '../../router'
import { BRAND } from '../../brand'
import { useAuth } from '../../stores/auth'

const auth = useAuth()
const router = useRouter()
const items = computed(() => adminNav.filter((n) => auth.can(n.perm)))

const route = useRoute()
const menuOpen = ref(false)
watch(() => route.fullPath, () => (menuOpen.value = false))

// 4 menu utama di bottom navbar (HP); semua menu tetap ada di sidebar
const icons: Record<string, string> = {
  '/admin/dashboard': 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
  '/admin/pos': 'M3 4h2l2.5 11h10L20 7H6M9 20h.01M17 20h.01',
  '/admin/products': 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9',
  '/admin/stock': 'M4 8h16v12H4zM3 4h18v4H3zM10 12h4',
}
const bottomItems = computed(() => items.value.filter((n) => n.to in icons))

async function logout(): Promise<void> {
  await auth.logout()
  router.replace('/login')
}
</script>

<template>
  <div class="min-h-screen md:flex">
    <div v-if="menuOpen" class="no-print fixed inset-0 z-40 bg-black/40 md:hidden" @click="menuOpen = false" />
    <aside class="no-print fixed inset-y-0 left-0 z-50 w-64 shrink-0 overflow-y-auto border-r border-slate-200 bg-white p-4 md:static md:z-auto md:block md:w-56" :class="menuOpen ? 'block' : 'hidden'" @keydown.esc="menuOpen = false">
      <div class="mb-6 flex items-center gap-2"><img :src="BRAND.logo" alt="" class="h-9 w-auto" /><span class="text-lg font-extrabold leading-tight text-brand-900">{{ BRAND.name }}</span>
        <button type="button" class="ml-auto p-2 text-slate-500 md:hidden" aria-label="Tutup menu" @click="menuOpen = false">✕</button></div>
      <nav class="space-y-1">
        <router-link v-for="n in items" :key="n.to" :to="n.to" class="block rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100"
                     active-class="!bg-brand-50 !text-brand-700" @click="menuOpen = false">{{ n.label }}</router-link>
      </nav>
    </aside>
    <div class="flex min-w-0 flex-1 flex-col pb-16 md:pb-0">
      <header class="no-print flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3">
        <span class="flex min-w-0 items-center gap-2 font-extrabold text-brand-900 md:hidden">
          <button type="button" class="-ml-1 shrink-0 p-1 text-2xl leading-none" aria-label="Buka menu" :aria-expanded="menuOpen" @click="menuOpen = true">☰</button>
          <img :src="BRAND.logo" alt="" class="h-8 w-auto" /><span class="truncate">{{ BRAND.name }}</span></span>
        <span class="hidden text-sm text-slate-500 md:block">{{ auth.user?.name }} · {{ auth.user?.role }}</span>
        <div class="flex items-center gap-2"><InstallButton /><NotificationBell v-if="auth.can('order.manage')" /><button class="btn-ghost !py-1" @click="logout">Keluar</button></div>
      </header>
      <main class="flex-1 p-4"><router-view /></main>
    </div>
    <nav v-if="bottomItems.length" aria-label="Menu utama" class="no-print fixed inset-x-0 bottom-0 z-30 flex border-t border-slate-200 bg-white md:hidden" style="padding-bottom: env(safe-area-inset-bottom)">
      <router-link v-for="n in bottomItems" :key="n.to" :to="n.to" class="flex min-w-0 flex-1 flex-col items-center gap-1 px-1 py-2 text-center text-[11px] font-medium leading-tight text-slate-500" active-class="!text-brand-700">
        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="icons[n.to]" /></svg>{{ n.label }}</router-link>
    </nav>
  </div>
</template>
