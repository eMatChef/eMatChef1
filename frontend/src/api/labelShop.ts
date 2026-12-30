import { ref } from 'vue'
import apiClient from './apiClient'
import type { LabelTemplate } from '@/print/labelTemplates'

/** Etiketten von eMatChef: Bestellung im Shop und Ausführung im Etikettenservice, siehe knowledge/02_core/02. Beträge in Rappen. */
export interface LabelProduct {
  id: string
  name: string
  /** Vorlage beschrifteter Etiketten; null = vorgedruckt mit freien Codes */
  template: LabelTemplate | null
  size: string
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
  /** Leer bei beschrifteten Bestellungen mit mehreren Grössen */
  size: string
  /** Beschriftete Etiketten für bestehende Objekte */
  named: boolean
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
  /** «In Druck gegeben»; an wen, sieht nur der Etikettenservice */
  assigned_at: string | null
  printed_at: string | null
  shipped_at: string | null
  received_at: string | null
  paid_at: string | null
  cancelled_at: string | null
}

/** Obergrenze wie im Backend (LabelOrderService::MAX_COPIES) */
export const MAX_LABEL_COPIES = 10

export interface LabelServicePerson {
  id: string
  name: string
}

/** Mit der Freigabe «Nur zugewiesene Aufträge» fehlen Preise, Zahlung und `assigned_to`. */
export interface LabelServiceOrder extends LabelOrder {
  assigned_to?: LabelServicePerson | null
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
  /** Personen mit Freigabe; nur mit der vollen Freigabe gefüllt */
  people: LabelServicePerson[]
  /** null mit der Freigabe «Nur zugewiesene Aufträge» */
  service: LabelServiceState | null
}

export interface LabelServiceState {
  enabled: boolean
  note: string
  /** Noch nicht abgeschlossene Bestellungen */
  open_orders: number
  /** Positionen in allen Warenkörben */
  cart_items: number
}

export interface LabelShop {
  products: LabelProduct[]
  /** Gibt es beschriftete Etiketten im Angebot? */
  named: boolean
  orders: LabelOrder[]
  stock: { free: number; assigned: number; blocked: number }
  /** Vorschlag für die Lieferadresse */
  address: string
  /** false = Etikettenservice ausgeschaltet; bestehende Bestellungen laufen weiter */
  enabled: boolean
  /** Hinweis des Etikettenservice, solange er ausgeschaltet ist */
  note: string
}

export function formatCents(cents: number): string {
  return `CHF ${(cents / 100).toFixed(2)}`
}

/** Preis beschrifteter Etiketten nach Staffel, wie LabelProduct::pricePerPiece im Backend. */
export function pieceCents(product: LabelProduct, quantity: number): number {
  const tier = product.prices.filter((price) => price.quantity <= quantity).pop() ?? product.prices[0]
  return tier ? Math.round((quantity * tier.price_cents) / tier.quantity) : 0
}

const shopUrl = (departmentId: string) => `/api/departments/${encodeURIComponent(departmentId)}/label-shop`

export async function getLabelShop(departmentId: string): Promise<LabelShop> {
  const { data } = await apiClient.get<LabelShop>(shopUrl(departmentId))
  return data
}

export async function updateLabelOrder(departmentId: string, orderId: string, action: 'received' | 'cancel'): Promise<void> {
  await apiClient.post(`${shopUrl(departmentId)}/orders/${encodeURIComponent(orderId)}/${action}`)
}

export interface LabelOrderCode {
  /** Druckbild `XXXXXXXXX-XXXXXXXXX` */
  code: string
  status: 'free' | 'assigned' | 'blocked'
  /** Neuer Code, wenn dieser ein Fehldruck war */
  replaced_by: string | null
  /** Etiketten mit diesem Code */
  copies: number
  title: string | null
  detail: string | null
  material_id: string | null
  /** Heutige Menge der Charge; null bei Einzelstücken, Kisten und Lagerorten */
  qty: number | null
  pack_unit: string | null
  place: string | null
}

export interface LabelOrderCodes {
  codes: LabelOrderCode[]
  /** Treffer der Suche */
  total: number
  counts: Record<LabelOrderCode['status'], number>
  /** Freie Codes lassen sich zuordnen (ab dem Versand) */
  assignable: boolean
}

/** Codes einer Bestellung, seitenweise; ohne Department über den Etikettenservice. */
export async function getLabelOrderCodes(orderId: string, departmentId: string | undefined, q: string, offset: number): Promise<LabelOrderCodes> {
  const base = departmentId ? `${shopUrl(departmentId)}/orders/${encodeURIComponent(orderId)}` : orderUrl(orderId)
  const { data } = await apiClient.get<LabelOrderCodes>(`${base}/codes`, { params: { q: q.trim() || undefined, offset } })
  return data
}

export type LabelKind = 'crate' | 'device' | 'small' | 'storage'
/** Herkunft des aufgeklebten Etiketts; `unknown` ist Bestand von früher. */
export const LABEL_ORIGINS = ['none', 'unknown', 'self', 'ordered', 'delivered'] as const
export type LabelOrigin = (typeof LABEL_ORIGINS)[number]

export interface LabelObjectRef {
  entity_type: string
  entity_id: string
}

