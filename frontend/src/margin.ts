/** Perhitungan modal & untung per satuan jual. Modal disimpan per SATUAN DASAR; tiap satuan jual diturunkan dari "isi"-nya. */
export const costPerBase = (modalPerMainUnit: number, mainBaseQty: number): number => (mainBaseQty > 0 ? modalPerMainUnit / mainBaseQty : 0)
export const unitModal = (cpb: number, baseQty: number): number => Math.round(cpb * baseQty)
export const profitOf = (price: number, modal: number): number => price - modal
/** Margin = untung ÷ harga jual (dalam %, 1 desimal). */
export const marginPct = (price: number, modal: number): number => (price > 0 ? Math.round(((price - modal) / price) * 1000) / 10 : 0)
