<script setup lang="ts">
import { online } from '../pwa'
</script>

<template>
  <div v-if="!online" class="no-print fixed inset-x-0 bottom-16 z-50 mx-auto w-fit max-w-[92vw] rounded-full bg-stone-800 px-4 py-2 text-center text-xs text-white shadow-lg md:bottom-4" role="status">
    Anda sedang offline. Harga, stok, dan checkout butuh koneksi internet.
  </div>
</template>
