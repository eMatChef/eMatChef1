import type { QrResolveResponse } from '@/api/qr'
import { PUBLIC_CODE_ALPHABET } from '@/utils/publicCodeFormat'

/** Pfad eines gedruckten Codes: `/{CODE}` mit 18 Zeichen, auch im Druckbild `XXXXXXXXX-XXXXXXXXX`. */
const CODE_PATH_RE = new RegExp(`^/[${PUBLIC_CODE_ALPHABET}]{9}-?[${PUBLIC_CODE_ALPHABET}]{9}/?$`, 'i')

export function isQrCodePath(pathname: string): boolean {
  return CODE_PATH_RE.test(pathname)
}

/** Vue-Router-Muster für die Code-Route (gleiches Alphabet, Gross-/Kleinschreibung egal). */
export const QR_CODE_ROUTE_PATTERN = `/:code([${PUBLIC_CODE_ALPHABET}${PUBLIC_CODE_ALPHABET.toLowerCase()}]{9}-?[${PUBLIC_CODE_ALPHABET}${PUBLIC_CODE_ALPHABET.toLowerCase()}]{9})`

export type QrInternalTarget =
  | { kind: 'material'; departmentId: string; materialId: string; batchId: string | null }
  | { kind: 'ga_charge'; departmentId: string; commitmentId: string }
  | { kind: 'activity'; departmentId: string; activityId: string }
  | { kind: 'workshop'; departmentId: string; ticketId: string }

/**
 * Interne Zielseite eines aufgelösten Codes (angemeldet, Zugriff aufs Department). null = keine eigene Seite:
 * die Auflösung zeigt dann nur die Angaben (Lagerorte nutzt der Scanner im Ablauf, GA-Objekte öffnet die GA-Oberfläche).
 */
export function qrInternalTarget(result: QrResolveResponse): QrInternalTarget | null {
  const departmentId = result.department?.id
  const data = result.data ?? {}
  if (result.state !== 'ok' || result.view !== 'internal' || !departmentId) return null
  switch (result.type) {
    case 'material':
    case 'batch':
      if (data.commitment_id) return { kind: 'ga_charge', departmentId, commitmentId: String(data.commitment_id) }
      return data.material_id
        ? { kind: 'material', departmentId, materialId: String(data.material_id), batchId: data.batch_id ? String(data.batch_id) : null }
        : null
    case 'activity':
      return data.activity_id ? { kind: 'activity', departmentId, activityId: String(data.activity_id) } : null
    case 'workshop':
      return data.workshop_ticket_id ? { kind: 'workshop', departmentId, ticketId: String(data.workshop_ticket_id) } : null
    default:
      return null
  }
}
