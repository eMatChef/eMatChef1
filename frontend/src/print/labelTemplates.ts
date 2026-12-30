import type { LabelKind, LabelObject, LabelProduct } from '@/api/labelShop'
import type { PrintLayoutField } from '@/api/printLayouts'
import { fitText, type TextPart } from '@/print/fitText'
import { defaultTextStyle, styleFields } from '@/print/labelStyles'
import { defaultPrintFace } from '@/print/printFace'
import { drawPrintFace } from '@/print/renderPrintFace'
import { canvasPngBytes } from '@/print/renderPrintLayout'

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
} as const
export type LabelTemplate = keyof typeof LABEL_TEMPLATES

const SUGGESTED: Record<LabelKind, { templates: LabelTemplate[]; copies: number }> = {
  crate: { templates: ['crate', 'large', 'standard'], copies: 2 },
  storage: { templates: ['standard', 'crate', 'tool'], copies: 1 },
  device: { templates: ['tool', 'small', 'standard'], copies: 1 },
  small: { templates: ['small', 'tool', 'standard'], copies: 1 },
}

export interface LabelChoice {
  product_id: string
  copies: number
}

/** Vorschlag je Art; fehlt die passende Vorlage im Angebot, die nächstbeste. */
export function suggestedLabel(kind: LabelKind, products: LabelProduct[]): LabelChoice {
  const { templates, copies } = SUGGESTED[kind]
  const product = templates.map((template) => products.find((p) => p.template === template)).find(Boolean) ?? products[0]
  return { product_id: product?.id ?? '', copies }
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
  if (style) return styleFields(style, w, h)
  return [
    { id: 'qr', type: 'qr', key: 'public_url', x: 4, y: 3, w: 34, h: 34 / 1.5 },
    { id: 'title', type: 'text', key: 'label', x: 41, y: 3, w: 55, h: 17 },
    { id: 'code', type: 'text', key: 'public_code', x: 41, y: 21, w: 55, h: 4.5 },
    { id: 'contents', type: 'text', key: 'contents', x: 5, y: 29, w: 91, h: 68 },
  ]
}

export type LabelText = Pick<LabelObject, 'title' | 'detail' | 'contents' | 'public_code' | 'public_url'>

export async function renderNamedLabel(template: LabelTemplate, label: LabelText, dpi: number): Promise<HTMLCanvasElement> {
  const [w, h] = sizeMm(LABEL_TEMPLATES[template].size)
  const canvas = document.createElement('canvas')
  canvas.width = Math.round((w * dpi) / 25.4)
  canvas.height = Math.round((h * dpi) / 25.4)
  const ctx = canvas.getContext('2d')
  if (!ctx) throw new Error('Canvas ohne Kontext')
  await drawPrintFace(ctx, canvas.width, canvas.height, {
    layout: { fields: templateFields(template) },
    item: { label: label.title, extra: label.detail, contents: label.contents, public_code: label.public_code ?? '', public_url: label.public_url ?? '' },
    face: { ...defaultPrintFace('label'), text: defaultTextStyle(LABEL_TEMPLATES[template].style ?? 'crate', w, h) },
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
  if (label.detail) parts.push({ text: label.detail, scale: 0.55 })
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
    const image = await pdf.embedPng(canvasPngBytes(await renderNamedLabel(label.template, label, 300)))
    for (let i = 0; i < label.copies; i += 1) pdf.addPage([width, height]).drawImage(image, { x: 0, y: 0, width, height })
    // Bei grossen Aufträgen bleibt die Seite bedienbar.
    await new Promise((resolve) => setTimeout(resolve))
  }
  return Promise.all([...pdfs].map(async ([size, pdf]) => ({ size, bytes: await pdf.save() })))
}
