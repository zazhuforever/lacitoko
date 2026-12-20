import bwipjs from 'bwip-js'
import { BinaryBitmap, HybridBinarizer, MultiFormatReader, NotFoundException, RGBLuminanceSource } from '@zxing/library'
import { PNG } from 'pngjs'
import { describe, expect, it } from 'vitest'
import { makeHints } from './barcode'

/** Mendekode gambar PNG dengan konfigurasi pemindai yang sama dengan yang dipakai di aplikasi. */
function decode(png: Buffer): string {
  const img = PNG.sync.read(png)
  const lum = new Uint8ClampedArray(img.width * img.height)
  for (let i = 0; i < lum.length; i++) lum[i] = Math.round(0.299 * img.data[i * 4] + 0.587 * img.data[i * 4 + 1] + 0.114 * img.data[i * 4 + 2])
  const reader = new MultiFormatReader()
  reader.setHints(makeHints() as Map<number, unknown>)
  return reader.decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(lum, img.width, img.height)))).getText()
}
const make = (bcid: string, text: string, extra: Record<string, unknown> = { height: 14 }): Promise<Buffer> => bwipjs.toBuffer({ bcid, text, scale: 3, includetext: false, backgroundcolor: 'FFFFFF', paddingwidth: 10, paddingheight: 10, ...extra })

describe('pemindai barcode', () => {
  it('EAN-13 kemasan produk', async () => {
    const code = decode(await make('ean13', '899999901234'))
    expect(code).toHaveLength(13)
    expect(code.startsWith('899999901234')).toBe(true)
  })
  it('EAN-8, UPC-A', async () => {
    expect(decode(await make('ean8', '9638507'))).toHaveLength(8)
    expect(decode(await make('upca', '01234567890'))).toHaveLength(12)
  })
  it('Code 128 (kode internal / SKU) dan QR', async () => {
    expect(decode(await make('code128', 'LT-A1B2C3'))).toBe('LT-A1B2C3')
    expect(decode(await make('qrcode', 'SKU-123', { scale: 4 }))).toBe('SKU-123')
  })
  it('gambar tanpa barcode → tidak terbaca (bukan salah baca)', () => {
    const png = new PNG({ width: 200, height: 100 })
    png.data.fill(255)
    expect(() => decode(PNG.sync.write(png))).toThrow(NotFoundException)
  })
})
