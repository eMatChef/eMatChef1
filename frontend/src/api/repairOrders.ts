import apiClient from './apiClient'

export type RepairOrderStatus =
  | 'draft'
  | 'submitted'
  | 'received'
  | 'in_progress'
  | 'quote_needed'
  | 'shipped'
  | 'completed'
  | 'cancelled'

export type RepairOrderDeliveryMethod = 'shipping' | 'dropoff'

export interface RepairOrderTicket {
  id: string
  title: string
  strategy: string
  status: string
  phase: string | null
  estimated_cost: string | null
  actual_cost: string | null
  material_item: { id: string; name: string }
  serial_number: string | null
  combo_parts?: { name: string; serial_number: string | null; qty: number }[]
}

export interface RepairOrder {
  id: string
  status: RepairOrderStatus
  allowed_transitions: RepairOrderStatus[]
  department: { id: string; name: string }
  supplier_company: { id: string; name: string } | null
  contact: { name: string; email: string | null } | null
  delivery_method: RepairOrderDeliveryMethod | null
  return_address: string | null
  cost_cap: string | null
  note: string | null
  estimated_total: string | null
  final_amount: string | null
  invoice: { url: string | null; original_filename: string | null; uploaded_at: string | null } | null
  submitted_at: string | null
  completed_at: string | null
  created_at: string
  updated_at: string
  tickets: RepairOrderTicket[]
}

export interface RepairOrderDraftPayload {
  supplier_company_id?: string | null
  ticket_ids?: string[]
  delivery_method?: RepairOrderDeliveryMethod | null
  return_address?: string | null
  cost_cap?: string | number | null
  note?: string | null
}

type OrderResponse = { repair_order: RepairOrder }

// Verein (Werkstatt)
export async function listDepartmentRepairOrders(departmentId: string): Promise<RepairOrder[]> {
  const { data } = await apiClient.get<{ repair_orders: RepairOrder[] }>(`/api/departments/${departmentId}/repair-orders`)
  return data.repair_orders
}

export async function createDepartmentRepairOrder(departmentId: string, payload: RepairOrderDraftPayload): Promise<RepairOrder> {
  const { data } = await apiClient.post<OrderResponse>(`/api/departments/${departmentId}/repair-orders`, payload)
  return data.repair_order
}

export async function updateDepartmentRepairOrder(
  departmentId: string,
  orderId: string,
  payload: RepairOrderDraftPayload,
): Promise<RepairOrder> {
  const { data } = await apiClient.patch<OrderResponse>(`/api/departments/${departmentId}/repair-orders/${orderId}`, payload)
  return data.repair_order
}

export async function transitionDepartmentRepairOrder(
  departmentId: string,
  orderId: string,
  status: RepairOrderStatus,
): Promise<RepairOrder> {
  const { data } = await apiClient.post<OrderResponse>(
    `/api/departments/${departmentId}/repair-orders/${orderId}/transition`,
    { status },
  )
  return data.repair_order
}

// Firmenportal
export async function listSupplierRepairOrders(companyId: string): Promise<RepairOrder[]> {
  const { data } = await apiClient.get<{ repair_orders: RepairOrder[] }>(`/api/supplier-companies/${companyId}/repair-orders`)
  return data.repair_orders
}

export async function updateSupplierRepairOrder(
  companyId: string,
  orderId: string,
  payload: { estimated_total?: string | number | null; final_amount?: string | number | null },
): Promise<RepairOrder> {
  const { data } = await apiClient.patch<OrderResponse>(`/api/supplier-companies/${companyId}/repair-orders/${orderId}`, payload)
  return data.repair_order
}

export async function transitionSupplierRepairOrder(
  companyId: string,
  orderId: string,
  status: RepairOrderStatus,
  finalAmount?: string | number | null,
): Promise<RepairOrder> {
  const { data } = await apiClient.post<OrderResponse>(
    `/api/supplier-companies/${companyId}/repair-orders/${orderId}/transition`,
    finalAmount === undefined ? { status } : { status, final_amount: finalAmount },
  )
  return data.repair_order
}

export async function uploadSupplierRepairOrderInvoice(companyId: string, orderId: string, file: File): Promise<RepairOrder> {
  const form = new FormData()
  form.append('invoice', file)
  const { data } = await apiClient.post<OrderResponse>(
    `/api/supplier-companies/${companyId}/repair-orders/${orderId}/invoice`,
    form,
  )
  return data.repair_order
}
