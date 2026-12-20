<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import InstallButton from '../../components/InstallButton.vue'
import NotificationBell from '../../components/NotificationBell.vue'
import { adminNav } from '../../router'
import { useAuth } from '../../stores/auth'

const auth = useAuth()
const router = useRouter()
const items = computed(() => adminNav.filter((n) => auth.can(n.perm)))

async function logout(): Promise<void> {
  await auth.logout()
  router.replace('/login')
}
</script>

<template>
  <div class="min-h-screen md:flex">
    <aside class="no-print hidden w-56 shrink-0 border-r border-stone-200 bg-white p-4 md:block">
      <div class="mb-6 text-xl font-bold text-brand-700">Jaya Mulya</div>
      <nav class="space-y-1">
        <router-link v-for="n in items" :key="n.to" :to="n.to" class="block rounded-lg px-3 py-2 text-sm font-medium text-stone-600 hover:bg-stone-100"
                     active-class="!bg-brand-50 !text-brand-700">{{ n.label }}</router-link>
      </nav>
    </aside>
    <div class="flex min-w-0 flex-1 flex-col pb-16 md:pb-0">
      <header class="no-print flex items-center justify-between border-b border-stone-200 bg-white px-4 py-3">
        <span class="font-semibold md:hidden text-brand-700">Jaya Mulya</span>
        <span class="hidden text-sm text-stone-500 md:block">{{ auth.user?.name }} · {{ auth.user?.role }}</span>
        <div class="flex items-center gap-2"><InstallButton /><NotificationBell v-if="auth.can('order.manage')" /><button class="btn-ghost !py-1" @click="logout">Keluar</button></div>
      </header>
      <main class="flex-1 p-4"><router-view /></main>
    </div>
    <nav class="no-print fixed inset-x-0 bottom-0 z-40 flex overflow-x-auto border-t border-stone-200 bg-white md:hidden" style="padding-bottom: env(safe-area-inset-bottom)">
      <router-link v-for="n in items" :key="n.to" :to="n.to" class="shrink-0 whitespace-nowrap px-4 py-3 text-center text-xs font-medium text-stone-500" active-class="!text-brand-700">{{ n.label }}</router-link>
    </nav>
  </div>
</template>
