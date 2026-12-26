<script setup lang="ts">
import MoneyInput from '../../components/MoneyInput.vue'
import { onMounted, reactive, ref, watch } from 'vue'
import PeriodPicker from '../../components/PeriodPicker.vue'
import { del, get, post } from '../../api'
import { parseIntSafe, rupiah, ymd } from '../../format'
import { newPeriod, periodQuery, periodValid } from '../../period'
import { useDialog } from '../../stores/dialog'
import { useUi } from '../../stores/ui'
import type { ExpenseRow } from '../../types'

const ui = useUi()
const dialog = useDialog()
const p = reactive(newPeriod('this_month'))
const items = ref<ExpenseRow[]>([])
const total = ref(0)
const cats = ref<{ id: number; name: string }[]>([])
const f = reactive({ category_id: '' as number | '', amount: '', date: ymd(new Date()), note: '' })
const busy = ref(false)

async function load(): Promise<void> {
  if (!periodValid(p)) return
  try {
    const r = await get<{ items: ExpenseRow[]; total: number }>('/api/expenses' + periodQuery(p))
    items.value = r.items; total.value = r.total
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal memuat pengeluaran') }
}
const loadCats = async (): Promise<void> => { cats.value = await get<{ id: number; name: string }[]>('/api/expense-categories').catch(() => []) }
onMounted(() => { load(); loadCats() })
watch(p, load)

async function newCat(): Promise<void> {
  const name = await dialog.ask({ title: 'Kategori pengeluaran baru', input: 'Nama kategori' })
  if (!name) return
  try { const r = await post<{ id: number }>('/api/expense-categories', { name }); await loadCats(); f.category_id = r.id } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
async function add(): Promise<void> {
  const amount = parseIntSafe(f.amount)
  if (amount <= 0) return ui.error('Nominal harus lebih dari 0')
  busy.value = true
  try {
    await post('/api/expenses', { category_id: f.category_id === '' ? null : f.category_id, amount, date: f.date, note: f.note || null })
    ui.ok('Pengeluaran dicatat'); f.amount = ''; f.note = ''; await load()
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') } finally { busy.value = false }
}
async function remove(e: ExpenseRow): Promise<void> {
  if (!(await dialog.confirm('Hapus pengeluaran ini?', `${e.category ?? 'Tanpa kategori'} — ${rupiah(e.amount)}`, true))) return
  try { await del(`/api/expenses/${e.id}`); ui.ok('Pengeluaran dihapus'); await load() } catch (err) { ui.error(err instanceof Error ? err.message : 'Gagal') }
}
</script>

<template>
  <section class="mx-auto max-w-4xl space-y-3">
    <div class="flex flex-wrap items-end justify-between gap-2"><h1 class="text-xl font-bold">Pengeluaran operasional</h1><PeriodPicker v-model="p" /></div>
    <form class="card grid gap-3 sm:grid-cols-5" @submit.prevent="add">
      <div class="sm:col-span-2"><label class="label" for="ec">Kategori</label><div class="flex gap-1"><select id="ec" v-model="f.category_id" class="input"><option value="">Tanpa kategori</option><option v-for="c in cats" :key="c.id" :value="c.id">{{ c.name }}</option></select><button type="button" class="btn-ghost" aria-label="Kategori baru" @click="newCat">+</button></div></div>
      <div><label class="label" for="ea">Nominal (Rp)</label><MoneyInput id="ea" v-model="f.amount" class="input" required /></div>
      <div><label class="label" for="ed">Tanggal</label><input id="ed" v-model="f.date" type="date" class="input" required /></div>
      <div><label class="label" for="en">Catatan</label><input id="en" v-model="f.note" class="input" /></div>
      <div class="sm:col-span-5"><button class="btn-primary" :disabled="busy">Tambah pengeluaran</button> <span class="ml-2 text-xs text-slate-400">Belanja stok barang dagangan dicatat di menu Stok & Pembelian, bukan di sini.</span></div>
    </form>
    <div class="card"><div class="mb-2 flex justify-between text-sm"><b>Daftar pengeluaran</b><span>Total: <b>{{ rupiah(total) }}</b></span></div>
      <p v-if="!items.length" class="text-sm text-slate-400">Belum ada pengeluaran pada periode ini.</p>
      <ul class="divide-y text-sm"><li v-for="e in items" :key="e.id" class="flex items-center gap-2 py-2"><span class="w-24 shrink-0 text-xs text-slate-500">{{ e.spent_at }}</span>
        <span class="flex-1">{{ e.category ?? 'Tanpa kategori' }}<span v-if="e.note" class="text-slate-400"> — {{ e.note }}</span></span><b>{{ rupiah(e.amount) }}</b><button class="text-red-600" :aria-label="`Hapus ${e.category ?? ''}`" @click="remove(e)">✕</button></li></ul></div>
  </section>
</template>
