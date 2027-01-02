import type { QrResolveResponse } from '@/api/qr'
import { lookupMaterialByScanCode, type LookupBatchByCodeResponse } from '@/api/materials'
import { resolveScanTargetWithResponse, type ScanTarget } from '@/composables/qrScanTarget'
import { isOwnPublicCode } from '@/utils/publicCodeFormat'
import { parseScanInput } from '@/utils/scanParser'

/** Was ein gescannter oder getippter Code ist. Ohne Nebenwirkungen: Navigation und Hinweise macht der Bildschirm. */
export type ScanResolveResult =
  | { kind: 'empty' }
  | { kind: 'qr'; code: string; target: ScanTarget; response: QrResolveResponse }
  | { kind: 'material_code'; lookup: LookupBatchByCodeResponse }
  /** Mehrere Chargen desselben Artikels tragen den Code: Artikel klar, Charge offen. */
  | { kind: 'material'; material: { id: string; name: string } }
  | { kind: 'material_code_ambiguous'; batchIds: string[] }
  | { kind: 'text'; text: string }

export async function resolveScanInput(raw: string, departmentId: string): Promise<ScanResolveResult> {
  const parsed = parseScanInput(raw)
  if (!parsed.raw) return { kind: 'empty' }
  const resolveCode = async (code: string): Promise<ScanResolveResult> => {
    const { target, response } = await resolveScanTargetWithResponse(code, departmentId)
    return { kind: 'qr', code, target, response }
  }
  if (parsed.type === 'qr' && isOwnPublicCode(parsed.raw)) return resolveCode(parsed.code)
  try {
    return { kind: 'material_code', lookup: await lookupMaterialByScanCode(departmentId, parsed.raw) }
  } catch (e) {
    const response = (e as { response?: { status?: number; data?: { batch_ids?: unknown; material?: { id: string; name: string } | null } } })?.response
    if (response?.status === 409) {
      if (response.data?.material) return { kind: 'material', material: response.data.material }
      const ids = response.data?.batch_ids
      return { kind: 'material_code_ambiguous', batchIds: Array.isArray(ids) ? ids.map(String) : [] }
    }
    if (response?.status === 404 || response?.status === 400) {
      // 18 Zeichen mit falschem Prüfzeichen: kein fremder Barcode im Bestand, also wohl ein Tippfehler (Hinweis der Auflösung).
      return parsed.type === 'qr' ? resolveCode(parsed.code) : { kind: 'text', text: parsed.raw }
    }
    throw e
  }
}
