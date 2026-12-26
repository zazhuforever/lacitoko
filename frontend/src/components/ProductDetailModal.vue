<script setup lang="ts">
import { computed, ref } from 'vue'
import CategoryIcon from './CategoryIcon.vue'
import { HIDE_TOBACCO_PHOTOS, isTobacco } from '../brand'
import { fileUrl, isValidQty, rupiah } from '../format'
import type { ShopProduct, ShopUnit } from '../types'

const props = defineProps<{ product: ShopProduct }>()
const emit = defineEmits<{ close: []; add: [unit: ShopUnit, qty: number] }>()
const unitId = ref(props.product.units.find((u) => u.available)?.id ?? props.product.units[0]?.id)
const qty = ref('1')
const unit = computed(() => props.product.units.find((u) => u.id === unitId.value))
const ok = computed(() => !!unit.value?.available && isValidQty(qty.value))
function step(d: number): void {
  const n = Math.round(((parseFloat(qty.value) || 0) + d) * 1000) / 1000
  qty.value = String(n > 0 ? n : 1)
}
const tobacco = computed(() => isTobacco(props.product.category_name))
const photo = computed(() => (tobacco.value && HIDE_TOBACCO_PHOTOS ? null : fileUrl(props.product.image_path)))
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4" role="dialog" aria-modal="true" :aria-label="product.name">
    <div class="max-h-[92vh] w-full max-w-lg overflow-auto rounded-t-3xl bg-white p-5 sm:rounded-3xl">
      <div class="flex items-start justify-between gap-3"><h2 class="text-xl font-extrabold leading-tight text-brand-900">{{ product.name }}</h2><button class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-krem text-lg" aria-label="Tutup" @click="emit('close')">✕</button></div>
      <p v-if="product.category_name" class="mt-1 text-xs font-bold text-arang/50">{{ product.category_name }}<span v-if="tobacco" class="ml-2 rounded-full bg-arang px-2 py-0.5 text-white">18+</span></p>
      <div class="my-3 flex aspect-[4/3] items-center justify-center overflow-hidden rounded-2xl bg-brand-50">
        <img v-if="photo" :src="photo" :alt="product.name" class="h-full w-full object-cover" /><CategoryIcon v-else :name="product.category_name" class="h-20 w-20 text-brand-300" /></div>
      <p v-if="product.description" class="mb-3 text-sm text-arang/80">{{ product.description }}</p>
      <fieldset class="space-y-2"><legend class="label">Pilih satuan</legend>
        <div role="radiogroup" class="flex flex-wrap gap-2">
          <button v-for="u in product.units" :key="u.id" type="button" role="radio" :aria-checked="u.id === unitId" :disabled="!u.available" class="rounded-2xl border px-3 py-2 text-left text-sm font-bold transition disabled:opacity-40"
                  :class="u.id === unitId ? 'border-brand-600 bg-brand-600 text-white' : 'border-krem-200 bg-krem'" @click="unitId = u.id">{{ u.name }}<span class="block text-xs font-semibold" :class="u.id === unitId ? 'text-white/85' : 'text-brand-700'">{{ u.available ? rupiah(u.price) : 'Habis' }}</span></button></div></fieldset>
      <div class="mt-4 flex items-end gap-3"><div><label class="label" for="pq">Jumlah</label>
          <div class="flex items-center rounded-xl border border-slate-300"><button type="button" class="grid h-10 w-9 shrink-0 place-items-center text-lg font-bold text-brand-700 disabled:opacity-30" aria-label="Kurangi jumlah" :disabled="(parseFloat(qty) || 0) <= 1" @click="step(-1)">−</button><input id="pq" v-model="qty" class="h-10 w-12 bg-transparent text-center text-base focus:outline-none" inputmode="decimal" /><button type="button" class="grid h-10 w-9 shrink-0 place-items-center text-lg font-bold text-brand-700 disabled:opacity-30" aria-label="Tambah jumlah" @click="step(1)">+</button></div></div>
        <button class="btn-primary flex-1 !py-3 text-base" :disabled="!ok" @click="unit && emit('add', unit, parseFloat(qty))">Tambah ke keranjang</button></div>
      <p v-if="!isValidQty(qty)" class="mt-1 text-xs text-cabai-600">Jumlah tidak valid (maksimal 3 angka di belakang koma).</p>
    </div>
  </div>
</template>
