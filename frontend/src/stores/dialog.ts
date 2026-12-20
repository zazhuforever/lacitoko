import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface DialogOptions { title: string; message?: string; input?: string; danger?: boolean; confirmText?: string; requireText?: string }
interface Active extends DialogOptions { value: string; resolve: (v: string | null) => void }

/** Dialog konfirmasi/alasan berbasis promise (pengganti confirm()/prompt() bawaan browser). */
export const useDialog = defineStore('dialog', () => {
  const active = ref<Active | null>(null)
  const ask = (opts: DialogOptions): Promise<string | null> =>
    new Promise((resolve) => { active.value = { ...opts, value: '', resolve } })
  const confirm = async (title: string, message?: string, danger = false): Promise<boolean> => (await ask({ title, message, danger })) !== null
  function close(result: string | null): void {
    active.value?.resolve(result)
    active.value = null
  }
  return { active, ask, confirm, close }
})
