import { describe, expect, it } from 'vitest'
import { isValidQty, lineTotal, parseIntSafe, percentChange, rupiah } from './format'

describe('format', () => {
  it('rupiah memakai pemisah ribuan Indonesia', () => {
    expect(rupiah(15000)).toContain('15.000')
    expect(rupiah(1500000)).toContain('1.500.000')
  })
  it('kuantitas pecahan untuk barang berat', () => {
    expect(lineTotal(1500, '1.5')).toBe(2250)
    expect(lineTotal(15000, '2')).toBe(30000)
    expect(lineTotal(1000, '0.333')).toBe(333)
  })
  it('menolak kuantitas tidak valid', () => {
    for (const q of ['', '0', '-1', 'abc', '1.2345', '1,5']) expect(isValidQty(q)).toBe(false)
    expect(isValidQty('0.5')).toBe(true)
  })
  it('perubahan persen dan pembagian nol', () => {
    expect(percentChange(150, 100)).toBe(50)
    expect(percentChange(50, 100)).toBe(-50)
    expect(percentChange(10, 0)).toBeNull()
    expect(percentChange(0, 0)).toBe(0)
  })
  it('parseIntSafe', () => {
    expect(parseIntSafe('Rp 20.000')).toBe(20000)
    expect(parseIntSafe('')).toBe(0)
  })
})
