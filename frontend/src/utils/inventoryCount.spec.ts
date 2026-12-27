import { describe, expect, it } from 'vitest'
import type { InventoryLine, InventoryPlace } from '@/api/inventoryTasks'
import { isCrateHere, placeProgress, relocationSuggestions } from './inventoryCount'

const line = (id: string, place: string, expected: number, counted: number | null, extra: Partial<InventoryLine> = {}): InventoryLine => ({
  id, material_item_id: 'seil', material_name: 'Seil', serialized: false, batch_id: null, serial: null, place_key: place, expected_qty: expected,
  away_qty: 0, activities: [], owners: [], counted_qty: counted, put_back_qty: 0, counted_by: null, counted_at: null, reason: null, reason_note: null, tickets: [], ...extra,
})
const place = (key: string, parents: string[] = []): InventoryPlace => ({ key, kind: 'slot', name: key, label: key, parents })

describe('inventoryCount', () => {
  it('zählt nicht gezählte und mit 0 gezählte Positionen verschieden', () => {
    const [a] = placeProgress([place('s:1')], [line('1', 's:1', 5, null), line('2', 's:1', 5, 0), line('3', 's:2', 5, 5)])
    expect(a).toMatchObject({ total: 2, counted: 1, differences: 1 })
  })

  it('schlägt Umlagern vor, wenn ein Artikel hier fehlt und dort überzählig ist', () => {
    const lines = [
      line('1', 's:1', 10, 5),
      line('2', 's:2', 0, 3),
      line('3', 's:3', 0, 4),
      line('4', 's:4', 0, 9, { material_item_id: 'zelt' }),
      line('5', 's:5', 9, null),
    ]
    expect(relocationSuggestions(lines).map((s) => [s.from, s.to, s.qty])).toEqual([['s:1', 's:2', 3], ['s:1', 's:3', 2]])
  })

  it('erkennt eine Kiste am Fach, auch wenn gerade der Inhalt einer anderen Kiste offen ist', () => {
    const places = [place('s:1', ['r:1']), place('c:a', ['r:1', 's:1'])]
    expect(isCrateHere('s:1', 'c:a', places)).toBe(true)
    expect(isCrateHere('s:2', 'c:a', places)).toBe(false)
  })
})
