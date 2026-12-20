import { BarcodeFormat, DecodeHintType } from '@zxing/library'

/** Format yang umum di kemasan Indonesia (EAN-13/8, UPC) + kode internal toko (Code 128/39) dan QR. */
export const BARCODE_FORMATS = [
  BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A, BarcodeFormat.UPC_E,
  BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.ITF, BarcodeFormat.QR_CODE,
]

export function makeHints(): Map<DecodeHintType, unknown> {
  return new Map<DecodeHintType, unknown>([[DecodeHintType.POSSIBLE_FORMATS, BARCODE_FORMATS], [DecodeHintType.TRY_HARDER, true]])
}
