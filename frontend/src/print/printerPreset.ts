import type { DepartmentPrintPreset, PrintDeviceModel } from '@/api/printCatalog'
import type { PrintLayout } from '@/api/printLayouts'
import { cellsFromSpec, specFromMedia } from '@/print/sheetGeometry'

export type PrinterKind = 'label' | 'office'

const SUGGESTED_MODEL_KEYS = ['brother_ql_820nwb', 'tsc_da210']

export function printerKind(family: string): PrinterKind {
  return family === 'office_a4' ? 'office' : 'label'
}

/** Etikettendrucker mit den Vorschlägen zuoberst, sonst in der Reihenfolge des Katalogs. */
export function labelPrinterModels(models: PrintDeviceModel[]): PrintDeviceModel[] {
  const rank = (model: PrintDeviceModel) => {
    const index = SUGGESTED_MODEL_KEYS.indexOf(model.catalog_key)
    return index < 0 ? SUGGESTED_MODEL_KEYS.length : index
  }
  return models.filter((model) => printerKind(model.family) === 'label').sort((a, b) => rank(a) - rank(b))
}

/** Vorauswahl für Etiketten: Etikettendrucker vor Tinten-/Laserdrucker, jeweils der Standard zuerst. */
export function defaultLabelPrinter(presets: DepartmentPrintPreset[]): DepartmentPrintPreset | null {
  const labels = presets.filter((item) => printerKind(item.device_model.family) === 'label')
  const pool = labels.length ? labels : presets
  return pool.find((item) => item.is_default) || pool[0] || null
}

/** Layout in der Grösse, die dieser Drucker ausgibt: bei Endlosrollen gilt seine Schnittlänge. */
export function layoutForPrinter(layout: PrintLayout, preset: DepartmentPrintPreset): PrintLayout {
  if (!layout.media.is_continuous || layout.media_id !== preset.media_id) return layout
  const sheet = specFromMedia(layout.media, preset.cut_length_mm)
  return { ...layout, sheet, cells: cellsFromSpec(sheet) }
}

/** Layout nur für den Testdruck, damit er auch ohne gespeichertes Design geht. */
export function testPrintLayout(preset: DepartmentPrintPreset): PrintLayout {
  const sheet = specFromMedia(preset.media, preset.cut_length_mm)
  return {
    id: '',
    name: preset.name,
    media_id: preset.media_id,
    department_id: preset.department_id,
    organisation_id: null,
    fields: preset.starter_fields,
    template_filename: null,
    template_sha256: null,
    has_template: false,
    include_template_on_print: false,
    status: 'published',
    scope: 'organisation',
    global_requested: false,
    created_by_user_id: null,
    reviewed_at: null,
    media: preset.media,
    sheet,
    cells: cellsFromSpec(sheet),
  }
}
