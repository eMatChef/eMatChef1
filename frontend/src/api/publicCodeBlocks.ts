import apiClient from './apiClient'

/** Vorab reservierte Etikettencodes eines Departments, siehe knowledge/02_core/02. */
export interface PublicCodeBlock {
  id: string
  department_id: string
  department_name: string | null
  label: string
  quantity: number
  created_at: string
  released_at: string | null
  free: number
  /** Frei und noch nicht gedruckt */
  unprinted: number
  assigned: number
  blocked: number
}

export async function getPublicCodeBlocks(): Promise<PublicCodeBlock[]> {
  const response = await apiClient.get<PublicCodeBlock[]>('/api/admin/public-code-blocks')
  return response.data
}

export async function reservePublicCodeBlock(payload: { department_id: string; label: string; quantity: number }): Promise<void> {
  await apiClient.post('/api/admin/public-code-blocks', payload)
}

export const BLANK_LABEL_SIZES = ['50x25', '76x25'] as const
/** Etiketten je PDF, wie im Backend; der nächste Klick druckt die folgenden. */
export const LABEL_PRINT_BATCH = 250
export type BlankLabelSize = (typeof BLANK_LABEL_SIZES)[number]

/** PDF mit einer Etikette pro Seite; die Codes gelten danach als gedruckt. `reprint` beginnt bewusst wieder mit allen freien. */
export async function printPublicCodeBlock(id: string, payload: { size: BlankLabelSize; reprint: boolean }): Promise<Blob> {
  const { data } = await apiClient.post<Blob>(`/api/admin/public-code-blocks/${encodeURIComponent(id)}/print`, payload, { responseType: 'blob', timeout: 120_000 })
  return data
}

export function saveLabelPdf(pdf: Blob, id: string): void {
  const url = URL.createObjectURL(pdf)
  const link = document.createElement('a')
  link.href = url
  link.download = `etiketten-${id}.pdf`
  link.click()
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

/** Fehldruck sperren; der Block erhält dafür einen neuen, noch nicht gedruckten Code. */
export async function replaceMisprintedCode(id: string, code: string): Promise<void> {
  await apiClient.post(`/api/admin/public-code-blocks/${encodeURIComponent(id)}/misprint`, { code })
}

export async function releasePublicCodeBlock(id: string): Promise<void> {
  await apiClient.post(`/api/admin/public-code-blocks/${encodeURIComponent(id)}/release`)
}

/** Freie Etiketten, die sich sofort zuordnen lassen (nur freigegebene Blöcke). Ohne Recht oder bei Fehlern 0. */
export async function countFreeLabels(departmentId: string): Promise<number> {
  try {
    const { data } = await apiClient.get<PublicCodeBlock[]>(`/api/departments/${encodeURIComponent(departmentId)}/public-code-blocks`)
    return data.reduce((sum, block) => sum + (block.released_at ? block.free : 0), 0)
  } catch {
    return 0
  }
}

export async function assignLabelToBatch(
  departmentId: string,
  payload: { code: string; batch_id: string; replace_existing?: boolean },
): Promise<void> {
  await apiClient.post(`/api/departments/${encodeURIComponent(departmentId)}/public-code-blocks/assign`, payload)
}
