import type { PrintLayoutField } from '@/api/printLayouts'
import type { PrintTextStyle } from '@/print/printFace'

/** Striche und Lücken je Wert von Code 128, Breiten in Strichbreiten; 104 = Start B, 106 = Stopp. */
export const CODE_128 = (
  '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 '
  + '223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 '
  + '112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 '
  + '311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 '
  + '122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 '
  + '214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112'
).split(' ')

const QUIET = 10
const MIN_BARCODE_HEIGHT_MM = 9
/** 18 Zeichen sind 233 Strichbreiten, dazu 10 Rand je Seite; mit mindestens 0.25 mm je Strich, auf ganze Punkte bei 300 dpi aufgerundet (3 Punkte = 0.254 mm). */
const MIN_BARCODE_WIDTH_MM = 64.3
export const MIN_BARCODE_LABEL_MM = 65
const MIN_BARCODE_LABEL_HEIGHT_MM = 15

/** Abwechselnd Strich und Lücke, in Strichbreiten. Zeichensatz B, druckbare ASCII-Zeichen. */
export function code128Widths(text: string): number[] {
  const values = [...text].map((char) => char.charCodeAt(0) - 32)
  if (!values.length || values.some((value) => value < 0 || value > 94)) throw new Error('Code 128: Zeichen nicht darstellbar')
  const check = values.reduce((sum, value, index) => sum + value * (index + 1), 104) % 103
  return [104, ...values, check, 106].flatMap((value) => [...CODE_128[value]!].map(Number))
}

/** Jeder Strich liegt auf ganzen Punkten, darum wird nichts geglättet. */
export function drawBarcode(ctx: Pick<CanvasRenderingContext2D, 'fillStyle' | 'fillRect'>, code: string, box: { x: number; y: number; w: number; h: number }) {
  const widths = code128Widths(code)
  const total = widths.reduce((sum, width) => sum + width, 0)
  const bar = Math.max(1, Math.floor(box.w / (total + 2 * QUIET)))
  const top = Math.round(box.y)
  const height = Math.round(box.h)
  let x = Math.round(box.x + (box.w - total * bar) / 2)
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(x - QUIET * bar, top, (total + 2 * QUIET) * bar, height)
  ctx.fillStyle = '#000000'
  widths.forEach((width, index) => {
    if (index % 2 === 0) ctx.fillRect(x, top, width * bar, height)
    x += width * bar
  })
}

/**
 * Auflösung, in der Barcode-Etiketten gezeichnet werden. Büro-Drucker mit 600 dpi drucken jeden Punkt von 300 dpi genau doppelt.
 * shortcut: Der Katalog kennt keine Auflösung, TSC gilt als 203 dpi (DA210); für TSC-Modelle mit 300 dpi braucht es dort ein Feld.
 */
export const barcodeDpi = (family: string) => (family === 'tsc_desktop' ? 203 : 300)

export const barcodeFits = (w: number, h: number) => w >= MIN_BARCODE_LABEL_MM && h >= MIN_BARCODE_LABEL_HEIGHT_MM

/** Gilt auch für ein von Hand verkleinertes Feld. */
export const barcodeFieldFits = (field: PrintLayoutField, w: number, h: number) =>
  (field.w * w) / 100 >= MIN_BARCODE_WIDTH_MM && (field.h * h) / 100 >= MIN_BARCODE_HEIGHT_MM

export const barcodeTextStyle = (): PrintTextStyle => ({ bold: true, align: 'center', size: 'auto', middle: true })

/** Name, Barcode und Code untereinander; auf flachen Etiketten stehen Name und Code nebeneinander unter dem Barcode. */
export function barcodeFields(w: number, h: number): PrintLayoutField[] {
  const padY = h * 0.05
  const padX = Math.max(0, Math.min(padY, (w - MIN_BARCODE_WIDTH_MM - 0.1) / 2))
  const iw = w - 2 * padX
  const ih = h - 2 * padY
  const field = (id: 'barcode' | 'title' | 'code', x: number, y: number, fw: number, fh: number): PrintLayoutField => ({
    id,
    type: id === 'barcode' ? 'barcode' : 'text',
    key: id === 'barcode' ? 'barcode' : id === 'title' ? 'label' : 'public_code',
    x: ((padX + x) / w) * 100,
    y: ((padY + y) / h) * 100,
    w: (fw / w) * 100,
    h: (fh / h) * 100,
  })
  if (h < 22) {
    const text = Math.min(ih - 9.2, ih * 0.3)
    return [
      field('barcode', 0, 0, iw, ih - text - 0.3),
      field('title', 0, ih - text, iw * 0.54, text),
      field('code', iw * 0.56, ih - text, iw * 0.44, text),
    ]
  }
  const code = Math.min(8, ih * 0.16)
  const bars = Math.min(25, Math.max(9.2, ih * 0.44))
  return [
    field('title', 0, 0, iw, ih - bars - code - 1),
    field('barcode', 0, ih - bars - code - 0.5, iw, bars),
    field('code', 0, ih - code, iw, code),
  ]
}
