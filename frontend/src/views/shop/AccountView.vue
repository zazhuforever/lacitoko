<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue'
import LocationPicker from '../../components/LocationPicker.vue'
import { del, get, post } from '../../api'
import { rupiah } from '../../format'
import { useCustomer } from '../../stores/customer'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { Address, PublicCoupon } from '../../types'

const cust = useCustomer()
const ui = useUi()
const dialog = useDialog()
const mode = ref<'login' | 'register'>('login')
const f = reactive({ name: '', email: '', phone: '', password: '' })
const busy = ref(false)
const addresses = ref<Address[]>([])
const coupons = ref<PublicCoupon[]>([])
const na = reactive({ label: '', recipient_name: '', phone: '', address: '', is_default: false })
const loc = ref<{ lat: number | null; lng: number | null }>({ lat: null, lng: null })

async function loadMine(): Promise<void> {
  if (!cust.me) return
  addresses.value = await get<Address[]>('/api/shop/addresses').catch(() => [])
  coupons.value = await get<PublicCoupon[]>('/api/shop/coupons').catch(() => [])
}
onMounted(async () => { await cust.fetchMe().catch(() => {}); await loadMine() })
watch(() => cust.me, loadMine)

async function submit(): Promise<void> {
  busy.value = true
  try { if (mode.value === 'login') await cust.login(f.email, f.password); else await cust.register(f.name, f.email, f.phone, f.password); f.password = ''; ui.ok('Berhasil masuk') }
  catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') } finally { busy.value = false }
}
async function addAddress(): Promise<void> {
  try {
    await post('/api/shop/addresses', { ...na, latitude: loc.value.lat ?? undefined, longitude: loc.value.lng ?? undefined })
    ui.ok('Alamat disimpan'); Object.assign(na, { label: '', recipient_name: '', phone: '', address: '', is_default: false }); loc.value = { lat: null, lng: null }; await loadMine()
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal menyimpan alamat') }
}
async function removeAddress(a: Address): Promise<void> {
  if (!(await dialog.confirm('Hapus alamat ini?', a.address, true))) return
  await del(`/api/shop/addresses/${a.id}`).catch(() => {}); await loadMine()
}
const couponText = (c: PublicCoupon): string => (c.type === 'percent' ? `${c.value}%` : rupiah(c.value)) + (c.min_order ? ` · min. ${rupiah(c.min_order)}` : '')
</script>

<template>
  <section class="mx-auto max-w-2xl space-y-4">
    <form v-if="!cust.me" class="card space-y-3" @submit.prevent="submit">
      <div class="rounded-xl bg-brand-50 p-3 text-sm"><b class="text-brand-700">Punya akun, dapat promo!</b><br />Pelanggan terdaftar berkesempatan mendapatkan kupon diskon dan promo khusus, plus riwayat belanja dan alamat tersimpan. Belanja tanpa akun tetap bisa.</div>
      <div class="flex gap-1 border-b text-sm"><button type="button" class="px-3 py-2" :class="mode === 'login' ? 'border-b-2 border-brand-600 font-semibold text-brand-700' : 'text-stone-500'" @click="mode = 'login'">Masuk</button>
        <button type="button" class="px-3 py-2" :class="mode === 'register' ? 'border-b-2 border-brand-600 font-semibold text-brand-700' : 'text-stone-500'" @click="mode = 'register'">Daftar</button></div>
      <div v-if="mode === 'register'"><label class="label" for="an">Nama</label><input id="an" v-model="f.name" class="input" autocomplete="name" required /></div>
      <div><label class="label" for="ae">Email</label><input id="ae" v-model="f.email" type="email" class="input" autocomplete="username" required /></div>
      <div v-if="mode === 'register'"><label class="label" for="ap">Nomor telepon (opsional)</label><input id="ap" v-model="f.phone" type="tel" class="input" autocomplete="tel" /></div>
      <div><label class="label" for="aw">Password</label><input id="aw" v-model="f.password" type="password" minlength="8" class="input" :autocomplete="mode === 'login' ? 'current-password' : 'new-password'" required /></div>
      <button class="btn-primary w-full" :disabled="busy">{{ busy ? 'Memproses…' : mode === 'login' ? 'Masuk' : 'Daftar & masuk' }}</button>
    </form>
    <template v-else>
      <div class="card flex items-center justify-between"><div><div class="font-semibold">{{ cust.me.name }}</div><div class="text-sm text-stone-500">{{ cust.me.email }}</div></div>
        <button class="btn-ghost" @click="cust.logout()">Keluar</button></div>
      <router-link to="/pesanan" class="card block text-sm font-medium text-brand-700">Lihat riwayat & status pesanan →</router-link>
      <div class="card space-y-2"><h2 class="font-semibold">Kupon untuk Anda</h2><p v-if="!coupons.length" class="text-sm text-stone-400">Belum ada kupon tersedia saat ini.</p>
        <ul class="divide-y text-sm"><li v-for="c in coupons" :key="c.code" class="flex justify-between py-1.5"><span class="font-mono font-bold text-brand-700">{{ c.code }}</span><span>Diskon {{ couponText(c) }}</span></li></ul></div>
      <div class="card space-y-3"><h2 class="font-semibold">Alamat tersimpan</h2><p v-if="!addresses.length" class="text-sm text-stone-400">Belum ada alamat tersimpan.</p>
        <ul class="divide-y text-sm"><li v-for="a in addresses" :key="a.id" class="flex justify-between gap-2 py-2"><span><b>{{ a.label || a.recipient_name }}</b><span v-if="a.is_default" class="ml-1 rounded bg-brand-100 px-1 text-xs text-brand-700">Utama</span><br />{{ a.recipient_name }} · {{ a.phone }}<br />{{ a.address }}<span v-if="a.latitude" class="text-xs text-stone-400"> · 📍 lokasi tersimpan</span></span><button class="text-red-600" :aria-label="`Hapus alamat ${a.label ?? ''}`" @click="removeAddress(a)">✕</button></li></ul>
        <form class="space-y-2 border-t pt-3" @submit.prevent="addAddress"><h3 class="text-sm font-medium">Tambah alamat</h3>
          <div class="grid gap-2 sm:grid-cols-2"><input v-model="na.label" class="input" placeholder="Label (Rumah, Kantor)" aria-label="Label" /><input v-model="na.recipient_name" class="input" placeholder="Nama penerima" aria-label="Nama penerima" required />
            <input v-model="na.phone" class="input" type="tel" placeholder="Nomor telepon" aria-label="Nomor telepon" required /><label class="flex items-center gap-2 text-sm"><input v-model="na.is_default" type="checkbox" /> Jadikan alamat utama</label></div>
          <textarea v-model="na.address" class="input" rows="2" placeholder="Alamat lengkap" aria-label="Alamat lengkap" required />
          <LocationPicker v-model="loc" /><button class="btn-primary">Simpan alamat</button></form></div>
    </template>
  </section>
</template>
