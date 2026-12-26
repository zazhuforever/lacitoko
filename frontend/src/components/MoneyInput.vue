<script setup lang="ts">
import { computed } from 'vue'
import { groupDigits, onlyDigits } from '../format'

/** Input rupiah: tampil "100.000", nilai v-model tetap angka polos "100000". */
const props = defineProps<{ modelValue: string | number }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const shown = computed(() => groupDigits(props.modelValue))

function onInput(ev: Event): void {
  const el = ev.target as HTMLInputElement
  const before = onlyDigits(el.value.slice(0, el.selectionStart ?? el.value.length)).length
  const raw = onlyDigits(el.value).replace(/^0+(?=\d)/, '').slice(0, 12)
  el.value = groupDigits(raw)
  // Kembalikan kursor ke posisi setelah digit yang sama
  let pos = 0
  for (let n = 0; pos < el.value.length && n < before; pos++) if (el.value[pos] !== '.') n++
  el.setSelectionRange(pos, pos)
  emit('update:modelValue', raw)
}
</script>

<template>
  <input :value="shown" type="text" inputmode="numeric" autocomplete="off" @input="onInput" />
</template>
