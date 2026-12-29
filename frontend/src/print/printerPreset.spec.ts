import { expect, it } from 'vitest'
import type { DepartmentPrintPreset, PrintDeviceModel, PrintMedia } from '@/api/printCatalog'
import type { PrintLayout } from '@/api/printLayouts'
import { defaultLabelPrinter, labelPrinterModels, layoutForPrinter, layoutsForPrinter, testPrintLayout } from './printerPreset'
import { modelFromUsbName } from './usbPrinter'

const model = (catalog_key: string, family: string, name: string) => ({ id: catalog_key, catalog_key, family, name }) as PrintDeviceModel
const ql700 = model('brother_ql_700', 'brother_ql', 'QL-700')
const ql820 = model('brother_ql_820nwb', 'brother_ql', 'QL-820NWB')
const tsc = model('tsc_da210', 'tsc_desktop', 'DA210')
const laser = model('office_a4_laser', 'office_a4', 'Laser / Inkjet A4')
const preset = (id: string, device_model: PrintDeviceModel, is_default = false) => ({ id, device_model, is_default }) as DepartmentPrintPreset

// Wie im Katalog: Der Bogen der Endlosrolle ist falsch hinterlegt (62 × 62).
const roll = {
  id: 'roll', family: 'brother_ql', name: 'DK-22205', width_mm: 62, height_mm: null, cols: 1, rows: 1,
  is_continuous: true, default_cut_length_mm: 40, sheet_width_mm: 62, sheet_height_mm: 62,
} as PrintMedia
const rollPrinter = { ...preset('p', ql820), media: roll, media_id: 'roll', cut_length_mm: 80, starter_fields: [] } as DepartmentPrintPreset

it('lists the suggested label printers first and no office printer', () => {
  expect(labelPrinterModels([ql700, laser, tsc, ql820])).toEqual([ql820, tsc, ql700])
})

it('preselects the label printer, not the office default', () => {
  const office = preset('office', laser, true)
  expect(defaultLabelPrinter([office, preset('a', ql700), preset('b', ql820, true)])?.id).toBe('b')
  expect(defaultLabelPrinter([office, preset('a', ql700)])?.id).toBe('a')
  expect(defaultLabelPrinter([office])?.id).toBe('office')
  expect(defaultLabelPrinter([])).toBeNull()
})

it('uses the cut length of the printer as page size', () => {
  const layout = { media: roll, media_id: 'roll' } as PrintLayout
  const sized = layoutForPrinter(layout, rollPrinter)
  expect([sized.sheet.sheet_width_mm, sized.sheet.sheet_height_mm]).toEqual([62, 80])
  expect(sized.cells).toMatchObject([{ x: 0, y: 0, w: 62, h: 80 }])
  expect(testPrintLayout(rollPrinter).sheet.sheet_height_mm).toBe(80)

  const other = { media: { ...roll, id: 'other' }, media_id: 'other' } as PrintLayout
  expect(layoutForPrinter(other, rollPrinter)).toBe(other)
})

it('recognises the model from the USB name', () => {
  expect(modelFromUsbName('QL-820NWB', [ql700, ql820])).toBe(ql820)
  expect(modelFromUsbName('TSC DA210', [ql820, tsc])).toBe(tsc)
  expect(modelFromUsbName('HL-L2350DW', [ql820, tsc])).toBeNull()
  expect(modelFromUsbName('', [ql820, tsc])).toBeNull()
})

it('offers A4 and all label sheets for an office printer without saved layouts', () => {
  const paper = (id: string, cols: number, rows: number) =>
    ({ id, family: 'office_a4', catalog_key: id, name: id, width_mm: 70, height_mm: 36, cols, rows, starter_fields: [{ id: 'qr' }] }) as PrintMedia
  const a4 = paper('iso_a4', 1, 1)
  const avery = paper('avery_6122', 3, 8)
  const office = { ...preset('o', { ...laser, compatible_media_keys: [] }), media: a4, media_id: 'iso_a4', starter_fields: [] } as DepartmentPrintPreset
  const all = layoutsForPrinter(office, [], [avery, a4, roll])
  expect(all.map((item) => [item.media_id, item.cells.length])).toEqual([['iso_a4', 1], ['avery_6122', 24]])
  expect(all[1]?.fields).toEqual([{ id: 'qr' }])

  const saved = { id: 'l1', name: 'Mein Design', media: avery, media_id: 'avery_6122' } as PrintLayout
  expect(layoutsForPrinter(office, [saved], [avery, a4]).map((item) => item.id)).toEqual(['media:iso_a4', 'l1'])
})

it('offers only the loaded roll for a label printer', () => {
  const printer = { ...rollPrinter, device_model: { ...ql820, compatible_media_keys: [] } } as DepartmentPrintPreset
  const all = layoutsForPrinter(printer, [], [roll, { ...roll, id: 'other' }])
  expect(all.map((item) => [item.media_id, item.sheet.sheet_height_mm])).toEqual([['roll', 80]])
})
