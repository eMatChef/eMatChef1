import apiClient from './apiClient'
import type { LabelCart } from './labelShop'

/** Ein Warenkorb für den ganzen Shop, siehe knowledge/02_core/02. Preise und Mengen rechnet immer der Server. Beträge in Rappen. */
export interface ShopCartOffer {
  id: string
  offer_id: string
  title: string | null
  quantity: number
  available: number
  price_cents: number | null
  pickup_place: string | null
  path: string | null
  /** `gone` nicht mehr verfügbar, `less` weniger als gewünscht: zählt nicht zum Total und wird nicht gesendet */
  problem: 'gone' | 'less' | null
}

/** Weiterverkauf eines Anlasses */
export interface ShopCartShop {
  id: string
  name: string | null
  closes_at: string | null
  items: ShopCartOffer[]
  total_cents: number
}

export interface ShopCartArticle {
  id: string
  article_id: string
  title: string
  sku: string | null
  quantity: number
  /** null = Preis auf Anfrage */
  price_cents: number | null
  problem: 'gone' | null
}

/** Artikel einer Lieferantenfirma: Der Checkout schickt ihr eine Bestellanfrage. */
export interface ShopCartSupplier {
  id: string
  name: string
  /** false = weder Person noch Adresse hinterlegt: Eine Anfrage käme nicht an. */
  reachable: boolean
  items: ShopCartArticle[]
  total_cents: number
  /** Mindestens ein Artikel ohne Preis */
  open_prices: boolean
}

export interface ShopCart {
  /** null ohne Department */
  labels: LabelCart | null
  shops: ShopCartShop[]
  suppliers: ShopCartSupplier[]
}

export interface ShopContact {
  name: string
  email: string
  phone: string
  address: string
  /** Bemerkung an die Lieferanten */
  note: string
}

/** `expected`: je Anbieter (`labels`, Anlass oder `supplier:` und Firma) das angezeigte Total; was fehlt, wird nicht gesendet. */
export interface ShopCheckout {
  key: string
  contact: ShopContact
  expected: Record<string, number>
}

export interface ShopCheckoutResult {
  provider: string
  ok: boolean
  message: string | null
  /** Nummern der Etikettenbestellungen oder der Bestellanfrage */
  numbers: string[]
  /** Reservierte Angebote */
  offers: string[]
}

export type ShopCartInput = { kind: 'label'; ref_id: string; quantity: number; copies: number } | { kind: 'offer' | 'article'; ref_id: string; quantity: number }

/** Position im Browser; Namen nur, falls das Angebot verschwindet. */
export interface BrowserCartItem {
  shop_id: string
  shop_name: string
  offer_id: string
  title: string
  quantity: number
}

const cartUrl = (departmentId: string) => `/api/departments/${encodeURIComponent(departmentId)}/shop-cart`
const browserUrl = (member: boolean) => (member ? '/api/ga-shop' : '/api/public/ga-shop')
const lines = (items: BrowserCartItem[]) => items.map(({ shop_id, offer_id, quantity }) => ({ shop_id, offer_id, quantity }))

export async function getShopCart(departmentId: string): Promise<ShopCart> {
  return (await apiClient.get<ShopCart>(cartUrl(departmentId))).data
}

export async function putShopCart(departmentId: string, items: ShopCartInput[]): Promise<ShopCart> {
  return (await apiClient.post<ShopCart>(cartUrl(departmentId), { items })).data
}

export async function removeFromShopCart(departmentId: string, ids: string[]): Promise<ShopCart> {
  return (await apiClient.delete<ShopCart>(cartUrl(departmentId), { data: { ids } })).data
}

export async function checkoutShopCart(departmentId: string, checkout: ShopCheckout): Promise<ShopCart & { results: ShopCheckoutResult[] }> {
  return (await apiClient.post<ShopCart & { results: ShopCheckoutResult[] }>(`${cartUrl(departmentId)}/checkout`, checkout)).data
}

export async function getBrowserCart(items: BrowserCartItem[], member: boolean): Promise<ShopCartShop[]> {
  return (await apiClient.post<{ shops: ShopCartShop[] }>(`${browserUrl(member)}/cart`, { items: lines(items) })).data.shops
}

export async function checkoutBrowserCart(items: BrowserCartItem[], checkout: ShopCheckout, member: boolean): Promise<ShopCheckoutResult[]> {
  return (await apiClient.post<{ results: ShopCheckoutResult[] }>(`${browserUrl(member)}/checkout`, { ...checkout, items: lines(items) })).data.results
}
