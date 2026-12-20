import { defineStore } from 'pinia'
import { ref } from 'vue'
import { ApiError, get, post, setCsrf } from '../api'
import type { Customer, ShopSettings } from '../types'

export const useCustomer = defineStore('customer', () => {
  const me = ref<Customer | null>(null)
  const loaded = ref(false)
  const shop = ref<ShopSettings | null>(null)

  async function fetchMe(): Promise<void> {
    try { me.value = await get<Customer>('/api/shop/me') } catch (e) { if (!(e instanceof ApiError) || e.status !== 401) throw e; me.value = null }
    loaded.value = true
  }
  async function loadShop(): Promise<void> { if (!shop.value) shop.value = await get<ShopSettings>('/api/shop/settings') }
  async function login(email: string, password: string): Promise<void> {
    const r = await post<{ customer: Customer; csrf: string }>('/api/shop/auth/login', { email, password })
    setCsrf(r.csrf); me.value = r.customer
  }
  async function register(name: string, email: string, phone: string, password: string): Promise<void> {
    await post('/api/shop/auth/register', { name, email, phone: phone || null, password })
    await login(email, password)
  }
  async function logout(): Promise<void> { await post('/api/shop/auth/logout'); me.value = null }
  return { me, loaded, shop, fetchMe, loadShop, login, register, logout }
})

/** Daftar pesanan guest di perangkat ini (kode + token pelacakan) agar bisa dilacak tanpa akun. */
const GUEST = 'laci_guest_orders_v1'
export function guestOrders(): { code: string; token: string }[] {
  try { const v = JSON.parse(localStorage.getItem(GUEST) ?? '[]'); return Array.isArray(v) ? v : [] } catch { return [] }
}
export function rememberGuestOrder(code: string, token: string): void {
  try { localStorage.setItem(GUEST, JSON.stringify([{ code, token }, ...guestOrders().filter((o) => o.code !== code)].slice(0, 20))) } catch { /* abaikan */ }
}
export function tokenFor(code: string): string { return guestOrders().find((o) => o.code === code)?.token ?? '' }
