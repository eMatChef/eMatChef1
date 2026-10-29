import apiClient from './apiClient'

export type GaClosureChecklistItem = {
  id: 'material_on_hand' | 'loan_on_hand' | 'open_orders' | 'open_einsaetze'
  count: number
  units: number | null
  open: boolean
  /** `true`: lässt sich im Abschluss selbst beheben (Restbestand übergeben). */
  resolvable: boolean
}

export type GaClosureStatus = {
  archived: boolean
  archived_at: string | null
  archive_reason: string | null
  checklist: GaClosureChecklistItem[]
  /** Noch nicht geprüfte Punkte (Verkäufe, Zahlungen). */
  not_checked: string[]
  open_count: number
  approvals: Record<string, { user_id: string; approved_at: string }>
  missing_approvals: string[]
  my_approval_role: 'mw' | 'dc' | 'lw' | null
  can_close: boolean
}

const base = (departmentId: string) => `/api/departments/${departmentId}/grossanlass/closure`

export async function getGaClosure(departmentId: string): Promise<GaClosureStatus> {
  return (await apiClient.get<GaClosureStatus>(base(departmentId))).data
}

export async function approveGaClosure(departmentId: string): Promise<GaClosureStatus> {
  return (await apiClient.post<GaClosureStatus>(`${base(departmentId)}/approve`)).data
}

export async function withdrawGaClosureApproval(departmentId: string): Promise<GaClosureStatus> {
  return (await apiClient.delete<GaClosureStatus>(`${base(departmentId)}/approve`)).data
}

export async function handOverGaStock(departmentId: string): Promise<{ handed_over: number; units: number }> {
  return (await apiClient.post<{ handed_over: number; units: number }>(`${base(departmentId)}/hand-over`)).data
}

export async function archiveGaEvent(departmentId: string, reason: string): Promise<GaClosureStatus> {
  return (await apiClient.post<GaClosureStatus>(`${base(departmentId)}/archive`, { reason })).data
}
