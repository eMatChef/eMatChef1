import apiClient from './apiClient'

export type GaTeardownSource = 'einsatz' | 'store' | 'workshop'
export type GaTeardownWay = 'returned_to_store' | 'to_workshop' | 'returned_to_owner' | 'consumed' | 'lost' | 'disposed'

export type GaTeardownItem = {
  commitment_id: string
  source: GaTeardownSource
  einsatz_id: string | null
  name: string
  open: number
  quantity: number
  group_name: string | null
  holder: string | null
  back_at: string | null
  origin: string
  /** Eigentümer, wenn das Material zurück muss. */
  owner: string | null
  due: string | null
  due_state: 'overdue' | 'soon' | 'later' | null
  resale: boolean
  intended: GaTeardownWay
  /** Wege, die der Benutzer für dieses Material buchen darf (der Server prüft). */
  ways: GaTeardownWay[]
}

export type GaTeardownPart = { kind: GaTeardownWay; quantity: number; note?: string; place_id?: string | null }

const base = (departmentId: string) => `/api/departments/${departmentId}/grossanlass/teardown`

export async function listGaTeardown(departmentId: string): Promise<GaTeardownItem[]> {
  return (await apiClient.get<{ items: GaTeardownItem[] }>(base(departmentId))).data.items
}

export async function bookGaTeardown(departmentId: string, item: GaTeardownItem, parts: GaTeardownPart[]): Promise<GaTeardownItem[]> {
  return (await apiClient.post<{ items: GaTeardownItem[] }>(`${base(departmentId)}/${item.commitment_id}`, {
    source: item.source,
    einsatz_id: item.einsatz_id,
    parts,
  })).data.items
}
