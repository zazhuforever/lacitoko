<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import LocationPicker from '../../components/LocationPicker.vue'
import { get, post } from '../../api'
import { rupiah } from '../../format'
import { useCart } from '../../stores/cart'
import { rememberGuestOrder, useCustomer } from '../../stores/customer'
import { useUi } from '../../stores/ui'
import type { Address } from '../../types'

const cart = useCart()
const cust = useCustomer()
const ui = useUi()
const router = useRouter()
const f = reactive({ name: '', phone: '', address: '', note: '' })
const loc = ref<{ lat: number | null; lng: number | null }>({ lat: null, lng: null })
const method = ref<'qris' | 'cod'>('qris')
const addresses = ref<Address[]>([])
const busy = ref(false)
const zone = computed(() => cust.shop?.zones.find((z) => z.id === cart.zoneId))

onMounted(async () => {
  if (!cart.lines.length || !cart.zoneId) return router.replace('/keranjang')
  await cust.loadShop().catch(() => {})
  await cust.fetchMe().catch(() => {})
  cart.refreshQuote()
})
watch(() => cust.me, async (me) => {
  if (!me) return
  f.name ||= me.name; f.phone ||= me.phone ?? ''
  addresses.value = await get<Address[]>('/api/shop/addresses').catch(() => [])
  if (addresses.value[0]) useAddress(addresses.value[0])
}, { immediate: true })
function useAddress(a: Address): void {
  f.name = a.recipient_name; f.phone = a.phone; f.address = a.address
  loc.value = a.latitude ? { lat: Number(a.latitude), lng: Number(a.longitude) } : { lat: null, lng: null }
}
const valid = computed(() => f.name.trim() !== '' && /^\+?\d{8,15}$/.test(f.phone.replace(/[\s-]/g, '')) && f.address.trim().length >= 5 && !!cart.quote?.all_available && !cart.quoteError)

async function submit(): Promise<void> {
  if (!valid.value || busy.value) return
  busy.value = true
  try {
    const o = await post<{ order_code: string; tracking_token: string }>('/api/shop/orders', { ...cart.payload(), idempotency_key: cart.checkoutKey, payment_method: method.value,
      recipient_name: f.name.trim(), recipient_phone: f.phone, address: f.address.trim(), note: f.note || undefined, latitude: loc.value.lat ?? undefined, longitude: loc.value.lng ?? undefined })
    if (!cust.me) rememberGuestOrder(o.order_code, o.tracking_token)
    cart.clear()
    router.replace({ path: `/pesanan/${o.order_code}`, query: { t: o.tracking_token, baru: '1' } })
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Pesanan gagal dibuat'); cart.refreshQuote() } finally { busy.value = false }
}
</script>

<template>
  <form class="mx-auto grid max-w-4xl gap-4 md:grid-cols-[1fr_20rem]" @submit.prevent="submit">
    <div class="space-y-3">
      <h1 class="text-xl font-bold">Checkout</h1>
      <div v-if="!cust.me" class="rounded-2xl bg-brand-50 p-3 text-sm"><b class="text-brand-700">Belanja sebagai tamu.</b> Anda tidak wajib membuat akun. <router-link to="/akun" class="underline">Masuk / daftar</router-link> untuk kupon dan riwayat belanja.</div>
      <div v-if="addresses.length" class="card"><label class="label" for="sa">Alamat tersimpan</label><select id="sa" class="input" @change="useAddress(addresses[Number(($event.target as HTMLSelectElement).value)])"><option v-for="(a, i) in addresses" :key="a.id" :value="i">{{ a.label || a.recipient_name }} — {{ a.address.slice(0, 40) }}</option></select></div>
      <div class="card space-y-3"><h2 class="font-semibold">Data penerima</h2>
        <div><label class="label" for="rn">Nama penerima</label><input id="rn" v-model="f.name" class="input" autocomplete="name" required /></div>
        <div><label class="label" for="rp">Nomor telepon</label><input id="rp" v-model="f.phone" class="input" type="tel" inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx" required /></div>
        <div><label class="label" for="ra">Alamat lengkap</label><textarea id="ra" v-model="f.address" class="input" rows="3" autocomplete="street-address" required /></div>
        <div><label class="label" for="rc">Catatan tambahan (opsional)</label><input id="rc" v-model="f.note" class="input" /></div>
        <LocationPicker v-model="loc" /></div>
      <div class="card space-y-2"><h2 class="font-semibold">Metode pembayaran</h2>
        <label class="flex gap-2 rounded-lg border p-3 text-sm" :class="method === 'qris' && 'border-brand-500 bg-brand-50'"><input v-model="method" type="radio" value="qris" /><span><b>QRIS</b><br />Scan QRIS toko, bayar, lalu unggah bukti pembayaran. Pesanan diproses setelah toko memverifikasi pembayaran Anda.</span></label>
        <label class="flex gap-2 rounded-lg border p-3 text-sm" :class="method === 'cod' && 'border-brand-500 bg-brand-50'"><input v-model="method" type="radio" value="cod" /><span><b>Bayar di tempat (COD)</b><br />Pembayaran tunai saat barang diterima. <b>Uang harus pas.</b>
          <template v-if="zone?.free_shipping"> Gratis ongkir untuk wilayah {{ zone.name }}.</template><template v-else-if="zone"> Ongkir {{ rupiah(zone.fee) }} untuk wilayah {{ zone.name }}.</template>
          <template v-if="cust.shop?.settings.cod_note"><br /><span class="text-stone-500">{{ cust.shop.settings.cod_note }}</span></template></span></label></div>
    </div>
    <aside class="card h-fit space-y-2 text-sm md:sticky md:top-20"><h2 class="font-semibold">Ringkasan</h2>
      <ul class="divide-y"><li v-for="l in cart.quote?.lines ?? []" :key="l.product_id + '-' + l.unit_id" class="flex justify-between gap-2 py-1"><span>{{ l.product_name }} — {{ Number(l.qty) }} × {{ l.unit_name }}</span><span>{{ rupiah(l.line_total) }}</span></li></ul>
      <div v-if="cart.quote" class="space-y-1 border-t pt-2"><div class="flex justify-between"><span>Subtotal</span><span>{{ rupiah(cart.quote.subtotal) }}</span></div>
        <div v-if="cart.quote.discount" class="flex justify-between text-brand-700"><span>Diskon</span><span>-{{ rupiah(cart.quote.discount) }}</span></div>
        <div class="flex justify-between"><span>Ongkir</span><span>{{ cart.quote.shipping_fee ? rupiah(cart.quote.shipping_fee) : 'Gratis' }}</span></div>
        <div class="flex justify-between text-lg font-bold"><span>Total</span><span>{{ rupiah(cart.quote.total) }}</span></div></div>
      <p v-if="cart.quoteError" class="rounded-lg bg-red-50 p-2 text-red-700" role="alert">{{ cart.quoteError }}</p>
      <button class="btn-primary w-full" :disabled="!valid || busy">{{ busy ? 'Memproses…' : 'Buat pesanan' }}</button>
      <router-link to="/keranjang" class="block text-center text-xs text-stone-500 underline">Ubah keranjang</router-link></aside>
  </form>
</template>
