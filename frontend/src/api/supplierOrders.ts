import apiClient from './apiClient'

export interface SupplierOrderLine {
  catalog_item_id: string
  name: string
  sku: string | null
  quantity: number
  /** Preis im Katalog bei der Anfrage; null = Preis auf Anfrage */
  asked_cents: number | null
  /** Preis der Firma */
  price_cents: number | null
}

/** Bestellanfrage an eine Lieferantenfirma, siehe knowledge/02_core/02. Beträge in Rappen. */
export interface SupplierOrder {
  id: string
  number: string
  /** `offered`: Die Firma hat Preis oder Lieferkosten geändert, das Department muss annehmen. */
  status: 'requested' | 'offered' | 'confirmed' | 'declined' | 'cancelled'
  company_name: string | null
  department_name: string | null
  lines: SupplierOrderLine[]
  shipping_cents: number
  total_cents: number
  contact: { name: string; email: string; phone: string; address: string }
  note: string | null
  reply: string | null
  delivery_id: string | null
  delivery_status: 'draft' | 'submitted' | 'imported' | 'cancelled' | null
  created_at: string
}

const departmentUrl = (id: string) => `/api/departments/${encodeURIComponent(id)}/supplier-orders`
const companyUrl = (id: string) => `/api/supplier-companies/${encodeURIComponent(id)}/orders`

export const getDepartmentOrders = async (departmentId: string) => (await apiClient.get<{ orders: SupplierOrder[] }>(departmentUrl(departmentId))).data.orders
/** `totalCents` ist das angezeigte Total: Weicht es ab, lehnt der Server ab. */
export const acceptOrder = async (departmentId: string, id: string, totalCents: number) => (await apiClient.post<{ orders: SupplierOrder[] }>(`${departmentUrl(departmentId)}/${id}/accept`, { total_cents: totalCents })).data.orders
export const cancelOrder = async (departmentId: string, id: string) => (await apiClient.post<{ orders: SupplierOrder[] }>(`${departmentUrl(departmentId)}/${id}/cancel`)).data.orders

export const getCompanyOrders = async (companyId: string) => (await apiClient.get<{ orders: SupplierOrder[] }>(companyUrl(companyId))).data.orders
export const confirmOrder = async (companyId: string, id: string, answer: { prices: number[]; shipping_cents: number; reply: string }) => (await apiClient.post<{ orders: SupplierOrder[] }>(`${companyUrl(companyId)}/${id}/confirm`, answer)).data.orders
export const declineOrder = async (companyId: string, id: string, reply: string) => (await apiClient.post<{ orders: SupplierOrder[] }>(`${companyUrl(companyId)}/${id}/decline`, { reply })).data.orders
