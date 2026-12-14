import { ref } from 'vue'
import { getHelpTextEdits, type HelpTextEdit } from '@/api/helpTexts'
import { i18n } from '@/i18n'
import { editApplies, nestedMessage, shippedHelpNode, shippedHelpText } from '@/utils/helpTextOverlay'

/** Gültige bearbeitete Fassungen, modulweit (Schnellhilfe, Editor). */
const activeEdits = ref<HelpTextEdit[]>([])

/** Bearbeitete Hilfetexte sofort zeigen (Entscheid PO 2026-12-08), bis der Release sie bringt. Nur Deutsch. */
export function applyHelpTextEdits(edits: HelpTextEdit[]): void {
  activeEdits.value = edits.filter((edit) => editApplies(edit, shippedHelpText(edit.file, edit.key)))
  for (const edit of activeEdits.value) {
    if (edit.file === 'app') i18n.global.mergeLocaleMessage('de', nestedMessage(edit.key, edit.value))
  }
}

export async function loadHelpTextEdits(): Promise<void> {
  try {
    applyHelpTextEdits(await getHelpTextEdits())
  } catch {
    // Ohne Überlagerung gilt der ausgelieferte Text; die Hilfe bleibt nutzbar.
  }
}

/** Aktueller deutscher Text (Überlagerung, sonst ausgeliefert). */
export function currentHelpText(file: HelpTextEdit['file'], key: string): string {
  return activeEdits.value.find((edit) => edit.file === file && edit.key === key)?.value ?? shippedHelpText(file, key)
}

/**
 * Abschnitte unter `parentKey` (Punkte `p1…` der Kurzhilfe, Fragen-Ids der GA-Hilfe), in Reihenfolge. Deutsch gibt die Abschnitte
 * vor, andere Sprachen fallen pro Text auf Deutsch zurück. Leerer Text (`leaf` bei Fragen: `q`) = Abschnitt entfernt.
 */
export function helpSectionIds(parentKey: string, leaf?: string, file: HelpTextEdit['file'] = 'app'): string[] {
  const shipped = shippedHelpNode(file, parentKey)
  const ids = new Set(shipped && typeof shipped === 'object' ? Object.keys(shipped) : [])
  for (const edit of activeEdits.value) {
    if (edit.file === file && edit.key.startsWith(`${parentKey}.`)) ids.add(edit.key.slice(parentKey.length + 1).split('.')[0])
  }
  return [...ids].filter((id) => currentHelpText(file, leaf ? `${parentKey}.${id}.${leaf}` : `${parentKey}.${id}`) !== '')
}

/** Punkte der Department-Kurzhilfe (`p1`, `p2`, …), nach Nummer. */
export function helpPointIds(topicId: string): string[] {
  const num = (id: string) => Number(id.slice(1))
  return helpSectionIds(`help.quick.topics.${topicId}`)
    .filter((id) => /^p\d+$/.test(id))
    .sort((a, b) => num(a) - num(b))
}

/** Häufige Fragen eines GA-Kapitels. */
export function gaFaqIds(topicId: string): string[] {
  return helpSectionIds(`grossanlass.help.topics.${topicId}.faq`, 'q')
}

/** Gruppen der Doku-Seiten von docs.ematchef.ch (help/de.json `pages.<gruppe>`), in Sidebar-Reihenfolge. */
export const DOCS_PAGE_GROUPS = ['start', 'project', 'guides', 'dev'] as const
export type DocsPageGroup = (typeof DOCS_PAGE_GROUPS)[number]

/** Doku-Seiten einer Gruppe; leerer Titel = Seite entfernt. */
export function docsPageIds(group: DocsPageGroup): string[] {
  return helpSectionIds(`pages.${group}`, 'title', 'detail')
}
