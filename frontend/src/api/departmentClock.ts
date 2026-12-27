import apiClient from './apiClient'

export type DepartmentClockMode = 'real' | 'demo' | 'dev'

/** Schnellwahl der Demo-Uhr: vom Server aus Anlasszeitraum und fixen Daten (Aufbau, Abbau) abgeleitet. */
export type DepartmentClockPresetKey = 'months_before_5' | 'months_before_2' | 'build' | 'during_event' | 'teardown' | 'months_after_2'

export interface DepartmentClockPreset {
  key: DepartmentClockPresetKey
  /** Naive Wandzeit `YYYY-MM-DDTHH:mm:ss`. */
  at: string
}

export type DepartmentClockPointKey = 'created' | 'approved' | 'week_before' | 'packing' | 'during' | 'returned' | 'completed'

/** Lager oder Anlass der Demo-Zeitleiste mit den Zeitpunkten, zu denen die Uhr springen kann (vom Server, nach Zeit sortiert). */
export interface DepartmentClockEvent {
  key: string
  label: string
  /** Naive Wandzeit `YYYY-MM-DDTHH:mm:ss`. */
  start: string
  end: string
  points: Array<{ key: DepartmentClockPointKey; at: string }>
}

/** Fachzeit eines Departments (BusinessClock). Security-/Token-Zeit ist davon unabhängig. */
export interface DepartmentClock {
  mode: DepartmentClockMode
  /** Naive Wandzeit `YYYY-MM-DDTHH:mm:ss` (ohne Zeitzone, wie alle Grossanlass-Zeiten). */
  now: string
  real_now: string
  offset_seconds: number
  can_travel: boolean
  /** Leer für Departments ohne Grossanlass-Konfiguration. */
  presets?: DepartmentClockPreset[]
  /** Nur im normalen Demo-Department (lokal und Develop), sonst leer. */
  events?: DepartmentClockEvent[]
}

const base = (departmentId: string) => `/api/departments/${departmentId}/clock`

export async function getDepartmentClock(departmentId: string): Promise<DepartmentClock> {
  const response = await apiClient.get<DepartmentClock>(base(departmentId))
  return response.data
}

/** Der Server verlangt eine Bestätigung: der Sprung liegt vor bereits abgespielten Schritten (Demo wird zurückgesetzt). */
export function isRewindRequired(error: unknown): boolean {
  const response = (error as { response?: { status?: number; data?: { rewind_required?: boolean } } })?.response
  return response?.status === 409 && response.data?.rewind_required === true
}

/** Setzt die simulierte Zeit (naive Wandzeit); der Server berechnet den Offset. `confirmRewind` bestätigt einen Rückwärtssprung. */
export async function setDepartmentClock(departmentId: string, now: string, confirmRewind = false): Promise<DepartmentClock> {
  const response = await apiClient.put<DepartmentClock>(base(departmentId), confirmRewind ? { now, confirm_rewind: true } : { now })
  return response.data
}

/** Zurück zum Demo-Ausgangspunkt (Demo) bzw. zur realen Zeit (Dev). */
export async function resetDepartmentClock(departmentId: string, confirmRewind = false): Promise<DepartmentClock> {
  const response = await apiClient.delete<DepartmentClock>(base(departmentId), confirmRewind ? { params: { confirm_rewind: 1 } } : undefined)
  return response.data
}
