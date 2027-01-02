// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import type { LabelObject, LabelProduct } from '@/api/labelShop'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ add: vi.fn(() => Promise.resolve({})), origin: vi.fn(() => Promise.resolve()) }))
vi.mock('@/api/labelShop', async (original) => ({ ...(await original<object>()), addToLabelCart: mocks.add, setLabelOrigin: mocks.origin }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }))
vi.mock('@/components/labels/LabelPreview.vue', () => ({ default: { render: () => null } }))
vi.mock('@/print/labelTemplates', async (original) => ({ ...(await original<object>()), titleTooSmall: () => false }))
vi.mock('@/components/form/base', async () => {
  const { h } = await import('vue')
  type Ctx = { slots: { default?: () => unknown }; emit: (e: string, v?: unknown) => void }
  const select = { props: ['modelValue', 'items', 'label'], emits: ['update:modelValue'], setup: (props: { items: { value: unknown; title: string }[]; label: string }, { emit }: Ctx) => () => h('div', { 'data-select': props.label }, props.items.map((i) => h('button', { onClick: () => emit('update:modelValue', i.value) }, i.title))) }
  return {
    EButton: { emits: ['click'], setup: (_: unknown, { slots, emit }: Ctx) => () => h('button', { onClick: () => emit('click') }, slots.default?.() as never) },
    ECheckbox: { props: ['label'], emits: ['update:modelValue'], setup: (props: { label: string }, { emit }: Ctx) => () => h('button', { onClick: () => emit('update:modelValue') }, props.label) },
    ESelect: select, ESearchField: { render: () => null },
  }
})

import LabelObjectPicker from './LabelObjectPicker.vue'

const object = (id: string, data: Partial<LabelObject>) => ({ entity_type: 'batch', entity_id: id, kind: 'crate', title: `Kiste ${id}`, detail: '', contents: [], line: '', category_id: null, category: null, address_id: null, address: null, rack_id: null, rack: null, slot: null, origin: 'none', public_code: null, public_url: null, ...data }) as LabelObject
const products = [{ id: 'p-crate', name: 'Kiste', template: 'crate', size: '100x50' }, { id: 'p-tool', name: 'Werkzeug', template: 'tool', size: '60x30' }] as LabelProduct[]
const withBarcode = [...products, { id: 'p-bar', name: 'Regal mit Barcode', template: 'shelf_barcode', size: '76x25' }, { id: 'p-slot', name: 'Fach mit Barcode', template: 'slot_barcode', size: '76x15' }] as LabelProduct[]
const objects = [...Array.from({ length: 10 }, (_, i) => object(`k${i}`, {})), object('d1', { kind: 'device', title: 'Säge', origin: 'delivered' }), object('d2', { kind: 'device', title: 'Bohrer', origin: 'unknown' })]

let app: ReturnType<typeof createApp> | undefined
function mount(offer = products, list = objects) {
  const el = document.createElement('div')
  app = createApp({ render: () => h(LabelObjectPicker, { departmentId: 'd', objects: list, products: offer, filterable: true }) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  return el
}
const click = async (el: ParentNode, text: string) => {
  const button = [...el.querySelectorAll('button')].find((b) => b.textContent?.trim().startsWith(text))
  if (!button) throw new Error(`${text} fehlt`)
  button.click()
  await nextTick()
}
const select = (el: Element, label: string, index = 0) => el.querySelectorAll(`[data-select="${label}"]`)[index]

afterEach(() => { app?.unmount(); vi.clearAllMocks() })

describe('LabelObjectPicker', () => {
  it('bestellt für zehn Kisten je fünf Etiketten in einem Schritt', async () => {
    const el = mount()
    await click(select(el, 'Art'), 'Kisten')
    await click(el, 'Alle 10 auswählen')
    await click(select(el, 'Anzahl pro Objekt'), '5, vier Seiten und Deckel')
    expect(el.textContent).toContain('Etiketten: 50, verschiedene Codes: 10')
    await click(el, 'In den Warenkorb')
    const [, items] = mocks.add.mock.calls[0] as unknown as [string, object[]]
    expect(items).toHaveLength(10)
    expect(items[0]).toEqual({ entity_type: 'batch', entity_id: 'k0', product_id: 'p-crate', copies: 5 })
  })

  it('schlägt für Kisten zwei QR- und zwei Barcode-Etiketten vor, für Regal und Fach den Barcode', async () => {
    const el = mount(withBarcode, [object('k', {}), object('r', { kind: 'storage', entity_type: 'storage_rack' }), object('s', { kind: 'storage', entity_type: 'storage_slot' })])
    await click(el, 'Alle 3 auswählen')
    expect(el.textContent).toContain('Etiketten: 6, verschiedene Codes: 3')
    await click(el, 'In den Warenkorb')
    const [, items] = mocks.add.mock.calls[0] as unknown as [string, object[]]
    expect(items).toEqual([
      { entity_type: 'batch', entity_id: 'k', product_id: 'p-crate', copies: 2 },
      { entity_type: 'batch', entity_id: 'k', product_id: 'p-bar', copies: 2 },
      { entity_type: 'storage_rack', entity_id: 'r', product_id: 'p-bar', copies: 1 },
      { entity_type: 'storage_slot', entity_id: 's', product_id: 'p-slot', copies: 1 },
    ])
  })

  it('zeigt unter «Noch ohne Etikett» auch alten Bestand und setzt die Angabe nur dort', async () => {
    const el = mount()
    await click(select(el, 'Etikett'), 'Noch ohne Etikett')
    expect(el.textContent).toContain('Bohrer')
    expect(el.textContent).not.toContain('Säge')
    await click(el, 'Alle 11 auswählen')
    await click(select(el, 'Etikett ist …'), 'Selbst gedruckt')
    expect(mocks.origin).toHaveBeenCalledWith('d', [{ entity_type: 'batch', entity_id: 'd2' }], 'self')
  })
})
