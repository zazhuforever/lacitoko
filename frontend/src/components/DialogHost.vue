<script setup lang="ts">
import { computed } from 'vue'
import { useDialog } from '../stores/dialog'

const d = useDialog()
const ok = computed(() => {
  const a = d.active
  if (!a) return false
  if (a.requireText) return a.value === a.requireText
  return !a.input || a.value.trim() !== ''
})
</script>

<template>
  <div v-if="d.active" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4" role="alertdialog" aria-modal="true">
    <form class="card w-full max-w-sm space-y-3" @submit.prevent="ok && d.close(d.active!.value)">
      <h2 class="font-semibold">{{ d.active.title }}</h2>
      <p v-if="d.active.message" class="text-sm text-stone-600">{{ d.active.message }}</p>
      <div v-if="d.active.input || d.active.requireText">
        <label class="label" for="dlg">{{ d.active.input ?? `Ketik ${d.active.requireText} untuk melanjutkan` }}</label>
        <input id="dlg" v-model="d.active.value" class="input" autofocus />
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost" @click="d.close(null)">Batal</button>
        <button class="btn" :class="d.active.danger ? 'bg-red-600 text-white hover:bg-red-700' : 'bg-brand-600 text-white hover:bg-brand-700'" :disabled="!ok">{{ d.active.confirmText ?? 'Lanjutkan' }}</button>
      </div>
    </form>
  </div>
</template>
