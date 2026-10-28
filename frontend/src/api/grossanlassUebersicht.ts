import apiClient from './apiClient'
import type { GrossanlassUserCard } from './grossanlassUserCards'
import type { GaLogisticsPack, GaPlace } from './grossanlassLogistics'

export type GaUebersichtEinsatz = {
  id: string
  kind: 'einsatz' | 'order'
  object_id: string
  object_family?: string
  object_name: string
  einsatz_kind: 'unique' | 'quantity'
  qty: number
  stock: number
  from: string
  to: string
  ressort: string
  group_id: string | null
  status: 'planned' | 'pending_approval' | 'issued' | 'returned'
  who: string
  place: 'lager' | 'assigned' | 'out'
  packed: boolean
  wish_line_id: string | null
  chauffeur_user_id: string | null
  issued_to_user_id: string | null
  delivery: 'trip' | 'pickup'
  trip_released: boolean
  /** Fahrzeug- statt Material-Einsatz. */
  is_vehicle?: boolean
  /** Backend-Entscheid: Benutzer darf diesen Einsatz freigeben. */
  can_approve?: boolean
  /** Backend-Freigabe zur Ausführung (ausgegeben, zurückgegeben oder «Fahrt frei»). */
  released?: boolean
  trip_released_at: string | null
  destination_place_id: string | null
  destination_place_name?: string
  packs?: GaLogisticsPack[]
  /** Zugeordnete Transporttour der Disposition (nur Anzeige). */
  tour?: { id: string; name: string; status: 'draft' | 'confirmed' | 'closed' } | null
  bar_role: 'einsatz'
  conflict_id?: string
  task_kind?: 'einsatz' | 'fahrauftrag' | 'bauauftrag'
  operable?: boolean
}

export type GaUebersichtConflict = {
  id: string
  kind: 'unique_overlap' | 'quantity_overbook' | 'outside_window'
  object_id: string
  object_name: string
  einsatz_ids: string[]
  title: string
  text: string
}

export type GaUebersichtIssue = {
  id: string
  name: string
  qty: number
  family: 'vehicle' | 'material'
  place: 'lager' | 'assigned' | 'out'
  recipient_kind: 'ressort' | 'guest'
  recipient: string
  driver_ok: boolean
  bucket: 'today' | 'tomorrow' | 'express'
  when_label: string
  planned_for: string
  person_id: string | null
  status: string
}

export type GaUebersichtPack = {
  id: string
  phase: 'aufbau' | 'anlass'
  name: string
  qty: number
  packed: boolean
}

export type GaUebersichtReturn = {
  id: string
  name: string
  firm: string
  due: string
  returned: boolean
}

export type GaUebersichtWish = {
  id: string
  label: string
  object_id: string
  object_name: string
  kind: 'unique' | 'quantity'
  qty: number
  stock: number
  from: string
  to: string
  ressort: string
  group_id: string
  who: string
  wish_kind?: 'material' | 'fahrzeug' | 'beides' | string
  round_id?: string
  form_purpose?: string
  last_stage?: 'grob' | 'fein' | string
  created_at?: string
  enough_on_hand?: boolean
  enough_on_hand_source?: 'stock' | 'commitment' | string | null
  enough_on_hand_detail?: string | null
  enough_on_hand_ref_id?: string | null
}

export type GaUebersichtPayload = {
  einsaetze: GaUebersichtEinsatz[]
  orders: GaUebersichtEinsatz[]
  conflicts: GaUebersichtConflict[]
  issues: GaUebersichtIssue[]
  pack: GaUebersichtPack[]
  returns: GaUebersichtReturn[]
  cards: GrossanlassUserCard[]
  wishes: GaUebersichtWish[]
  issued_by_object: Record<string, number>
  places?: GaPlace[]
}

export type GaSubmitBoard = {
  groups: Array<{ id: string; name: string }>
  objects: Array<{ id: string; name: string; qty: number; family: string }>
  places: GaPlace[]
  einsaetze: GaUebersichtEinsatz[]
  cards: GrossanlassUserCard[]
}

export type GaMyEinsaetzePayload = {
  einsaetze: GaUebersichtEinsatz[]
  fahrauftraege: GaUebersichtEinsatz[]
  bauauftraege: GaUebersichtEinsatz[]
  cards: GrossanlassUserCard[]
}

export type GaHelperScanContextPayload = GaMyEinsaetzePayload & {
  place: GaPlace | null
}

export type GaUebersichtCreatePayload = {
  kind?: 'einsatz' | 'order'
  commitment_id?: string
  object_id?: string
  wish_line_id?: string | null
  group_id?: string | null
  qty?: number
  from: string
  to: string
  who?: string
  chauffeur_user_id?: string | null
  /** Chauffeur wird später in der Logistik-Disposition zugeteilt. */
  chauffeur_deferred?: boolean
  pending?: boolean
  has_conflict?: boolean
  delivery?: 'trip' | 'pickup'
  destination_place_id?: string | null
}

