import { describe, expect, it } from 'vitest'
import { editApplies, nestedMessage, shippedHelpText } from './helpTextOverlay'
import de from '@/locales/de.json'

describe('helpTextOverlay', () => {
  const edit = { file: 'app' as const, key: 'help.quick.topics.materials.summary', value: 'Neu', accepted: ['Alt', 'Zwischen'] }

  it('gilt, solange der ausgelieferte Text ein Ausgangsstand ist', () => {
    expect(editApplies(edit, 'Alt')).toBe(true)
    expect(editApplies(edit, 'Zwischen')).toBe(true)
  })

  it('gilt nicht mehr nach dem Release oder nach einer Änderung der Entwicklung', () => {
    expect(editApplies(edit, 'Neu')).toBe(false)
    expect(editApplies(edit, 'Von der Entwicklung geändert')).toBe(false)
  })

  it('liest ausgelieferte Texte und baut verschachtelte Nachrichten', () => {
    expect(shippedHelpText('app', 'help.quick.topics.materials.summary')).toBe(de.help.quick.topics.materials.summary)
    expect(shippedHelpText('detail', 'grossanlass.unbekannt')).toBe('')
    expect(nestedMessage('a.b.c', 'x')).toEqual({ a: { b: { c: 'x' } } })
  })
})
