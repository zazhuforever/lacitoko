<script setup lang="ts">
import { PERIODS, type PeriodState } from '../period'

const m = defineModel<PeriodState>({ required: true })
</script>

<template>
  <div class="flex flex-wrap items-end gap-2">
    <div><label class="label" for="per">Periode</label><select id="per" v-model="m.period" class="input"><option v-for="p in PERIODS" :key="p[0]" :value="p[0]">{{ p[1] }}</option></select></div>
    <template v-if="m.period === 'custom'">
      <div><label class="label" for="pf">Dari</label><input id="pf" v-model="m.from" type="date" class="input" /></div>
      <div><label class="label" for="pt">Sampai</label><input id="pt" v-model="m.to" type="date" class="input" /></div>
      <p v-if="m.from > m.to" class="w-full rounded-lg bg-amber-50 p-2 text-sm text-amber-800">Tanggal awal tidak boleh setelah tanggal akhir.</p>
    </template>
  </div>
</template>
