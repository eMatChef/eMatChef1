export type TextPart = { text: string; bold?: boolean; scale?: number }
export type FittedText = { size: number; lines: Required<TextPart>[] }

export const LINE_HEIGHT = 1.15

/** Breite eines Textes bei Schriftgrösse 1. */
type Measure = (text: string, bold: boolean) => number

/**
 * Grösste Schrift, mit der alle Teile umbrochen ins Feld passen; Wörter werden nicht getrennt.
 * Unter `minSize` werden stattdessen lange Wörter getrennt und der Rest mit «…» gekürzt.
 */
export function fitText(measure: Measure, parts: TextPart[], width: number, height: number, minSize = 0, maxSize = Infinity): FittedText {
  const full = parts
    .filter((part) => part.text.trim())
    .map((part) => ({ text: part.text.trim(), bold: !!part.bold, scale: part.scale ?? 1 }))
  if (!full.length) return { size: 0, lines: [] }

  const wrap = (size: number, split = false) => full.flatMap((part) => {
    const lines: string[] = []
    let line = ''
    for (const word of part.text.match(/[^\s/-]*[/-]\s*|[^\s/-]+\s*/g) || []) {
      if (line && measure((line + word).trimEnd(), part.bold) * size * part.scale > width) {
        lines.push(line.trimEnd())
        line = ''
      }
      line += word
      while (split && measure(line.trimEnd(), part.bold) * size * part.scale > width) {
        let end = line.length - 1
        while (end > 1 && measure(`${line.slice(0, end)}-`, part.bold) * size * part.scale > width) end -= 1
        if (end < 2) break
        lines.push(`${line.slice(0, end)}-`)
        line = line.slice(end)
      }
    }
    return [...lines, line.trimEnd()].map((text) => ({ ...part, text }))
  })
  const tooWide = (line: Required<TextPart>, size: number) => measure(line.text, line.bold) * size * line.scale > width
  const heightOf = (lines: Required<TextPart>[], size: number) =>
    lines.reduce((sum, line) => sum + line.scale * size * LINE_HEIGHT, 0)

  let low = 0
  let high = Math.min(height / LINE_HEIGHT, maxSize)
  for (let i = 0; i < 24; i += 1) {
    const size = (low + high) / 2
    const lines = wrap(size)
    if (heightOf(lines, size) <= height && !lines.some((line) => tooWide(line, size))) low = size
    else high = size
  }
  if (low >= minSize) return { size: low, lines: wrap(low) }

  const lines = wrap(minSize, true)
  let cut = false
  while (lines.length > 1 && heightOf(lines, minSize) > height) {
    lines.pop()
    cut = true
  }
  return {
    size: minSize,
    lines: lines.map((line, index) => {
      if (!cut || index < lines.length - 1) return line
      let text = line.text.replace(/-$/, '')
      while (text && tooWide({ ...line, text: `${text}…` }, minSize)) text = text.slice(0, -1)
      return { ...line, text: `${text.trimEnd()}…` }
    }),
  }
}
