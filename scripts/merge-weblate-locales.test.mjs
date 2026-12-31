// node --test scripts/merge-weblate-locales.test.mjs
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { mergeLocale } from './merge-weblate-locales.mjs'

const json = (value, indent = 2) => JSON.stringify(value, null, indent) + '\n'
const source = json({ a: { x: 'X', y: 'Y', z: 'Z' }, b: 'B', 'c.d': 'CD', list: ['1', '2'] })
const merge = (base, ours, theirs) => mergeLocale({ source, base: json(base), ours: typeof ours === 'string' ? ours : json(ours), theirs: json(theirs) })

test('veralteter Weblate-Stand ändert nichts auf develop', () => {
  const ours = json({ a: { x: 'neu', y: 'y' }, b: 'b' })
  const result = merge({ a: { x: 'alt' } }, ours, { a: { x: 'alt' } })
  assert.equal(result.text, ours)
  assert.deepEqual(result.applied, [])
})

test('geänderter Wert wird ersetzt, uneinheitliche Einrückung bleibt', () => {
  const ours = '{\n  "a": {\n      "x": "alt \\"{n}\\"",\n      "y": "y"\n  },\n  "c.d": "alt"\n}\n'
  const result = merge({ a: { x: 'alt "{n}"' }, 'c.d': 'alt' }, ours, { a: { x: 'neu $& "{n}"' }, 'c.d': 'neu' })
  assert.equal(result.text, ours.replace('alt \\"{n}\\"', () => 'neu $& \\"{n}\\"').replace('"alt"', '"neu"'))
  assert.deepEqual(result.conflicts, [])
})

test('neue Schlüssel kommen an die Stelle der deutschen Quelle', () => {
  const theirs = { a: { x: 'x', y: 'y', z: 'z' }, b: 'b', 'c.d': 'cd', list: ['i', 'ii'] }
  assert.equal(merge({}, { a: { y: 'y' }, 'c.d': 'cd' }, theirs).text, json(theirs))
  assert.equal(merge({}, '{}\n', theirs).text, json(theirs))
  assert.equal(merge({}, json({ a: { x: 'x' } }, 4), theirs).text, json(theirs, 4))
})

test('leere, gelöschte und in der Quelle fehlende Schlüssel werden ignoriert', () => {
  const ours = json({ a: { x: 'x', y: 'y' }, b: 'b' })
  const result = merge({ a: { x: 'x', y: 'y' }, b: 'b' }, ours, { a: { x: '', weg: 'w' }, alt: { k: 'k' }, list: ['i', ''] })
  assert.equal(result.text, ours)
})

test('beide Seiten geändert: Weblate gewinnt mit Warnung', () => {
  const result = merge({ b: 'alt' }, { b: 'develop' }, { b: 'weblate' })
  assert.equal(result.text, json({ b: 'weblate' }))
  assert.deepEqual(result.conflicts, ['b'])
})
