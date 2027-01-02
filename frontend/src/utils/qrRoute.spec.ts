import { describe, expect, it } from 'vitest'
import type { QrResolveResponse } from '@/api/qr'
import { isQrCodePath, qrInternalTarget } from './qrRoute'

const dept = { id: 'odp00000000000000001', name: 'Nord' }

describe('isQrCodePath', () => {
  it('accepts a printed code with and without hyphen, any case', () => {
    expect(isQrCodePath('/7K2Q9X4DE8M3P6R1TD')).toBe(true)
    expect(isQrCodePath('/7k2q9x4de-8m3p6r1td')).toBe(true)
    expect(isQrCodePath('/7K2Q9X4DE8M3P6R1TD/')).toBe(true)
  })

  it('rejects other paths, including department ids and letters outside the alphabet', () => {
    expect(isQrCodePath('/odp0123456789abcdefg')).toBe(false)
    expect(isQrCodePath('/7K2Q9X4DE8M3P6R1T')).toBe(false)
    expect(isQrCodePath('/7K2Q9X4DE8M3P6R1TI')).toBe(false)
    expect(isQrCodePath('/login')).toBe(false)
  })
})

describe('qrInternalTarget', () => {
  const base: QrResolveResponse = { state: 'ok', view: 'internal', department: dept }

  it('points to material, activity and workshop ticket of the department', () => {
    expect(qrInternalTarget({ ...base, type: 'batch', data: { material_id: 'mma1', batch_id: 'mba1' } })).toEqual({
      kind: 'material', departmentId: dept.id, materialId: 'mma1', batchId: 'mba1',
    })
    expect(qrInternalTarget({ ...base, type: 'activity', data: { activity_id: 'oac1' } })).toEqual({ kind: 'activity', departmentId: dept.id, activityId: 'oac1' })
    expect(qrInternalTarget({ ...base, type: 'workshop', data: { workshop_ticket_id: 'wti1' } })).toEqual({ kind: 'workshop', departmentId: dept.id, ticketId: 'wti1' })
  })

  it('opens a charge of a Grossanlass there, not on the material page', () => {
    expect(qrInternalTarget({ ...base, type: 'batch', data: { material_id: 'mma1', batch_id: 'mba1', commitment_id: 'gch1' } }))
      .toEqual({ kind: 'ga_charge', departmentId: dept.id, commitmentId: 'gch1' })
  })

  it('has no page for storage and Grossanlass codes or for non-internal results', () => {
    expect(qrInternalTarget({ ...base, type: 'storage_rack', data: {} })).toBeNull()
    expect(qrInternalTarget({ ...base, type: 'ga_pack', data: {} })).toBeNull()
    expect(qrInternalTarget({ state: 'ok', view: 'external', type: 'batch', department: dept, data: { material_id: 'x' } })).toBeNull()
    expect(qrInternalTarget({ state: 'revoked' })).toBeNull()
  })
})
