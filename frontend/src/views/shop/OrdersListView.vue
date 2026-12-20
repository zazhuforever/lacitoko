<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { get } from '../../api'
import { dateTime, rupiah } from '../../format'
import { guestOrders, useCustomer } from '../../stores/customer'
import type { MyOrder, TrackedOrder } from '../../types'

const cust = useCustomer()
const rows = ref<{ code: string; token: string; total: number; status: string; at: string }[]>([])
const loading = ref(true)
const statusLabel: Record<string, string> = { awaiting_payment: 'Menunggu pembayaran', awaiting_verification: 'Menunggu verifikasi', awaiting_processing: 'Menunggu diproses', preparing: 'Sedang disiapkan', delivering: 'Dalam pengantaran', completed: 'Selesai', cancelled: 'Dibatalkan' }

onMounted(async () => {
  await cust.fetchMe().catch(() => {})
  try {
    if (cust.me) rows.value = (await get<MyOrder[]>('/api/shop/my-orders')).map((o) => ({ code: o.order_code, token: o.tracking_token, total: o.total, status: o.order_status, at: o.created_at }))
    else {
      const res = await Promise.allSettled(guestOrders().map((g) => get<TrackedOrder>(`/api/shop/orders/${g.code}`, { 'X-Tracking-Token': g.token }).then((o) => ({ code: g.code, token: g.token, total: o.total, status: o.order_status, at: o.created_at }))))
      rows.value = res.flatMap((r) => (r.status === 'fulfilled' ? [r.value] : []))
    }
  } finally { loading.value = false }
})
</script>

<template>
  <section class="mx-auto max-w-2xl space-y-3">
    <h1 class="text-xl font-bold">Pesanan saya</h1>
    <p v-if="loading" class="text-sm text-stone-500">Memuat…</p>
    <div v-else-if="!rows.length" class="card space-y-2 py-8 text-center text-sm text-stone-500"><p>Belum ada pesanan{{ cust.me ? '' : ' di perangkat ini' }}.</p><router-link to="/" class="btn-primary">Mulai belanja</router-link>
      <p v-if="!cust.me" class="text-xs">Pesanan tamu hanya tersimpan di perangkat ini. <router-link to="/akun" class="underline">Daftar</router-link> agar riwayat tersimpan di akun.</p></div>
    <ul class="space-y-2"><li v-for="o in rows" :key="o.code"><router-link :to="{ path: `/pesanan/${o.code}`, query: { t: o.token } }" class="card flex items-center justify-between hover:bg-stone-50">
      <div><div class="font-medium">{{ o.code }}</div><div class="text-xs text-stone-400">{{ dateTime(o.at) }}</div></div><div class="text-right text-sm"><div>{{ rupiah(o.total) }}</div><div class="text-xs text-stone-500">{{ statusLabel[o.status] }}</div></div></router-link></li></ul>
  </section>
</template>
