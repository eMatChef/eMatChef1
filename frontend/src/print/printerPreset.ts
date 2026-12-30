import type { DepartmentPrintPreset, PrintDeviceModel, PrintMedia } from '@/api/printCatalog'
import type { PrintLayout } from '@/api/printLayouts'
import { mediaCompatibleWithModel } from '@/print/mediaCompatibility'
import { cellsFromSpec, specFromMedia } from '@/print/sheetGeometry'

export type PrinterKind = 'label' | 'office'

const SUGGESTED_MODEL_KEYS = ['brother_ql_720nw', 'tsc_da210']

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

export const MIN_CUT_LENGTH_MM = 15
export const MAX_CUT_LENGTH_MM = 300

export function clampCutLength(value: number): number {
  return Math.min(MAX_CUT_LENGTH_MM, Math.max(MIN_CUT_LENGTH_MM, Math.round(value) || MIN_CUT_LENGTH_MM))
}

/** Schnittlänge für eine Endlosrolle: vom Drucker, wenn sie dort hinterlegt ist, sonst vom Medium. */
export function cutLengthFor(preset: DepartmentPrintPreset, media: PrintMedia): number {
  const own = media.id === preset.media_id ? preset.cut_length_mm : null
  return clampCutLength(own || media.default_cut_length_mm || 55)
}

/** Vorauswahl für Etiketten: Etikettendrucker vor Tinten-/Laserdrucker, jeweils der Standard zuerst. */
export function defaultLabelPrinter(presets: DepartmentPrintPreset[]): DepartmentPrintPreset | null {
  const labels = presets.filter((item) => printerKind(item.device_model.family) === 'label')
  const pool = labels.length ? labels : presets
  return pool.find((item) => item.is_default) || pool[0] || null
}

/** Layout in der Grösse, die gedruckt wird: bei Endlosrollen gilt die gewählte Schnittlänge. */
export function layoutForPrinter(
  layout: PrintLayout,
  preset: Pick<DepartmentPrintPreset, 'media_id' | 'cut_length_mm'>,
): PrintLayout {
  if (!layout.media.is_continuous || layout.media_id !== preset.media_id) return layout
  const sheet = specFromMedia(layout.media, preset.cut_length_mm)
  return { ...layout, sheet, cells: cellsFromSpec(sheet) }
}

/** Layout für den Testdruck, damit er auch ohne gespeichertes Design geht. */
export function testPrintLayout(preset: DepartmentPrintPreset): PrintLayout {
  return {
    ...starterLayout(preset.media, preset.department_id, preset.cut_length_mm),
    fields: preset.starter_fields,
  }
}

/**
 * Alles, worauf dieser Drucker drucken kann: gespeicherte Designs und dazu jedes Papier, für das noch keines besteht.
 * Das Papier oder Band des Druckers steht zuoberst.
 */
export function layoutsForPrinter(preset: DepartmentPrintPreset, saved: PrintLayout[], media: PrintMedia[]): PrintLayout[] {
  const model = preset.device_model
  const own = saved
    .filter((item) => mediaCompatibleWithModel(model, item.media))
    .map((item) => layoutForPrinter(item, preset))
  const starters = media
    .filter((item) => mediaCompatibleWithModel(model, item))
    .filter((item) => !own.some((layout) => layout.media_id === item.id))
    .map((item) => (item.id === preset.media_id
      ? testPrintLayout(preset)
      : starterLayout(item, preset.department_id)))
  return [...own, ...starters]
    .sort((a, b) => Number(b.media_id === preset.media_id) - Number(a.media_id === preset.media_id))
}

/** Nicht gespeichertes Layout mit den Startfeldern dieses Papiers. */
function starterLayout(media: PrintMedia, departmentId: string, cutLengthMm?: number | null): PrintLayout {
  const sheet = specFromMedia(media, cutLengthMm)
  return {
    id: `media:${media.id}`,
    name: media.name,
    media_id: media.id,
    department_id: departmentId,
    organisation_id: null,
    fields: media.starter_fields,
    template_filename: null,
    template_sha256: null,
    has_template: false,
    include_template_on_print: false,
    status: 'published',
    scope: 'organisation',
    global_requested: false,
    created_by_user_id: null,
    reviewed_at: null,
    media,
    sheet,
    cells: cellsFromSpec(sheet),
  }
}
