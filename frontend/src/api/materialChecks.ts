import apiClient from './apiClient'

/** Stand einer Kiste oder physischen Kombo: letzte Kontrolle, und ob sie seit einer Rückgabe ungeprüft ist. */
export interface MaterialCheckState {
  material_item_id: string
  container_batch_id: string | null
  /** Artikel der Kiste; bei einer Kombo ein anderer als `material_item_id` */
  container_material_id: string | null
  /** Seriennummer oder Bezeichnung der Kiste */
  container_code: string | null
  checked_at: string | null
  occasion: 'issue' | 'return' | 'store' | 'inventory' | null
  result: 'complete' | 'deviations' | null
  checked_by: string | null
  activity_id: string | null
  activity_name: string | null
  inventory_task_id: string | null
  inventory_title: string | null
  unchecked_since: string | null
  returned_activity_id: string | null
  returned_activity_name: string | null
}

export async function getMaterialChecks(departmentId: string): Promise<MaterialCheckState[]> {
  const { data } = await apiClient.get<{ checks: MaterialCheckState[] }>('/api/material-checks', { params: { department_id: departmentId } })
  return data.checks
}
