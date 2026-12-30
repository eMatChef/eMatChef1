import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from '@/composables/useToast'
import type { ScanResolveResult } from '@/composables/scan/useScanResolve'
import { navigateToAppNewMaterialWithLabel } from '@/utils/qrAppNavigation'

/** Freies, vorgedrucktes Etikett: mit `material.manage` den Material-Wizard öffnen, sonst nur ein Hinweis. true = erledigt. */
export function useUnassignedLabelScan() {
  const router = useRouter()
  const toast = useToast()
  const { t } = useI18n()

  return (result: ScanResolveResult, departmentId: string): boolean => {
    if (result.kind !== 'qr' || result.response.state !== 'reserved') return false
    // Das Department steht nur in der Antwort, wenn die Person den Code zuordnen darf.
    if (result.response.department?.id === departmentId) navigateToAppNewMaterialWithLabel(router, departmentId, result.code)
    else toast.info(t('public.qr.reservedText'))
    return true
  }
}
