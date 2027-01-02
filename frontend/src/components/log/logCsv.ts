import type { LogPage } from '@/api/log'
import type { useLogEntryFormat } from './useLogEntryFormat'
import { logEntryLines, logFieldChanges } from './logEntryDisplay'

/** CSV mit Semikolon und BOM (Excel in der Schweiz); Zellen, die Excel als Formel läse, erhalten ein Hochkomma. */
export function logToCsv(
  page: LogPage,
  t: Parameters<typeof logEntryLines>[1],
  format: ReturnType<typeof useLogEntryFormat>,
  areaLabel: (area: string) => string,
): string {
  const cell = (value: string) => `"${(/^[=+\-@\t\r]/.test(value) ? `'${value}` : value).replace(/"/g, '""')}"`
  const head = ['time', 'person', 'area', 'action', 'object', 'changes', 'note'].map((key) => t(`components.logOverview.csv.${key}`))
  const rows = page.items.map((e) => {
    const value = (v: unknown, field: string) => format.formatValue(e, v, field, page.names)
    const changes =
      logEntryLines(e, t, page.names) ??
      logFieldChanges(e, page.names).map(([field, c]) => `${format.fieldLabel(field)}: ${c.old === undefined ? '' : `${value(c.old, field)} → `}${value(c.new, field)}`)
    return [
      `${format.formatDate(e.occurred_at)} ${format.formatTime(e.occurred_at)}`,
      e.actor?.name || t(e.actor_kind === 'label_service' ? 'labelService.title' : 'components.logHistoryPanel.userSystem'),
      areaLabel(e.area ?? ''),
      format.actionLabel(e.action),
      page.names[e.subject.id] ?? '',
      changes.join(' | '),
      e.note ?? '',
    ]
  })
  return `\uFEFF${[head, ...rows].map((row) => row.map(cell).join(';')).join('\r\n')}\r\n`
}
