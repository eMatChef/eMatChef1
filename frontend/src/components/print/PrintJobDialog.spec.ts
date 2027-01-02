// @vitest-environment jsdom
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import type { PrintLayoutField } from '@/api/printLayouts'
import de from '@/locales/de.json'
import type { PrintJobItem } from '@/print/printJob'

const mocks = vi.hoisted(() => ({ print: vi.fn((_: unknown) => Promise.resolve()), media: [] as unknown[], preset: {} as Record<string, unknown> }))
vi.mock('@/api/printCatalog', () => ({
  getDepartmentPrintPresets: async () => [mocks.preset],
  getDepartmentPrintCatalog: async () => ({ published_media: mocks.media, can_manage_presets: false, can_propose: false }),
  updateDepartmentPrintPreset: vi.fn(),
}))
vi.mock('@/api/printLayouts', () => ({ listDepartmentPrintLayouts: async () => [] }))
vi.mock('@/print/printJob', async (original) => ({ ...(await original<object>()), executePrintJob: mocks.print }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }))
vi.mock('@/composables/usePrintCart', () => ({ usePrintCart: () => ({ addItems: vi.fn() }) }))
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }))
vi.mock('@/components/print/PrintJobPreview.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/layout/ELoadingState.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/form/base/EDialog.vue', () => ({ default: { setup: (_: unknown, { slots }: { slots: Record<string, () => unknown> }) => () => h('div', [slots.default?.(), slots.actions?.()] as never) } }))
vi.mock('@/components/form/base/EButton.vue', () => ({ default: { props: ['disabled'], emits: ['click'], setup: (props: { disabled?: boolean }, { slots, emit }: { slots: { default?: () => unknown }; emit: (e: string) => void }) => () => h('button', { disabled: props.disabled, onClick: () => emit('click') }, slots.default?.() as never) } }))
vi.mock('@/components/form/base/ECheckbox.vue', () => ({ default: { props: ['label', 'modelValue'], emits: ['update:modelValue'], setup: (props: { label: string; modelValue: boolean }, { emit }: { emit: (e: string, v: unknown) => void }) => () => h('button', { 'aria-pressed': props.modelValue, onClick: () => emit('update:modelValue', !props.modelValue) }, props.label) } }))
for (const name of ['ESelect', 'ETextarea', 'ETextField']) vi.doMock(`@/components/form/base/${name}.vue`, () => ({ default: { render: () => null } }))

const { default: PrintJobDialog } = await import('./PrintJobDialog.vue')
const { usePrintJobStore } = await import('@/stores/printJob')

const media = (id: string, family: string, w: number, height: number | null) => ({ id, catalog_key: id, family, brand: 'X', sku: id, name: id, width_mm: w, height_mm: height, cols: 1, rows: 1, is_continuous: height === null, default_cut_length_mm: 40, scope: 'global', status: 'published', starter_fields: [] as PrintLayoutField[] })
function printer(family: string, own: ReturnType<typeof media>, more: ReturnType<typeof media>[] = []) {
  mocks.media = [own, ...more]
  mocks.preset = { id: 'p', department_id: 'd', name: 'Drucker', media_id: own.id, media: own, cut_length_mm: null, is_default: true, starter_fields: [], device_model: { id: 'm', family, brand: 'X', name: 'Y', compatible_media_keys: [], catalog_key: 'm' } }
}
const own = '7K3MPQ2XVA4NRT8WCH'
const item = (entity: PrintJobItem['entity']): PrintJobItem => ({ label: 'Küchenkiste', public_code: own, public_url: `https://qr.ematchef.ch/${own}`, entity })

let app: App | undefined
async function open(items: PrintJobItem[], onPrinted = vi.fn()) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const el = document.createElement('div')
  app = createApp(PrintJobDialog).use(pinia).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.component('router-link', { render: () => null })
  app.mount(el)
  usePrintJobStore().open({ departmentId: 'd', items, onPrinted })
  await settle()
  return { el, onPrinted }
}
async function settle() {
  for (let i = 0; i < 4; i += 1) await new Promise((resolve) => setTimeout(resolve, 0))
  await nextTick()
}
const button = (el: Element, text: string) => {
  const found = [...el.querySelectorAll('button')].find((b) => b.textContent?.trim().startsWith(text))
  if (!found) throw new Error(`${text} fehlt`)
  return found
}
const paper = (el: Element, name: string) => [...el.querySelectorAll<HTMLButtonElement>('.media-card')].find((card) => card.textContent?.includes(name))!
type Job = { layout: { media: { id: string }; cells: { w: number; h: number }[] }; items: { public_code: string; fields: PrintLayoutField[]; face: { turned: boolean }; dpi?: number }[] }
const job = (index: number) => mocks.print.mock.calls[index]![0] as Job
const kinds = (index: number) => job(index).items.map((label) => label.fields.find((field) => field.type !== 'text')?.type)

