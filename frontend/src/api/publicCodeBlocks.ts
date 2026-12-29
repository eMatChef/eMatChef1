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

export async function releasePublicCodeBlock(id: string): Promise<void> {
  await apiClient.post(`/api/admin/public-code-blocks/${encodeURIComponent(id)}/release`)
}
