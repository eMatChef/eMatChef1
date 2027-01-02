import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { getStorageOverview, type StorageOverviewRack } from '@/api/storageLocations'
import { useToast } from '@/composables/useToast'
import { resolveScanInput } from '@/composables/scan/useScanResolve'
import { useUnassignedLabelScan } from '@/composables/scan/useUnassignedLabelScan'
import {
  navigateToAppActivityDetail,
  navigateToAppGaCharge,
  navigateToAppMaterialDetail,
  navigateToAppWorkshopTicket,
} from '@/utils/qrAppNavigation'
import { qrInternalTarget } from '@/utils/qrRoute'

/** Gescanntes Regal/Fach/Lager: Liste zeigt nur Artikel mit Bestand dort. */
export type ScanStorageFilter = { label: string; materialIds: Set<string> }

function materialIdsAt(racks: StorageOverviewRack[], level: 'l' | 'r' | 's', entityId: string): Set<string> {
  const ids = new Set<string>()
  for (const rack of racks) {
    if (level === 'l' && rack.storage_address_id !== entityId) continue
    if (level === 'r' && rack.id !== entityId) continue
    for (const slot of rack.slots) {
      if (level === 's' && slot.id !== entityId) continue
      for (const content of slot.contents) ids.add(content.material_id)
    }
  }
  return ids
}

/**
 * Scan in der Inventarübersicht: Artikel/Charge öffnen, Lagerort filtern, sonst als Textsuche stehen lassen.
 * Das Suchfeld liefert nur den Text; hier steht, was der Scan auf diesem Bildschirm bewirkt.
 */
export function useScanShowMaterial(deps: {
  departmentId: () => string
  setSearchText: (text: string) => void
  setStorageFilter: (filter: ScanStorageFilter) => void
}) {
  const router = useRouter()
  const toast = useToast()
  const { t } = useI18n()
  const handleUnassignedLabel = useUnassignedLabelScan()

  function noMatch(): void {
    toast.error(t('materialsView.scan.noMatch'))
  }

  async function handleScan(text: string): Promise<void> {
    const departmentId = deps.departmentId()
    if (!departmentId) return
    let result
    try {
      result = await resolveScanInput(text, departmentId)
    } catch {
      noMatch()
      return
    }

    if (handleUnassignedLabel(result, departmentId)) return

    switch (result.kind) {
      case 'empty':
        return
      case 'material_code':
        navigateToAppMaterialDetail(router, departmentId, result.lookup.material.id, result.lookup.batch.id)
        return
      case 'material':
        navigateToAppMaterialDetail(router, departmentId, result.material.id)
        return
      case 'material_code_ambiguous':
        deps.setSearchText(text)
        return
      case 'text':
        noMatch()
        return
      case 'qr':
        break
    }

    const internal = qrInternalTarget(result.response)
    if (internal && internal.departmentId === departmentId) {
      if (internal.kind === 'material') navigateToAppMaterialDetail(router, departmentId, internal.materialId, internal.batchId)
      else if (internal.kind === 'ga_charge') navigateToAppGaCharge(router, departmentId, internal.commitmentId)
      else if (internal.kind === 'activity') navigateToAppActivityDetail(router, departmentId, internal.activityId)
      else navigateToAppWorkshopTicket(router, departmentId, internal.ticketId)
      return
    }

    const target = result.target
    const entityId = target.kind === 'storage' ? String(target.data.entity_id ?? '') : ''
    if (target.kind !== 'storage' || !entityId) {
      noMatch()
      return
    }
    try {
      const { racks } = await getStorageOverview(departmentId)
      deps.setSearchText('')
      deps.setStorageFilter({
        label: String(target.data.label ?? target.data.name ?? result.code),
        materialIds: materialIdsAt(racks, target.level, entityId),
      })
    } catch {
      noMatch()
    }
  }

  return { handleScan }
}
