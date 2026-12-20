<script setup lang="ts">
import { computed, onMounted } from 'vue'
import InstallButton from '../../components/InstallButton.vue'
import { displayStoreName } from '../../categoryStyle'
import { fileUrl } from '../../format'
import { useCart } from '../../stores/cart'
import { useCustomer } from '../../stores/customer'

const cart = useCart()
const cust = useCustomer()
onMounted(() => { cust.loadShop().catch(() => {}); cust.fetchMe().catch(() => {}) })
const storeName = computed(() => displayStoreName(cust.shop?.settings.store_name))
const customLogo = computed(() => fileUrl(cust.shop?.settings.store_logo ?? null))
const hours = computed(() => { const h = cust.shop?.settings.opening_hours; return h && h !== '{}' ? h : '' })
const tabs = [
  { to: '/', label: 'Toko', icon: '<path d="M3 9l1.6-5h14.8L21 9"/><path d="M3 9c0 1.7 1.3 3 3 3s3-1.3 3-3c0 1.7 1.3 3 3 3s3-1.3 3-3c0 1.7 1.3 3 3 3s3-1.3 3-3"/><path d="M5 12v8h14v-8"/><path d="M10 20v-4h4v4"/>' },
  { to: '/keranjang', label: 'Keranjang', icon: '<path d="M2.5 3.5H5l2.6 11.6a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.5L21 8H6"/><circle cx="10" cy="20.5" r="1.2"/><circle cx="17.5" cy="20.5" r="1.2"/>' },
  { to: '/pesanan', label: 'Pesanan', icon: '<path d="M6 2.5h12v19l-3-2-3 2-3-2-3 2z"/><path d="M9 7.5h6M9 11.5h6M9 15.5h4"/>' },
  { to: '/akun', label: 'Akun', icon: '<path d="M19.5 21v-2a4 4 0 0 0-4-4h-7a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7.5" r="4"/>' },
]
</script>

<template>
  <div class="flex min-h-screen flex-col pb-20 md:pb-0">
    <header class="sticky top-0 z-30">
      <div class="border-b border-stone-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-2.5">
          <router-link to="/" class="flex items-center gap-2.5" :aria-label="`${storeName} — beranda`">
            <img v-if="customLogo" :src="customLogo" alt="" class="h-10 w-10 rounded-xl object-cover" />
            <img v-else src="/brand/awning.png" alt="" class="h-9 w-auto" />
            <span class="leading-none">
              <span class="block font-display text-[22px] font-extrabold tracking-tight text-brand-800">{{ storeName }}</span>
              <span class="mt-0.5 block text-[11px] font-bold uppercase tracking-wider text-awning-600">Warung Sembako</span>
            </span>
          </router-link>
          <nav class="ml-auto hidden items-center gap-1 text-sm md:flex">
            <router-link v-for="t in tabs" :key="t.to" :to="t.to" class="relative flex items-center gap-1.5 rounded-full px-3.5 py-2 font-bold text-stone-600 transition hover:bg-brand-50 hover:text-brand-700" exact-active-class="!bg-brand-50 !text-brand-700">
              <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" v-html="t.icon"></svg>{{ t.label }}
              <span v-if="t.to === '/keranjang' && cart.count" class="rounded-full bg-awning-500 px-1.5 text-xs text-white">{{ cart.count }}</span></router-link>
          </nav>
          <router-link to="/keranjang" class="relative ml-auto rounded-full bg-brand-50 p-2.5 text-brand-700 md:hidden" aria-label="Keranjang">
            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" v-html="tabs[1].icon"></svg>
            <span v-if="cart.count" class="absolute -right-1 -top-1 min-w-[18px] rounded-full bg-awning-500 px-1 text-center text-[10px] font-bold leading-[18px] text-white">{{ cart.count }}</span></router-link>
        </div>
      </div>
      <div class="pointer-events-none absolute inset-x-0 top-full" style="filter: drop-shadow(0 2px 2px rgb(0 0 0 / .12))" aria-hidden="true"><div class="awning-scallop"></div></div>
    </header>

    <main class="mx-auto w-full max-w-6xl flex-1 px-4 pb-6 pt-7"><router-view /></main>

    <footer class="mt-4 bg-brand-800 px-5 py-8 text-center text-sm text-brand-100">
      <div class="mx-auto mb-3 flex h-24 w-24 items-center justify-center rounded-full bg-white shadow-lg"><img src="/brand/logo.png" alt="Jaya Mulya" class="h-[72px] w-auto" /></div>
      <div class="font-display text-lg font-bold text-white">{{ storeName }}</div>
      <div class="text-xs text-brand-100/80">Sembako · Sayur · Ikan · Daging · Gas &amp; Galon</div>
      <div v-if="hours" class="mt-2 text-xs">🕒 Jam buka: {{ hours }}</div>
      <div class="mt-4 text-xs text-brand-100/70">© {{ storeName }} · <router-link to="/login" class="underline">Masuk staf</router-link></div>
      <div class="mt-2"><InstallButton /></div>
    </footer>

    <nav class="fixed inset-x-0 bottom-0 z-40 flex border-t border-stone-200 bg-white/95 backdrop-blur md:hidden" style="padding-bottom: env(safe-area-inset-bottom)" aria-label="Menu utama">
      <router-link v-for="t in tabs" :key="t.to" :to="t.to" class="jm-tab relative flex flex-1 flex-col items-center gap-0.5 pb-1.5 pt-2 text-[11px] font-bold text-stone-500" exact-active-class="!text-brand-700 jm-active">
        <span class="jm-bar absolute top-0 h-[3px] w-9 rounded-b-full bg-awning-500 opacity-0 transition-opacity"></span>
        <span class="relative">
          <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" v-html="t.icon"></svg>
          <span v-if="t.to === '/keranjang' && cart.count" class="absolute -right-2 -top-1 min-w-[16px] rounded-full bg-awning-500 px-1 text-center text-[10px] font-bold leading-4 text-white">{{ cart.count }}</span></span>
        {{ t.label }}</router-link>
    </nav>
  </div>
</template>

<style scoped>
.jm-active .jm-bar { opacity: 1; }
</style>
