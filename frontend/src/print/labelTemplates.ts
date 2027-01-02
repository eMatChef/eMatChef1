import type { LabelKind, LabelObject, LabelProduct } from '@/api/labelShop'
import type { PrintLayoutField } from '@/api/printLayouts'
import { barcodeFields, barcodeTextStyle } from '@/print/barcode'
import { fitText, type TextPart } from '@/print/fitText'
import { defaultTextStyle, styleFields } from '@/print/labelStyles'
import { defaultPrintFace } from '@/print/printFace'
import { drawPrintFace } from '@/print/renderPrintFace'
import { canvasPngBytes, imageBox } from '@/print/renderPrintLayout'
import { normalizePublicCode } from '@/utils/publicCodeFormat'

/**
 * Vorlagen der bestellbaren beschrifteten Etiketten, im selben Aussehen wie auf dem eigenen Drucker.
 * Grössen und Versionen stehen im Backend (LabelItemService::TEMPLATES): ändert sich hier das Aussehen, steigt dort die Version.
 */
export const LABEL_TEMPLATES = {
  small: { size: '50x25', style: 'small' },
  tool: { size: '60x30', style: 'small' },
  standard: { size: '76x25', style: 'shelf' },
  crate: { size: '100x50', style: 'crate' },
  large: { size: '100x100', style: 'large' },
  contents: { size: '100x150', style: null },
  shelf_barcode: { size: '76x25', style: 'barcode' },
  slot_barcode: { size: '76x15', style: 'barcode' },
} as const
export type LabelTemplate = keyof typeof LABEL_TEMPLATES

/** Regale und Fächer bekommen einen anderen Vorschlag als Lagerorte; `kind` sagt für alle drei `storage`. */
export type LabelChoiceKind = LabelKind | 'rack' | 'slot'
export const choiceKind = ({ kind, entity_type }: Pick<LabelObject, 'kind' | 'entity_type'>): LabelChoiceKind =>
  entity_type === 'storage_rack' ? 'rack' : entity_type === 'storage_slot' ? 'slot' : kind

const SUGGESTED: Record<LabelChoiceKind, { templates: LabelTemplate[]; copies: number }> = {
  crate: { templates: ['crate', 'large', 'standard'], copies: 2 },
  storage: { templates: ['standard', 'crate', 'tool'], copies: 1 },
  rack: { templates: ['shelf_barcode', 'standard', 'crate', 'tool'], copies: 1 },
  slot: { templates: ['slot_barcode', 'shelf_barcode', 'standard', 'crate', 'tool'], copies: 1 },
  device: { templates: ['tool', 'small', 'standard'], copies: 1 },
  small: { templates: ['small', 'tool', 'standard'], copies: 1 },
}

export interface LabelPosition {
  product_id: string
  copies: number
}
export interface LabelChoice extends LabelPosition {
  /** Zweite Position mit demselben Code, bei Kisten der Barcode; null = bewusst keine */
  second?: LabelPosition | null
}

/** Jede Position kommt einzeln in den Warenkorb. */
export const choicePositions = ({ product_id, copies, second }: LabelChoice): LabelPosition[] => [{ product_id, copies }, ...(second ? [second] : [])]
export const choiceCopies = (choice: LabelChoice) => choicePositions(choice).reduce((sum, position) => sum + position.copies, 0)

/** Zwei Barcode-Etiketten für die Seiten einer Kiste, wenn es sie im Angebot gibt und nicht schon die erste Position sind. */
export function crateBarcode(products: LabelProduct[], first: string): LabelPosition | undefined {
  const product = products.find((p) => p.template === 'shelf_barcode' && p.id !== first)
  return product && { product_id: product.id, copies: 2 }
}

/** Vorschlag je Art; fehlt die passende Vorlage im Angebot, die nächstbeste. */
export function suggestedLabel(kind: LabelChoiceKind, products: LabelProduct[]): LabelChoice {
  const { templates, copies } = SUGGESTED[kind]
  const product = templates.map((template) => products.find((p) => p.template === template)).find(Boolean) ?? products[0]
  const second = kind === 'crate' ? crateBarcode(products, product?.id ?? '') : undefined
  return { product_id: product?.id ?? '', copies, ...(second && { second }) }
}

/** So viele Seiten einer Kiste tragen das Etikett. */
export const CRATE_COPIES = [
  { key: 'front', copies: 1 },
  { key: 'frontBack', copies: 2 },
  { key: 'sides', copies: 4 },
  { key: 'lid', copies: 5 },
  { key: 'all', copies: 6 },
] as const

export const sizeMm = (size: string) => size.split('x').map(Number) as [number, number]

