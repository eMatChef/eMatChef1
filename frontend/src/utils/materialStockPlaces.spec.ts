import { describe, expect, it } from 'vitest'
import type { MaterialStorageLocationRow, MaterialStorageViaComboBlock } from '@/api/materials'
import { materialStockPlaces } from './materialStockPlaces'

const row = (slot: string, qty: number, extra: Partial<MaterialStorageLocationRow> = {}): MaterialStorageLocationRow => ({
  rack_id: 'r', slot_id: slot, rack_name: 'Regal B', slot_name: slot, storage_address_name: 'Lager',
  location_label: null, qty, batch_id: 'batch', container_caption: null, ...extra,
})
const combo = (extra: Partial<MaterialStorageViaComboBlock> = {}): MaterialStorageViaComboBlock => ({
  parent_material_id: 'kiste', parent_name: 'Küchenkiste', component_batch_id: null,
  component_qty: 1, assignment_mode: 'bulk', locations: [row('B1', 1)], ...extra,
})
const short = (direct: MaterialStorageLocationRow[], via: MaterialStorageViaComboBlock[]) =>
  materialStockPlaces({ direct, via_physical_combo: via }).map((p) => [p.qty, p.label, p.combo?.name ?? null, p.batchId])

describe('materialStockPlaces', () => {
  it('zieht Teile einer Kombo vom eigenen Platz ab', () => {
    expect(short([row('B3', 4)], [combo()])).toEqual([
      [3, 'Lager · Regal B / B3', null, 'batch'],
      [1, 'Lager · Regal B / B1', 'Küchenkiste', 'batch'],
    ])
  })

  it('zieht bei mehreren losen Plätzen nichts ab', () => {
    expect(short([row('B3', 2), row('B4', 2)], [combo()])).toEqual([
      [2, 'Lager · Regal B / B3', null, 'batch'],
      [2, 'Lager · Regal B / B4', null, 'batch'],
      [1, 'Lager · Regal B / B1', 'Küchenkiste', null],
    ])
  })

  it('nimmt zuerst, was in der Kiste der Kombo liegt', () => {
    const inCrate = row('B1', 1, { container_batch_id: 'crate' })
    expect(short([row('B3', 3), inCrate], [combo({ parent_linked_container_batch_id: 'crate', stored_qty_in_container: 1 })])).toEqual([
      [3, 'Lager · Regal B / B3', null, 'batch'],
      [1, 'Lager · Regal B / B1', 'Küchenkiste', 'batch'],
    ])
  })

  it('ordnet fest verbaute Chargen ihrer Kombo zu', () => {
    expect(short([row('B3', 1), row('B3', 1, { batch_id: 'sn2' })], [combo({ component_batch_id: 'sn2' })])).toEqual([
      [1, 'Lager · Regal B / B3', null, 'batch'],
      [1, 'Lager · Regal B / B1', 'Küchenkiste', 'sn2'],
    ])
  })

  it('zeigt Kombos ohne Lagerplatz und ohne eigenen Platz', () => {
    expect(short([], [combo({ locations: [] })])).toEqual([[1, '', 'Küchenkiste', null]])
    expect(materialStockPlaces(null)).toEqual([])
  })
})
