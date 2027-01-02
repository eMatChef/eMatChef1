import { BinaryBitmap, Code128Reader, HybridBinarizer, RGBLuminanceSource } from '@zxing/library'
import { describe, expect, it } from 'vitest'
import { CODE_128, barcodeFieldFits, barcodeFields, barcodeFits, barcodeTextStyle, code128Widths, drawBarcode } from './barcode'
import { defaultPrintFace } from './printFace'
import { drawPrintFace } from './renderPrintFace'
import { imageBox } from './renderPrintLayout'

const CODE = '7K3MPQ2XVA4NRT8WCH'

/** Zeichenfläche, die nur gefüllte Rechtecke kennt; Text und Linien bleiben weg. */
function raster(width: number, height: number) {
  const pixels = new Uint8ClampedArray(width * height).fill(255)
  const bars: [number, number][] = []
  const texts: string[] = []
  const ctx = {
    fillStyle: '', strokeStyle: '', lineWidth: 1, font: '', textAlign: 'left', textBaseline: 'top',
    fillRect(x: number, y: number, w: number, h: number) {
      const dark = this.fillStyle === '#000000'
      if (dark) bars.push([x, w])
      for (let row = Math.max(0, Math.ceil(y)); row < Math.min(height, y + h); row += 1) pixels.fill(dark ? 0 : 255, row * width + Math.max(0, Math.ceil(x)), row * width + Math.min(width, Math.floor(x + w)))
    },
    fillText: (text: string) => { texts.push(text) },
    measureText: (text: string) => ({ width: text.length * 60 }),
    beginPath() {}, rect() {}, moveTo() {}, arcTo() {}, closePath() {}, fill() {}, stroke() {},
  }
  return { pixels, bars, texts, width, height, ctx: ctx as unknown as CanvasRenderingContext2D }
}

const read = ({ pixels, width, height }: { pixels: Uint8ClampedArray; width: number; height: number }) =>
  new Code128Reader().decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(pixels, width, height)))).getText()

/** Dasselbe Bild auf einem Drucker mit doppelter Auflösung. */
function doubled(image: ReturnType<typeof raster>) {
  const big = raster(image.width * 2, image.height * 2)
  big.pixels.forEach((_, i) => { big.pixels[i] = image.pixels[Math.floor(Math.floor(i / big.width) / 2) * image.width + Math.floor((i % big.width) / 2)]! })
  return big
}

async function label(w: number, h: number, dpi: number) {
  const image = raster(Math.round((w * dpi) / 25.4), Math.round((h * dpi) / 25.4))
  await drawPrintFace(image.ctx, image.width, image.height, {
    layout: { fields: barcodeFields(w, h) },
    item: { label: 'Regal A', public_url: '', public_code: CODE, barcode: CODE },
    face: { ...defaultPrintFace('label'), text: barcodeTextStyle() },
  })
  return image
}

describe('Code 128', () => {
  it('nutzt die Tabelle der Norm und braucht 233 Strichbreiten', () => {
    expect(CODE_128).toEqual((Code128Reader as unknown as { CODE_PATTERNS: number[][] }).CODE_PATTERNS.map((widths) => widths.join('')))
    expect(code128Widths(CODE).reduce((a, b) => a + b, 0)).toBe(233)
    expect(() => code128Widths('ä')).toThrow()
  })

  it.each([[76, 25], [76, 15], [65, 15], [100, 50], [76, 38], [105, 148]])('ist auf %s × %s mm bei 203, 300 und 600 dpi lesbar', async (w, h) => {
    for (const dpi of [203, 300]) {
      const image = await label(w, h, dpi)
      expect(read(image)).toBe(CODE)
      const bar = Math.min(...image.bars.map(([, width]) => width))
      expect(image.bars.every(([x, width]) => Number.isInteger(x) && Number.isInteger(width / bar))).toBe(true)
      expect((bar * 25.4) / dpi).toBeGreaterThanOrEqual(0.25)
      // Weisser Rand von zehn Strichbreiten auf beiden Seiten
      const first = image.bars[0]![0]
      const [lastX, lastW] = image.bars[image.bars.length - 1]!
      expect(first).toBeGreaterThanOrEqual(10 * bar)
      expect(image.width - lastX - lastW).toBeGreaterThanOrEqual(10 * bar)
      if (dpi === 300) expect(read(doubled(image))).toBe(CODE)
    }
  })

  it('druckt den Code mit Bindestrich als Text, im Barcode steht er ohne', async () => {
    expect((await label(76, 25, 300)).texts).toContain('7K3MPQ2XV-A4NRT8WCH')
  })

  it('zeichnet auch in einer zu kleinen Vorschau nur ganze Punkte', () => {
    const image = raster(300, 20)
    drawBarcode(image.ctx, CODE, { x: 0, y: 0, w: 300, h: 20 })
    expect(image.bars.every(([x, w]) => Number.isInteger(x) && Number.isInteger(w))).toBe(true)
  })
})

describe('Platz für den Barcode', () => {
  it('sperrt Etiketten unter 65 mm Breite und zu kleine Felder', () => {
    expect(barcodeFits(64.9, 40)).toBe(false)
    expect(barcodeFits(76, 14)).toBe(false)
    for (const [w, h] of [[65, 15], [76, 15], [76, 25], [100, 50], [210, 297]] as const) {
      expect(barcodeFits(w, h)).toBe(true)
      const fields = barcodeFields(w, h)
      const field = fields.find((item) => item.type === 'barcode')!
      expect(barcodeFieldFits(field, w, h)).toBe(true)
      expect(barcodeFieldFits({ ...field, w: 50 * (100 / w) }, w, h)).toBe(false)
      for (const a of fields) {
        expect(a.w > 0 && a.h > 0 && a.x >= 0 && a.y >= 0 && a.x + a.w <= 100 && a.y + a.h <= 100, a.id).toBe(true)
        for (const b of fields) if (a !== b) expect(a.x + a.w <= b.x + 0.01 || b.x + b.w <= a.x + 0.01 || a.y + a.h <= b.y + 0.01 || b.y + b.h <= a.y + 0.01, `${a.id} auf ${b.id}`).toBe(true)
      }
    }
  })
})

describe('Lage im PDF', () => {
  const cell = { x: 7.21, y: 15.1, w: 38, h: 76, col: 0, row: 0, index: 0 }
  const isDot = (points: number, dpi: number) => Math.abs((points * dpi) / 72 - Math.round((points * dpi) / 72)) < 0.021

  it('legt Barcode-Etiketten auf ganze Druckpunkte und lässt QR-Etiketten, wie sie waren', () => {
    const box = imageBox(cell, { width: 607, height: 304 }, 203, true)
    expect(Object.values(box).every((value) => isDot(value, 203))).toBe(true)
    expect(box.width).toBeLessThan((607 * 72) / 203)
    expect(imageBox(cell, { width: 449, height: 898 })).toEqual({ x: (7.21 * 72) / 25.4, y: (15.1 * 72) / 25.4, width: (38 * 72) / 25.4, height: (76 * 72) / 25.4 })
  })
})
