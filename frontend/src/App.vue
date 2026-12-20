<script setup lang="ts">
import DialogHost from './components/DialogHost.vue'
import OfflineBanner from './components/OfflineBanner.vue'
import { useUi } from './stores/ui'
const ui = useUi()
</script>

<template>
  <router-view />
  <DialogHost />
  <OfflineBanner />
  <div class="fixed inset-x-0 top-3 z-50 mx-auto flex w-full max-w-sm flex-col gap-2 px-3" aria-live="polite">
    <div v-for="t in ui.toasts" :key="t.id" class="rounded-lg px-4 py-3 text-sm text-white shadow-lg"
         :class="t.kind === 'ok' ? 'bg-brand-600' : 'bg-awning-600'">{{ t.text }}</div>
  </div>
</template>