export type GaUebersichtCreateResult = GaUebersichtPayload | { einsatz: GaUebersichtEinsatz }

export async function getGrossanlassUebersicht(departmentId: string): Promise<GaUebersichtPayload> {
  const response = await apiClient.get<GaUebersichtPayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht`,
  )
  return response.data
}

export async function createGrossanlassEinsatz(
  departmentId: string,
  data: GaUebersichtCreatePayload,
): Promise<GaUebersichtCreateResult> {
  const response = await apiClient.post<GaUebersichtCreateResult>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/einsaetze`,
    data,
  )
  return response.data
}

export async function getGrossanlassSubmitBoard(departmentId: string): Promise<GaSubmitBoard> {
  const response = await apiClient.get<GaSubmitBoard>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/submit-board`,
  )
  return response.data
}

export async function getGrossanlassMyEinsaetze(departmentId: string): Promise<GaMyEinsaetzePayload> {
  const response = await apiClient.get<GaMyEinsaetzePayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/meine-einsaetze`,
  )
  return response.data
}

export async function getGrossanlassHelperScanContext(
  departmentId: string,
  params: { placeId?: string; einsatzId?: string },
): Promise<GaHelperScanContextPayload> {
  const response = await apiClient.get<GaHelperScanContextPayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/scan-context`,
    { params: { place_id: params.placeId, einsatz_id: params.einsatzId } },
  )
  return response.data
}

export async function updateGrossanlassEinsatz(
  departmentId: string,
  id: string,
  data: {
    packed?: boolean
    status?: string
    pack_phase?: string
    delivery?: 'trip' | 'pickup'
    trip_released?: boolean
    chauffeur_user_id?: string | null
    destination_place_id?: string | null
    commitment_id?: string | null
    from?: string
    to?: string
    qty?: number
    kind?: 'einsatz'
  },
): Promise<GaUebersichtPayload | GaMyEinsaetzePayload> {
  const response = await apiClient.patch<GaUebersichtPayload | GaMyEinsaetzePayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/einsaetze/${id}`,
    data,
  )
  return response.data
}

export async function issueGrossanlassEinsatz(
  departmentId: string,
  id: string,
  data: { user_id?: string },
): Promise<GaUebersichtPayload> {
  const response = await apiClient.post<GaUebersichtPayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/einsaetze/${id}/issue`,
    data,
  )
  return response.data
}

export async function updateGrossanlassUebersichtCommitment(
  departmentId: string,
  commitmentId: string,
  data: { packed?: boolean; pack_phase?: string; returned_to_firm?: boolean },
): Promise<GaUebersichtPayload> {
  const response = await apiClient.patch<GaUebersichtPayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/commitments/${commitmentId}`,
    data,
  )
  return response.data
}

/** Mengen einer Materialposition (Server berechnet, nichts gespeichert). */
export type GaMaterialProgressQuantities = {
  required: number
  covered: number
  open: number
  received: number
  allocated: number
  packed: number
  ready_for_transport: number
  in_transit: number
  at_place: number
  return_open: number
  returned: number
  disposed: number
}

export type GaMaterialProgressItem = GaMaterialProgressQuantities & {
  /** Wunsch-ID bzw. bei Direkt-Bedarf die Bedarfsposition. */
  id: string
  type: 'wish' | 'line'
  wish_line_id: string | null
  procurement_line_id: string | null
  group_id: string
  group_name: string
  label: string
  unit: string
  covered_by_requester: boolean
}

export type GaMaterialProgressGroup = {
  group_id: string
  group_name: string
  items: number
  open_items: number
  /** Summen je Einheit (Stk und m nicht vermischt). */
  totals: Record<string, GaMaterialProgressQuantities>
}

export type GaMaterialProgressPayload = {
  items: GaMaterialProgressItem[]
  groups: GaMaterialProgressGroup[]
}

/** Materialfortschritt des Anlasses, optional für einen Bereich / ein Bauprojekt inkl. Unterknoten. */
export async function getGrossanlassMaterialProgress(
  departmentId: string,
  groupId?: string | null,
): Promise<GaMaterialProgressPayload> {
  const response = await apiClient.get<GaMaterialProgressPayload>(
    `/api/departments/${departmentId}/grossanlass/uebersicht/progress`,
    { params: groupId ? { group_id: groupId } : undefined },
  )
  return {
    items: response.data?.items ?? [],
    groups: response.data?.groups ?? [],
  }
}
