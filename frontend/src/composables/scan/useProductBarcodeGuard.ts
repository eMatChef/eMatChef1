import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import { isOwnPublicCode } from '@/utils/publicCodeFormat'

/** EAN- und Barcode-Felder: meldet einen eMatChef-Code und gibt dann false zurück. Das Speichern lehnt der Server ab. */
export function useProductBarcodeGuard(): (text: string) => boolean {
  const { t } = useI18n()
  const toast = useToast()
  return (text) => {
    if (!isOwnPublicCode(text)) return true
    toast.error(t('components.labelScan.ownCodeAsBarcode'))
    return false
  }
}
