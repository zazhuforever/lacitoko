import { describe, expect, it } from 'vitest'
import { costPerBase, marginPct, profitOf, unitModal } from './margin'

describe('modal & untung per satuan', () => {
  it('modal 1 kg Rp12.000 → ½ kg Rp6.000, 1 ons Rp1.200', () => {
    const cpb = costPerBase(12000, 1000) // Rp12 per gram
    expect(cpb).toBe(12)
    expect(unitModal(cpb, 500)).toBe(6000)
    expect(unitModal(cpb, 100)).toBe(1200)
  })
  it('untung dan margin; rugi bernilai negatif', () => {
    expect(profitOf(15000, 12000)).toBe(3000)
    expect(marginPct(15000, 12000)).toBe(20)
    expect(profitOf(10000, 12000)).toBe(-2000)
    expect(marginPct(10000, 12000)).toBe(-20)
    expect(marginPct(0, 100)).toBe(0)
  })
  it('renteng 12 pcs @Rp500 modal', () => {
    expect(unitModal(costPerBase(500, 1), 12)).toBe(6000)
    expect(profitOf(10000, 6000)).toBe(4000)
  })
})
