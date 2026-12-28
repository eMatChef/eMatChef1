import type { InventoryLine, InventoryPlace } from '@/api/inventoryTasks'

export interface PlaceProgress {
  place: InventoryPlace
  total: number
  counted: number
  differences: number
}

export function lineDifference(line: InventoryLine): number {
  return line.counted_qty === null ? 0 : line.counted_qty - line.expected_qty
}

/** Fortschritt je Lagerort, in der Reihenfolge der Orte. */
export function placeProgress(places: InventoryPlace[], lines: InventoryLine[]): PlaceProgress[] {
  return places.map((place) => {
    const here = lines.filter((l) => l.place_key === place.key)
    return {
      place,
      total: here.length,
      counted: here.filter((l) => l.counted_qty !== null).length,
      differences: here.filter((l) => lineDifference(l) !== 0).length,
    }
  })
}

export interface RelocationSuggestion {
  materialId: string
  name: string
  from: string
  to: string
  qty: number
}

/** Fehlt ein Artikel an einem Ort und ist er an einem anderen überzählig, liegt er wohl nur am falschen Ort. */
export function relocationSuggestions(lines: InventoryLine[]): RelocationSuggestion[] {
  const open = lines
    .filter((l) => !l.serialized && l.material_item_id !== null && lineDifference(l) !== 0)
    .map((line) => ({ line, rest: lineDifference(line) }))
  const suggestions: RelocationSuggestion[] = []
  for (const missing of open.filter((o) => o.rest < 0)) {
    for (const surplus of open.filter((o) => o.rest > 0 && o.line.material_item_id === missing.line.material_item_id)) {
      const qty = Math.min(-missing.rest, surplus.rest)
      if (qty <= 0) continue
      missing.rest += qty
      surplus.rest -= qty
      suggestions.push({
        materialId: missing.line.material_item_id as string,
        name: missing.line.material_name,
        from: missing.line.place_key,
        to: surplus.line.place_key,
        qty,
      })
    }
  }
  return suggestions
}

/**
 * Ist eine gescannte Kiste am richtigen Ort? Wer gerade in einer Kiste zählt, steht noch am Fach, in dem sie liegt:
 * dort eingetragene Kisten sind nicht falsch eingelagert.
 */
export function isCrateHere(registeredPlace: string, activePlace: string, places: InventoryPlace[]): boolean {
  if (registeredPlace === activePlace) return true
  return places.find((p) => p.key === activePlace)?.parents.includes(registeredPlace) ?? false
}
