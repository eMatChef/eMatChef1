import { describe, expect, it } from 'vitest'
import type { QrResolveResponse } from '@/api/qr'
import { toScanTarget } from './qrScanTarget'

const DEPT = 'odp00000000000000001'
const ok = (over: Partial<QrResolveResponse>): QrResolveResponse => ({
  state: 'ok', view: 'internal', code: 'C', department: { id: DEPT, name: 'Nord' }, ...over,
})

describe('toScanTarget', () => {
  it('maps a batch to the lookup shape of the existing scan logic', () => {
    const target = toScanTarget(ok({ type: 'batch', data: { batch: { id: 'b1' }, material: { id: 'm1', name: 'Zelt' }, batch_id: 'b1' } }), DEPT)
    expect(target.kind).toBe('batch')
    if (target.kind === 'batch') {
      expect(target.lookup.code).toBe('C')
      expect(target.lookup.department.id).toBe(DEPT)
      expect(target.lookup.material.name).toBe('Zelt')
    }
  })

  it('maps storage codes to their level and keeps the data', () => {
    const target = toScanTarget(ok({ type: 'storage_rack', data: { entity_id: 'r1', name: 'Regal A' } }), DEPT)
    expect(target).toEqual({ kind: 'storage', level: 'r', data: { entity_id: 'r1', name: 'Regal A' } })
  })

  it('maps Grossanlass codes to ids', () => {
    expect(toScanTarget(ok({ type: 'ga_pack', data: { pack_id: 'p1' } }), DEPT)).toEqual({ kind: 'ga_pack', packId: 'p1' })
    expect(toScanTarget(ok({ type: 'ga_place', data: { place_id: 'o1' } }), DEPT)).toEqual({ kind: 'ga_place', placeId: 'o1' })
  })

  it('treats other departments and views without access like an unknown code', () => {
    expect(toScanTarget(ok({ type: 'batch', department: { id: 'odpother', name: 'X' } }), DEPT)).toMatchObject({ kind: 'none', reason: 'foreign' })
    expect(toScanTarget(ok({ type: 'batch', view: 'external' }), DEPT)).toMatchObject({ kind: 'none', reason: 'foreign' })
  })

  it('passes the failure state through', () => {
    expect(toScanTarget({ state: 'revoked' }, DEPT)).toMatchObject({ kind: 'none', reason: 'revoked' })
    expect(toScanTarget({ state: 'invalid' }, DEPT)).toMatchObject({ kind: 'none', reason: 'invalid' })
  })
})
