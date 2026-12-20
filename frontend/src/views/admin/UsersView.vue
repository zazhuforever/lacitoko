<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { get, patch, post } from '../../api'
import { dateTime } from '../../format'
import { useAuth } from '../../stores/auth'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { ActivityRow, UserRow } from '../../types'

const ui = useUi()
const auth = useAuth()
const dialog = useDialog()
const users = ref<UserRow[]>([])
const log = ref<ActivityRow[]>([])
const f = reactive({ name: '', email: '', role: 'cashier', password: '' })
const roles = [['owner', 'Owner'], ['admin', 'Admin'], ['cashier', 'Kasir']]

async function load(): Promise<void> {
  users.value = await get<UserRow[]>('/api/users')
  if (auth.can('log.view')) log.value = await get<ActivityRow[]>('/api/activity').catch(() => [])
}
onMounted(() => load().catch((e) => ui.error(e instanceof Error ? e.message : 'Gagal memuat pengguna')))
async function run(fn: () => Promise<unknown>, okMsg: string): Promise<void> {
  try { await fn(); ui.ok(okMsg); await load() } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal'); await load() }
}
const add = (): Promise<void> => run(async () => { await post('/api/users', { ...f }); Object.assign(f, { name: '', email: '', password: '' }) }, 'Pengguna dibuat')
const setRole = (u: UserRow, role: string): Promise<void> => run(() => patch(`/api/users/${u.id}`, { role }), 'Role diperbarui')
async function toggle(u: UserRow): Promise<void> {
  if (u.is_active && !(await dialog.confirm(`Nonaktifkan ${u.name}?`, 'Pengguna tidak dapat login sampai diaktifkan kembali.', true))) return
  await run(() => patch(`/api/users/${u.id}`, { is_active: !u.is_active }), 'Status akun diubah')
}
async function reset(u: UserRow): Promise<void> {
  const pw = await dialog.ask({ title: `Reset password ${u.name}`, input: 'Password baru (min 8 karakter)', confirmText: 'Simpan' })
  if (pw) await run(() => patch(`/api/users/${u.id}`, { new_password: pw }), 'Password diganti')
}
</script>

<template>
  <section class="mx-auto max-w-4xl space-y-4">
    <h1 class="text-xl font-bold">Pengguna & hak akses</h1>
    <form class="card grid gap-3 sm:grid-cols-5" @submit.prevent="add">
      <div><label class="label" for="un">Nama</label><input id="un" v-model="f.name" class="input" required /></div>
      <div class="sm:col-span-2"><label class="label" for="ue">Email</label><input id="ue" v-model="f.email" type="email" class="input" required /></div>
      <div><label class="label" for="ur">Role</label><select id="ur" v-model="f.role" class="input"><option v-for="r in roles" :key="r[0]" :value="r[0]">{{ r[1] }}</option></select></div>
      <div><label class="label" for="up">Password</label><input id="up" v-model="f.password" type="password" minlength="8" class="input" autocomplete="new-password" required /></div>
      <div class="sm:col-span-5"><button class="btn-primary">Tambah pengguna</button> <span class="ml-2 text-xs text-stone-400">Owner: kendali penuh · Admin: operasional tanpa kelola pengguna · Kasir: transaksi dan pesanan.</span></div>
    </form>
    <div class="card overflow-x-auto !p-0"><table class="w-full text-left text-sm">
      <thead class="border-b bg-stone-50 text-xs text-stone-500"><tr><th class="p-2">Nama</th><th class="p-2">Role</th><th class="p-2">Login terakhir</th><th class="p-2">Status</th><th class="p-2" /></tr></thead>
      <tbody class="divide-y"><tr v-for="u in users" :key="u.id" :class="!u.is_active && 'opacity-60'">
        <td class="p-2"><div class="font-medium">{{ u.name }}<span v-if="u.id === auth.user?.id" class="ml-1 text-xs text-brand-700">(Anda)</span></div><div class="text-xs text-stone-400">{{ u.email }}</div></td>
        <td class="p-2"><select :value="u.role" class="input !w-28 !py-1" :aria-label="`Role ${u.name}`" @change="setRole(u, ($event.target as HTMLSelectElement).value)"><option v-for="r in roles" :key="r[0]" :value="r[0]">{{ r[1] }}</option></select></td>
        <td class="p-2 text-xs text-stone-500">{{ u.last_login_at ? dateTime(u.last_login_at) : 'Belum pernah' }}</td>
        <td class="p-2"><button class="rounded px-2 text-xs" :class="u.is_active ? 'bg-brand-100 text-brand-700' : 'bg-stone-200'" :disabled="u.id === auth.user?.id" @click="toggle(u)">{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</button></td>
        <td class="p-2 text-right"><button class="text-brand-700" @click="reset(u)">Reset password</button></td></tr></tbody></table></div>
    <div v-if="auth.can('log.view')" class="card"><h2 class="mb-2 text-sm font-semibold">Riwayat aktivitas (200 terakhir)</h2>
      <p v-if="!log.length" class="text-sm text-stone-400">Belum ada aktivitas.</p>
      <ul class="max-h-80 divide-y overflow-auto text-xs"><li v-for="a in log" :key="a.id" class="flex gap-2 py-1.5"><span class="w-32 shrink-0 text-stone-400">{{ dateTime(a.created_at) }}</span><span class="w-28 shrink-0 font-medium">{{ a.user_name ?? 'Sistem' }}</span><span>{{ a.action }}<span v-if="a.entity_type" class="text-stone-400"> · {{ a.entity_type }} #{{ a.entity_id }}</span></span></li></ul></div>
  </section>
</template>
