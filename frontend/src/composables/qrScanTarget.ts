import { resolveQr, type QrResolveResponse, type QrType } from '@/api/qr'
import type { PublicLookupActivityResponse, PublicLookupBatchResponse } from '@/api/public/publicLookup'

/**
 * Ergebnis der zentralen Auflösung für Scan-Abläufe innerhalb eines Departments (angemeldet, interne Ansicht).
 * Fremde Departments und Codes ohne Zugriff zählen wie «nicht gefunden»: kein Hinweis auf die Existenz.
 */
export type ScanTarget =
  | { kind: 'batch'; lookup: PublicLookupBatchResponse }
  | { kind: 'activity'; lookup: PublicLookupActivityResponse }
  | { kind: 'storage'; level: 'l' | 'r' | 's'; data: Record<string, unknown> }
  | { kind: 'ga_pack'; packId: string }
  | { kind: 'ga_place'; placeId: string }
  | { kind: 'other'; type: QrType }
  | { kind: 'none'; reason: 'invalid' | 'unknown' | 'revoked' | 'inactive' | 'rate_limited' | 'foreign'; response: QrResolveResponse }

const STORAGE_LEVEL: Partial<Record<QrType, 'l' | 'r' | 's'>> = {
  storage_address: 'l',
  storage_rack: 'r',
  storage_slot: 's',
}

/** Wie die öffentlichen Seiten: Angaben des Objekts plus Department im Format der bisherigen Lookup-Antworten. */
function legacyShape(response: QrResolveResponse): Record<string, unknown> {
  return {
    code: response.code,
    entity_type: response.type,
    department: response.department,
    ...(response.data ?? {}),
  }
}

export function toScanTarget(response: QrResolveResponse, departmentId: string): ScanTarget {
  if (response.state !== 'ok') {
    const reason = response.state === 'invalid' || response.state === 'unknown' || response.state === 'revoked' || response.state === 'inactive' || response.state === 'rate_limited' ? response.state : 'unknown'
    return { kind: 'none', reason, response }
  }
  if (response.view !== 'internal' || response.department?.id !== departmentId || !response.type) {
    return { kind: 'none', reason: 'foreign', response }
  }
  const data = response.data ?? {}
  switch (response.type) {
    case 'batch':
      return { kind: 'batch', lookup: legacyShape(response) as unknown as PublicLookupBatchResponse }
    case 'activity':
      return { kind: 'activity', lookup: legacyShape(response) as unknown as PublicLookupActivityResponse }
    case 'storage_address':
    case 'storage_rack':
    case 'storage_slot':
      return { kind: 'storage', level: STORAGE_LEVEL[response.type]!, data }
    case 'ga_pack':
      return { kind: 'ga_pack', packId: String(data.pack_id ?? '') }
    case 'ga_place':
      return { kind: 'ga_place', placeId: String(data.place_id ?? '') }
    default:
      return { kind: 'other', type: response.type }
  }
}

export async function resolveScanTarget(code: string, departmentId: string): Promise<ScanTarget> {
  return toScanTarget(await resolveQr(code), departmentId)
}

/** Wie resolveScanTarget, liefert zusätzlich die rohe Antwort (z. B. für qrInternalTarget). */
export async function resolveScanTargetWithResponse(
  code: string,
  departmentId: string,
): Promise<{ target: ScanTarget; response: QrResolveResponse }> {
  const response = await resolveQr(code)
  return { target: toScanTarget(response, departmentId), response }
}
