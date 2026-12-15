import { describe, expect, it } from 'vitest'
import {
  normalizeRepairStructureForSave,
  repairStructureHasAllLabels,
  repairStructureKeyFromLabel,
} from './repairTemplateStructure'

describe('repairTemplateStructure', () => {
  it('bildet Schlüssel aus Bezeichnungen mit Umlauten', () => {
    expect(repairStructureKeyFromLabel('Aussenzelt Türe')).toBe('aussenzelt_tuere')
    expect(repairStructureKeyFromLabel('  Gestänge / Häring ')).toBe('gestaenge_haering')
  })

  it('behält bestehende Schlüssel und ergänzt neue eindeutig', () => {
    const structure = normalizeRepairStructureForSave([
      {
        key: 'dach',
        label: ' Dach ',
        items: [
          { key: 'dach_riss', label: 'Riss' },
          { key: '', label: 'Loch' },
          { key: '', label: 'Loch' },
          { key: '', label: '   ' },
        ],
      },
      { key: '', label: 'Dach', items: [] },
    ])

    expect(structure.sections.map((s) => s.key)).toEqual(['dach', 'dach_2'])
    expect(structure.sections[0].label).toBe('Dach')
    expect(structure.sections[0].items.map((i) => i.key)).toEqual(['dach_riss', 'dach_loch', 'dach_loch_2'])
  })

  it('entfernt leere Teile und meldet fehlende Bezeichnungen', () => {
    const structure = normalizeRepairStructureForSave([{ key: '', label: '', items: [] }])
    expect(structure.sections).toEqual([])
    expect(repairStructureHasAllLabels({ sections: [{ key: 'a', label: '', items: [] }] })).toBe(false)
    expect(repairStructureHasAllLabels({ sections: [{ key: 'a', label: 'A', items: [{ key: 'b', label: 'B' }] }] })).toBe(true)
  })
})
