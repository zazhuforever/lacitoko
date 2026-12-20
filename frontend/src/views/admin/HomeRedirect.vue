<script setup lang="ts">
import { onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { adminNav } from '../../router'
import { useAuth } from '../../stores/auth'

const auth = useAuth()
const router = useRouter()
onMounted(() => {
  const first = adminNav.find((n) => auth.can(n.perm))
  if (first) router.replace(first.to)
})
</script>

<template>
  <p v-if="!adminNav.some((n) => auth.can(n.perm))" class="card text-sm text-stone-600">Akun Anda belum memiliki akses ke menu apa pun. Hubungi owner.</p>
</template>
