import apiClient from './apiClient'

export const MONITORING_TABS = ['overview', 'server', 'api', 'database', 'usage', 'jobs', 'backups', 'alerts'] as const
export type MonitoringTab = (typeof MONITORING_TABS)[number]

export const MONITORING_RANGES = ['1h', '24h', '7d', '30d', '90d', '1y', 'custom'] as const
export type MonitoringRange = (typeof MONITORING_RANGES)[number]

export type MetricUnit =
  | 'count' | 'percent' | 'seconds' | 'age' | 'bytes' | 'bytes_per_second' | 'per_second' | 'ok'
export type MetricState = 'ok' | 'warning' | 'critical' | 'none'
export type MetricLabels = Record<string, string | null>
/** Zeitpunkt in Unix-Sekunden und Wert */
export type MetricPoint = [number, number]

export interface StatPanel {
  id: string
  kind: 'stat'
  unit: MetricUnit
  value: number | null
  state: MetricState | null
}

export interface MetricSeries {
  query: string
  labels: MetricLabels
  previous_week: boolean
  points: MetricPoint[]
}

export interface SeriesPanel {
  id: string
  kind: 'series'
  unit: MetricUnit
  warning: number | null
  critical: number | null
  series: MetricSeries[]
}

export interface TablePanel {
  id: string
  kind: 'table'
  labels: string[]
  columns: Array<{ id: string; unit: MetricUnit }>
  rows: Array<{
    labels: MetricLabels
    cells: Record<string, { value: number; state: MetricState | null } | undefined>
    state: MetricState | null
  }>
  range_seconds: number
}

export type MetricPanel = StatPanel | SeriesPanel | TablePanel

export interface MonitoringAlert {
  name: string | null
  severity: 'warning' | 'critical'
  service: string | null
  instance: string | null
  started_at: number
  started_before: boolean
  ended_at: number | null
  open: boolean
}

export interface UsageOverview {
  generated_at: number
  users: number
  active_users: number
  departments: number
}

export interface UsageDetails extends UsageOverview {
  period: { generated_at: number; logins: number; users: number; departments: number }
  inventory: { generated_at: number; materials: number; batches: number; codes: number }
  by_department: {
    generated_at: number
    limit: number
    rows: Array<{ name: string; members: number; materials: number; batches: number; codes: number }>
  }
}

export interface MailStatistics {
  generated_at: number
  rows: Array<{ kind: string; sent: number; failed: number; last_failed_at: number | null }>
}

export interface MonitoringScope {
  configured: boolean
  available: boolean
  environments: string[]
}

export interface MonitoringData {
  /** false = Prometheus fehlt oder antwortet nicht; Werte aus der eigenen Datenbank können trotzdem dabei sein */
  available: boolean
  generated_at?: number
  range?: { start: number; end: number; step: number }
  compared?: boolean
  panels?: MetricPanel[]
  open_alerts?: number
  alerts?: MonitoringAlert[]
  precision?: number
  usage?: UsageOverview | UsageDetails
  mail?: MailStatistics
}

export interface MonitoringFilter {
  environment: string
  range: MonitoringRange
  from?: string
  to?: string
  compare: boolean
}

export async function getMonitoringScope(): Promise<MonitoringScope> {
  const { data } = await apiClient.get<MonitoringScope>('/api/admin/system-monitoring')
  return data
}

export async function getMonitoringTab(tab: MonitoringTab, filter: MonitoringFilter): Promise<MonitoringData> {
  const { data } = await apiClient.get<MonitoringData>(`/api/admin/system-monitoring/${tab}`, {
    params: {
      environment: filter.environment || undefined,
      range: filter.range,
      from: filter.range === 'custom' ? filter.from : undefined,
      to: filter.range === 'custom' ? filter.to : undefined,
      compare: filter.compare ? 1 : undefined,
    },
  })
  return data
}
