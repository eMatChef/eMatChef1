import { ref } from 'vue'
import { getHelpTextEdits, type HelpTextEdit } from '@/api/helpTexts'
import { i18n } from '@/i18n'
import { editApplies, nestedMessage, shippedHelpText } from '@/utils/helpTextOverlay'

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
