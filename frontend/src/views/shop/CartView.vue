<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { useRouter } from 'vue-router'
import { isValidQty, lineTotal, rupiah } from '../../format'
import { useCart } from '../../stores/cart'
import { useCustomer } from '../../stores/customer'

const cart = useCart()
const cust = useCustomer()
const router = useRouter()
let timer: ReturnType<typeof setTimeout> | undefined
const refresh = (): void => { clearTimeout(timer); timer = setTimeout(() => cart.refreshQuote(), 350) }
onMounted(() => { cust.loadShop().catch(() => {}); cart.refreshQuote() })
watch(() => cart.lines.map((l) => `${l.product_id}:${l.unit_id}:${l.qty}`).join(','), refresh)
watch(() => [cart.zoneId, cart.coupon], refresh)
const zones = computed(() => cust.shop?.zones ?? [])
const unavailable = (pid: number, uid: number): boolean => !!cart.quote?.lines.find((l) => l.product_id === pid && l.unit_id === uid && !l.available)
const canCheckout = computed(() => cart.valid && !!cart.quote && cart.quote.all_available && !!cart.zoneId && !cart.quoteError)
const step = (i: number, d: number): void => { const cur = parseFloat(cart.lines[i].qty) || 0; const n = Math.max(0, Math.round((cur + d) * 1000) / 1000); cart.lines[i].qty = String(n || 1) }
</script>

<template>
  <section class="mx-auto max-w-2xl space-y-3">
    <h1 class="text-xl font-bold">Keranjang belanja</h1>
    <div v-if="!cart.lines.length" class="card space-y-3 py-10 text-center"><img src="/brand/logo.png" alt="" class="mx-auto h-28 w-auto opacity-90" /><p class="text-stone-500">Keranjang Anda masih kosong.</p><router-link to="/" class="btn-primary">Mulai belanja</router-link></div>
    <template v-else>
      <ul class="card divide-y !p-0">
        <li v-for="(l, i) in cart.lines" :key="l.product_id + '-' + l.unit_id" class="space-y-1 p-3 text-sm">
          <div class="flex justify-between gap-2"><span class="font-medium">{{ l.name }} <span class="text-stone-400">({{ l.unit_name }})</span></span><button class="text-red-600" :aria-label="`Hapus ${l.name}`" @click="cart.remove(i)">✕</button></div>
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1"><button class="btn-ghost !px-2 !py-1" :aria-label="`Kurangi ${l.name}`" @click="step(i, -1)">−</button>
              <input v-model="l.qty" class="input !w-20 text-center" :class="!isValidQty(l.qty) && '!border-red-500'" inputmode="decimal" :aria-label="`Jumlah ${l.name}`" />
              <button class="btn-ghost !px-2 !py-1" :aria-label="`Tambah ${l.name}`" @click="step(i, 1)">+</button></div>
            <div class="text-right"><div>{{ rupiah(lineTotal(l.unit_price, l.qty)) }}</div><div class="text-xs text-stone-400">{{ rupiah(l.unit_price) }} / {{ l.unit_name }}</div></div></div>
          <p v-if="unavailable(l.product_id, l.unit_id)" class="text-xs text-red-600">Stok tidak mencukupi untuk jumlah ini. Kurangi jumlah atau hapus item.</p></li></ul>
      <div class="card space-y-3 text-sm">
        <div><label class="label" for="zn">Wilayah pengiriman</label><select id="zn" v-model="cart.zoneId" class="input"><option value="">Pilih wilayah…</option><option v-for="z in zones" :key="z.id" :value="z.id">{{ z.name }} — {{ z.free_shipping ? 'Gratis ongkir' : 'Ongkir ' + rupiah(z.fee) }}</option></select></div>
        <div><label class="label" for="cp">Kode kupon (opsional)</label><input id="cp" v-model="cart.coupon" class="input uppercase" placeholder="Masukkan kode" /></div>
        <p v-if="cart.quoteError" class="rounded-lg bg-red-50 p-2 text-red-700" role="alert">{{ cart.quoteError }}</p>
        <dl class="space-y-1">
          <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ rupiah(cart.quote?.subtotal ?? cart.localSubtotal) }}</dd></div>
          <div v-if="cart.quote?.discount" class="flex justify-between text-brand-700"><dt>Diskon kupon</dt><dd>-{{ rupiah(cart.quote.discount) }}</dd></div>
          <div v-if="cart.quote && cart.zoneId" class="flex justify-between"><dt>Ongkir</dt><dd>{{ cart.quote.shipping_fee ? rupiah(cart.quote.shipping_fee) : 'Gratis' }}</dd></div>
          <div class="flex justify-between border-t pt-2 text-lg font-bold"><dt>Total</dt><dd>{{ rupiah(cart.quote?.total ?? cart.localSubtotal) }}</dd></div></dl>
        <p class="text-xs text-stone-400">Harga dan stok dihitung ulang oleh toko saat Anda memesan.</p>
        <button class="btn-primary w-full" :disabled="!canCheckout || cart.quoting" @click="router.push('/checkout')">{{ cart.quoting ? 'Menghitung…' : 'Lanjut ke checkout' }}</button>
        <p v-if="!cart.zoneId" class="text-center text-xs text-amber-700">Pilih wilayah pengiriman untuk melanjutkan.</p></div>
      <div v-if="!cust.me" class="rounded-2xl border border-sun-500/30 bg-sun-50 p-3 text-sm"><b class="text-brand-700">Mau dapat kupon & promo?</b> <router-link to="/akun" class="underline">Masuk atau daftar</router-link> — atau lanjut checkout tanpa akun.</div>
    </template>
  </section>
</template>
