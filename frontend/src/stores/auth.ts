import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { ApiError, get, post, setCsrf } from '../api'
import type { User } from '../types'

export const useAuth = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const loaded = ref(false)
  const can = (perm: string): boolean => !!user.value?.permissions.includes(perm)
  const isStaff = computed(() => user.value !== null)

  async function fetchMe(): Promise<void> {
    try {
      user.value = await get<User>('/api/me')
    } catch (e) {
      if (!(e instanceof ApiError) || e.status !== 401) throw e
      user.value = null
    }
    loaded.value = true
  }
  async function login(email: string, password: string): Promise<void> {
    const r = await post<{ user: User; csrf: string }>('/api/auth/login', { email, password })
    setCsrf(r.csrf)
    user.value = r.user
    loaded.value = true
  }
  async function logout(): Promise<void> {
    try {
      await post('/api/auth/logout')
    } finally {
      user.value = null
    }
  }
  return { user, loaded, can, isStaff, fetchMe, login, logout }
})
