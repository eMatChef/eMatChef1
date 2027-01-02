import type { PrintLayout, PrintLayoutField, PrintLayoutFieldKey } from '@/api/printLayouts'

export type LayoutFieldKey =
  | 'qr'
  | 'title'
  | 'code'
  | 'serial'
  | 'location'
  | 'date'
  | 'department'
  | 'status'
  | 'text'
  | 'logo'
export type PrintContentKey = LayoutFieldKey | 'event' | 'ressort' | 'role' | 'drive'

export type LayoutFieldPreset = {
  id: LayoutFieldKey
  type: 'qr' | 'text' | 'image'
  key: PrintLayoutFieldKey
  x: number
  y: number
  w: number
  h: number
}

export const LAYOUT_FIELD_PRESETS: LayoutFieldPreset[] = [
  { id: 'qr', type: 'qr', key: 'public_url', x: 8, y: 10, w: 38, h: 70 },
  { id: 'title', type: 'text', key: 'label', x: 50, y: 12, w: 46, h: 28 },
  { id: 'code', type: 'text', key: 'public_code', x: 50, y: 42, w: 46, h: 16 },
  { id: 'serial', type: 'text', key: 'serial', x: 50, y: 60, w: 46, h: 12 },
  { id: 'location', type: 'text', key: 'location', x: 50, y: 74, w: 46, h: 12 },
  { id: 'date', type: 'text', key: 'date', x: 8, y: 82, w: 38, h: 10 },
  { id: 'department', type: 'text', key: 'department', x: 8, y: 4, w: 84, h: 10 },
  { id: 'status', type: 'text', key: 'status', x: 50, y: 86, w: 46, h: 10 },
  { id: 'text', type: 'text', key: 'text', x: 8, y: 70, w: 84, h: 12 },
  { id: 'logo', type: 'image', key: 'logo', x: 78, y: 4, w: 16, h: 16 },
]

export const DEFAULT_PRINT_CONTENT: PrintContentKey[] = ['qr', 'title', 'code']
export const USER_CARD_PRINT_CONTENT: PrintContentKey[] = [
  'qr',
  'title',
  'code',
  'event',
  'ressort',
  'role',
  'drive',
]
export const LABEL_EDITOR_FIELDS: LayoutFieldKey[] = LAYOUT_FIELD_PRESETS.map((item) => item.id)

const TEXT_CONTENT_KEYS: PrintContentKey[] = ['title', 'event', 'ressort', 'role', 'drive']

export function isLayoutFieldKey(id: string): id is LayoutFieldKey {
  return LABEL_EDITOR_FIELDS.includes(id as LayoutFieldKey)
}

function presetField(preset: LayoutFieldPreset): PrintLayoutField {
  return { id: preset.id, type: preset.type, key: preset.key, x: preset.x, y: preset.y, w: preset.w, h: preset.h }
}

export function defaultLayoutFields(enabled: LayoutFieldKey[] = ['qr', 'title', 'code']): PrintLayoutField[] {
  return LAYOUT_FIELD_PRESETS
    .filter((item) => enabled.includes(item.id))
    .map(presetField)
}

export function fieldEnabled(fields: PrintLayoutField[], id: LayoutFieldKey): boolean {
  return fields.some((item) => item.id === id)
}

export function enabledFieldKeys(fields: PrintLayoutField[]): LayoutFieldKey[] {
  return LAYOUT_FIELD_PRESETS.filter((item) => fieldEnabled(fields, item.id)).map((item) => item.id)
}

/** Felder, die nur dieses Design hat; sie kommen zur Auswahl des Auftrags dazu. */
export function layoutExtraKeys(fields: PrintLayoutField[], available: PrintContentKey[]): LayoutFieldKey[] {
  return enabledFieldKeys(fields).filter((id) => !available.includes(id))
}

export function layoutKeysFromContent(enabled: PrintContentKey[]): LayoutFieldKey[] {
  const keys: LayoutFieldKey[] = []
  if (enabled.includes('qr')) keys.push('qr')
  if (enabled.some((item) => TEXT_CONTENT_KEYS.includes(item))) keys.push('title')
  if (enabled.includes('code')) keys.push('code')
  for (const id of LABEL_EDITOR_FIELDS) {
    if (id === 'qr' || id === 'title' || id === 'code') continue
    if (enabled.includes(id)) keys.push(id)
  }
  return keys.length ? keys : ['qr']
}

export function layoutWithEnabledFields(layout: PrintLayout, enabled: LayoutFieldKey[]): PrintLayout {
  const keys = enabled.filter(isLayoutFieldKey)
  const use = keys.length > 0 ? keys : (['qr'] as LayoutFieldKey[])
  const fields = use.map((id) => {
    const existing = layout.fields.find((item) => item.id === id)
    if (existing) return existing
    const preset = LAYOUT_FIELD_PRESETS.find((item) => item.id === id)
    if (!preset) {
      return { id, type: 'text' as const, key: 'label' as const, x: 8, y: 10, w: 84, h: 30 }
    }
    return presetField(preset)
  })
  return { ...layout, fields }
}

export function toggleLayoutField(fields: PrintLayoutField[], id: LayoutFieldKey, on: boolean): PrintLayoutField[] {
  const preset = LAYOUT_FIELD_PRESETS.find((item) => item.id === id)
  if (!preset) return fields
  const has = fieldEnabled(fields, id)
  if (on && !has) {
    return [...fields, presetField(preset)]
  }
  if (!on && has) {
    return fields.filter((item) => item.id !== id)
  }
  return fields
}

export function qrSizeMm(field: PrintLayoutField | undefined, cellW: number, cellH: number): number {
  if (!field) return 0
  return Math.min((field.w * cellW) / 100, (field.h * cellH) / 100)
}
