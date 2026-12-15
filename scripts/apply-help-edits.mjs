#!/usr/bin/env node
// Übernimmt bearbeitete Hilfetexte aus der App ins Repository (Workflow «Help edits», Entscheid PO 2026-12-08).
//   node scripts/apply-help-edits.mjs <edits.json>      (Antwort von GET /api/public/help-texts/edits)
// Eine Fassung wird nur übernommen, wenn der Text im Repo einer der Stände ist, auf denen sie aufbaut (`accepted`);
// hat die Entwicklung den Text selbst geändert, bleibt deren Fassung und der Konflikt wird gemeldet.
// Nur Deutsch; andere Sprachen kommen über Weblate.
import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const FILES = {
  app: join(root, 'frontend/src/locales/de.json'),
  detail: join(root, 'frontend/src/locales/help/de.json'),
  menu: join(root, 'frontend/src/config/docsMenu.json'),
}

const get = (obj, key) => key.split('.').reduce((node, part) => (node && typeof node === 'object' ? node[part] : undefined), obj)
function set(obj, key, value) {
  const parts = key.split('.')
  let node = obj
  for (const part of parts.slice(0, -1)) node = node[part] ??= {}
  node[parts.at(-1)] = value
}
/** Entfernt einen Schlüssel und danach leere Elternobjekte (z. B. eine Frage ohne Text). */
function unset(obj, key) {
  const parts = key.split('.')
  const path = [obj]
  for (const part of parts.slice(0, -1)) path.push(path.at(-1)?.[part])
  if (!path.at(-1) || typeof path.at(-1) !== 'object') return
  delete path.at(-1)[parts.at(-1)]
  for (let i = parts.length - 2; i >= 0; i--) {
    if (Object.keys(path[i + 1]).length) break
    delete path[i][parts[i]]
  }
}
// Abschnitte (Punkte, Fragen, Startseiten-Karten) und Doku-Seiten (`pages.*`) sind in der App hinzufüg- und entfernbar; das Thema selbst muss es geben.
// Karten der Startseite (`public.landing.<block>.items.<id>.title|text`) ebenso.
const SECTION = /^(help\.quick\.topics\.[^.]+)\.p\d+$|^(grossanlass\.help\.topics\.[^.]+)\.faq\.[^.]+\.(q|a)$|^(public\.landing\.(?:features|audiences)\.items)\.[^.]+\.(?:title|text)$/
const sectionTopic = (key) => { const m = key.match(SECTION); return m ? (m[1] ?? m[2] ?? m[4] ?? null) : null }

/** Ersetzt einen Wert im Text, damit der Rest der Datei unverändert bleibt; sonst `null`. */
function replaceInText(text, key, oldValue, newValue) {
  const needle = `${JSON.stringify(key.split('.').at(-1))}: ${JSON.stringify(oldValue)}`
  if (text.split(needle).length !== 2) return null
  const next = text.replace(needle, () => `${JSON.stringify(key.split('.').at(-1))}: ${JSON.stringify(newValue)}`)
  return get(JSON.parse(next), key) === newValue ? next : null
}

export function applyEdits(edits, texts) {
  const out = { ...texts }
  const report = { applied: [], conflicts: [], skipped: [] }
  for (const edit of edits) {
    if (!(edit.file in FILES)) continue
    const data = JSON.parse(out[edit.file])
    const current = get(data, edit.key)
    if ((current ?? '') === edit.value) continue
    const topic = edit.file === 'app' ? sectionTopic(edit.key) : null
    if (edit.file === 'app' && typeof current !== 'string' && !(topic && get(data, topic))) {
      report.skipped.push(`${edit.key} (Schlüssel fehlt in de.json)`)
      continue
    }
    if (!(edit.accepted ?? []).includes(current ?? '')) {
      report.conflicts.push(edit.key)
      continue
    }
    const replaced = edit.file === 'app' && current !== undefined && edit.value !== '' ? replaceInText(out.app, edit.key, current, edit.value) : null
    if (replaced !== null) {
      out.app = replaced
    } else {
      if (edit.value === '' && (topic || edit.key.startsWith('pages.'))) unset(data, edit.key)
      else set(data, edit.key, edit.value)
      out[edit.file] = JSON.stringify(data, null, 2) + '\n'
    }
    report.applied.push(`${edit.file}:${edit.key}`)
  }
  return { texts: out, report }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const input = JSON.parse(readFileSync(process.argv[2], 'utf8'))
  const edits = Array.isArray(input) ? input : input.edits
  if (!Array.isArray(edits)) throw new Error('Ungültige Eingabe: edits fehlt')
  const texts = Object.fromEntries(Object.entries(FILES).map(([file, path]) => [file, readFileSync(path, 'utf8')]))
  const { texts: next, report } = applyEdits(edits, texts)
  for (const file of Object.keys(FILES)) if (next[file] !== texts[file]) writeFileSync(FILES[file], next[file])
  console.log(`Übernommen: ${report.applied.length}`)
  for (const line of report.applied) console.log(`  + ${line}`)
  for (const key of report.conflicts) console.log(`::warning::Konflikt, im Repo geändert: ${key}`)
  for (const line of report.skipped) console.log(`::warning::Übersprungen: ${line}`)
}
