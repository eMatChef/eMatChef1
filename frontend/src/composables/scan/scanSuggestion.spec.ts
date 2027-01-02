import { describe, expect, it } from 'vitest'
import { scanResultToSuggestion } from './scanSuggestion'
import type { ScanResolveResult } from './useScanResolve'

const DEPT = 'odp1'
const qr = (type: string, data: Record<string, unknown>, deptId = DEPT): ScanResolveResult => ({
  kind: 'qr',
  code: 'C',
  target: { kind: 'other', type: type as never },
  response: { state: 'ok', view: 'internal', type: type as never, department: { id: deptId, name: 'N' }, data },
})

describe('scanResultToSuggestion', () => {
  it('builds a material suggestion from a material code', () => {
    const lookup = { material: { id: 'm1', name: 'Zelt' }, batch: { id: 'b1' } } as never
    expect(scanResultToSuggestion({ kind: 'material_code', lookup }, DEPT)).toEqual({
      id: 'b1', label: 'Zelt', type: 'material', path: '/odp1/dep/materials/m1?batch=b1',
    })
  })

  it('builds an article suggestion when several batches carry the code', () => {
    expect(scanResultToSuggestion({ kind: 'material', material: { id: 'm1', name: 'Batterien' } }, DEPT)).toEqual({
      id: 'm1', label: 'Batterien', type: 'material', path: '/odp1/dep/materials/m1',
    })
  })

  it('builds suggestions for batch, activity and workshop codes', () => {
    expect(scanResultToSuggestion(qr('batch', { material_id: 'm1', batch_id: 'b1', material: { name: 'Zelt' } }), DEPT)?.path)
      .toBe('/odp1/dep/materials/m1?batch=b1')
    expect(scanResultToSuggestion(qr('activity', { activity_id: 'a1', activity: { name: 'Sola' } }), DEPT))
      .toEqual({ id: 'a1', label: 'Sola', type: 'activity', path: '/odp1/dep/activities/a1' })
    expect(scanResultToSuggestion(qr('workshop', { workshop_ticket_id: 'w1', workshop: { title: 'Stange' } }), DEPT))
      .toEqual({ id: 'w1', label: 'Stange', type: 'reparatur', path: '/odp1/dep/workshop?ticket=w1' })
  })

  it('leads to the charge in the Grossanlass', () => {
    expect(scanResultToSuggestion(qr('batch', { material_id: 'm1', batch_id: 'b1', commitment_id: 'g1', material: { name: 'Bauzaun' } }), DEPT))
      .toEqual({ id: 'g1', label: 'Bauzaun', type: 'material', path: '/odp1/ga/material/items/g1?tab=stock' })
  })

  it('returns null for text, storage and other departments', () => {
    expect(scanResultToSuggestion({ kind: 'text', text: 'x' }, DEPT)).toBeNull()
    expect(scanResultToSuggestion(qr('storage_rack', { entity_id: 'r1' }), DEPT)).toBeNull()
    expect(scanResultToSuggestion(qr('activity', { activity_id: 'a1' }, 'odp2'), DEPT)).toBeNull()
  })
})
