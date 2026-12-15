import type {
  RepairTemplateStructure,
  RepairTemplateStructureItem,
  RepairTemplateStructureSection,
} from '@/api/repairTemplates'

/** Schlüssel aus einer Bezeichnung (nur a–z, 0–9, _), wie vom Backend verlangt. */
export function repairStructureKeyFromLabel(label: string): string {
  return label
    .toLowerCase()
    .replace(/ä/g, 'ae')
    .replace(/ö/g, 'oe')
    .replace(/ü/g, 'ue')
    .replace(/ß/g, 'ss')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 40)
}

function uniqueKey(base: string, fallback: string, used: Set<string>): string {
  const start = base || fallback
  let key = start
  let n = 2
  while (used.has(key)) {
    key = `${start}_${n}`.slice(0, 50)
    n += 1
  }
  used.add(key)
  return key
}

/**
 * Bereitet die Struktur zum Speichern vor: Bezeichnungen trimmen, leere Positionen entfernen,
 * fehlende Schlüssel aus der Bezeichnung bilden. Bestehende Schlüssel bleiben erhalten,
 * damit Preise und bestehende Zeltblätter weiter passen.
 */
export function normalizeRepairStructureForSave(
  sections: RepairTemplateStructureSection[],
  wholeUnitOption?: boolean,
): RepairTemplateStructure {
  const sectionKeys = new Set<string>()
  const itemKeys = new Set<string>()

  const normalized = sections
    .map((section, sectionIndex) => {
      const label = section.label.trim()
      const sectionKey = section.key
        ? uniqueKey(section.key, `teil_${sectionIndex + 1}`, sectionKeys)
        : uniqueKey(repairStructureKeyFromLabel(label), `teil_${sectionIndex + 1}`, sectionKeys)

      const items = section.items
        .filter((item) => item.label.trim() !== '' || item.key)
        .map((item, itemIndex): RepairTemplateStructureItem => {
          const itemLabel = item.label.trim()
          const fallback = `${sectionKey}_${itemIndex + 1}`
          const key = item.key
            ? uniqueKey(item.key, fallback, itemKeys)
            : uniqueKey(
                `${sectionKey}_${repairStructureKeyFromLabel(itemLabel)}`.slice(0, 45),
                fallback,
                itemKeys,
              )
          const result: RepairTemplateStructureItem = { key, label: itemLabel }
          if (item.diagram_marker) result.diagram_marker = item.diagram_marker
          return result
        })

      return { key: sectionKey, label, items }
    })
    .filter((section) => section.label !== '' || section.items.length > 0)

  const structure: RepairTemplateStructure = { sections: normalized }
  if (wholeUnitOption !== undefined) structure.whole_unit_option = wholeUnitOption
  return structure
}

/** true, wenn jedes Teil und jede Position eine Bezeichnung hat. */
export function repairStructureHasAllLabels(structure: RepairTemplateStructure): boolean {
  return structure.sections.every(
    (section) => section.label.trim() !== '' && section.items.every((item) => item.label.trim() !== ''),
  )
}
