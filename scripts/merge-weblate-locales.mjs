#!/usr/bin/env node
// Übernimmt Übersetzungen vom Branch `weblate` in den Arbeitsstand (Workflow «Weblate integrate develop»).
//   node scripts/merge-weblate-locales.mjs <basis-ref> <weblate-ref>      (Basis = merge-base von develop und weblate)
// Drei-Wege-Abgleich je Schlüssel: Übernommen wird nur, was Weblate gegenüber der Basis geändert hat. Leere und gelöschte Werte
// zählen nicht, Schlüssel ohne deutsche Quelle auf develop auch nicht. Haben beide Seiten geändert, gewinnt Weblate (mit Warnung).
// Deutsch kommt nie aus Weblate. Geschrieben wird mit 2 Leerzeichen Einzug, gleich wie in Weblate (docs/TRANSLATION.md).
// Der Übernahme-Commit hat develop und weblate als Eltern. Darum bricht das Skript ab, wenn weblate veraltet ist oder andere Dateien ändert.
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { isDeepStrictEqual } from 'node:util'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const MAX_BASE_AGE_DAYS = 30
const FILES = {
  'frontend/src/locales': ['en', 'fr', 'it', 'ch-rm', ...['de', 'fr', 'it'].flatMap((l) => ['pfadi', 'cevi', 'jubla'].map((o) => `${l}-${o}`))],
  'frontend/src/locales/help': ['en', 'fr', 'it', 'ch-rm'],
  'backend/config/mail_templates': ['en', 'fr', 'it'],
}

const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value)
const child = (node, key) => (isObject(node) && Object.hasOwn(node, key) ? node[key] : undefined)

/** Mischt `changes` ein; neue Schlüssel stehen an der Stelle, die sie in der deutschen Quelle haben. */
function patch(node, changes, source) {
  const entries = Object.entries(node)
  let at = 0
  for (const key of Object.keys(source)) {
    const index = entries.findIndex(([name]) => name === key)
    const next = child(changes, key)
    if (next !== undefined) {
      const value = isObject(next) ? patch(index < 0 ? {} : entries[index][1], next, source[key]) : next
      if (index < 0) entries.splice(at++, 0, [key, value])
      else entries[index][1] = value
    }
    if (index >= 0) at = index + 1
  }
  return Object.fromEntries(entries)
}

/** @returns {{ text: string, applied: string[], conflicts: string[] }} */
export function mergeLocale({ source, base, ours, theirs }) {
  const applied = []
  const conflicts = []
  const walk = (src, b, o, t, path) => {
    const out = {}
    for (const key of Object.keys(src)) {
      const [s, old, mine, next] = [src[key], child(b, key), child(o, key), child(t, key)]
      const name = [...path, key].join('.')
      if (isObject(s)) {
        // Hat develop hier noch einen einzelnen Wert statt einer Gruppe, bleibt er.
        if (mine !== undefined && !isObject(mine)) continue
        const nested = walk(s, old, mine, next, [...path, key])
        if (Object.keys(nested).length) out[key] = nested
        continue
      }
      const valid = Array.isArray(s) ? Array.isArray(next) && next.length === s.length && !next.includes('') : typeof next === 'string' && next.trim() !== ''
      if (!valid || isObject(mine) || isDeepStrictEqual(next, old) || isDeepStrictEqual(next, mine)) continue
      if (!isDeepStrictEqual(mine, old)) conflicts.push(name)
      out[key] = next
      applied.push(name)
    }
    return out
  }
  const german = JSON.parse(source)
  const changes = walk(german, JSON.parse(base), JSON.parse(ours), JSON.parse(theirs), [])
  const text = applied.length ? JSON.stringify(patch(JSON.parse(ours), changes, german), null, 2) + '\n' : ours
  return { text, applied, conflicts }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const [baseRef, weblateRef] = process.argv.slice(2)
  if (!baseRef || !weblateRef) throw new Error('Aufruf: merge-weblate-locales.mjs <basis-ref> <weblate-ref>')
  const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })
  const show = (ref, path) => (git('ls-tree', '--name-only', ref, '--', path) ? git('show', `${ref}:${path}`) : '{}')
  const age = (Date.now() / 1000 - Number(git('log', '-1', '--format=%ct', baseRef))) / 86400
  const allowed = new Set(Object.entries(FILES).flatMap(([dir, languages]) => languages.map((language) => `${dir}/${language}.json`)))
  const touched = `${git('diff', '--name-only', baseRef, weblateRef)}\n${git('log', '--no-merges', '--format=', '--name-only', `HEAD..${weblateRef}`)}`
  const foreign = [...new Set(touched.split('\n'))].filter((path) => path && !allowed.has(path))
  const writes = []
  let total = 0
  for (const [dir, languages] of Object.entries(FILES)) {
    const source = readFileSync(join(root, dir, 'de.json'), 'utf8')
    for (const language of languages) {
      const path = `${dir}/${language}.json`
      const ours = readFileSync(join(root, path), 'utf8')
      const { text, applied, conflicts } = mergeLocale({ source, base: show(baseRef, path), ours, theirs: show(weblateRef, path) })
      if (text !== ours) writes.push([join(root, path), text])
      if (applied.length) console.log(`${path}: ${applied.length} übernommen`)
      for (const key of conflicts) console.log(`::warning::${path}: ${key} auch auf develop geändert, Weblate gilt`)
      total += applied.length
    }
  }
  if (writes.length) {
    const fail = (message) => { console.log(`::error::${message}`); process.exit(1) }
    if (age > MAX_BASE_AGE_DAYS) fail(`Branch weblate baut auf einem ${Math.floor(age)} Tage alten Stand von develop auf. In Weblate zuerst «Update» ausführen und pushen.`)
    if (foreign.length) fail(`Branch weblate ändert Dateien, die nicht aus Weblate kommen dürfen: ${foreign.join(', ')}`)
    for (const [path, text] of writes) writeFileSync(path, text)
  }
  console.log(`Übernommen: ${total}`)
}