export interface LabelObject extends LabelObjectRef {
  kind: LabelKind
  title: string
  detail: string
  contents: string[]
  /** Bezeichnung der Charge oder Seriennummer, nur für die Auswahl */
  line: string
  category_id: string | null
  category: string | null
  address_id: string | null
  address: string | null
  rack_id: string | null
  rack: string | null
  slot: string | null
  origin: LabelOrigin
  public_code: string | null
  public_url: string | null
}

export interface LabelCartItem extends LabelObject {
  id: string
  product_id: string
  copies: number
}

/** Vorgedruckte Etiketten im Warenkorb; ohne Preis gibt es das Angebot nicht mehr, dann wird es nicht bestellt. */
export interface LabelCartBlank {
  id: string
  product_id: string
  name: string | null
  size: string | null
  quantity: number
  copies: number
  prices: { quantity: number; price_cents: number }[]
  price_cents: number | null
}

export interface LabelCart {
  items: LabelCartItem[]
  blanks: LabelCartBlank[]
  /** Angebotene Vorlagen */
  products: LabelProduct[]
  labels: number
  codes: number
  price_cents: number
  shipping_cents: number
  address: string
  enabled: boolean
}

/** Obergrenzen wie im Backend (LabelItemService) */
export const MAX_NAMED_COPIES = 20
export const MAX_NAMED_LABELS = 2000

export const labelObjectKey = (object: LabelObjectRef) => `${object.entity_type}:${object.entity_id}`

/** Etiketten im zuletzt geladenen Warenkorb; hält den Knopf bei der Materialliste aktuell. */
export const labelCartCount = ref({ departmentId: '', labels: 0 })

function counted(departmentId: string, cart: LabelCart): LabelCart {
  labelCartCount.value = { departmentId, labels: cart.labels + cart.blanks.reduce((sum, blank) => sum + blank.quantity, 0) }
  return cart
}

export async function getLabelObjects(departmentId: string): Promise<LabelObject[]> {
  const { data } = await apiClient.get<{ objects: LabelObject[] }>(`${shopUrl(departmentId)}/objects`)
  return data.objects
}

export async function setLabelOrigin(departmentId: string, items: LabelObjectRef[], origin: LabelOrigin): Promise<void> {
  await apiClient.post(`${shopUrl(departmentId)}/objects/origin`, { items, origin })
}

export async function getLabelCart(departmentId: string): Promise<LabelCart> {
  const { data } = await apiClient.get<LabelCart>(`${shopUrl(departmentId)}/cart`)
  return counted(departmentId, data)
}

export async function addToLabelCart(departmentId: string, items: (LabelObjectRef & { product_id: string; copies: number })[]): Promise<LabelCart> {
  const { data } = await apiClient.post<LabelCart>(`${shopUrl(departmentId)}/cart`, { items })
  return counted(departmentId, data)
}

export async function removeFromLabelCart(departmentId: string, ids?: string[]): Promise<LabelCart> {
  const { data } = await apiClient.delete<LabelCart>(`${shopUrl(departmentId)}/cart`, { data: { ids } })
  return counted(departmentId, data)
}

/** Druckdaten beschrifteter Bestellungen: nur Texte, Code und Anzahl. */
export interface NamedLabel {
  number: string
  copies: number
  public_code: string
  public_url: string
  template: LabelTemplate
  version: number
  size: string
  title: string
  detail: string
  contents: string[]
}

export async function getNamedLabels(ids: string[]): Promise<NamedLabel[]> {
  const { data } = await apiClient.post<{ labels: NamedLabel[] }>(`${serviceUrl}/orders/labels`, { ids })
  return data.labels
}

const serviceUrl = '/api/label-service'
const orderUrl = (id: string) => `${serviceUrl}/orders/${encodeURIComponent(id)}`

export async function getLabelService(params: { tab: LabelServiceTab; q?: string; unpaid?: 1; assigned?: 'me' | 'none'; offset?: number; limit?: number }): Promise<LabelService> {
  const { data } = await apiClient.get<LabelService>(serviceUrl, { params })
  return data
}

/** Zahl am Menüpunkt: neue, sonst zugewiesene Aufträge; der Etikettenservice hält sie beim Annehmen und Ablehnen aktuell. */
export const newLabelOrders = ref(0)

export async function countNewLabelOrders(): Promise<number> {
  const { data } = await apiClient.get<{ count: number }>(`${serviceUrl}/count`)
  return data.count
}

/** Nur Superadmin: aus = keine neuen Bestellungen. */
export async function setLabelServiceEnabled(enabled: boolean, note: string): Promise<LabelServiceState> {
  const { data } = await apiClient.put<LabelServiceState>(`${serviceUrl}/settings`, { enabled, note })
  return data
}

export async function saveLabelProduct(id: string | null, payload: Omit<LabelProduct, 'id' | 'size'> & { size?: string }): Promise<void> {
  if (id) await apiClient.put(`${serviceUrl}/products/${encodeURIComponent(id)}`, payload)
  else await apiClient.post(`${serviceUrl}/products`, payload)
}

/** Eine oder mehrere Bestellungen desselben Departments; alle oder keine. */
export async function runLabelOrderAction(ids: string[], action: 'accept' | 'printed' | 'ship', mixedAddresses = false): Promise<void> {
  await apiClient.post(`${serviceUrl}/orders/${action}`, { ids, mixed_addresses: mixedAddresses })
}

/** `null` nimmt die Zuweisung zurück. */
export async function assignLabelOrders(ids: string[], userId: string | null): Promise<void> {
  await apiClient.post(`${serviceUrl}/orders/assign`, { ids, user_id: userId })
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
