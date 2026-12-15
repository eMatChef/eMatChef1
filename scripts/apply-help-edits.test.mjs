// node --test scripts/apply-help-edits.test.mjs
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { applyEdits } from './apply-help-edits.mjs'

const app = '{\n  "help": {\n    "quick": {\n      "topics": {\n        "x": {\n          "summary": "Alt"\n        }\n      }\n    }\n  }\n}\n'
const detail = '{\n  "department": {},\n  "grossanlass": {}\n}\n'

test('übernimmt eine Fassung und lässt den Rest der Datei unverändert', () => {
  const { texts, report } = applyEdits([{ file: 'app', key: 'help.quick.topics.x.summary', value: 'Neu', accepted: ['Alt'] }], { app, detail })
  assert.equal(texts.app, app.replace('"Alt"', '"Neu"'))
  assert.deepEqual(report.applied, ['app:help.quick.topics.x.summary'])
})

test('Konflikt, wenn die Entwicklung den Text geändert hat', () => {
  const { texts, report } = applyEdits([{ file: 'app', key: 'help.quick.topics.x.summary', value: 'Neu', accepted: ['Anders'] }], { app, detail })
  assert.equal(texts.app, app)
  assert.deepEqual(report.conflicts, ['help.quick.topics.x.summary'])
})

test('unbekannter Schlüssel wird übersprungen', () => {
  const { texts, report } = applyEdits([{ file: 'app', key: 'help.quick.topics.y.summary', value: 'Neu', accepted: [''] }], { app, detail })
  assert.equal(texts.app, app)
  assert.equal(report.skipped.length, 1)
})

test('ausführlicher Teil wird neu angelegt', () => {
  const { texts } = applyEdits([{ file: 'detail', key: 'grossanlass.shop', value: '## Shop\n\nText', accepted: [''] }], { app, detail })
  assert.equal(JSON.parse(texts.detail).grossanlass.shop, '## Shop\n\nText')
})

test('neuer Punkt wird angelegt, entfernter Punkt gelöscht', () => {
  const withPoint = app.replace('"summary": "Alt"', '"summary": "Alt",\n          "p1": "Eins"')
  const { texts, report } = applyEdits([
    { file: 'app', key: 'help.quick.topics.x.p2', value: 'Zwei', accepted: [''] },
    { file: 'app', key: 'help.quick.topics.x.p1', value: '', accepted: ['Eins'] },
  ], { app: withPoint, detail })
  assert.deepEqual(JSON.parse(texts.app).help.quick.topics.x, { summary: 'Alt', p2: 'Zwei' })
  assert.equal(report.applied.length, 2)
})

test('entfernte Frage verschwindet samt leerem Objekt', () => {
  const ga = JSON.stringify({ grossanlass: { help: { topics: { s: { title: 'S', faq: { a1: { q: 'F', a: 'A' } } } } } } }, null, 2) + '\n'
  const { texts } = applyEdits([
    { file: 'app', key: 'grossanlass.help.topics.s.faq.a1.q', value: '', accepted: ['F'] },
    { file: 'app', key: 'grossanlass.help.topics.s.faq.a1.a', value: '', accepted: ['A'] },
  ], { app: ga, detail })
  assert.deepEqual(JSON.parse(texts.app).grossanlass.help.topics.s, { title: 'S' })
})

test('Doku-Seite wird angelegt und wieder entfernt', () => {
  const docs = JSON.stringify({ pages: { guides: { alt: { title: 'Alt', body: 'B' } } } }, null, 2) + '\n'
  const added = applyEdits([{ file: 'detail', key: 'pages.guides.neu.title', value: 'Neu', accepted: [''] }], { app, detail: docs })
  assert.equal(JSON.parse(added.texts.detail).pages.guides.neu.title, 'Neu')
  const { texts } = applyEdits([
    { file: 'detail', key: 'pages.guides.alt.title', value: '', accepted: ['Alt'] },
    { file: 'detail', key: 'pages.guides.alt.body', value: '', accepted: ['B'] },
  ], { app, detail: docs })
  assert.deepEqual(JSON.parse(texts.detail), {})
})

test('Startseiten-Karte wird angelegt und entfernt', () => {
  const landing = '{\n  "public": {\n    "landing": {\n      "audiences": {\n        "items": {\n          "a1": {\n            "title": "Eins",\n            "text": "T"\n          }\n        }\n      }\n    }\n  }\n}\n'
  const { texts, report } = applyEdits([
    { file: 'app', key: 'public.landing.audiences.items.a2.title', value: 'Zwei', accepted: [''] },
    { file: 'app', key: 'public.landing.audiences.items.a1.title', value: '', accepted: ['Eins'] },
    { file: 'app', key: 'public.landing.audiences.items.a1.text', value: '', accepted: ['T'] },
  ], { app: landing, detail })
  assert.deepEqual(JSON.parse(texts.app).public.landing.audiences.items, { a2: { title: 'Zwei' } })
  assert.equal(report.applied.length, 3)
})

test('Menü-Reihenfolge wird übernommen', () => {
  const menu = JSON.stringify({ groups: 'start,guides', collapsed: '' }, null, 2) + '\n'
  const { texts } = applyEdits([
    { file: 'menu', key: 'groups', value: 'guides,start', accepted: ['start,guides'] },
    { file: 'menu', key: 'pages.guides', value: 'b,a', accepted: [''] },
  ], { app, detail, menu })
  assert.deepEqual(JSON.parse(texts.menu), { groups: 'guides,start', collapsed: '', pages: { guides: 'b,a' } })
})