vi.mock('@/utils/publicCodeFormat', async (original) => ({ ...(await original<object>()), isOwnPublicCode: (code: string) => code === '7K3MPQ2XVA4NRT8WCH' }))
beforeEach(() => { localStorage.clear(); mocks.print.mockClear() })
afterEach(() => app?.unmount())

describe('Kennzeichnung im Druckdialog', () => {
  it('druckt für eine Kiste 2 × QR und 2 × Barcode mit demselben Code in zwei Schritten', async () => {
    printer('tsc_desktop', media('50x30', 'tsc_desktop', 50, 30), [media('100x50', 'tsc_desktop', 100, 50), media('76x25', 'tsc_desktop', 76, 25)])
    const { el, onPrinted } = await open([item('crate')])
    button(el, 'Schritt 1 drucken').click()
    await settle()
    expect(job(0).layout.media.id).toBe('100x50')
    expect(kinds(0)).toEqual(['qr', 'qr'])
    expect(onPrinted).not.toHaveBeenCalled()
    expect(paper(el, '76x25').getAttribute('aria-pressed')).toBe('true')
    expect(paper(el, '50x30').disabled).toBe(true)
    button(el, 'Schritt 2 drucken').click()
    await settle()
    expect(job(1).layout.media.id).toBe('76x25')
    expect(kinds(1)).toEqual(['barcode', 'barcode'])
    expect(job(1).items.map((label) => label.dpi)).toEqual([203, 203])
    expect(new Set([...job(0).items, ...job(1).items].map((label) => label.public_code))).toEqual(new Set([own]))
    expect(onPrinted).toHaveBeenCalledOnce()
  })

  it('druckt das Set auf Wunsch in einer Grösse in einem Auftrag', async () => {
    printer('tsc_desktop', media('50x30', 'tsc_desktop', 50, 30), [media('100x50', 'tsc_desktop', 100, 50), media('76x25', 'tsc_desktop', 76, 25)])
    const { el, onPrinted } = await open([item('crate')])
    button(el, 'Alles in derselben Grösse').click()
    await settle()
    button(el, 'Drucken').click()
    await settle()
    expect(job(0).layout.media.id).toBe('100x50')
    expect(kinds(0)).toEqual(['qr', 'qr', 'barcode', 'barcode'])
    expect(onPrinted).toHaveBeenCalledOnce()
  })

  it('legt den Barcode für ein Regal quer auf das 62-mm-Endlosband', async () => {
    printer('brother_ql', media('62', 'brother_ql', 62, null))
    const { el } = await open([item('shelf')])
    button(el, 'Drucken').click()
    await settle()
    expect(job(0).layout.cells[0]).toMatchObject({ w: 62, h: 76 })
    expect(job(0).items[0]).toMatchObject({ face: { turned: true }, dpi: 300 })
    expect(kinds(0)).toEqual(['barcode'])
  })

  it('sperrt den Barcode, wenn kein Papier breit genug ist, und druckt sonst weiter QR', async () => {
    printer('brother_ql', media('62x29', 'brother_ql', 62, 29))
    const { el } = await open([item('shelf')])
    expect(button(el, 'Barcode').disabled).toBe(true)
    button(el, 'Drucken').click()
    await settle()
    expect(kinds(0)).toEqual(['qr'])
  })

  it('bleibt für Material beim QR-Code auf dem Papier des Druckers', async () => {
    printer('tsc_desktop', media('50x30', 'tsc_desktop', 50, 30), [media('100x50', 'tsc_desktop', 100, 50)])
    const { el } = await open([item(undefined)])
    button(el, 'Drucken').click()
    await settle()
    expect(job(0).layout.media.id).toBe('50x30')
    expect(kinds(0)).toEqual(['qr'])
    expect(job(0).items[0]!.dpi).toBeUndefined()
  })

  it('merkt sich eine andere Wahl für dieselbe Art', async () => {
    printer('tsc_desktop', media('76x25', 'tsc_desktop', 76, 25))
    const first = await open([item('shelf')])
    button(first.el, 'QR-Code').click()
    await settle()
    button(first.el, 'Drucken').click()
    await settle()
    app?.unmount()
    const second = await open([item('shelf')])
    expect(button(second.el, 'QR-Code').getAttribute('aria-pressed')).toBe('true')
  })
})
