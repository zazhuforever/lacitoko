<script setup lang="ts">
import { rupiah } from '../format'
import type { Receipt } from '../types'

defineProps<{ receipt: Receipt; storeName: string }>()
defineEmits<{ close: [] }>()
const print = (): void => window.print()
const methods: Record<string, string> = { cash: 'Tunai', qris: 'QRIS', transfer: 'Transfer', cod: 'COD' }
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="dialog" aria-modal="true">
    <div class="w-full max-w-xs rounded-xl bg-white p-4">
      <div class="receipt font-mono text-xs">
        <div class="text-center font-bold">{{ storeName }}</div>
        <div class="text-center">{{ receipt.invoice_no }}</div>
        <div class="text-center">{{ receipt.sold_at }} · {{ receipt.cashier }}</div>
        <hr class="my-2 border-dashed" />
        <div v-for="(i, n) in receipt.items" :key="n" class="mb-1">
          <div>{{ i.product_name }}</div>
          <div class="flex justify-between"><span>{{ Number(i.qty) }} × {{ i.unit_name }} @ {{ rupiah(i.unit_price) }}</span><span>{{ rupiah(i.line_total + i.discount) }}</span></div>
        </div>
        <hr class="my-2 border-dashed" />
        <div class="flex justify-between"><span>Subtotal</span><span>{{ rupiah(receipt.subtotal) }}</span></div>
        <div v-if="receipt.discount_total" class="flex justify-between"><span>Diskon</span><span>-{{ rupiah(receipt.discount_total) }}</span></div>
        <div class="flex justify-between font-bold"><span>Total</span><span>{{ rupiah(receipt.total) }}</span></div>
        <div class="flex justify-between"><span>Bayar ({{ methods[receipt.payment_method] ?? receipt.payment_method }})</span><span>{{ rupiah(receipt.paid_amount) }}</span></div>
        <div class="flex justify-between"><span>Kembali</span><span>{{ rupiah(receipt.change_amount) }}</span></div>
        <div class="mt-2 text-center">Terima kasih</div>
      </div>
      <div class="no-print mt-4 flex gap-2">
        <button class="btn-primary flex-1" @click="print">Cetak / Simpan PDF</button>
        <button class="btn-ghost" @click="$emit('close')">Tutup</button>
      </div>
    </div>
  </div>
</template>
