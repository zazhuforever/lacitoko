<script setup lang="ts">
import { ref } from 'vue'
import { canInstall, install, isIos, isStandalone } from '../pwa'

const showIosHelp = ref(false)
const ios = isIos() && !isStandalone()
</script>

<template>
  <span class="no-print">
    <button v-if="canInstall" class="btn-ghost !py-1 text-xs" @click="install">Pasang aplikasi</button>
    <template v-else-if="ios">
      <button class="btn-ghost !py-1 text-xs" @click="showIosHelp = !showIosHelp">Pasang di iPhone/iPad</button>
      <p v-if="showIosHelp" class="mt-1 max-w-xs rounded-lg bg-stone-100 p-2 text-xs text-stone-600">Di Safari, ketuk tombol <b>Bagikan</b> lalu pilih <b>Tambah ke Layar Utama</b>.</p>
    </template>
  </span>
</template>