export function templateFields(template: LabelTemplate): PrintLayoutField[] {
  const { size, style } = LABEL_TEMPLATES[template]
  const [w, h] = sizeMm(size)
  if (style === 'barcode') return barcodeFields(w, h)
  if (style) return styleFields(style, w, h)
  return [
    { id: 'qr', type: 'qr', key: 'public_url', x: 4, y: 3, w: 34, h: 34 / 1.5 },
    { id: 'title', type: 'text', key: 'label', x: 41, y: 3, w: 55, h: 17 },
    { id: 'code', type: 'text', key: 'public_code', x: 41, y: 21, w: 55, h: 4.5 },
    { id: 'contents', type: 'text', key: 'contents', x: 5, y: 29, w: 91, h: 68 },
  ]
}

export type LabelText = Pick<LabelObject, 'title' | 'detail' | 'contents' | 'public_code' | 'public_url'>

/** Das flache Fach-Etikett hat nur für den Namen Platz; Regal und Fach stehen schon darin. */
const detailFor = (template: LabelTemplate, detail: string) => (template === 'slot_barcode' ? '' : detail)

export async function renderNamedLabel(template: LabelTemplate, label: LabelText, dpi: number): Promise<HTMLCanvasElement> {
  const [w, h] = sizeMm(LABEL_TEMPLATES[template].size)
  const canvas = document.createElement('canvas')
  canvas.width = Math.round((w * dpi) / 25.4)
  canvas.height = Math.round((h * dpi) / 25.4)
  const style = LABEL_TEMPLATES[template].style
  const ctx = canvas.getContext('2d')
  if (!ctx) throw new Error('Canvas ohne Kontext')
  await drawPrintFace(ctx, canvas.width, canvas.height, {
    layout: { fields: templateFields(template) },
    item: { label: label.title, extra: detailFor(template, label.detail), contents: label.contents, public_code: label.public_code ?? '', public_url: label.public_url ?? '', barcode: normalizePublicCode(label.public_code ?? '') ?? '' },
    face: { ...defaultPrintFace('label'), text: style === 'barcode' ? barcodeTextStyle() : defaultTextStyle(style ?? 'crate', w, h) },
  })
  return canvas
}

/** Unter dieser Schriftgrösse (mm) ist der Name kaum mehr lesbar. */
const MIN_TITLE_MM = 2.5

let context: CanvasRenderingContext2D | null | undefined
function measureWithCanvas(text: string, bold: boolean): number {
  context ??= document.createElement('canvas').getContext('2d')
  if (!context) return 0
  context.font = `${bold ? 700 : 400} 100px sans-serif`
  return context.measureText(text).width / 100
}

/** Je Text nur einmal gemessen: Die Auswahl fragt bei jedem Klick für alle gewählten Objekte. */
const tooSmall = new Map<string, boolean>()

/** Lange Namen brechen um und werden kleiner; `true` heisst: besser ein grösseres Format. */
export function titleTooSmall(template: LabelTemplate, label: Pick<LabelObject, 'title' | 'detail'>, measure = measureWithCanvas): boolean {
  const key = JSON.stringify([template, label.title, label.detail])
  const known = tooSmall.get(key)
  if (known !== undefined) return known
  const field = templateFields(template).find((f) => f.id === 'title')
  if (!field) return false
  const [w, h] = sizeMm(LABEL_TEMPLATES[template].size)
  const parts: TextPart[] = [{ text: label.title, bold: true }]
  const detail = detailFor(template, label.detail)
  if (detail) parts.push({ text: detail, scale: 0.55 })
  const result = fitText(measure, parts, (field.w / 100) * w, (field.h / 100) * h).size < MIN_TITLE_MM
  tooSmall.set(key, result)
  return result
}

/** Ein PDF je Grösse, eine Etikette pro Seite; Kopien desselben Etiketts folgen direkt aufeinander und teilen sich das Bild. */
export async function buildNamedLabelPdfs(labels: (LabelText & { template: LabelTemplate; copies: number })[]): Promise<{ size: string; bytes: Uint8Array }[]> {
  const { PDFDocument } = await import('pdf-lib')
  const pdfs = new Map<string, Awaited<ReturnType<typeof PDFDocument.create>>>()
  for (const label of labels) {
    const { size } = LABEL_TEMPLATES[label.template]
    const pdf = pdfs.get(size) ?? await PDFDocument.create()
    pdfs.set(size, pdf)
    const [width, height] = sizeMm(size).map((mm) => (mm * 72) / 25.4)
    const canvas = await renderNamedLabel(label.template, label, 300)
    const image = await pdf.embedPng(canvasPngBytes(canvas))
    // Ein Barcode wird nicht auf die Seite eingepasst: Jeder Punkt des Bildes bleibt ein Druckpunkt.
    const [w, h] = sizeMm(size)
    const box = imageBox({ x: 0, y: 0, w, h }, canvas, LABEL_TEMPLATES[label.template].style === 'barcode' ? 300 : undefined)
    for (let i = 0; i < label.copies; i += 1) pdf.addPage([width, height]).drawImage(image, { ...box, y: height - box.y - box.height })
    // Bei grossen Aufträgen bleibt die Seite bedienbar.
    await new Promise((resolve) => setTimeout(resolve))
  }
  return Promise.all([...pdfs].map(async ([size, pdf]) => ({ size, bytes: await pdf.save() })))
}
