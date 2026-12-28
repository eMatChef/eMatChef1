import { computed, ref } from 'vue'

export interface AllocationRow {
  id: number
  mode: 'slot' | 'kiste'
  storage_address_id: string
  rack_id: string
  slot_id: string
  container_batch_id: string
  qty: number
}

let rowId = 0

export function newAllocationRow(values: Partial<Omit<AllocationRow, 'id'>> = {}): AllocationRow {
  return {
    id: ++rowId,
    mode: 'slot',
    storage_address_id: '',
    rack_id: '',
    slot_id: '',
    container_batch_id: '',
    qty: 0,
    ...values,
  }
}

/** Menge auf mehrere Lagerplätze oder Kisten aufteilen (Artikel-Wizard und Chargen-Dialog). */
export function useAllocationRows(totalQty: () => number) {
  const allocationRows = ref<AllocationRow[]>([])
  const allocationSum = computed(() => allocationRows.value.reduce((sum, r) => sum + (r.qty || 0), 0))
  const allocationSumValid = computed(() => totalQty() > 0 && allocationSum.value === totalQty())

  /** Neue Zeile übernimmt Art und Lager der letzten Zeile. */
  function appendAllocationRow(qty: number, fallbackStorageAddressId = '') {
    const last = allocationRows.value[allocationRows.value.length - 1]
    allocationRows.value.push(
      newAllocationRow({
        mode: last?.mode ?? 'slot',
        storage_address_id: last?.storage_address_id ?? fallbackStorageAddressId,
        qty,
      }),
    )
  }

  function setAllocationRowMode(row: AllocationRow, mode: 'slot' | 'kiste') {
    if (row.mode === mode) return
    row.mode = mode
    row.rack_id = ''
    row.slot_id = ''
    row.container_batch_id = ''
  }

  function onAllocationStorageAddressChange(row: AllocationRow) {
    row.rack_id = ''
    row.slot_id = ''
  }

  return {
    allocationRows,
    allocationSum,
    allocationSumValid,
    appendAllocationRow,
    setAllocationRowMode,
    onAllocationStorageAddressChange,
  }
}
