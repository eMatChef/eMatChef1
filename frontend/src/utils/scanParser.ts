import { normalizePublicCode } from '@/utils/publicCodeFormat'

/**
 * Scan-String von Pistole/Handheld oder Handeingabe: erkennt nur den Code (18 Zeichen am Ende, URL und
 * Tastaturlayout egal). Was der Code bedeutet, sagt die zentrale Auflösung (`resolveQr`).
 */
export type ScanParseResult = { type: 'qr'; code: string; raw: string } | { type: 'unknown'; raw: string }

export function parseScanInput(raw: string): ScanParseResult {
  const trimmed = raw.trim()
  if (!trimmed) return { type: 'unknown', raw: '' }
  const code = normalizePublicCode(trimmed)
  return code ? { type: 'qr', code, raw: trimmed } : { type: 'unknown', raw: trimmed }
}

/** QR-/Scan-Strings sollen die Aufgabenliste nicht wie Textsuche filtern. */
export function isScanLikeInput(raw: string): boolean {
  const trimmed = raw.trim()
  if (!trimmed) return false
  return parseScanInput(trimmed).type === 'qr' || /^https?:\/\//i.test(trimmed)
}

export function formatScanParseResult(result: ScanParseResult): string {
  if (result.type === 'qr') return `qr:${result.code}`
  return result.raw ? `unknown:${result.raw.slice(0, 80)}` : 'empty'
}
