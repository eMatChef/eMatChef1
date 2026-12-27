import type { BatchOrigin, BatchOwnerKind, MaterialBatch } from '@/api/materials'

/** Eigentümer, Herkunft, Beleg und geplanter Verkaufspreis im Chargenformular (knowledge/02_core/07). */
export interface BatchOwnershipForm {
  origin: BatchOrigin
  owner_kind: BatchOwnerKind
  owner_department_id: string | null
  owner_address_id: string | null
  receipt_ref: string
  resale_price: string
}

export function batchOwnershipForm(batch?: MaterialBatch | null): BatchOwnershipForm {
  return {
    origin: batch?.origin ?? 'purchase',
    owner_kind: batch?.owner_kind ?? 'self',
    owner_department_id: batch?.owner_department_id ?? null,
    owner_address_id: batch?.owner_address_id ?? null,
    receipt_ref: batch?.receipt_ref ?? '',
    resale_price: batch?.resale_price ?? '',
  }
}

/** Zur Herkunft passender Eigentümer: Leihen gehören immer jemand anderem. */
export function withOrigin(form: BatchOwnershipForm, origin: BatchOrigin): BatchOwnershipForm {
  if (origin === 'loan' && form.owner_kind === 'self') return { ...form, origin, owner_kind: 'external' }
  if (origin !== 'loan' && form.origin === 'loan') return { ...form, origin, owner_kind: 'self' }
  return { ...form, origin }
}

export function batchOwnerMissing(form: BatchOwnershipForm): boolean {
  if (form.owner_kind === 'department') return !form.owner_department_id
  if (form.owner_kind === 'external') return !form.owner_address_id
  return form.origin === 'loan'
}

/** API-Felder; Eigentümer-IDs nur zur gewählten Art, Verkaufspreis nur bei eigenem Material. */
export function batchOwnershipPayload(form: BatchOwnershipForm) {
  return {
    origin: form.origin,
    owner_kind: form.owner_kind,
    owner_department_id: form.owner_kind === 'department' ? form.owner_department_id : null,
    owner_address_id: form.owner_kind === 'external' ? form.owner_address_id : null,
    receipt_ref: form.receipt_ref.trim() || null,
    resale_price: form.owner_kind === 'self' ? form.resale_price.trim().replace(',', '.') || null : null,
  }
}

/** Nur die geänderten Felder (Bearbeiten): Eigentümer und Herkunft darf nicht jede Rolle senden. */
export function changedBatchOwnership(form: BatchOwnershipForm, batch: MaterialBatch): Partial<ReturnType<typeof batchOwnershipPayload>> {
  const before = batchOwnershipPayload(batchOwnershipForm(batch))
  return Object.fromEntries(
    Object.entries(batchOwnershipPayload(form)).filter(([key, value]) => value !== before[key as keyof typeof before]),
  )
}
