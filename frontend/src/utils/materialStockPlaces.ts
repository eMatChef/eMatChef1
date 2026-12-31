import type { MaterialStorageLocationsResponse } from '@/api/materials'
import { formatStorageRowLabel } from '@/utils/compositionStockLocations'

export interface MaterialStockPlace {
  qty: number
  label: string
  batchId: string | null
  containerBatchId: string | null
  combo: { id: string; name: string } | null
}

/**
 * Standorte eines Artikels, Teile in physischen Kombos am Platz der Kombo.
 * Was in einer Kombo steckt, wird vom eigenen Platz abgezogen, damit die Summe dem Bestand entspricht.
 */
export function materialStockPlaces(locations: MaterialStorageLocationsResponse | null): MaterialStockPlace[] {
  if (!locations) return []
  const own = locations.direct.map((row) => ({ row, qty: row.qty }))
  const inCombos: MaterialStockPlace[] = []

  // Eindeutig zugeordnete Teile zuerst, damit lose Mengen nur den Rest treffen
  const isExact = (block: MaterialStorageLocationsResponse['via_physical_combo'][number]) =>
    !!block.component_batch_id || !!block.stored_qty_in_container
  const blocks = [...locations.via_physical_combo].sort((a, b) => Number(isExact(b)) - Number(isExact(a)))

  for (const block of blocks) {
    const combo = { id: block.parent_material_id, name: block.parent_name }
    const label = block.locations[0] ? formatStorageRowLabel(block.locations[0]) : ''
    let open = block.component_qty
    const take = (sources: typeof own) => {
      for (const source of sources) {
        const qty = Math.min(open, source.qty)
        if (qty <= 0) continue
        source.qty -= qty
        open -= qty
        inCombos.push({
          qty,
          label: label || formatStorageRowLabel(source.row),
          batchId: source.row.batch_id,
          containerBatchId: source.row.container_batch_id || null,
          combo,
        })
      }
    }

    if (block.component_batch_id) {
      take(own.filter((o) => o.row.batch_id === block.component_batch_id))
    } else {
      const crate = block.parent_linked_container_batch_id
      if (crate) take(own.filter((o) => o.row.container_batch_id === crate))
      // Bei mehreren losen Plätzen ist nicht bekannt, von welchem das Teil stammt: dort nichts abziehen
      const loose = own.filter((o) => !o.row.container_batch_id && o.qty > 0)
      if (loose.length === 1) take(loose)
    }
    if (open > 0) inCombos.push({ qty: open, label, batchId: block.component_batch_id, containerBatchId: null, combo })
  }

  return [
    ...own
      .filter((o) => o.qty > 0)
      .map(({ row, qty }) => ({
        qty,
        label: formatStorageRowLabel(row),
        batchId: row.batch_id,
        containerBatchId: row.container_batch_id || null,
        combo: null,
      })),
    ...inCombos,
  ]
}
