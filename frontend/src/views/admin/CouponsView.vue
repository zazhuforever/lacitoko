<script setup lang="ts">
import MoneyInput from '../../components/MoneyInput.vue'
import { onMounted, reactive, ref } from 'vue'
import { get, patch, post } from '../../api'
import { parseIntSafe, rupiah } from '../../format'
import { useUi } from '../../stores/ui'
import type { CouponRow } from '../../types'

const ui = useUi()
const rows = ref<CouponRow[]>([])
const f = reactive({ code: '', type: 'percent' as 'fixed' | 'percent', value: '', max_discount: '', min_order: '', usage_limit: '', per_customer_limit: '', members_only: false, starts_at: '', ends_at: '' })

const load = async (): Promise<void> => { rows.value = await get<CouponRow[]>('/api/coupons') }
onMounted(() => load().catch((e) => ui.error(e instanceof Error ? e.message : 'Gagal memuat kupon')))
const dt = (v: string): string | null => (v ? v.replace('T', ' ') + ':00' : null)
const opt = (v: string): number | undefined => (v.trim() === '' ? undefined : parseIntSafe(v))

async function add(): Promise<void> {
  try {
    await post('/api/coupons', { code: f.code, type: f.type, value: parseIntSafe(f.value), max_discount: opt(f.max_discount), min_order: parseIntSafe(f.min_order), usage_limit: opt(f.usage_limit),
      per_customer_limit: opt(f.per_customer_limit), members_only: f.members_only, starts_at: dt(f.starts_at), ends_at: dt(f.ends_at) })
    ui.ok('Kupon dibuat'); Object.assign(f, { code: '', value: '', max_discount: '', min_order: '', usage_limit: '', per_customer_limit: '', starts_at: '', ends_at: '', members_only: false }); await load()
  } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal membuat kupon') }
}
async function toggle(c: CouponRow): Promise<void> {
  try { await patch(`/api/coupons/${c.id}`, { is_active: !c.is_active }); await load() } catch (e) { ui.error(e instanceof Error ? e.message : 'Gagal') }
}
const describe = (c: CouponRow): string => (c.type === 'percent' ? `${c.value}%${c.max_discount ? ` (maks ${rupiah(c.max_discount)})` : ''}` : rupiah(c.value))
</script>

<template>
  <section class="mx-auto max-w-4xl space-y-4">
    <h1 class="text-xl font-bold">Kupon & promo</h1>
    <form class="card grid gap-3 sm:grid-cols-4" @submit.prevent="add">
      <div><label class="label" for="cc">Kode</label><input id="cc" v-model="f.code" class="input uppercase" placeholder="HEMAT10" required /></div>
      <div><label class="label" for="ct">Jenis</label><select id="ct" v-model="f.type" class="input"><option value="percent">Persen (%)</option><option value="fixed">Nominal (Rp)</option></select></div>
      <div><label class="label" for="cv">Nilai</label><MoneyInput id="cv" v-model="f.value" class="input" required /></div>
      <div><label class="label" for="cm">Maks. diskon (Rp)</label><MoneyInput id="cm" v-model="f.max_discount" class="input" :disabled="f.type === 'fixed'" /></div>
      <div><label class="label" for="co">Min. belanja (Rp)</label><MoneyInput id="co" v-model="f.min_order" class="input" /></div>
      <div><label class="label" for="cu">Kuota total</label><input id="cu" v-model="f.usage_limit" class="input" inputmode="numeric" placeholder="tanpa batas" /></div>
      <div><label class="label" for="cp">Batas per pelanggan</label><input id="cp" v-model="f.per_customer_limit" class="input" inputmode="numeric" placeholder="tanpa batas" /></div>
      <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="f.members_only" type="checkbox" /> Khusus member (login)</label>
      <div class="sm:col-span-2"><label class="label" for="cs">Mulai berlaku</label><input id="cs" v-model="f.starts_at" type="datetime-local" class="input" /></div>
      <div class="sm:col-span-2"><label class="label" for="ce">Berakhir</label><input id="ce" v-model="f.ends_at" type="datetime-local" class="input" /></div>
      <div class="sm:col-span-4"><button class="btn-primary">Buat kupon</button></div>
    </form>
    <div class="card overflow-x-auto !p-0"><table class="w-full text-left text-sm">
      <thead class="border-b bg-slate-50 text-xs text-slate-500"><tr><th class="p-2">Kode</th><th class="p-2">Diskon</th><th class="p-2">Syarat</th><th class="p-2">Terpakai</th><th class="p-2">Status</th></tr></thead>
      <tbody class="divide-y"><tr v-if="!rows.length"><td colspan="5" class="p-4 text-slate-500">Belum ada kupon.</td></tr>
        <tr v-for="c in rows" :key="c.id" :class="!c.is_active && 'opacity-60'"><td class="p-2 font-mono font-medium">{{ c.code }}</td><td class="p-2">{{ describe(c) }}</td>
          <td class="p-2 text-xs text-slate-500">{{ c.min_order ? `min ${rupiah(c.min_order)}` : 'tanpa minimum' }}{{ c.members_only ? ' · member' : '' }}{{ c.ends_at ? ` · s.d. ${c.ends_at}` : '' }}</td>
          <td class="p-2">{{ c.used }}{{ c.usage_limit ? ` / ${c.usage_limit}` : '' }}</td>
          <td class="p-2"><button class="rounded px-2 text-xs" :class="c.is_active ? 'bg-brand-100 text-brand-700' : 'bg-slate-200'" @click="toggle(c)">{{ c.is_active ? 'Aktif' : 'Nonaktif' }}</button></td></tr></tbody></table></div>
  </section>
</template>
