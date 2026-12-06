import { describe, expect, it } from 'vitest'
import { formatScanParseResult, isScanLikeInput, parseScanInput } from './scanParser'

const CODE = '7K2Q9X4DE8M3P6R1TD'

describe('parseScanInput', () => {
  it('recognises the code in a url, in the print format and with a wrong keyboard layout', () => {
    for (const raw of [
      `https://qr.ematchef.ch/${CODE}`,
      '7k2q9x4de-8m3p6r1td',
      ` ${CODE} `,
      `httpsé--qr.ematchef.ch-${CODE}`,
    ]) {
      expect(parseScanInput(raw)).toEqual({ type: 'qr', code: CODE, raw: raw.trim() })
    }
  })

  it('does not interpret free text, old routes or empty input', () => {
    expect(parseScanInput('Zelt')).toEqual({ type: 'unknown', raw: 'Zelt' })
    expect(parseScanInput('https://qr.ematchef.ch/i/a/abc')).toEqual({ type: 'unknown', raw: 'https://qr.ematchef.ch/i/a/abc' })
    expect(parseScanInput('  ')).toEqual({ type: 'unknown', raw: '' })
  })
})

describe('isScanLikeInput', () => {
  it('treats codes and urls as scans, not as a text search', () => {
    expect(isScanLikeInput(CODE)).toBe(true)
    expect(isScanLikeInput('https://example.org/x')).toBe(true)
    expect(isScanLikeInput('Zelt')).toBe(false)
    expect(isScanLikeInput('')).toBe(false)
  })
})

describe('formatScanParseResult', () => {
  it('summarises the result for the scan log', () => {
    expect(formatScanParseResult(parseScanInput(CODE))).toBe(`qr:${CODE}`)
    expect(formatScanParseResult(parseScanInput('Zelt'))).toBe('unknown:Zelt')
    expect(formatScanParseResult(parseScanInput(''))).toBe('empty')
  })
})
