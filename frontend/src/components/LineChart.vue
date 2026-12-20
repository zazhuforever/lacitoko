<script setup lang="ts">
import { computed } from 'vue'
import { rupiah } from '../format'

const props = defineProps<{ labels: string[]; series: { name: string; values: number[]; color: string }[] }>()
const W = 600
const H = 180
const pad = { l: 8, r: 8, t: 10, b: 20 }
const max = computed(() => Math.max(1, ...props.series.flatMap((s) => s.values)))
const min = computed(() => Math.min(0, ...props.series.flatMap((s) => s.values)))
const x = (i: number) => pad.l + (props.labels.length <= 1 ? (W - pad.l - pad.r) / 2 : (i * (W - pad.l - pad.r)) / (props.labels.length - 1))
const y = (v: number) => pad.t + ((max.value - v) / (max.value - min.value || 1)) * (H - pad.t - pad.b)
const points = (vals: number[]) => vals.map((v, i) => `${x(i)},${y(v)}`).join(' ')
</script>

<template>
  <figure>
    <svg :viewBox="`0 0 ${W} ${H}`" class="w-full" role="img" aria-label="Grafik harian">
      <line :x1="pad.l" :x2="W - pad.r" :y1="y(0)" :y2="y(0)" stroke="#e2e8f0" />
      <template v-for="s in series" :key="s.name">
        <polyline :points="points(s.values)" fill="none" :stroke="s.color" stroke-width="2.5" stroke-linejoin="round" />
        <circle v-for="(v, i) in s.values" :key="i" :cx="x(i)" :cy="y(v)" r="3" :fill="s.color"><title>{{ labels[i] }}: {{ rupiah(v) }}</title></circle>
      </template>
      <text :x="pad.l" :y="H - 4" font-size="11" fill="#64748b">{{ labels[0] }}</text>
      <text :x="W - pad.r" :y="H - 4" font-size="11" fill="#64748b" text-anchor="end">{{ labels[labels.length - 1] }}</text>
    </svg>
    <figcaption class="mt-1 flex gap-4 text-xs text-stone-500">
      <span v-for="s in series" :key="s.name" class="flex items-center gap-1"><i class="inline-block h-2 w-3 rounded" :style="{ background: s.color }" />{{ s.name }}</span>
      <span class="ml-auto">Maks {{ rupiah(max) }}</span>
    </figcaption>
  </figure>
</template>
