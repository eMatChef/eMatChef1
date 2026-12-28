import { ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  getRackContents,
  getStorageOverview,
  type ContainerBatch,
  type StorageOverviewResponse,
  type StorageRack,
  type StorageSlot,
} from '@/api/storageLocations'
import { formatContainerBatchOptionFullLabel } from '@/utils/containerBatchLabel'
import {
  formatFachSelectPreviewLine,
  formatRackSlotsDirectPreview,
  summarizeMaterialsForPreview,
} from '@/utils/storageSlotContentPreview'

type StoragePreviewTexts = {
  loading: () => string
  pickRack?: () => string
  pickSlot?: () => string
  pickContainer?: () => string
}

/** Inhaltsvorschau und Beschriftung von Gestell, Fach und Kiste bei der Lagerplatzwahl. */
export function useStoragePreviews(
  departmentId: () => string,
  containerBatches: Ref<ContainerBatch[]>,
  texts: StoragePreviewTexts,
) {
  const { t } = useI18n()
  const rackPreviewTitles = ref<Record<string, string>>({})
  const slotPreviewTitles = ref<Record<string, string>>({})
  const overview = ref<StorageOverviewResponse | null>(null)

  async function prefetchStorageOverview() {
    if (overview.value) return
    overview.value = await getStorageOverview(departmentId()).catch(() => null)
  }

  function resolveContainerBatchLabel(containerBatchId: string): string {
    const cb = containerBatches.value.find((c) => c.id === containerBatchId)
    if (!cb) return ''
    return (cb.label || cb.serial_number || cb.display_label || cb.material_name || '').trim()
  }

  async function prefetchRackPreview(rackId: string) {
    if (!rackId || rackPreviewTitles.value[rackId]) return
    await prefetchStorageOverview()
    const rack = overview.value?.racks?.find((r) => r.id === rackId)
    let text = ''
    if (rack?.slots?.length) {
      text = formatRackSlotsDirectPreview(rack.slots, resolveContainerBatchLabel).trim()
    }
    if (!text) {
      const data = await getRackContents(rackId).catch(() => null)
      const items = (data?.contents || []).map((c: { material_name: string; qty: number }) => ({
        material_name: c.material_name || t('common.material'),
        qty: Number(c.qty || 0),
      }))
      text = summarizeMaterialsForPreview(items)
    }
    rackPreviewTitles.value = {
      ...rackPreviewTitles.value,
      [rackId]: text.trim() ? text : t('components.batchModal.previewEmpty'),
    }
  }

  async function prefetchSlotPreview(rackId: string, slotId: string) {
    if (!rackId || !slotId) return
    const key = `${rackId}:${slotId}`
    if (slotPreviewTitles.value[key]) return
    await prefetchStorageOverview()
    const rack = overview.value?.racks?.find((r) => r.id === rackId)
    const slot = rack?.slots?.find((s) => String(s.id) === String(slotId))
    slotPreviewTitles.value = {
      ...slotPreviewTitles.value,
      [key]: formatFachSelectPreviewLine(slot?.contents || []),
    }
  }

  async function prefetchSlotPreviewsForRack(rackId: string) {
    if (!rackId) return
    await prefetchStorageOverview()
    const rack = overview.value?.racks?.find((r) => r.id === rackId)
    if (!rack?.slots?.length) return
    const next = { ...slotPreviewTitles.value }
    for (const slot of rack.slots) {
      const key = `${rackId}:${String(slot.id)}`
      if (!next[key]) next[key] = formatFachSelectPreviewLine(slot.contents || [])
    }
    slotPreviewTitles.value = next
  }

  async function prefetchVisibleRackPreviews(racks: StorageRack[]) {
    await Promise.all(racks.slice(0, 20).map((rack) => prefetchRackPreview(rack.id)))
  }

  /** Nur der Gestellname; die Inhaltsvorschau steht im title-Tooltip. */
  function formatRackOptionLabel(rack: StorageRack): string {
    return rack.name
  }

  function formatSlotOptionLabel(rackId: string, slot: StorageSlot): string {
    const preview = (slotPreviewTitles.value[`${rackId}:${String(slot.id)}`] || '').trim()
    return preview ? `${slot.name} · ${preview}` : slot.name
  }

  function getRackPreviewTitle(rackId: string): string {
    if (!rackId) return texts.pickRack?.() ?? ''
    return rackPreviewTitles.value[rackId] || texts.loading()
  }

  function getSlotPreviewTitle(rackId: string, slotId: string): string {
    if (!rackId || !slotId) return texts.pickSlot?.() ?? ''
    return slotPreviewTitles.value[`${rackId}:${slotId}`] || texts.loading()
  }

  function getContainerPreviewTitle(containerBatchId: string): string {
    if (!containerBatchId) return texts.pickContainer?.() ?? ''
    const cb = containerBatches.value.find((c) => c.id === containerBatchId)
    return cb ? formatContainerBatchOptionFullLabel(cb) : ''
  }

  return {
    rackPreviewTitles,
    slotPreviewTitles,
    prefetchStorageOverview,
    prefetchRackPreview,
    prefetchSlotPreview,
    prefetchSlotPreviewsForRack,
    prefetchVisibleRackPreviews,
    formatRackOptionLabel,
    formatSlotOptionLabel,
    getRackPreviewTitle,
    getSlotPreviewTitle,
    getContainerPreviewTitle,
  }
}
