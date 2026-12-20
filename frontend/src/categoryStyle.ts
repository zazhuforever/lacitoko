/** Ikon & warna lembut per kategori, ditentukan dari nama kategori (tidak perlu perubahan backend). */
export interface CategoryLook { icon: string; tint: string }

const RULES: [RegExp, CategoryLook][] = [
  [/daging|ayam|sapi|potong/i, { icon: '🍗', tint: 'bg-awning-50' }],
  [/ikan|seafood|lele|nila|bandeng|pindang/i, { icon: '🐟', tint: 'bg-sky-50' }],
  [/sayur|buah/i, { icon: '🥬', tint: 'bg-leaf-50' }],
  [/bumbu|rempah/i, { icon: '🧄', tint: 'bg-sun-50' }],
  [/gas|elpiji|lpg/i, { icon: '🔥', tint: 'bg-orange-50' }],
  [/galon|air/i, { icon: '💧', tint: 'bg-sky-50' }],
  [/bayi|bedak|telon|anak/i, { icon: '🍼', tint: 'bg-pink-50' }],
  [/rokok/i, { icon: '🚬', tint: 'bg-stone-100' }],
  [/minum/i, { icon: '🥤', tint: 'bg-sky-50' }],
  [/sembako|beras|minyak|gula|telur/i, { icon: '🍚', tint: 'bg-sun-50' }],
  [/makan|snack|mie|roti/i, { icon: '🍜', tint: 'bg-orange-50' }],
  [/mandi|sabun|kecantikan/i, { icon: '🧼', tint: 'bg-sky-50' }],
  [/rumah|alat|peralatan/i, { icon: '🧽', tint: 'bg-stone-100' }],
]
export const ALL_LOOK: CategoryLook = { icon: '🏪', tint: 'bg-brand-50' }
const DEFAULT: CategoryLook = { icon: '🛒', tint: 'bg-stone-100' }

export function categoryLook(name: string | null | undefined): CategoryLook {
  if (!name) return DEFAULT
  return RULES.find(([re]) => re.test(name))?.[1] ?? DEFAULT
}

/** Nama toko untuk tampilan: abaikan nilai bawaan lama "LaciToko". */
export function displayStoreName(name: string | undefined | null): string {
  const n = (name ?? '').trim()
  return !n || /^laci\s*toko$/i.test(n) ? 'Jaya Mulya' : n
}
