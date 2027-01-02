import apiClient from './apiClient'

export type ListPrintSource = 'material' | 'activity' | 'workshop'

export interface ResolvedListPrintItem {
  source_id: string
  entity_type: string
  entity_id: string
  label: string
  public_code?: string | null
  public_url: string
  can_label: boolean
  can_sheet: boolean
  entity?: string
}

export async function resolveListPrintItems(
  departmentId: string,
  source: ListPrintSource,
  ids: string[],
): Promise<ResolvedListPrintItem[]> {
  const { data } = await apiClient.post<{ items: ResolvedListPrintItem[] }>(
    '/api/tasks/print-cart/list-resolve',
    { department_id: departmentId, source, ids },
  )
  return data.items ?? []
}