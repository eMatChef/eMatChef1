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
  actor_kind: 'user' | 'system' | 'cron' | 'import' | 'guest'
  /** Fester Schlüssel `<bereich>.<aktion>`, z. B. `material.created`, `batch.moved` */
  action: string
  subject: { type: string; id: string }
  related: { type: string; id: string }[]
  changes: Record<string, LogChange | unknown>
  note: string | null
}

export interface LogPage {
  items: LogEntry[]
  /** Namen von Regal, Fach und Kiste zu den IDs in `changes`; Gelöschtes fehlt */
  names: Record<string, string>
  next_cursor: string | null
}

/** Verlauf eines Objekts, neueste zuerst; `subject` als `<typ>:<id>`, z. B. `material:mit…` oder `batch:mba…`. */
export async function getLog(subject: string, cursor?: string | null): Promise<LogPage> {
  const response = await apiClient.get<LogPage>('/api/log', { params: { subject, cursor: cursor || undefined } })
  return response.data
}
