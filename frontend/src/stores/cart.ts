import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { ApiError, post } from '../api'
import { isValidQty, lineTotal, newKey } from '../format'
import type { Quote, ShopProduct, ShopUnit } from '../types'

export interface CartLine { product_id: number; unit_id: number; name: string; unit_name: string; unit_price: number; qty: string; image: string | null }
const KEY = 'laci_cart_v1'

function load(): CartLine[] {
  try { const v = JSON.parse(localStorage.getItem(KEY) ?? '[]'); return Array.isArray(v) ? v : [] } catch { return [] }
}

/** Keranjang hanya menyimpan id & jumlah; semua harga final dihitung server lewat /api/shop/quote. */
export const useCart = defineStore('cart', () => {
  const lines = ref<CartLine[]>(load())
  const zoneId = ref<number | ''>('')
  const coupon = ref('')
  const quote = ref<Quote | null>(null)
  const quoteError = ref('')
  const quoting = ref(false)
  const checkoutKey = ref(newKey())

  watch(lines, (v) => { try { localStorage.setItem(KEY, JSON.stringify(v)) } catch { /* penyimpanan penuh/dinonaktifkan */ } }, { deep: true })

  const count = computed(() => lines.value.length)
  const localSubtotal = computed(() => lines.value.reduce((s, l) => s + lineTotal(l.unit_price, l.qty), 0))
  const valid = computed(() => lines.value.length > 0 && lines.value.every((l) => isValidQty(l.qty)))

  function add(p: ShopProduct, u: ShopUnit, qty = 1): void {
    const ex = lines.value.find((l) => l.product_id === p.id && l.unit_id === u.id)
    if (ex) ex.qty = String(Math.round((parseFloat(ex.qty || '0') + qty) * 1000) / 1000)
    else lines.value.push({ product_id: p.id, unit_id: u.id, name: p.name, unit_name: u.name, unit_price: u.price, qty: String(qty), image: p.image_path })
  }
  const remove = (i: number): void => { lines.value.splice(i, 1) }
  function clear(): void { lines.value = []; quote.value = null; coupon.value = ''; checkoutKey.value = newKey() }

  const payload = () => ({ items: lines.value.map((l) => ({ product_id: l.product_id, unit_id: l.unit_id, qty: l.qty })), shipping_zone_id: zoneId.value || undefined, coupon_code: coupon.value.trim() || undefined })

  let seq = 0
  async function refreshQuote(): Promise<void> {
    if (!valid.value) { quote.value = null; quoteError.value = ''; return }
    const mine = ++seq
    quoting.value = true
    try {
      const q = await post<Quote>('/api/shop/quote', payload())
      if (mine !== seq) return
      quote.value = q; quoteError.value = ''
      for (const l of q.lines) { const c = lines.value.find((x) => x.product_id === l.product_id && x.unit_id === l.unit_id); if (c) c.unit_price = l.unit_price }
    } catch (e) {
      if (mine !== seq) return
      quote.value = null; quoteError.value = e instanceof ApiError ? e.message : 'Gagal menghitung harga'
    } finally { if (mine === seq) quoting.value = false }
  }
  return { lines, zoneId, coupon, quote, quoteError, quoting, checkoutKey, count, localSubtotal, valid, add, remove, clear, refreshQuote, payload }
})
