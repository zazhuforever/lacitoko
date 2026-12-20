<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuth } from '../stores/auth'

const auth = useAuth()
const router = useRouter()
const route = useRoute()
const email = ref('')
const password = ref('')
const busy = ref(false)
const error = ref('')

async function submit(): Promise<void> {
  busy.value = true
  error.value = ''
  try {
    await auth.login(email.value, password.value)
    await router.replace((route.query.next as string) || '/admin')
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Gagal masuk'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="flex min-h-screen items-center justify-center p-4">
    <form class="card w-full max-w-sm space-y-4" @submit.prevent="submit">
      <div>
        <h1 class="text-2xl font-bold text-brand-700">Jaya Mulya</h1>
        <p class="text-sm text-stone-500">Masuk untuk mengelola toko</p>
      </div>
      <div><label class="label" for="email">Email</label><input id="email" v-model="email" class="input" type="email" autocomplete="username" required /></div>
      <div><label class="label" for="pw">Password</label><input id="pw" v-model="password" class="input" type="password" autocomplete="current-password" required /></div>
      <p v-if="error" class="rounded-lg bg-red-50 p-2 text-sm text-red-700" role="alert">{{ error }}</p>
      <button class="btn-primary w-full" :disabled="busy">{{ busy ? 'Memproses…' : 'Masuk' }}</button>
    </form>
  </main>
</template>
