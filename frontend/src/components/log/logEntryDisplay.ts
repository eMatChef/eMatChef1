import type { Composer } from 'vue-i18n'
import type { ActivityStockAdjustment } from '@/api/activities'
import type { LogChange, LogEntry } from '@/api/log'
import { formatForPrint } from '@/utils/publicCodeFormat'

type T = Composer['t']
type Row = Record<string, unknown>
type Names = Record<string, string>

const GROUPED_ACTIONS = ['activity.pack_move', 'activity.pack_moveback', 'activity.pack_container_bulk']
const GROUP_WINDOW_MS = 2 * 60 * 1000

const num = (v: unknown) => Math.max(0, Number(v ?? 0) || 0)
const rows = (v: unknown): Row[] => (Array.isArray(v) ? (v as Row[]) : [])

/** Übersetzung oder `fallback`, wenn der Schlüssel fehlt (berücksichtigt die Ersatzsprache, anders als `te`). */
export function label(t: T, key: string, fallback: string, params: Record<string, unknown> = {}): string {
  const text = t(key, params)
  return text === key ? fallback : text
}

/** Pack-Buchungen derselben Person im selben Schritt innert 2 Minuten ergeben eine Zeile; `entries` neueste zuerst. */
export function groupLogEntries(entries: LogEntry[]): LogEntry[][] {
  const key = (e: LogEntry) => [e.actor?.id, e.action, e.subject.id, e.changes.journey_step ?? e.changes.stage_to].join('|')
  const groups: LogEntry[][] = []
  for (const entry of entries) {
    const group = groups[groups.length - 1]
    const first = group?.[0]
    if (
      first &&
      GROUPED_ACTIONS.includes(entry.action) &&
      key(first) === key(entry) &&
      Date.parse(first.occurred_at) - Date.parse(entry.occurred_at) <= GROUP_WINDOW_MS
    ) {
      group.push(entry)
    } else {
      groups.push([entry])
    }
  }
  return groups
}

export function groupTitle(group: LogEntry[], t: T): string {
  const step = packStep(group[0].changes, t)
  return step
    ? t('activities.history.packAggregateTitle', { step, count: group.length })
    : t('activities.history.packAggregateTitleNoStep', { count: group.length })
}

