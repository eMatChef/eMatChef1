import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { intlLocaleForUiLanguage } from '@/config/languages'

/** Beschriftung von Labels: bekannte Werte übersetzt, neue Server und Dienste unverändert. */
export function useMetricLabels() {
  const { t, te, locale: uiLocale } = useI18n()
  const locale = computed(() => intlLocaleForUiLanguage(uiLocale.value))

  function labelText(label: string, value: string | null | undefined): string {
    if (!value) return t('systemMonitoring.unnamed')
    const key = `systemMonitoring.labelValues.${label}.${value}`
    // Werte mit Punkt (Hostnamen) wären ein Pfad im Schlüssel.
    return !value.includes('.') && (te(key) || te(key, 'de')) ? t(key) : value
  }

  return { labelText, locale }
}
