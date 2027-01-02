import type { PrintLayout } from '@/api/printLayouts'
import { fitText, LINE_HEIGHT, type TextPart } from '@/print/fitText'
import { defaultTextStyle } from '@/print/labelStyles'
import { faceInk, faceRadius, type PrintFace, type PrintTextStyle } from '@/print/printFace'
import type { LayoutSample } from '@/print/renderPrintLayout'

function roundRectPath(
  ctx: CanvasRenderingContext2D,
  x: number,
  y: number,
  w: number,
  h: number,
  r: number,
) {
  const radius = Math.max(0, Math.min(r, w / 2, h / 2))
  ctx.beginPath()
  if (radius <= 0) {
    ctx.rect(x, y, w, h)
    return
  }
  ctx.moveTo(x + radius, y)
  ctx.arcTo(x + w, y, x + w, y + h, radius)
  ctx.arcTo(x + w, y + h, x, y + h, radius)
  ctx.arcTo(x, y + h, x, y, radius)
  ctx.arcTo(x, y, x + w, y, radius)
  ctx.closePath()
}

function wrapLines(ctx: CanvasRenderingContext2D, text: string, maxWidth: number, maxLines: number): string[] {
  const words = text.split(/\s+/).filter(Boolean)
  const lines: string[] = []
  let current = ''
  for (const word of words) {
    const next = current ? `${current} ${word}` : word
    if (ctx.measureText(next).width <= maxWidth || !current) {
      current = next
      continue
    }
    lines.push(current)
    current = word
    if (lines.length === maxLines - 1) break
  }
  if (current && lines.length < maxLines) lines.push(current)
  return lines.length ? lines : ['']
}

/** Fehlerkorrektur H und vier Module weisser Rand, jedes Modul auf ganze Pixel: bleibt auch klein scharf. */
async function drawQr(ctx: CanvasRenderingContext2D, url: string, x: number, y: number, size: number) {
  const QRCode = (await import('qrcode')).default
  const { modules } = QRCode.create(url, { errorCorrectionLevel: 'H' })
  const step = size / (modules.size + 8)
  const edge = (index: number) => Math.round((index + 4) * step)
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(x, y, size, size)
  ctx.fillStyle = '#000000'
  for (let row = 0; row < modules.size; row += 1) {
    for (let col = 0; col < modules.size; col += 1) {
      if (!modules.get(row, col)) continue
      ctx.fillRect(
        Math.round(x) + edge(col),
        Math.round(y) + edge(row),
        edge(col + 1) - edge(col),
        edge(row + 1) - edge(row),
      )
    }
  }
}

const SIZE_FACTOR = { auto: 1, medium: 0.75, small: 0.5 }

function drawFittedText(
  ctx: CanvasRenderingContext2D,
  options: TextPart[][],
  box: { x: number; y: number; w: number; h: number },
  style: PrintTextStyle,
  minSize: number,
  maxSize = Infinity,
) {
  const font = (size: number, bold: boolean) => `${bold ? 700 : 400} ${size}px sans-serif`
  const measure = (text: string, bold: boolean) => {
    ctx.font = font(100, bold)
    return ctx.measureText(text).width / 100
  }
  const fitted = options
    .map((parts) => fitText(measure, parts, box.w, box.h, minSize, maxSize))
    .reduce((best, next) => (next.size > best.size ? next : best))
  const size = fitted.size * SIZE_FACTOR[style.size]
  const total = fitted.lines.reduce((sum, line) => sum + line.scale * size * LINE_HEIGHT, 0)
  const x = style.align === 'left' ? box.x : style.align === 'center' ? box.x + box.w / 2 : box.x + box.w
  let y = style.middle ? box.y + (box.h - total) / 2 : box.y
  ctx.textAlign = style.align
  ctx.textBaseline = 'middle'
  for (const line of fitted.lines) {
    const height = line.scale * size * LINE_HEIGHT
    ctx.font = font(line.scale * size, line.bold)
    ctx.fillText(line.text, x, y + height / 2)
    y += height
  }
}

function drawTextBlock(
  ctx: CanvasRenderingContext2D,
  text: string,
  x: number,
  y: number,
  maxWidth: number,
  fontSize: number,
  color: string,
  align: CanvasTextAlign,
  maxLines = 2,
) {
  ctx.fillStyle = color
  ctx.font = `${fontSize}px sans-serif`
  ctx.textAlign = align
  ctx.textBaseline = 'top'
  const lines = wrapLines(ctx, text, maxWidth, maxLines)
  lines.forEach((line, index) => {
    ctx.fillText(line, x, y + index * fontSize * 1.15, maxWidth)
  })
  return lines.length * fontSize * 1.15
}

