import de from '@/locales/de.json'
import helpDe from '@/locales/help/de.json'
import docsMenu from '@/config/docsMenu.json'
import type { HelpTextEdit } from '@/api/helpTexts'

/** Ausgelieferter deutscher Knoten eines Hilfeschlüssels (ohne Überlagerung). */
export function shippedHelpNode(file: HelpTextEdit['file'], key: string): unknown {
  let node: unknown = { app: de, detail: helpDe, menu: docsMenu }[file]
  for (const part of key.split('.')) {
    if (!node || typeof node !== 'object') return undefined
    node = (node as Record<string, unknown>)[part]
  }
  return node
}

/** Ausgelieferter deutscher Text eines Hilfeschlüssels (ohne Überlagerung). */
export function shippedHelpText(file: HelpTextEdit['file'], key: string): string {
  const node = shippedHelpNode(file, key)
  return typeof node === 'string' ? node : ''
}

/**
 * Gilt eine bearbeitete Fassung noch? Nur wenn der ausgelieferte Text einer der Stände ist, auf denen sie aufbaut. Ist der Release mit
 * der Änderung da (ausgeliefert = Fassung) oder hat die Entwicklung den Text selbst geändert, gilt der ausgelieferte Text.
 */
export function editApplies(edit: HelpTextEdit, shipped: string): boolean {
  return shipped !== edit.value && edit.accepted.includes(shipped)
}

/** Verschachtelte Nachricht `{a: {b: value}}` aus einem Punkt-Schlüssel. */
export function nestedMessage(key: string, value: string): Record<string, unknown> {
  return key.split('.').reduceRight<Record<string, unknown> | string>((acc, part) => ({ [part]: acc }), value) as Record<string, unknown>
}
