import { describe, expect, it } from 'vitest'
import type { MaterialBatch } from '@/api/materials'
import { batchOwnerMissing, batchOwnershipForm, batchOwnershipPayload, changedBatchOwnership, withOrigin } from './batchOwnership'
import { sumAcquisitionBasisFromBatches } from './rentalPriceAmortization'

const batch = { origin: 'purchase', owner_kind: 'self', receipt_ref: 'R-1', resale_price: '5.00' } as MaterialBatch

describe('batchOwnership', () => {
  it('verlangt bei einer Leihe einen fremden Eigentümer und verwirft den Verkaufspreis', () => {
    const loan = withOrigin(batchOwnershipForm(batch), 'loan')
    expect(loan.owner_kind).toBe('external')
    expect(batchOwnerMissing(loan)).toBe(true)
    const done = { ...loan, owner_address_id: 'adr1', owner_department_id: 'dep1' }
    expect(batchOwnerMissing(done)).toBe(false)
    expect(batchOwnershipPayload(done)).toMatchObject({ owner_address_id: 'adr1', owner_department_id: null, resale_price: null })
    expect(withOrigin(done, 'donation').owner_kind).toBe('self')
  })

  it('sendet beim Bearbeiten nur Geändertes', () => {
    const form = batchOwnershipForm(batch)
    expect(changedBatchOwnership(form, batch)).toEqual({})
    expect(changedBatchOwnership({ ...form, receipt_ref: ' R-2 ' }, batch)).toEqual({ receipt_ref: 'R-2' })
  })

  it('zählt Leih- und Geschenkwerte nicht zum Anschaffungswert', () => {
    expect(
      sumAcquisitionBasisFromBatches([
        { qty: 2, unit_price: '10', value_kind: 'purchase' },
        { qty: 1, unit_price: '500', value_kind: 'loan' },
        { qty: 1, unit_price: '80', value_kind: 'gift' },
      ]),
    ).toBe(20)
  })
})