export async function drawPrintFace(
  ctx: CanvasRenderingContext2D,
  width: number,
  height: number,
  options: {
    layout: Pick<PrintLayout, 'fields'>
    item: LayoutSample
    face: PrintFace
  },
): Promise<void> {
  const { layout, item, face } = options
  const ink = faceInk(face)
  const radius = faceRadius(face, width, height)
  const pad = Math.max(4, Math.min(width, height) * 0.045)

  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, width, height)
  roundRectPath(ctx, 1, 1, width - 2, height - 2, radius)
  ctx.fillStyle = face.design === 'badge' ? ink.fill : '#ffffff'
  ctx.fill()
  ctx.strokeStyle = ink.accent
  ctx.lineWidth = face.color ? Math.max(2, Math.min(width, height) * 0.012) : Math.max(1, Math.min(width, height) * 0.008)
  ctx.stroke()

  if (face.design === 'badge') {
    let y = pad * 1.2
    const cx = width / 2
    const inner = width - pad * 2
    if (item.event) {
      ctx.font = `700 ${Math.max(9, height * 0.045)}px sans-serif`
      ctx.fillStyle = ink.accent
      ctx.textAlign = 'center'
      ctx.textBaseline = 'top'
      ctx.fillText(`${item.event} · eMatChef`.toUpperCase(), cx, y, inner)
      y += height * 0.07
    }
    if (item.name) {
      y += drawTextBlock(ctx, item.name, cx, y, inner, Math.max(14, height * 0.09), ink.ink, 'center', 2)
    }
    const place = [item.place, item.extra].filter(Boolean).join(' · ')
    if (place) {
      y += 2
      y += drawTextBlock(ctx, place, cx, y, inner, Math.max(10, height * 0.05), ink.muted, 'center', 2)
    }
    const bottomReserve = (item.public_code ? height * 0.07 : 0) + (item.drive ? height * 0.07 : 0) + pad
    const qrMax = Math.min(inner * 0.72, height - y - bottomReserve - pad)
    if (item.public_url && qrMax > 12) {
      const size = qrMax
      await drawQr(ctx, item.public_url, (width - size) / 2, y, size)
      y += size + pad * 0.6
    } else {
      y += pad
    }
    if (item.public_code) {
      ctx.font = `${Math.max(9, height * 0.042)}px ui-monospace, monospace`
      ctx.fillStyle = ink.muted
      ctx.textAlign = 'center'
      ctx.textBaseline = 'top'
      ctx.fillText(item.public_code, cx, y, inner)
      y += height * 0.06
    }
    if (item.drive) {
      drawTextBlock(ctx, item.drive, cx, y, inner, Math.max(10, height * 0.048), ink.accent, 'center', 2)
    }
    return
  }

  const text = face.text || defaultTextStyle('standard', width, height)
  for (const field of layout.fields) {
    // Nie näher als 3 % an den Rand: Drucker schneiden dort ab.
    const edge = Math.min(width, height) * 0.03
    const x = Math.max(edge, (field.x / 100) * width)
    const y = Math.max(edge, (field.y / 100) * height)
    const w = Math.min(width - edge, ((field.x + field.w) / 100) * width) - x
    const h = Math.min(height - edge, ((field.y + field.h) / 100) * height) - y
    if (w <= 0 || h <= 0) continue
    if (field.type === 'qr') {
      const size = Math.min(w, h)
      if (item.public_url) await drawQr(ctx, item.public_url, x, y + (h - size) / 2, size)
      continue
    }
    if (field.type === 'image' || field.key === 'logo') {
      await drawLogo(ctx, item.logo_url || '/logo.png', x, y, w, h)
      continue
    }
    ctx.fillStyle = ink.ink
    if (field.key === 'public_code') {
      // Der Code hat keine Leerzeichen; in schmalen Feldern ist er auf zwei Zeilen besser lesbar.
      const code = item.public_code
      const half = Math.ceil(code.length / 2)
      const one = [{ text: code }]
      const two = [{ text: code.slice(0, half) }, { text: code.slice(half) }]
      drawFittedText(ctx, code.length > 9 ? [one, two] : [one], { x, y, w, h }, text, 0)
      continue
    }
    if (field.key === 'contents') {
      // Eine Zeile je Gegenstand, oben beginnend; zu lange Listen enden mit «…».
      const lines = (item.contents || []).map((line) => ({ text: line }))
      if (lines.length) drawFittedText(ctx, [lines], { x, y, w, h }, { ...text, align: 'left', middle: false }, h * 0.024, h * 0.06)
      continue
    }
    const value = fieldText(field, item)
    if (!value) continue
    const parts: TextPart[] = value.split('\n').map((line) => ({ text: line, bold: text.bold }))
    if (field.key === 'label' && item.extra) parts.push({ text: item.extra, scale: 0.55 })
    drawFittedText(ctx, [parts], { x, y, w, h }, text, text.shorten ? h * 0.13 : 0)
  }
}

function fieldText(field: { key: string; text?: string }, item: LayoutSample): string {
  if (field.key === 'serial') return item.serial || ''
  if (field.key === 'location') return item.location || ''
  if (field.key === 'date') return item.date || ''
  if (field.key === 'department') return item.department || ''
  if (field.key === 'status') return item.status || ''
  if (field.key === 'text') return field.text || item.text || ''
  return item.label
}

async function drawLogo(
  ctx: CanvasRenderingContext2D,
  url: string,
  x: number,
  y: number,
  w: number,
  h: number,
) {
  try {
    const image = await loadImage(url)
    const scale = Math.min(w / image.width, h / image.height)
    const dw = image.width * scale
    const dh = image.height * scale
    ctx.drawImage(image, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh)
  } catch {
    /* Logo bleibt weg, wenn die Datei fehlt. */
  }
}

function loadImage(url: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const image = new Image()
    image.onload = () => resolve(image)
    image.onerror = () => reject(new Error('logo'))
    image.src = url
  })
}
