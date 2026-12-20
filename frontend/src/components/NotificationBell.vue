<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { get, post } from '../api'
import { dateTime } from '../format'
import type { NotificationRow } from '../types'

const router = useRouter()
const unread = ref(0)
const open = ref(false)
const items = ref<NotificationRow[]>([])
let timer: ReturnType<typeof setInterval> | undefined

async function poll(): Promise<void> {
  if (document.hidden) return
  try { unread.value = (await get<{ unread: number }>('/api/notifications/unread-count')).unread } catch { /* polling berikutnya akan mencoba lagi */ }
}
onMounted(() => { poll(); timer = setInterval(poll, 20000) })
onBeforeUnmount(() => clearInterval(timer))

async function toggle(): Promise<void> {
  open.value = !open.value
  if (open.value) { const r = await get<{ items: NotificationRow[]; unread: number }>('/api/notifications'); items.value = r.items; unread.value = r.unread }
}
async function go(n: NotificationRow): Promise<void> {
  if (!n.read_at) { await post(`/api/notifications/${n.id}/read`); n.read_at = 'now'; unread.value = Math.max(0, unread.value - 1) }
  open.value = false
  if (n.ref_type === 'order' && n.ref_id) router.push({ path: '/admin/orders', query: { open: String(n.ref_id) } })
  else if (n.ref_type === 'product') router.push('/admin/products')
}
async function readAll(): Promise<void> { await post('/api/notifications/read-all'); items.value.forEach((n) => (n.read_at = 'now')); unread.value = 0 }
</script>

<template>
  <div class="relative">
    <button class="btn-ghost relative !px-3 !py-1" aria-label="Notifikasi" @click="toggle">🔔
      <span v-if="unread" class="absolute -right-1 -top-1 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-bold leading-[1.1rem] text-white">{{ unread > 99 ? '99+' : unread }}</span></button>
    <div v-if="open" class="absolute right-0 z-40 mt-2 w-80 max-w-[92vw] rounded-xl border bg-white shadow-xl">
      <div class="flex items-center justify-between border-b p-2 text-sm"><b>Notifikasi</b><button class="text-brand-700" @click="readAll">Tandai semua dibaca</button></div>
      <p v-if="!items.length" class="p-4 text-sm text-stone-400">Belum ada notifikasi.</p>
      <ul class="max-h-80 divide-y overflow-auto"><li v-for="n in items" :key="n.id"><button class="block w-full p-2 text-left text-sm hover:bg-stone-50" :class="!n.read_at && 'bg-brand-50'" @click="go(n)">
        <div class="font-medium">{{ n.title }}</div><div v-if="n.body" class="text-xs text-stone-500">{{ n.body }}</div><div class="text-xs text-stone-400">{{ dateTime(n.created_at) }}</div></button></li></ul>
    </div>
  </div>
</template>
