<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { del, get, patch, post } from '../api'
import { useDialog } from '../stores/dialog'
import { useUi } from '../stores/ui'
import type { CategoryRow } from '../types'

const emit = defineEmits<{ close: []; changed: [] }>()
const ui = useUi()
const dialog = useDialog()
const rows = ref<CategoryRow[]>([])
const name = ref('')

const load = async (): Promise<void> => { rows.value = await get<CategoryRow[]>('/api/categories') }
onMounted(load)

async function run(fn: () => Promise<unknown>): Promise<void> {
  try { await fn(); await load(); emit('changed') } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
const add = (): Promise<void> => run(async () => { await post('/api/categories', { name: name.value }); name.value = '' })
async function rename(c: CategoryRow): Promise<void> {
  const v = await dialog.ask({ title: 'Ubah nama kategori', input: 'Nama baru' })
  if (v) await run(() => patch(`/api/categories/${c.id}`, { name: v }))
}
async function remove(c: CategoryRow): Promise<void> {
  if (await dialog.confirm(`Hapus kategori "${c.name}"?`, `${c.product_count} produk akan menjadi tanpa kategori.`, true)) await run(() => del(`/api/categories/${c.id}`))
}
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true">
    <div class="card w-full max-w-md space-y-3">
      <div class="flex justify-between"><h2 class="font-semibold">Kelola kategori</h2><button class="text-stone-500" aria-label="Tutup" @click="emit('close')">✕</button></div>
      <form class="flex gap-2" @submit.prevent="add"><input v-model="name" class="input" placeholder="Nama kategori baru" required /><button class="btn-primary">Tambah</button></form>
      <ul class="max-h-72 divide-y overflow-auto text-sm">
        <li v-for="c in rows" :key="c.id" class="flex items-center gap-2 py-2"><span class="flex-1">{{ c.name }} <span class="text-stone-400">({{ c.product_count }})</span></span>
          <button class="text-brand-700" @click="rename(c)">Ubah</button><button class="text-red-600" @click="remove(c)">Hapus</button></li>
      </ul>
    </div>
  </div>
</template>
