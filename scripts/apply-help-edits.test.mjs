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
