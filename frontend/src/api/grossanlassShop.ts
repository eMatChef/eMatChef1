import apiClient from './apiClient'

export type GaOfferStatus = 'draft' | 'published' | 'closed'
export type GaOfferCondition = 'new' | 'good' | 'used'
export type GaOfferVisibility = 'organisation' | 'ematchef' | 'public'

export type GaOffer = {
  id: string
  title: string
  description: string
  price_chf: number
  quantity: number
  reserved: number
  condition: GaOfferCondition
  pickup_place: string
  commitment_id: string | null
  visibility: GaOfferVisibility
  status: GaOfferStatus
  available_until: string | null
  public_code: string | null
}

export type GaOfferWrite = Partial<Pick<GaOffer, 'title' | 'description' | 'price_chf' | 'quantity' | 'condition' | 'pickup_place' | 'visibility'>> & { commitment_id?: string | null; available_until?: string | null }

export type GaReservation = {
  id: string
  quantity: number
  buyer_name: string
  buyer_email: string
  buyer_phone: string
  buyer_address: string
  status: 'reserved' | 'confirmed' | 'rejected' | 'expired' | 'handed_over'
  expires_at: string
  created_at: string
}

export type PublicShop = {
  open: boolean
  shop_name: string | null
  closes_at: string | null
  preview?: boolean
  live?: boolean
  offers: PublicShopOffer[]
}

export type PublicShopOffer = { id: string; title: string; description: string; price_chf: number; condition: GaOfferCondition; pickup_place: string; visibility?: GaOfferVisibility; available: number; path?: string | null }

/** Angebot über seinen Public Code; offer = null, wenn es nichts anzuzeigen gibt (unbekannt, Entwurf, nicht öffentlich). */
export type PublicShopOfferResult = { open: boolean; department_id: string | null; shop_name: string | null; closes_at: string | null; offer: PublicShopOffer | null; path: string | null }

const base = (departmentId: string) => `/api/departments/${departmentId}/grossanlass/shop`

export async function listGaOffers(departmentId: string): Promise<GaOffer[]> {
  return (await apiClient.get<GaOffer[]>(`${base(departmentId)}/offers`)).data
}

export async function saveGaOffer(departmentId: string, offerId: string | null, data: GaOfferWrite): Promise<GaOffer> {
  return offerId
    ? (await apiClient.patch<GaOffer>(`${base(departmentId)}/offers/${offerId}`, data)).data
    : (await apiClient.post<GaOffer>(`${base(departmentId)}/offers`, data)).data
}

export async function publishGaOffer(departmentId: string, offerId: string): Promise<GaOffer> {
  return (await apiClient.post<GaOffer>(`${base(departmentId)}/offers/${offerId}/publish`)).data
}

export async function closeGaOffer(departmentId: string, offerId: string): Promise<GaOffer> {
  return (await apiClient.post<GaOffer>(`${base(departmentId)}/offers/${offerId}/close`)).data
}

export async function listGaReservations(departmentId: string, offerId: string): Promise<GaReservation[]> {
  return (await apiClient.get<GaReservation[]>(`${base(departmentId)}/offers/${offerId}/reservations`)).data
}

export async function decideGaReservation(departmentId: string, reservationId: string, confirm: boolean): Promise<void> {
  await apiClient.post(`${base(departmentId)}/reservations/${reservationId}/${confirm ? 'confirm' : 'reject'}`)
}

/** Übergabe bestätigen: Menge gilt als verkauft, Bewegung und Erlös werden gebucht (mit Charge am Angebot). */
export async function handOverGaReservation(departmentId: string, reservationId: string): Promise<{ revenue_chf: number; booked: boolean }> {
  return (await apiClient.post<{ revenue_chf: number; booked: boolean }>(`${base(departmentId)}/reservations/${reservationId}/hand-over`)).data
}

/** Vorschau für die Verwaltung: wie der öffentliche Shop aussähe, auch vor dem Fenster und mit Entwürfen. */
export async function getGaShopPreview(departmentId: string): Promise<PublicShop> {
  return (await apiClient.get<PublicShop>(`${base(departmentId)}/preview`)).data
}

/** Angemeldet (`member`) mit den internen Angeboten, die der Server dem Benutzer zeigt; sonst nur die öffentlichen. */
const shopBase = (member: boolean) => (member ? '/api/ga-shop' : '/api/public/ga-shop')

export async function getPublicShop(departmentId: string, member = false): Promise<PublicShop> {
  return (await apiClient.get<PublicShop>(`${shopBase(member)}/${departmentId}`)).data
}

export type OpenShop = { id: string; name: string; opens_at: string; closes_at: string }

/** Startseite des Shop-Hosts: die Shops mit gerade offenem Fenster. */
export async function getOpenShops(): Promise<OpenShop[]> {
  return (await apiClient.get<{ shops: OpenShop[] }>('/api/public/ga-shop')).data.shops
}

export async function getPublicShopOffer(code: string): Promise<PublicShopOfferResult> {
  return (await apiClient.get<PublicShopOfferResult>(`/api/public/ga-shop/offer/${code}`)).data
}

export async function reserveInPublicShop(
  departmentId: string,
  offerId: string,
  data: { name: string; email: string; phone: string; address: string; quantity: number },
  member = false,
): Promise<{ id: string; expires_at: string }> {
  return (await apiClient.post<{ id: string; expires_at: string }>(`${shopBase(member)}/${departmentId}/offers/${offerId}/reserve`, data)).data
}
