import { useI18n } from 'vue-i18n'
import type { LogEntry } from '@/api/log'
import { useDepartmentRoleLabelsStore } from '@/stores/departmentRoleLabels'
import { formatForPrint } from '@/utils/publicCodeFormat'
import { logFieldValue } from './logEntryDisplay'

/** Felder mit festen Werten, die übersetzt werden */
const VALUE_LABELS: Record<string, string> = {
  'batch.origin': 'components.batchOwnership.origins',
  'batch.owner_kind': 'components.batchOwnership.owners',
  'movement.kind': 'components.materialMovements.kinds',
  'check.occasion': 'components.materialCheck.occasions',
  'check.result': 'components.materialCheck.results',
}

/** Texte für Protokolleinträge: Aktion, Feld, Wert, Datum (Verlaufsanzeige und CSV-Export). */
export function useLogEntryFormat() {
  const { t, te, tm, locale } = useI18n()

  function actionLabel(action: string): string {
    const key = `components.logHistoryPanel.actions.${action}`
    if (te(key)) return t(key)
    // Sicherheitsereignisse heissen wie im Sicherheitsprotokoll des Profils
    const security = `layout.profileModal.activity.events.${action}`
    return te(security) ? t(security) : action
  }

  function fieldLabel(field: string): string {
    const rows = tm('components.logHistoryPanel.fields') as Record<string, string> | undefined
    if (rows && typeof rows[field] === 'string') return rows[field]
    // Einstellungen des Departments heissen `<bereich>.<name>`
    const group = `components.logHistoryPanel.settingGroups.${field.split('.')[0]}`
    return field.includes('.') && te(group) ? `${t(group)}: ${field.split('.').slice(1).join('.')}` : field
  }

  function intlLocale(): string {
    const s = String(locale.value || 'de').replace('_', '-')
    if (s.toLowerCase().startsWith('de')) return 'de-CH'
    if (s.toLowerCase().startsWith('en')) return 'en-GB'
    return s
  }

  function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString(intlLocale(), { day: '2-digit', month: '2-digit', year: 'numeric' })
  }

  function formatTime(iso: string): string {
    return new Date(iso).toLocaleTimeString(intlLocale(), { hour: '2-digit', minute: '2-digit', second: '2-digit' })
  }

  function formatValue(entry: LogEntry, val: unknown, field: string, names: Record<string, string>, departmentId?: string | null): string {
    const text = logFieldValue(entry, field, val, t)
    if (text !== null) return text
    if (val === null || val === undefined || val === '') return t('components.materialDetail.emDash')
    if (typeof val === 'boolean') return val ? t('components.materialDetail.yes') : t('components.materialDetail.no')
    if (typeof val === 'object') return JSON.stringify(val)
    if ((field === 'role' && entry.action.startsWith('member.')) || field === 'assigned_role') {
      return useDepartmentRoleLabelsStore().labelFor(String(val), departmentId ?? entry.department_id, t)
    }
    if (/^\d{4}-\d{2}-\d{2}(T.+)?$/.test(String(val))) {
      return String(val).includes('T') ? `${formatDate(String(val))}, ${formatTime(String(val))}` : formatDate(`${val}T00:00`)
    }
    if (field === 'public_code') return formatForPrint(String(val))
    const label = `${VALUE_LABELS[field]}.${String(val)}`
    if (field in VALUE_LABELS && te(label)) return t(label)
    return names[String(val)] ?? String(val)
  }

  return { actionLabel, fieldLabel, formatValue, formatDate, formatTime }
}
