import { expect, it } from 'vitest'
import { fitText } from './fitText'
import { MIN_QR_MM, sameFields, styleFields, styleTooSmall, suggestedStyle } from './labelStyles'

const SIZES: [number, number][] = [[210, 297], [105, 148], [63.5, 38.1], [62, 40], [62, 29], [62, 100], [38, 55], [38, 90], [58, 40], [40, 30], [50, 30], [104, 50]]
const STYLES = ['crate', 'shelf', 'large', 'small'] as const

it.each(SIZES)('keeps all fields on a %s × %s mm label without overlap', (w, h) => {
  for (const style of STYLES) {
    const fields = styleFields(style, w, h)
    expect(fields.map((item) => item.id).sort()).toEqual(['code', 'qr', 'title'])
    for (const a of fields) {
      expect(a.w > 0 && a.h > 0 && a.x > 0 && a.y > 0 && a.x + a.w < 100 && a.y + a.h < 100, `${style} ${a.id}`).toBe(true)
      for (const b of fields) {
        if (a === b) continue
        const apart = a.x + a.w <= b.x + 0.01 || b.x + b.w <= a.x + 0.01 || a.y + a.h <= b.y + 0.01 || b.y + b.h <= a.y + 0.01
        expect(apart, `${style}: ${a.id} auf ${b.id}`).toBe(true)
      }
    }
    const qr = fields.find((item) => item.id === 'qr')!
    expect(Math.min((qr.w * w) / 100, (qr.h * h) / 100), `${style} QR`).toBeGreaterThanOrEqual(MIN_QR_MM)
  }
})

it('prints only the QR code on tiny labels', () => {
  expect(styleFields('crate', 23, 23).map((item) => item.id)).toEqual(['qr'])
  expect(styleFields('small', 12, 12, true).map((item) => item.id)).toEqual(['qr'])
})

it('suggests the style by what is labelled and by size', () => {
  expect(suggestedStyle('crate', 62, 29)).toBe('crate')
  expect(suggestedStyle('storage', 210, 297)).toBe('shelf')
  expect(suggestedStyle(undefined, 63.5, 38.1)).toBe('large')
  expect(suggestedStyle(undefined, 40, 30)).toBe('small')
  expect(styleTooSmall('crate', 40, 30)).toBe(true)
  expect(styleTooSmall('crate', 63.5, 38.1)).toBe(false)
})

it('compares fields regardless of order', () => {
  const fields = styleFields('large', 62, 29)
  expect(sameFields(fields, [...fields].reverse())).toBe(true)
  expect(sameFields(fields, fields.map((item) => ({ ...item, x: item.x + 1 })))).toBe(false)
})

// Jedes Zeichen ist halb so breit wie die Schrift hoch ist.
const measure = (text: string) => text.length * 0.5

it('grows with the field and wraps long names', () => {
  expect(fitText(measure, [{ text: 'Zelt' }], 1000, 115).size).toBeCloseTo(100, 1)
  const long = fitText(measure, [{ text: 'Küchenzelt gross mit Boden' }], 100, 100)
  expect(long.lines.length).toBeGreaterThan(1)
  expect(long.lines.map((line) => line.text).join(' ')).toBe('Küchenzelt gross mit Boden')
  expect(long.lines.every((line) => measure(line.text) * long.size <= 100.01)).toBe(true)
  expect(long.lines.length * long.size * 1.15).toBeLessThanOrEqual(100.01)
})

it('shortens instead of shrinking below the minimum', () => {
  const short = fitText(measure, [{ text: 'Küchenzelt gross mit Boden und Heringen' }], 60, 50, 20)
  expect(short.size).toBe(20)
  expect(short.lines).toHaveLength(2)
  expect(short.lines[1]!.text.endsWith('…')).toBe(true)
  expect(short.lines.every((line) => measure(line.text) * 20 <= 60)).toBe(true)
  const split = fitText(measure, [{ text: 'Küchenzelt' }], 60, 100, 20)
  expect(split.lines.map((line) => line.text)).toEqual(['Küche-', 'nzelt'])
  expect(fitText(measure, [{ text: ' ' }], 60, 50).lines).toEqual([])
})