/** Ganze Zeilen statt Feld alt → neu, wo Felder allein nicht lesbar sind (Packen, Positionen, Kistencheck, Etiketten); sonst `null`. */
export function logEntryLines(e: LogEntry, t: T, names: Names = {}): string[] | null {
  const ch = e.changes as Row
  const name = (row: Row) => String(row.material_name ?? '').trim() || t('common.material')
  if (e.action.startsWith('label_order.')) return [t('components.logHistoryPanel.labelOrder', { number: String(ch.number ?? '') })]
  switch (e.action) {
    case 'activity.pack_move':
    case 'activity.pack_moveback': {
      const line = t(e.action === 'activity.pack_move' ? 'activities.history.packMoveLine' : 'activities.history.packMoveBackLine', {
        name: name(ch),
        qty: num(ch.quantity),
        step: packStep(ch, t),
      })
      const source = { scan: 'activities.history.packSourceScan', bulk: 'activities.history.packSourceBulk' }[String(ch.source)]
      return [source ? `${line} ${t(source)}` : line]
    }
    case 'activity.pack_container_bulk': {
      const box = String(ch.container_label ?? t('activities.history.packContainerFallback'))
      if (ch.mode === 'return_all') return [t('activities.history.packContainerReturnAll', { label: box })]
      if (ch.mode === 'unissue_all') return [t('activities.history.packContainerUnissueAll', { label: box })]
      return [t('activities.history.packContainerIssueAll', { label: box, step: packStep(ch, t) })]
    }
    case 'activity.material_changed':
      return [
        ...rows(ch.added).map((r) => t('activities.history.materialAdded', { name: name(r), n: num(r.quantity) })),
        ...rows(ch.removed).map((r) => t('activities.history.materialRemoved', { name: name(r), n: num(r.quantity) })),
        ...rows(ch.quantity_changed).map((r) =>
          t('activities.history.materialQuantityChanged', { name: name(r), old: num(r.old), new: num(r.new) }),
        ),
      ]
    case 'activity.stock_adjustment':
      return rows(ch.adjustments).map((r) =>
        // Ohne `kind`: bei der Rücknahme erfasste Differenz, nicht gebucht
        r.kind
          ? stockAdjustmentLine(r as unknown as ActivityStockAdjustment, t)
          : t('activities.history.stockAdjustmentLine', { name: name(r), missing: num(r.missing), damaged: num(r.damaged) }),
      )
    case 'activity.pack_reset_cancel':
      return [
        t('activities.history.packResetCancelPreviousStatus', {
          status: label(t, `activities.status.${ch.previous_status}`, String(ch.previous_status ?? '')),
        }),
      ]
    case 'activity.pack_crate_check': {
      const result = { ok: 'crateCheckResultOk', incomplete: 'crateCheckResultIncomplete' }[String(ch.result)]
      return [...(result ? [t(`activities.history.${result}`)] : []), ...rows(ch.lines).map((r) => crateCheckLine(r, name(r), t))]
    }
    case 'batch.label_ordered':
    case 'batch.label_delivered':
    case 'batch.label_cancelled':
    case 'batch.label_origin':
      return [
        ...(ch.order_number ? [t('components.logHistoryPanel.labelOrder', { number: String(ch.order_number) })] : []),
        ...rows(ch.labels).map((r) => [
          names[`batch:${r.batch_id}`],
          formatForPrint(String(r.public_code)),
          r.product ? t('namedLabels.choice', { copies: num(r.copies), name: String(r.product) }) : '',
          r.new ? `${originLabel(r.old, t)} → ${originLabel(r.new, t)}` : '',
        ].filter(Boolean).join(' · ')),
      ]
    default:
      return null
  }
}

const originLabel = (value: unknown, t: T) => label(t, `labelBadge.${value}`, label(t, `namedLabels.origins.${value}`, String(value)))

export function stockAdjustmentLine(a: ActivityStockAdjustment, t: T): string {
  const values = { kind: t(`components.materialMovements.kinds.${a.kind}`), name: a.material_name, reported: a.reported, booked: a.booked }
  return a.booked < a.reported ? t('activities.history.stockShortfall', values) : t('activities.history.stockBooked', values)
}

function packStep(ch: Row, t: T): string {
  const step = String(ch.journey_step ?? '')
  if (!step) return ''
  if (step === 'issue') return t('activities.materialJourney.step.issueLogistics')
  return label(t, `activities.materialJourney.step.${step}`, label(t, `activities.history.packStage_${step}`, step))
}

function crateCheckLine(line: Row, name: string, t: T): string {
  const status = String(line.status ?? 'ok')
  const missing = num(line.missing_qty)
  const replenish = num(line.replenish_qty)
  const qty = ['loss', 'repair', 'not_taken'].includes(status) ? missing : replenish || missing
  const parts = [`${name}: ${label(t, `activities.history.crateLineStatus_${status}`, status, { n: qty || 1 })}`]
  const note = typeof line.note === 'string' ? line.note.trim() : ''
  if (note) {
    parts.push(note)
  } else if (line.counted_qty != null && line.expected_qty != null) {
    parts.push(t('activities.history.lineIstSoll', { ist: Number(line.counted_qty), soll: Number(line.expected_qty) }))
  }
  return parts.join(' — ')
}

