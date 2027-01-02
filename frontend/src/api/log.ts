import apiClient from './apiClient'

/** Änderung eines Felds; ältere Einträge können auch einen blossen Wert enthalten. */
export interface LogChange {
  old: unknown
  new: unknown
}

export interface LogEntry {
  id: string
  occurred_at: string
  actor: { id: string; name: string | null } | null
  actor_kind: 'user' | 'system' | 'cron' | 'import' | 'guest' | 'label_service'
  /** Fester Schlüssel `<bereich>.<aktion>`, z. B. `material.created`, `batch.moved` */
  action: string
  subject: { type: string; id: string }
  related: { type: string; id: string }[]
  changes: Record<string, LogChange | unknown>
  note: string | null
}

export interface LogPage {
  items: LogEntry[]
  /** Heutige Namen zu IDs in `changes` (Lagerort, Person, Gruppe, Adresse …) sowie der Aktivität bzw. des Tickets in `subject`, Chargen aus `related` unter `batch:<id>`; Gelöschtes fehlt */
  names: Record<string, string>
  next_cursor: string | null
}

/**
 * Verlauf eines Objekts, neueste zuerst; `subject` als `<typ>:<id>` (Typen `material`, `batch`, `activity`, `workshop_ticket`,
 * `group`, `rack`, `address`) oder `member:<user>:<department>`,
 * `action` begrenzt auf Aktionen mit diesem Anfang, z. B. `activity.pack_`.
 */
export async function getLog(subject: string, cursor?: string | null, action?: string): Promise<LogPage> {
  const response = await apiClient.get<LogPage>('/api/log', { params: { subject, cursor: cursor || undefined, action } })
  return response.data
}
