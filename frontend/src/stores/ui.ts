import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface Toast { id: number; kind: 'ok' | 'error'; text: string }

export const useUi = defineStore('ui', () => {
  const toasts = ref<Toast[]>([])
  let seq = 0
  function push(kind: Toast['kind'], text: string): void {
    const id = ++seq
    toasts.value.push({ id, kind, text })
    setTimeout(() => (toasts.value = toasts.value.filter((t) => t.id !== id)), 4500)
  }
  return { toasts, ok: (t: string) => push('ok', t), error: (t: string) => push('error', t) }
})
