import type { QrResolveResponse } from '@/api/qr'
import { lookupMaterialByScanCode, type LookupBatchByCodeResponse } from '@/api/materials'
import { resolveScanTargetWithResponse, type ScanTarget } from '@/composables/qrScanTarget'
import { parseScanInput } from '@/utils/scanParser'

/** Was ein gescannter oder getippter Code ist. Ohne Nebenwirkungen: Navigation und Hinweise macht der Bildschirm. */
export type ScanResolveResult =
  | { kind: 'empty' }
  | { kind: 'qr'; code: string; target: ScanTarget; response: QrResolveResponse }
  | { kind: 'material_code'; lookup: LookupBatchByCodeResponse }
  | { kind: 'material_code_ambiguous'; batchIds: string[] }
  | { kind: 'text'; text: string }

export async function resolveScanInput(raw: string, departmentId: string): Promise<ScanResolveResult> {
  const parsed = parseScanInput(raw)
  if (!parsed.raw) return { kind: 'empty' }
  if (parsed.type === 'qr') {
    const { target, response } = await resolveScanTargetWithResponse(parsed.code, departmentId)
    return { kind: 'qr', code: parsed.code, target, response }
  }
  try {
    return { kind: 'material_code', lookup: await lookupMaterialByScanCode(departmentId, parsed.raw) }
  } catch (e) {
    const response = (e as { response?: { status?: number; data?: { batch_ids?: unknown } } })?.response
    if (response?.status === 409) {
      const ids = response.data?.batch_ids
      return { kind: 'material_code_ambiguous', batchIds: Array.isArray(ids) ? ids.map(String) : [] }
    }
    if (response?.status === 404 || response?.status === 400) return { kind: 'text', text: parsed.raw }
    throw e
  }
}
