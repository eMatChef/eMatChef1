import { describe, expect, it, vi } from 'vitest'
import type { LabelProduct } from '@/api/labelShop'
import { LABEL_TEMPLATES, suggestedLabel, templateFields, titleTooSmall, type LabelTemplate } from './labelTemplates'

vi.mock('@/print/renderPrintLayout', () => ({ canvasPngBytes: vi.fn() }))

const product = (template: LabelTemplate) => ({ id: template, template }) as LabelProduct
/** Jedes Zeichen 0.6 Schriftgrössen breit */
const measure = (text: string) => text.length * 0.6

describe('labelTemplates', () => {
  it('schlägt je Art Vorlage und Anzahl vor und nimmt sonst die nächstbeste', () => {
    const all = (Object.keys(LABEL_TEMPLATES) as LabelTemplate[]).map(product)
    expect(suggestedLabel('crate', all)).toEqual({ product_id: 'crate', copies: 2, second: { product_id: 'shelf_barcode', copies: 2 } })
    expect(suggestedLabel('crate', [product('crate')])).toEqual({ product_id: 'crate', copies: 2 })
    expect(suggestedLabel('rack', all).product_id).toBe('shelf_barcode')
    expect(suggestedLabel('slot', all).product_id).toBe('slot_barcode')
    expect(suggestedLabel('slot', [product('standard')]).product_id).toBe('standard')
    expect(suggestedLabel('storage', all)).toEqual({ product_id: 'standard', copies: 1 })
    expect(suggestedLabel('device', all).product_id).toBe('tool')
    expect(suggestedLabel('crate', [product('small'), product('large')]).product_id).toBe('large')
    expect(suggestedLabel('small', []).product_id).toBe('')
  })

  it('hält alle Felder im Etikett', () => {
    for (const template of Object.keys(LABEL_TEMPLATES) as LabelTemplate[]) {
      for (const f of templateFields(template)) {
        expect(f.x).toBeGreaterThanOrEqual(0)
        expect(f.y).toBeGreaterThanOrEqual(0)
        expect(f.x + f.w).toBeLessThanOrEqual(100)
        expect(f.y + f.h).toBeLessThanOrEqual(100)
      }
    }
    expect(templateFields('contents').map((f) => f.key)).toContain('contents')
  })

  it('warnt nur, wenn der Name im Format kaum mehr lesbar ist', () => {
    const long = { title: 'Kochgeschirr Sommerlager Stufe Wölfli mit Deckel und Zubehör, Ersatzteile und Reinigungsmittel, Nummer zwölf aus dem Keller links', detail: '' }
    expect(titleTooSmall('small', { title: 'Beil', detail: '' }, measure)).toBe(false)
    expect(titleTooSmall('small', long, measure)).toBe(true)
    expect(titleTooSmall('crate', long, measure)).toBe(false)
    expect(titleTooSmall('slot_barcode', { title: 'Regal B – Küche · B1', detail: 'Materiallager Pfadiheim' }, measure)).toBe(false)
    expect(titleTooSmall('slot_barcode', long, measure)).toBe(true)
  })
})