/** Aufzählungswerte je Feld; `status` und `type` hängen vom Bereich ab. */
const ENUMS: Record<string, string> = {
  'activity.status': 'activities.status',
  'activity.type': 'activities.type',
  'activity.issue_reported.type': 'workshop.simpleIssue',
  'workshop.status': 'workshop.status',
  'workshop.type': 'workshop.ticketType',
  phase: 'workshop.phase',
  priority: 'workshop.priority',
  strategy: 'components.logHistoryPanel.strategy',
  resolution_action: 'workshop.resolution',
  material_condition: 'workshop.condition',
  issue_report_type: 'workshop.simpleIssue',
  'group.role': 'components.logHistoryPanel.groupRole',
  address_type: 'settings.addressForm.types',
  'admin_join_request.status': 'components.logHistoryPanel.requestStatus',
  request_status: 'components.logHistoryPanel.requestStatus',
}

/** Technische Felder ohne Aussage für Leser. */
const HIDDEN = ['mail_kind', 'source', 'source_kind', 'started_at', 'completed_at', 'material_batch_status', 'inventory_task_status', 'cleaning_service_key', 'target_department_name', 'target_department_id', 'assigned_department_id', 'role_forced_to_mw']

/** Änderungen eines Eintrags als `[feld, {old, new}]`; blosse Werte haben kein `old`. */
export function logFieldChanges(e: LogEntry, names: Names): [string, LogChange][] {
  const result: [string, LogChange][] = []
  for (const [field, value] of Object.entries(e.changes)) {
    const plain = value === null || typeof value !== 'object' || !('old' in value || 'new' in value)
    if (HIDDEN.includes(field) || (field === 'status' && 'phase' in e.changes)) continue
    // Ohne Namen sagt eine blosse ID nichts; steht der Materialname daneben, ist sie doppelt
    if (plain && /_id$/.test(field) && !(typeof value === 'string' && names[value])) continue
    if (field === 'material_item_id' && 'material_name' in e.changes) continue
    result.push([field, plain ? { old: undefined, new: value } : (value as LogChange)])
  }
  return result
}

/** Lesbarer Wert für Aufzählungen und verschachtelte Werte; `null`, wenn der Wert so angezeigt wird, wie er ist. */
export function logFieldValue(e: LogEntry, field: string, value: unknown, t: T): string | null {
  if (typeof value === 'string') {
    const prefix = ENUMS[`${e.action}.${field}`] ?? ENUMS[`${e.action.split('.')[0]}.${field}`] ?? (/^(workshop|address|join_request)\./.test(e.action) ? ENUMS[field] : undefined)
    return prefix ? label(t, `${prefix}.${value}`, value) : null
  }
  if (value === null || typeof value !== 'object') return null
  const v = value as Row
  if (field === 'parts_consumed') {
    return rows(value)
      .map((r) => {
        const stock = r.stock as LogChange | undefined
        const part = `${num(r.quantity)}× ${r.material_name ?? t('common.material')}`
        return stock ? `${part} (${t('components.logHistoryPanel.stockChange', { old: stock.old, new: stock.new })})` : part
      })
      .join(', ')
  }
  if (field === 'writeoff_repurpose') return [v.quantity, v.quantity_unit, v.target_material_name].filter(Boolean).join(' ')
  if (field === 'cost_breakdown') {
    const parts: string[] = []
    if (v.labor_enabled && v.labor_total_chf) parts.push(t('workshop.history.costLabor', { hours: String(v.labor_hours ?? 0), amount: String(v.labor_total_chf) }))
    if (v.flat_rate_enabled && v.flat_rate_chf) parts.push(t('workshop.history.costFlatRate', { amount: String(v.flat_rate_chf) }))
    if (v.material_enabled && v.material_total_chf) parts.push(t('workshop.history.costMaterial', { amount: String(v.material_total_chf) }))
    return parts.join(' + ')
  }
  if (Array.isArray(value) && value.every((x) => x && typeof x === 'object' && 'name' in x)) return rows(value).map((r) => String(r.name)).join(', ')
  if (v.updated === true || field === 'repair_checklist') return t('components.logHistoryPanel.valueUpdated')
  return null
}
