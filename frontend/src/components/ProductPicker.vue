<script setup lang="ts">
import { ref, watch } from 'vue'
import { get, qs } from '../api'
import type { AdminProductRow, Paged } from '../types'

defineProps<{ label?: string }>()
const emit = defineEmits<{ pick: [p: AdminProductRow] }>()
const q = ref('')
const results = ref<AdminProductRow[]>([])
const open = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined

watch(q, () => {
  clearTimeout(timer)
  timer = setTimeout(async () => {
    if (!q.value.trim()) { results.value = []; return }
    results.value = (await get<Paged<AdminProductRow>>('/api/products' + qs({ q: q.value, per_page: 8, active: 1 })).catch(() => ({ items: [] as AdminProductRow[] }))).items
    open.value = true
  }, 250)
})
function pick(p: AdminProductRow): void {
  emit('pick', p)
  q.value = ''
  results.value = []
  open.value = false
}
</script>

<template>
  <div class="relative">
    <label v-if="label" class="label">{{ label }}</label>
    <input v-model="q" class="input" type="search" placeholder="Cari nama / SKU produk…" autocomplete="off" />
    <ul v-if="open && results.length" class="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-lg border bg-white shadow-lg">
      <li v-for="p in results" :key="p.id"><button type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-stone-50" @click="pick(p)">{{ p.name }} <span class="text-stone-400">· {{ p.sku }} · stok {{ Number(p.stock_base) }} {{ p.base_unit }}</span></button></li>
    </ul>
  </div>
</template>
