import { describe, expect, it } from 'vitest'
import {
  PUBLIC_CODE_ALPHABET,
  faultyBlock,
  formatForPrint,
  isOwnPublicCode,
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
  ['7K2Q9X4DE8M3P6R1TD0', null, false, null],
  ['7K2Q9X4DE08M3P6R1TD', null, false, null],
  ['07K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  [']C17K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['ABCD7K2Q9X4DE8M3P6R1TD', null, false, null],
  ['7K2Q9X4D8EM3P6R1TD', '7K2Q9X4D8EM3P6R1TD', false, 1],
  ['12345678X-000000016', '12345678X000000016', true, null],
  ['https://qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD?x=1', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['https://qr.ematchef.ch/7K2Q9X4DE-8M3P6R1TD#a', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['httpsé--qr.ematchef.ch-7K2Q9X4DE8M3P6R1TD_x^1', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['http://qr.localhost:5173/7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['https://qr.ematchef.ch/i/m/7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['qr.dev.ematchef.ch/7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
  ['https://example.org/7K2Q9X4DE8M3P6R1TD', null, false, null],
  ['https://notematchef.ch/7K2Q9X4DE8M3P6R1TD', null, false, null],
  ['https://qr.ematchef.ch.example.org/7K2Q9X4DE8M3P6R1TD', null, false, null],
  ['https://example.org/?u=qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD', null, false, null],
  ['76123450', null, false, null],
  ['036000291452', null, false, null],
  ['7612345678900', null, false, null],
  [']E07612345678900', null, false, null],
  ['17612345678907', null, false, null],
  ['376123450000000018', '376123450000000018', false, 1],
  ['00376123450000000018', null, false, null],
  [']C100376123450000000018', null, false, null],
  ['1Z999AA10123456784', null, false, null],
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

  it('knows its own codes, but never claims digits or product barcodes', () => {
    for (const own of ['12345678X-000000016', ']C17K2Q9X4DE8M3P6R1TD', 'https://qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD']) {
      expect(isOwnPublicCode(own)).toBe(true)
    }
    // 18 Nullen erfüllen die Prüfzeichen, sind aber kein erzeugter Code.
    for (const foreign of ['000000000000000000', '7612345678900', '7K2Q9X4DE8M3P6R1TE', '']) {
      expect(isOwnPublicCode(foreign)).toBe(false)
    }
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
