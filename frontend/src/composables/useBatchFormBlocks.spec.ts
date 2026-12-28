import { describe, expect, it, vi } from 'vitest'
import { useAllocationRows } from './useAllocationRows'
import { useSerialEntries } from './useSerialEntries'
import { useSupplierPicker } from './useSupplierPicker'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string, p?: object) => (p ? `${k} ${JSON.stringify(p)}` : k) }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: vi.fn() }) }))

const serials = (appendRowAfterScan = false) =>
  useSerialEntries({
    createEntry: (base) => base,
    preferredStorageAddressId: () => 'lager1',
    defaultPrefix: () => 'Zelt-',
    appendRowAfterScan,
  })

describe('useSerialEntries', () => {
  it('erzeugt fortlaufende Nummern mit Standardpräfix und begrenzt die Anzahl', () => {
    const s = serials()
    s.autoGenStart.value = 9
    s.autoGenCount.value = 2
    expect(s.autoGenPreview.value).toBe('Zelt-009, Zelt-010')
    s.generateSerialNumbers()
    expect(s.serialEntries.value.map((e) => e.serial_number)).toEqual(['Zelt-009', 'Zelt-010'])
    expect(s.serialEntries.value[0].storage_address_id).toBe('lager1')
    s.autoGenCount.value = 500
    s.generateSerialNumbers()
    expect(s.serializedQty.value).toBe(100)
  })

  it('füllt beim Scannen die leeren Zeilen und hängt nur im Wizard eine neue an', () => {
    for (const append of [false, true]) {
      const s = serials(append)
      s.toggleSerialScanner()
      s.onSerialDetected({ text: ' A1 ' })
      expect(s.serialEntries.value.map((e) => e.serial_number)).toEqual(append ? ['A1', ''] : ['A1'])
      s.onSerialDetected({ text: 'A2' })
      expect(s.serializedQty.value).toBe(2)
    }
  })

  it('verlangt je Nummer Fach oder Kiste, wenn nicht alle am selben Ort liegen', () => {
    const s = serials()
    s.generateSerialNumbers()
    expect(s.hasIncompleteSerialLocations.value).toBe(false)
    s.serialLocationSameForAll.value = false
    expect(s.hasIncompleteSerialLocations.value).toBe(true)
    for (const e of s.serialEntries.value) Object.assign(e, { rack_id: 'r', slot_id: 's' })
    expect(s.hasIncompleteSerialLocations.value).toBe(false)
  })
})

describe('useAllocationRows', () => {
  it('übernimmt Art und Lager der letzten Zeile und prüft die Summe', () => {
    const a = useAllocationRows(() => 5)
    a.appendAllocationRow(3, 'lager1')
    a.setAllocationRowMode(a.allocationRows.value[0], 'kiste')
    a.appendAllocationRow(1, 'lager2')
    expect(a.allocationRows.value[1]).toMatchObject({ mode: 'kiste', storage_address_id: 'lager1', qty: 1 })
    expect(a.allocationSumValid.value).toBe(false)
    a.allocationRows.value[1].qty = 2
    expect(a.allocationSumValid.value).toBe(true)
  })
})

describe('useSupplierPicker', () => {
  it('sucht nach Name und Firma und meldet Auswahl und Entfernen', () => {
    const onSelect = vi.fn()
    const s = useSupplierPicker(onSelect)
    s.allSuppliers.value = [{ id: '1', name: 'Muster' }, { id: '2', company: 'Zeltbau' }] as never
    s.supplierSearch.value = 'ZELT'
    s.filterSuppliers()
    expect(s.filteredSuppliers.value.map((a) => a.id)).toEqual(['2'])
    s.selectSupplier(s.filteredSuppliers.value[0])
    s.clearSupplier()
    expect(onSelect.mock.calls).toEqual([['2'], ['']])
  })
})
