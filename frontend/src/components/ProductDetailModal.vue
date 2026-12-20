<script setup lang="ts">
import { computed, ref } from 'vue'
import { categoryLook } from '../categoryStyle'
import { fileUrl, isValidQty, rupiah } from '../format'
import type { ShopProduct, ShopUnit } from '../types'

const props = defineProps<{ product: ShopProduct }>()
const emit = defineEmits<{ close: []; add: [unit: ShopUnit, qty: number] }>()
const unitId = ref(props.product.units.find((u) => u.available)?.id ?? props.product.units[0]?.id)
const qty = ref('1')
const unit = computed(() => props.product.units.find((u) => u.id === unitId.value))
const ok = computed(() => !!unit.value?.available && isValidQty(qty.value))
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 sm:items-center sm:p-4" role="dialog" aria-modal="true" @click.self="emit('close')">
    <div class="max-h-[92vh] w-full max-w-lg overflow-auto rounded-t-3xl bg-white sm:rounded-3xl">
      <div class="awning-stripe" aria-hidden="true"></div>
      <div class="p-4">
        <div class="flex items-start justify-between gap-3"><h2 class="text-xl font-extrabold leading-tight text-stone-800">{{ product.name }}</h2><button class="rounded-full bg-stone-100 px-2.5 py-1 text-stone-500 hover:bg-stone-200" aria-label="Tutup" @click="emit('close')">✕</button></div>
        <p v-if="product.category_name" class="mt-1 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold text-stone-600" :class="categoryLook(product.category_name).tint"><span>{{ categoryLook(product.category_name).icon }}</span>{{ product.category_name }}</p>
        <img v-if="fileUrl(product.image_path)" :src="fileUrl(product.image_path)!" :alt="product.name" class="my-3 max-h-64 w-full rounded-2xl object-cover" />
        <p v-if="product.description" class="my-2 text-sm text-stone-600">{{ product.description }}</p>
        <fieldset class="my-3 space-y-1.5"><legend class="label">Pilih satuan</legend>
          <label v-for="u in product.units" :key="u.id" class="flex cursor-pointer items-center gap-2 rounded-xl border p-2.5 text-sm transition" :class="[!u.available && 'opacity-50', u.id === unitId ? 'border-brand-600 bg-brand-50 ring-1 ring-brand-600' : 'border-stone-200']">
            <input v-model="unitId" type="radio" class="accent-brand-600" :value="u.id" :disabled="!u.available" /><span class="flex-1 font-semibold">{{ u.name }}</span><b class="text-brand-700">{{ rupiah(u.price) }}</b><span v-if="!u.available" class="text-xs font-semibold text-awning-600">Habis</span></label></fieldset>
        <div class="flex items-end gap-2"><div class="w-28"><label class="label" for="pq">Jumlah</label><input id="pq" v-model="qty" class="input" inputmode="decimal" /></div>
          <button class="btn-primary flex-1 !py-2.5" :disabled="!ok" @click="unit && emit('add', unit, parseFloat(qty))">Tambah ke keranjang</button></div>
        <p v-if="!isValidQty(qty)" class="mt-1 text-xs text-red-600">Jumlah tidak valid (maksimal 3 angka di belakang koma).</p>
      </div>
    </div>
  </div>
</template>
