import apiClient from '@/api/apiClient'

/** Sichtbarkeit auf der öffentlichen QR-Seite (Department-Einstellungen). */
export interface PublicQrPageUi {
  show_contact_form: boolean
  show_contact_email: boolean
  show_contact_note: boolean
  /** Ob eine Nachricht zugestellt werden kann (E-Mail/ Fallback), unabhängig von der Anzeige der Adresse */
  can_deliver_message?: boolean
}

export interface PublicLookupMaterialResponse {
  code: string
  entity_type: 'material'
  material: {
    id: string
    name: string
    description?: string | null
    manufacturer?: string | null
    model?: string | null
  }
  department: {
    id: string
    name: string
  }
  contact?: {
    email?: string | null
  } | null
  contact_note?: string | null
  public_ui?: PublicQrPageUi
}

export interface PublicLookupBatchResponse {
  code: string
  entity_type: 'batch'
  material_code?: string
  batch_code?: string
  public_url?: string
  /** Nur bei Material eines Grossanlasses; dann fehlen `batch` und alle Angaben ausser dem Artikelnamen. */
  event_name?: string
  batch: {
    id: string
    serial_number?: string | null
    label?: string | null
    status?: string | null
    is_container?: boolean
  }
  material: {
    id: string
    name: string
    description?: string | null
    manufacturer?: string | null
    model?: string | null
    is_container?: boolean
  }
  department: {
    id: string
    name: string
  }
  contact?: {
    email?: string | null
  } | null
  contact_note?: string | null
  public_ui?: PublicQrPageUi
}

export interface PublicLookupActivityResponse {
  code: string
  entity_type: 'activity'
  public_url?: string
  activity: {
    id: string
    name: string
    type: string
    usage_start?: string | null
    usage_end?: string | null
    planning_start?: string | null
    planning_end?: string | null
  }
  department: {
    id: string
    name: string
  }
  contact?: {
    email?: string | null
  } | null
  contact_note?: string | null
  public_ui?: PublicQrPageUi
}

export interface PublicLookupWorkshopResponse {
  code: string
  entity_type: 'workshop'
  public_url?: string
  workshop: {
    id: string
    title: string
    type: string
    status: string
    material_name: string
  }
  department: {
    id: string
    name: string
  }
  contact?: {
    email?: string | null
  } | null
  contact_note?: string | null
  public_ui?: PublicQrPageUi
}

export interface PublicLookupUserCardResponse {
  code: string
  entity_type: 'user_card'
  public_url?: string
  event: { name: string }
  person: { name: string }
  ressort: string
  role: string
  may_drive: boolean
  drive_classes: string[]
  department: {
    id: string
    name: string
  }
}

/** Öffentliches Kontaktformular „Artikel gefunden“ (ohne Login). */
export interface PublicFoundItemContactPayload {
  public_code: string
  message: string
  sender_name?: string
  sender_email?: string
  /** Honeypot – leer lassen */
  website?: string
}

export async function submitPublicFoundItemContact(
  payload: PublicFoundItemContactPayload
): Promise<void> {
  await apiClient.post('/api/public/contact/found-item', payload)
}

