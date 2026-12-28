import apiClient from './apiClient'

export type InventoryTaskStatus = 'open' | 'in_progress' | 'completed' | 'cancelled'
export type InventoryReason = 'loss' | 'found' | 'wrong_record' | 'consumed' | 'other'
export type InventoryScopeType = 'all' | 'places' | 'categories' | 'items'

export interface InventoryScope {
  type: InventoryScopeType
  ids: string[]
}

/** Lagerort: `a:` Standort, `r:` Gestell, `s:` Fach, `c:` Kiste, `none` ohne Lagerort. */
export interface InventoryPlace {
  key: string
  kind: 'address' | 'rack' | 'slot' | 'container' | 'none'
  name: string
  label: string
  parents: string[]
  /** Kiste einer physischen Kombo: die Kombo */
  combo_id?: string | null
}

export interface InventoryLine {
  id: string
  material_item_id: string | null
  material_name: string
  /** Ein Stück mit Seriennummer: da (1) oder nicht da (0) */
  serialized: boolean
  batch_id: string | null
  serial: string | null
  place_key: string
  expected_qty: number
  away_qty: number
  activities: string[]
  owners: string[]
  /** null = noch nicht gezählt */
  counted_qty: number | null
  put_back_qty: number
  counted_by: string | null
  counted_at: string | null
  reason: InventoryReason | null
  reason_note: string | null
  tickets: { id: string; title: string }[]
}

export interface InventoryTask {
  id: string
  department_id: string
  title: string
  status: InventoryTaskStatus
  status_label: string
  workshop_ticket_id: string | null
  completed_at: string | null
  created_at: string
  updated_at: string
  counts?: { total: number; counted: number; differences: number }
}

export interface InventoryTaskDetail extends InventoryTask {
  created_by: string | null
  scope: InventoryScope | null
  places: InventoryPlace[]
  lines: InventoryLine[]
  bookings: { id: string; material_name: string; serial: string | null; kind: string; qty: number; reason: string | null }[]
}

export interface InventoryPreview {
  materials: number
  places: number
  positions: number
  unplaced: number
}

/** Wo ein Artikel eingetragen ist (je Lagerort, bei Seriennummern je Stück). */
export interface InventoryPosition {
  material_id: string
  material_name: string
  batch_id: string | null
  serial: string | null
  place: string
  place_label: string
  qty: number
  away: number
  owners: string[]
}

const BASE = '/api/inventory-tasks'

export async function listInventoryTasks(departmentId: string): Promise<InventoryTask[]> {
  const { data } = await apiClient.get<{ tasks: InventoryTask[] }>(BASE, { params: { department_id: departmentId } })
  return data.tasks
}

export async function getInventoryPlaces(departmentId: string): Promise<InventoryPlace[]> {
  const { data } = await apiClient.get<{ places: InventoryPlace[] }>(`${BASE}/places`, { params: { department_id: departmentId } })
  return data.places
}

export async function previewInventory(departmentId: string, scope: InventoryScope): Promise<InventoryPreview> {
  const { data } = await apiClient.post<{ preview: InventoryPreview }>(`${BASE}/preview`, { department_id: departmentId, scope })
  return data.preview
}

export async function createInventoryTask(payload: { department_id: string; title: string; scope: InventoryScope }): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.post<{ task: InventoryTaskDetail }>(BASE, payload)
  return data.task
}

export async function getInventoryTask(id: string): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.get<{ task: InventoryTaskDetail }>(`${BASE}/${id}`)
  return data.task
}

export async function cancelInventoryTask(id: string): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.patch<{ task: InventoryTaskDetail }>(`${BASE}/${id}`, { status: 'cancelled' })
  return data.task
}

export async function deleteInventoryTask(id: string): Promise<void> {
  await apiClient.delete(`${BASE}/${id}`)
}

export async function locateInventoryMaterial(id: string, materialId: string): Promise<InventoryPosition[]> {
  const { data } = await apiClient.get<{ positions: InventoryPosition[] }>(`${BASE}/${id}/locate`, { params: { material_item_id: materialId } })
  return data.positions
}

export async function addInventoryLine(
  id: string,
  payload: { material_item_id: string; batch_id: string | null; place_key: string },
): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.post<{ task: InventoryTaskDetail }>(`${BASE}/${id}/lines`, payload)
  return data.task
}

/** `qty: null` setzt die Position auf «nicht gezählt» zurück. */
export async function countInventoryLine(id: string, lineId: string, qty: number | null): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.put<{ task: InventoryTaskDetail }>(`${BASE}/${id}/lines/${lineId}/count`, { qty })
  return data.task
}

export async function setInventoryReason(
  id: string,
  lineId: string,
  reason: InventoryReason | null,
  note: string | null,
): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.put<{ task: InventoryTaskDetail }>(`${BASE}/${id}/lines/${lineId}/reason`, { reason, note })
  return data.task
}

/** Material liegt an `found_place`, eingetragen ist es an `registered_place`. */
export async function reportMisplaced(
  id: string,
  payload: {
    action: 'put_back' | 'move'
    material_item_id: string
    batch_id: string | null
    registered_place: string
    found_place: string
    qty: number
  },
): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.post<{ task: InventoryTaskDetail }>(`${BASE}/${id}/misplaced`, payload)
  return data.task
}

export async function completeInventoryTask(id: string): Promise<InventoryTaskDetail> {
  const { data } = await apiClient.post<{ task: InventoryTaskDetail }>(`${BASE}/${id}/complete`)
  return data.task
}
