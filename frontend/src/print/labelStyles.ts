import type { PrintLayoutField } from '@/api/printLayouts'
import type { PrintTextStyle } from '@/print/printFace'

export const LABEL_STYLES = ['standard', 'crate', 'shelf', 'large', 'small'] as const
export type LabelStyle = (typeof LABEL_STYLES)[number]
type ArrangedStyle = Exclude<LabelStyle, 'standard'>

/** Was etikettiert wird, soweit bekannt: daraus folgen Stil und Kennzeichnung. `shelf` = Regal oder Fach, `storage` = Lagerort. */
export type PrintEntity = 'crate' | 'storage' | 'shelf'

/** Unter dieser Kantenlänge haben nur noch QR-Codes Platz. */
export const QR_ONLY_BELOW_MM = 25
export const MIN_QR_MM = 20

/** Kleinste sinnvolle Etikette je Stil: lange und kurze Seite in mm. */
const MIN_SIZE_MM: Record<ArrangedStyle, [number, number]> = {
  crate: [60, 35],
  shelf: [60, 25],
  large: [45, 25],
  small: [0, 0],
}

export function styleTooSmall(style: LabelStyle, w: number, h: number): boolean {
  if (style === 'standard') return false
  const [long, short] = MIN_SIZE_MM[style]
  return Math.max(w, h) < long || Math.min(w, h) < short
}

export function suggestedStyle(entity: PrintEntity | undefined, w: number, h: number): ArrangedStyle {
  if (entity === 'crate') return 'crate'
  if (entity === 'storage' || entity === 'shelf') return 'shelf'
  return styleTooSmall('large', w, h) ? 'small' : 'large'
}

export function defaultTextStyle(style: LabelStyle, w: number, h: number): PrintTextStyle {
  if (style === 'standard') return { bold: false, align: 'left', size: 'auto', middle: false }
  return { bold: true, align: h > w ? 'center' : 'left', size: 'auto', middle: true }
}

/** Felder eines Stils in Prozent, gerechnet in mm für genau diese Etikettengrösse. */
export function styleFields(style: ArrangedStyle, w: number, h: number, round = false): PrintLayoutField[] {
  const short = Math.min(w, h)
  const pad = short * (round ? 0.15 : 0.05)
  const iw = w - 2 * pad
  const ih = h - 2 * pad
  // Positionen ab dem Innenrand.
  const field = (id: string, x: number, y: number, fw: number, fh: number): PrintLayoutField => ({
    id,
    type: id === 'qr' ? 'qr' : 'text',
    key: id === 'qr' ? 'public_url' : id === 'title' ? 'label' : 'public_code',
    x: ((pad + x) / w) * 100,
    y: ((pad + y) / h) * 100,
    w: (fw / w) * 100,
    h: (fh / h) * 100,
  })

  if (short < QR_ONLY_BELOW_MM) {
    const qr = Math.min(iw, ih)
    return [field('qr', (iw - qr) / 2, (ih - qr) / 2, qr, qr)]
  }
  if (round) {
    const qr = ih * 0.84
    return [field('qr', (iw - qr) / 2, 0, qr, qr), field('code', 0, ih * 0.86, iw, ih * 0.14)]
  }
  if (h > w) return portraitFields(style, iw, ih, pad, field)

  const beside = (share: number) => Math.min(ih, Math.max(22, iw * share))
  if (style === 'shelf') {
    const qr = beside(0.28)
    const text = iw - qr - pad
    return [
      field('qr', iw - qr, (ih - qr) / 2, qr, qr),
      field('title', 0, 0, text, ih * 0.8),
      field('code', 0, ih * 0.84, text, ih * 0.16),
    ]
  }
  if (style === 'small') {
    // Der Code läuft über die ganze Breite, sonst wäre er auf 40 mm nicht mehr lesbar.
    const code = ih * 0.17
    const qr = Math.min(ih - code - pad / 2, iw * 0.6)
    return [
      field('qr', 0, 0, qr, qr),
      field('title', qr + pad, 0, iw - qr - pad, qr),
      field('code', 0, ih - code, iw, code),
    ]
  }
  if (style === 'large' && ih * 0.58 >= MIN_QR_MM) {
    const qr = ih * 0.58
    return [
      field('title', 0, 0, iw, ih * 0.37),
      field('qr', 0, ih - qr, qr, qr),
      field('code', qr + pad, ih - qr * 0.75, iw - qr - pad, qr * 0.5),
    ]
  }
  const qr = beside(0.42)
  const title = style === 'crate' ? 0.76 : 0.62
  return [
    field('qr', 0, (ih - qr) / 2, qr, qr),
    field('title', qr + pad, 0, iw - qr - pad, ih * title),
    field('code', qr + pad, ih * (title + 0.04), iw - qr - pad, ih * (0.96 - title)),
  ]
}

function portraitFields(
  style: ArrangedStyle,
  iw: number,
  ih: number,
  gap: number,
  field: (id: string, x: number, y: number, w: number, h: number) => PrintLayoutField,
): PrintLayoutField[] {
  const titleShare = { crate: 0.34, shelf: 0.5, large: 0.24, small: 0.16 }[style]
  const code = Math.min(12, ih * 0.09)
  const qr = Math.min(iw, style === 'small' ? 60 : iw, Math.max(22, ih * (1 - titleShare) - code - 2 * gap))
  const title = ih - qr - code - 2 * gap
  const qrX = (iw - qr) / 2
  if (style === 'small') {
    return [
      field('qr', qrX, 0, qr, qr),
      field('code', 0, qr + gap, iw, code),
      field('title', 0, qr + code + 2 * gap, iw, Math.min(title, 40)),
    ]
  }
  return [
    field('title', 0, 0, iw, title),
    field('qr', qrX, title + gap, qr, qr),
    field('code', 0, ih - code, iw, code),
  ]
}

export function sameFields(a: PrintLayoutField[], b: PrintLayoutField[]): boolean {
  return a.length === b.length && a.every((field) => {
    const other = b.find((item) => item.id === field.id)
    return !!other && (['x', 'y', 'w', 'h'] as const).every((key) => Math.abs(field[key] - other[key]) < 0.05)
  })
}
