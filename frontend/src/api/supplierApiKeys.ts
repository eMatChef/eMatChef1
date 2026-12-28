import apiClient from './apiClient'

export interface SupplierApiKey {
  id: string
  name: string
  active: boolean
  created_at: string
  last_used_at: string | null
}

const base = (companyId: string) => `/api/supplier-companies/${companyId}/api-keys`

export async function listSupplierApiKeys(companyId: string): Promise<SupplierApiKey[]> {
  const { data } = await apiClient.get<{ keys: SupplierApiKey[] }>(base(companyId))
  return data.keys
}

/** Der Schlüssel steht nur in dieser Antwort im Klartext. */
export async function createSupplierApiKey(companyId: string, name: string): Promise<{ key: string }> {
  const { data } = await apiClient.post<{ key: string }>(base(companyId), { name })
  return data
}

export async function revokeSupplierApiKey(companyId: string, keyId: string): Promise<SupplierApiKey[]> {
  const { data } = await apiClient.delete<{ keys: SupplierApiKey[] }>(`${base(companyId)}/${keyId}`)
  return data.keys
}
