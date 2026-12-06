import apiClient from './apiClient'

export type GaClosureChecklistItem = {
  id: 'material_on_hand' | 'loan_on_hand' | 'open_orders' | 'open_sales' | 'open_einsaetze'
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

export const GA_EXPORT_MODULES = ['material', 'tasks', 'procurement', 'wishes', 'costs', 'movements', 'places', 'tours', 'inquiries', 'helpers'] as const
export type GaExportModule = (typeof GA_EXPORT_MODULES)[number]

/** Aktueller Stand eines Moduls als CSV-Download. */
export async function downloadGaExport(departmentId: string, module: GaExportModule): Promise<void> {
  const response = await apiClient.get<Blob>(`${base(departmentId)}/export/${module}`, { responseType: 'blob' })
  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = `${module}-${new Date().toISOString().slice(0, 10)}.csv`
  link.click()
  URL.revokeObjectURL(url)
}

function saveBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}

/** Abschlussbericht bzw. Zwischenstand als PDF (Kurz- oder Vollform); nur für die Freigabestellen. */
export async function downloadGaReport(departmentId: string, variant: 'short' | 'full', interim: boolean, watermark = true): Promise<void> {
  const response = await apiClient.get<Blob>(`${base(departmentId)}/report/${variant}`, { params: { interim: interim ? 1 : 0, watermark: watermark ? 1 : 0 }, responseType: 'blob' })
  saveBlob(response.data, `${interim ? 'zwischenstand' : 'abschlussbericht'}-${variant === 'full' ? 'voll' : 'kurz'}.pdf`)
}

/** Ein einzelner Auftrag als PDF. */
export async function downloadGaOrderPdf(departmentId: string, groupId: string, name: string): Promise<void> {
  const response = await apiClient.get<Blob>(`/api/departments/${departmentId}/grossanlass/groups/${groupId}/pdf`, { responseType: 'blob' })
  saveBlob(response.data, `${name.replace(/[^\w.-]+/g, '-') || 'auftrag'}.pdf`)
}

export type GaReportFile = { id: string; kind: string; scope: 'abschluss' | 'zwischenstand' | 'auftraege'; group_id: string | null; version: number; filename: string; bytes: number; created_at: string }

/** Abgelegte Berichtsversionen (neueste zuerst). */
export async function listGaReportFiles(departmentId: string): Promise<GaReportFile[]> {
  return (await apiClient.get<GaReportFile[]>(`${base(departmentId)}/reports`)).data
}

export async function downloadGaReportFile(departmentId: string, file: GaReportFile): Promise<void> {
  const response = await apiClient.get<Blob>(`${base(departmentId)}/reports/${file.id}/file`, { responseType: 'blob' })
  saveBlob(response.data, file.filename)
}

export async function deleteGaReportFile(departmentId: string, id: string): Promise<void> {
  await apiClient.delete(`${base(departmentId)}/reports/${id}`)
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
