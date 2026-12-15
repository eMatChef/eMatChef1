import apiClient from './apiClient'

/** `app`: Schlüssel in locales/de.json; `detail`: locales/help/de.json (ausführlicher Teil `<bereich>.<thema>`, Doku-Seiten `pages.<gruppe>.<seite>.<feld>`); `menu`: config/docsMenu.json (Menü von docs.ematchef.ch, nur Superadmin). */
export type HelpTextFile = 'app' | 'detail' | 'menu'

export type HelpTextEdit = { file: HelpTextFile; key: string; value: string; accepted: string[] }
export type HelpTextChange = { file: HelpTextFile; key: string; value: string; base: string }
export type HelpTextRevision = { id: string; revision: number; value: string; base: string; author: string | null; created_at: string }

export async function getHelpTextEdits(): Promise<HelpTextEdit[]> {
  return (await apiClient.get<{ edits: HelpTextEdit[] }>('/api/public/help-texts/edits')).data.edits
}

export async function saveHelpTextEdits(changes: HelpTextChange[]): Promise<{ saved: number; edits: HelpTextEdit[] }> {
  return (await apiClient.post<{ saved: number; edits: HelpTextEdit[] }>('/api/help-texts/edits', { changes })).data
}

export async function getHelpTextHistory(file: HelpTextFile, key: string): Promise<HelpTextRevision[]> {
  return (await apiClient.get<{ history: HelpTextRevision[] }>('/api/help-texts/history', { params: { file, key } })).data.history
}
