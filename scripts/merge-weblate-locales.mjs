#!/usr/bin/env node
// Übernimmt Übersetzungen vom Branch `weblate` in den Arbeitsstand (Workflow «Weblate integrate develop»).
//   node scripts/merge-weblate-locales.mjs <basis-ref> <weblate-ref>      (Basis = merge-base von develop und weblate)
// Drei-Wege-Abgleich je Schlüssel: Übernommen wird nur, was Weblate gegenüber der Basis geändert hat. Leere und gelöschte Werte
// zählen nicht, Schlüssel ohne deutsche Quelle auf develop auch nicht. Haben beide Seiten geändert, gewinnt Weblate (mit Warnung).
// Deutsch kommt nie aus Weblate. Der Rest der Datei bleibt Zeichen für Zeichen gleich.
import { execFileSync } from 'node:child_process'
import { readFileSync, writeFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { isDeepStrictEqual } from 'node:util'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const FILES = {
  'frontend/src/locales': ['en', 'fr', 'it', 'ch-rm', ...['de', 'fr', 'it'].flatMap((l) => ['pfadi', 'cevi', 'jubla'].map((o) => `${l}-${o}`))],
  'frontend/src/locales/help': ['en', 'fr', 'it', 'ch-rm'],
  'backend/config/mail_templates': ['en', 'fr', 'it'],
}

const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value)
const child = (node, key) => (isObject(node) && Object.hasOwn(node, key) ? node[key] : undefined)

/** Positionen aller Objekte und Werte im (gültigen) JSON-Text; Listen gelten als ein Wert. */
function scan(text) {
  let pos = 0
  const space = () => { while (/\s/.test(text[pos])) pos++ }
  const string = () => {
    const start = pos++
    while (text[pos] !== '"') pos += text[pos] === '\\' ? 2 : 1
    return text.slice(start, ++pos)
  }
  const value = () => {
    space()
    const start = pos
    if (text[pos] === '"') { string(); return { start, end: pos } }
    if (text[pos] === '{' || text[pos] === '[') {
      const list = text[pos] === '['
      const close = list ? ']' : '}'
      const children = new Map()
      pos++
      for (space(); text[pos] !== close; space()) {
        if (text[pos] === ',') { pos++; continue }
        if (list) { value(); continue }
        const keyStart = pos
        const key = JSON.parse(string())
        space()
        pos++
        children.set(key, { ...value(), keyStart })
      }
      pos++
      return list ? { start, end: pos } : { start, end: pos, children }
    }
    while (!/[\s,\]}]/.test(text[pos])) pos++
    return { start, end: pos }
  }
  return value()
}

/** Setzt Werte aus `changes` (verschachtelt wie die Datei) in den Text ein; neue Schlüssel in der Reihenfolge der Quelle. */
function patch(text, changes, source) {
  const edits = []
  const indentAt = (pos) => text.slice(text.lastIndexOf('\n', pos - 1) + 1).match(/^[ \t]*/)[0]
  const visit = (node, change, src) => {
    const own = indentAt(node.start)
    const first = node.children.values().next().value
    const indent = first ? indentAt(first.keyStart) : own + '  '
    const unit = indent.slice(own.length) || '  '
    const added = new Map()
    let previous = null
    for (const key of Object.keys(src)) {
      const existing = node.children.get(key)
      const next = child(change, key)
      if (next !== undefined && existing) {
        if (isObject(next) && existing.children) visit(existing, next, src[key])
        else edits.push([existing.start, existing.end, JSON.stringify(next)])
      } else if (next !== undefined) {
        const line = `${indent}${JSON.stringify(key)}: ${JSON.stringify(next, null, unit).replaceAll('\n', `\n${indent}`)}`
        added.set(previous, [...(added.get(previous) ?? []), line])
      }
      if (existing) previous = existing
    }
    for (const [after, lines] of added) {
      if (after) edits.push([after.end, after.end, lines.map((line) => `,\n${line}`).join('')])
      else if (first) edits.push([node.start + 1, node.start + 1, lines.map((line) => `\n${line},`).join('')])
      else edits.push([node.start, node.end, `{\n${lines.join(',\n')}\n${own}}`])
    }
  }
  visit(scan(text), changes, source)
  let done = 0
  const parts = edits.sort((a, b) => a[0] - b[0]).map(([start, end, value]) => {
    const part = text.slice(done, start) + value
    done = end
    return part
  })
  return parts.join('') + text.slice(done)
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
  const changes = walk(JSON.parse(source), JSON.parse(base), JSON.parse(ours), JSON.parse(theirs), [])
  const text = applied.length ? patch(ours, changes, JSON.parse(source)) : ours
  JSON.parse(text)
  return { text, applied, conflicts }
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const [baseRef, weblateRef] = process.argv.slice(2)
  if (!baseRef || !weblateRef) throw new Error('Aufruf: merge-weblate-locales.mjs <basis-ref> <weblate-ref>')
  const git = (...args) => execFileSync('git', args, { cwd: root, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })
  const show = (ref, path) => (git('ls-tree', '--name-only', ref, '--', path) ? git('show', `${ref}:${path}`) : '{}')
  let total = 0
  for (const [dir, languages] of Object.entries(FILES)) {
    const source = readFileSync(join(root, dir, 'de.json'), 'utf8')
    for (const language of languages) {
      const path = `${dir}/${language}.json`
      const ours = readFileSync(join(root, path), 'utf8')
      const { text, applied, conflicts } = mergeLocale({ source, base: show(baseRef, path), ours, theirs: show(weblateRef, path) })
      if (text !== ours) writeFileSync(join(root, path), text)
      if (applied.length) console.log(`${path}: ${applied.length} übernommen`)
      for (const key of conflicts) console.log(`::warning::${path}: ${key} auch auf develop geändert, Weblate gilt`)
      total += applied.length
    }
  }
  console.log(`Übernommen: ${total}`)
}
