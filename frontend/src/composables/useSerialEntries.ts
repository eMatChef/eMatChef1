import { computed, ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import { localizedBarcodeScannerError } from '@/utils/barcodeScannerErrors'

export interface SerialEntry {
  id: number
  serial_number: string
  label: string
  notes: string
  location_mode: 'slot' | 'kiste'
  storage_address_id: string
  rack_id: string
  slot_id: string
  container_batch_id: string
}

type SerialEntriesOptions<T extends SerialEntry> = {
  /** Ergänzt Felder, die nur eine der Masken führt. */
  createEntry: (base: SerialEntry) => T
  preferredStorageAddressId: () => string
  /** Präfix, wenn das Feld leer ist. */
  defaultPrefix: () => string
  /** Nach dem letzten Scan gleich eine leere Zeile für die nächste Nummer anlegen. */
  appendRowAfterScan?: boolean
}

/** Seriennummern erfassen, scannen und fortlaufend erzeugen (Artikel-Wizard und Chargen-Dialog). */
export function useSerialEntries<T extends SerialEntry>(options: SerialEntriesOptions<T>) {
  const { t } = useI18n()
  const toast = useToast()

  const serialEntries = ref([]) as Ref<T[]>
  let idCounter = 0
  const serialScannerActive = ref(false)
  const serialScannerTargetId = ref<number | null>(null)
  const serialLocationSameForAll = ref(true)
  const serialAutoGenerateEnabled = ref(false)
  const autoGenPrefix = ref('')
  const autoGenStart = ref(1)
  const autoGenPad = ref(3)
  const autoGenCount = ref(5)

  const serializedQty = computed(() => serialEntries.value.filter((e) => (e.serial_number || '').trim()).length)

  const hasIncompleteSerialLocations = computed(
    () =>
      !serialLocationSameForAll.value &&
      serialEntries.value
        .filter((e) => e.serial_number.trim())
        .some((e) => (e.location_mode === 'kiste' ? !e.container_batch_id : !e.rack_id || !e.slot_id)),
  )

  function autoGenNumbers(): string[] {
    const prefix = (autoGenPrefix.value || '').trim() || options.defaultPrefix()
    const start = Math.max(1, autoGenStart.value)
    const pad = Math.max(1, Math.min(6, autoGenPad.value || 3))
    const count = Math.max(1, Math.min(100, autoGenCount.value || 1))
    return Array.from({ length: count }, (_, i) => prefix + String(start + i).padStart(pad, '0'))
  }

  const autoGenPreview = computed(() => {
    const numbers = autoGenNumbers()
    if (numbers.length <= 2) return numbers.join(', ')
    return t('components.batchModal.autoGenRange', {
      first: numbers[0],
      last: numbers[numbers.length - 1],
      count: numbers.length,
    })
  })

  function newEntry(serialNumber = ''): T {
    return options.createEntry({
      id: ++idCounter,
      serial_number: serialNumber,
      label: '',
      notes: '',
      location_mode: 'slot',
      storage_address_id: options.preferredStorageAddressId(),
      rack_id: '',
      slot_id: '',
      container_batch_id: '',
    })
  }

  function addSerialNumber() {
    serialEntries.value.push(newEntry())
  }

  function removeSerialNumber(id: number) {
    serialEntries.value = serialEntries.value.filter((e) => e.id !== id)
    if (serialScannerTargetId.value === id) serialScannerTargetId.value = null
  }

  /** Ersetzt die Liste durch fortlaufende Nummern. */
  function generateSerialNumbers() {
    serialEntries.value = autoGenNumbers().map((n) => newEntry(n))
  }

  function onSerialEntryStorageAddressChange(entry: SerialEntry) {
    entry.rack_id = ''
    entry.slot_id = ''
  }

  const lastEntryId = () => serialEntries.value[serialEntries.value.length - 1]?.id ?? null

  function openSerialScannerFor(id: number) {
    serialScannerTargetId.value = id
    serialScannerActive.value = true
  }

  function toggleSerialScanner() {
    if (serialScannerActive.value) {
      serialScannerActive.value = false
      return
    }
    const target = serialEntries.value.find((e) => !e.serial_number.trim()) ?? serialEntries.value[0]
    if (!target) addSerialNumber()
    serialScannerTargetId.value = target?.id ?? lastEntryId()
    serialScannerActive.value = true
  }

  function onSerialDetected(payload: { text: string }) {
    const value = payload.text.trim()
    if (!value) return
    let target =
      serialEntries.value.find((e) => e.id === serialScannerTargetId.value) ??
      serialEntries.value.find((e) => !e.serial_number.trim())
    if (!target) {
      addSerialNumber()
      target = serialEntries.value[serialEntries.value.length - 1]
    }
    target.serial_number = value

    const nextEmpty = serialEntries.value.find((e) => !e.serial_number.trim())
    if (!nextEmpty && options.appendRowAfterScan) {
      addSerialNumber()
      serialScannerTargetId.value = lastEntryId()
      return
    }
    serialScannerTargetId.value = nextEmpty?.id ?? null
  }

  function onSerialScannerError(message: string) {
    toast.error(localizedBarcodeScannerError(message, t))
  }

  function resetSerialEntries() {
    serialEntries.value = []
    serialScannerActive.value = false
    serialScannerTargetId.value = null
    serialLocationSameForAll.value = true
    serialAutoGenerateEnabled.value = false
    autoGenPrefix.value = ''
    autoGenStart.value = 1
    autoGenPad.value = 3
    autoGenCount.value = 5
  }

  return {
    serialEntries,
    serialScannerActive,
    serialScannerTargetId,
    serialLocationSameForAll,
    serialAutoGenerateEnabled,
    autoGenPrefix,
    autoGenStart,
    autoGenPad,
    autoGenCount,
    autoGenPreview,
    serializedQty,
    hasIncompleteSerialLocations,
    addSerialNumber,
    removeSerialNumber,
    generateSerialNumbers,
    onSerialEntryStorageAddressChange,
    openSerialScannerFor,
    toggleSerialScanner,
    onSerialDetected,
    onSerialScannerError,
    resetSerialEntries,
  }
}
