import { describe, expect, it } from 'vitest'
import {
  PUBLIC_CODE_ALPHABET,
  faultyBlock,
  formatForPrint,
  isValidPublicCode,
  normalizePublicCode,
  singleErrorCandidates,
} from './publicCodeFormat'

/**
 * Gemeinsame Testvektoren; identisch in backend/tests/Service/Public/PublicCodeFormatTest.php.
 * [Eingabe, normalize(), isValid(normalize()), faultyBlock(normalize())]
 */
const VECTORS: Array<[string, string | null, boolean, number | null]> = [
  ['7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['7k2q9x4de-8m3p6r1td', '7K2Q9X4DE8M3P6R1TD', true, null],
  [' 7K2Q9X4DE 8M3P6R1TD ', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['https://qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  // US-Layout auf CH-Tastatur: «:» → «é», «/» → «-»
  ['httpsé--qr.ematchef.ch-7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['https://qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD/', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['XQ7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['7K2Q9X4DF-8M3P6R1TD', '7K2Q9X4DF8M3P6R1TD', false, 1],
  ['7K2Q9X4DE8M3P6R1TE', '7K2Q9X4DE8M3P6R1TE', false, 2],
  ['7K2Q9X4DE8M3P6R1T', null, false, null],
  ['7K2Q9X4DE8M3P6R1TI', null, false, null],
  ['', null, false, null],
]

/** Stichprobe gültiger Codes: zufällige Daten, Prüfzeichen über die öffentliche Prüfung gesucht. */
function sampleCode(): string {
  const block = (): string => {
    for (;;) {
      let data = ''
      for (let i = 0; i < 8; i++) data += PUBLIC_CODE_ALPHABET[Math.floor(Math.random() * 30)]
      for (const check of PUBLIC_CODE_ALPHABET) {
        if (faultyBlock(data + check + '7K2Q9X4DE') === null) return data + check
      }
    }
  }
  return block() + block()
}

describe('publicCodeFormat', () => {
  it.each(VECTORS)('shared vector %j', (input, normalized, valid, faulty) => {
    const code = normalizePublicCode(input)
    expect(code).toBe(normalized)
    expect(code !== null && isValidPublicCode(code)).toBe(valid)
    expect(code !== null ? faultyBlock(code) : null).toBe(faulty)
  })

  it('detects every single error and adjacent transposition', { timeout: 30_000 }, () => {
    for (let n = 0; n < 50; n++) {
      const code = sampleCode()
      for (let pos = 0; pos < 18; pos++) {
        for (const char of PUBLIC_CODE_ALPHABET) {
          if (char === code[pos]) continue
          const wrong = code.slice(0, pos) + char + code.slice(pos + 1)
          expect(isValidPublicCode(wrong)).toBe(false)
          expect(faultyBlock(wrong)).toBe(Math.floor(pos / 9) + 1)
        }
        if (pos < 17 && code[pos] !== code[pos + 1]) {
          const swapped = code.slice(0, pos) + code[pos + 1] + code[pos] + code.slice(pos + 2)
          expect(isValidPublicCode(swapped)).toBe(false)
        }
      }
    }
  })

  it('suggests the original for a single error', () => {
    const code = sampleCode()
    const wrong = code.slice(0, 3) + (code[3] === '0' ? '1' : '0') + code.slice(4)
    const candidates = singleErrorCandidates(wrong)
    expect(candidates).toContain(code)
    expect(candidates.length).toBeLessThanOrEqual(9)
    expect(singleErrorCandidates(code)).toEqual([])
  })

  it('formats for print', () => {
    expect(formatForPrint('7K2Q9X4DE8M3P6R1TD')).toBe('7K2Q9X4DE-8M3P6R1TD')
  })
})
