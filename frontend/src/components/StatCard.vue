<script setup lang="ts">
import { computed } from 'vue'
import { percentChange, rupiah } from '../format'

// money default TRUE: prop boolean yang tidak diberikan otomatis false di Vue, sehingga harus dinyatakan eksplisit
const props = withDefaults(defineProps<{ label: string; value: number; previous?: number; money?: boolean; hint?: string }>(), { money: true, previous: undefined, hint: undefined })
const change = computed(() => (props.previous === undefined ? null : percentChange(props.value, props.previous)))
</script>

<template>
  <div class="card">
    <div class="text-xs font-medium text-stone-500">{{ label }}</div>
    <div class="mt-1 text-xl font-bold">{{ money ? rupiah(value) : value.toLocaleString('id-ID') }}</div>
    <div v-if="change !== null" class="mt-1 text-xs" :class="change >= 0 ? 'text-brand-600' : 'text-red-600'">
      {{ change >= 0 ? '▲' : '▼' }} {{ Math.abs(change) }}% vs periode sebelumnya
    </div>
    <div v-else-if="previous !== undefined" class="mt-1 text-xs text-stone-400">Belum ada pembanding</div>
    <div v-if="hint" class="mt-1 text-xs text-stone-400">{{ hint }}</div>
  </div>
</template>
