import apiClient from '@/api/apiClient'

/** Antwort der zentralen QR-Auflösung (`GET /api/qr/{code}`), siehe knowledge/02_core/02. */
export type QrState = 'ok' | 'invalid' | 'unknown' | 'reserved' | 'revoked' | 'inactive' | 'rate_limited'
export type QrView = 'external' | 'internal' | 'login_required'
export type QrType =
  | 'material'
  | 'batch'
  | 'activity'
  | 'workshop'
  | 'storage_address'
  | 'storage_rack'
  | 'storage_slot'
  | 'ga_place'
  | 'ga_pack'
  | 'ga_user_card'
  | 'offer'

export interface QrSuggestion {
  code: string
  type: QrType
}

export interface QrResolveResponse {
  state: QrState
  code?: string
  message?: string
  type?: QrType
  view?: QrView
  /** Bei `reserved` nur für Personen, die den Code zuordnen dürfen. */
  department?: { id: string; name: string }
  data?: Record<string, unknown>
  redirected_from?: string
  faulty_block?: 1 | 2
  /** Nur für angemeldete Benutzer; nur Codes aus ihren Departments. */
  suggestions?: QrSuggestion[]
}

/** Löst einen Code auf; auch Fehlerzustände (404/410/422/429) kommen als Antwort, nicht als Ausnahme. */
export async function resolveQr(code: string): Promise<QrResolveResponse> {
  const response = await apiClient.get<QrResolveResponse>(`/api/qr/${encodeURIComponent(code)}`, {
    validateStatus: () => true,
  })
  if (response.status === 429) return { state: 'rate_limited', message: response.data?.message }
  return response.data
}
