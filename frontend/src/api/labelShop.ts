import { ref } from 'vue'
import apiClient from './apiClient'
import type { BlankLabelSize } from './publicCodeBlocks'

/** Etiketten von eMatChef: Bestellung im Shop und Ausführung im Etikettenservice, siehe knowledge/02_core/02. Beträge in Rappen. */
export interface LabelProduct {
  id: string
  name: string
  size: BlankLabelSize
  prices: { quantity: number; price_cents: number }[]
  shipping_cents: number
  active: boolean
}

export type LabelOrderStatus = 'submitted' | 'accepted' | 'shipped' | 'received' | 'cancelled'

export interface LabelOrder {
  id: string
  /** Bestellnummer, auch in den Mails */
  number: string
  product_name: string
  size: BlankLabelSize
  /** Etiketten insgesamt; je `copies` tragen denselben Code */
  quantity: number
  copies: number
  codes: number
  price_cents: number
  shipping_cents: number
  address: string
  status: LabelOrderStatus
  created_at: string
  accepted_at: string | null
  printed_at: string | null
  shipped_at: string | null
  received_at: string | null
  paid_at: string | null
  cancelled_at: string | null
}

/** Obergrenze wie im Backend (LabelOrderService::MAX_COPIES) */
export const MAX_LABEL_COPIES = 10

export interface LabelServiceOrder extends LabelOrder {
  /** Codes: frei bzw. frei und noch nicht gedruckt; 0 vor dem Annehmen */
  free: number
  unprinted: number
}

export const LABEL_SERVICE_TABS = ['new', 'print', 'ship', 'shipped', 'done'] as const
export type LabelServiceTab = (typeof LABEL_SERVICE_TABS)[number]

export interface LabelServiceGroup {
  department_id: string
  department_name: string | null
  /** Summe der Etiketten */
  labels: number
  orders: LabelServiceOrder[]
}

export interface LabelService {
  groups: LabelServiceGroup[]
  /** Anzahl je Reiter; mit Suche die Treffer */
  counts: Record<LabelServiceTab, number>
  more: boolean
  products: LabelProduct[]
}

export interface LabelShop {
  products: LabelProduct[]
  orders: LabelOrder[]
  stock: { free: number; assigned: number; blocked: number }
  /** Vorschlag für die Lieferadresse */
  address: string
}

export function formatCents(cents: number): string {
  return `CHF ${(cents / 100).toFixed(2)}`
}

const shopUrl = (departmentId: string) => `/api/departments/${encodeURIComponent(departmentId)}/label-shop`

export async function getLabelShop(departmentId: string): Promise<LabelShop> {
  const { data } = await apiClient.get<LabelShop>(shopUrl(departmentId))
  return data
}

/** `total_cents` ist der angezeigte Gesamtpreis; hat er sich geändert, lehnt der Server ab. */
export async function orderLabels(
  departmentId: string,
  payload: { product_id: string; quantity: number; copies: number; address: string; total_cents: number },
): Promise<void> {
  await apiClient.post(`${shopUrl(departmentId)}/orders`, payload)
}

export async function updateLabelOrder(departmentId: string, orderId: string, action: 'received' | 'cancel'): Promise<void> {
  await apiClient.post(`${shopUrl(departmentId)}/orders/${encodeURIComponent(orderId)}/${action}`)
}

const serviceUrl = '/api/label-service'
const orderUrl = (id: string) => `${serviceUrl}/orders/${encodeURIComponent(id)}`

export async function getLabelService(params: { tab: LabelServiceTab; q?: string; unpaid?: 1; offset?: number; limit?: number }): Promise<LabelService> {
  const { data } = await apiClient.get<LabelService>(serviceUrl, { params })
  return data
}

/** Zahl am Menüpunkt; der Etikettenservice hält sie beim Annehmen und Ablehnen aktuell. */
export const newLabelOrders = ref(0)

export async function countNewLabelOrders(): Promise<number> {
  const { data } = await apiClient.get<{ submitted: number }>(`${serviceUrl}/count`)
  return data.submitted
}

export async function saveLabelProduct(id: string | null, payload: Omit<LabelProduct, 'id'>): Promise<void> {
  if (id) await apiClient.put(`${serviceUrl}/products/${encodeURIComponent(id)}`, payload)
  else await apiClient.post(`${serviceUrl}/products`, payload)
}

/** Eine oder mehrere Bestellungen desselben Departments; alle oder keine. */
export async function runLabelOrderAction(ids: string[], action: 'accept' | 'printed' | 'ship', mixedAddresses = false): Promise<void> {
  await apiClient.post(`${serviceUrl}/orders/${action}`, { ids, mixed_addresses: mixedAddresses })
}

export async function cancelLabelOrder(id: string): Promise<void> {
  await apiClient.post(`${orderUrl(id)}/cancel`)
}

export async function setLabelOrderPaid(id: string, paid: boolean): Promise<void> {
  await apiClient.post(`${orderUrl(id)}/paid`, { paid })
}

export async function printLabelOrders(ids: string[], reprint: boolean): Promise<Blob> {
  const { data } = await apiClient.post<Blob>(`${serviceUrl}/orders/print`, { ids, reprint }, { responseType: 'blob', timeout: 120_000 })
  return data
}

export async function replaceMisprintedOrderCode(id: string, code: string): Promise<void> {
  await apiClient.post(`${orderUrl(id)}/misprint`, { code })
}
