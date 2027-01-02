// @vitest-environment jsdom
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createApp, h } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ catalog: vi.fn(), presets: vi.fn(), create: vi.fn(), usb: vi.fn(), error: vi.fn() }))
vi.mock('vue-router', () => ({ useRoute: () => ({ query: {} }), useRouter: () => ({ replace: vi.fn() }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: mocks.error, success: vi.fn() }) }))
vi.mock('@/api/printCatalog', () => ({
  getDepartmentPrintCatalog: mocks.catalog,
  getDepartmentPrintPresets: mocks.presets,
  createDepartmentPrintPreset: mocks.create,
}))
vi.mock('@/components/form/base/EButton.vue', () => ({ default: { props: ['disabled'], template: '<button :disabled="disabled"><slot /></button>' } }))
vi.mock('@/components/form/base/ECheckbox.vue', () => ({ default: { props: ['label'], template: '<i>{{ label }}</i>' } }))
vi.mock('@/components/form/base/EDialog.vue', () => ({ default: { props: ['modelValue'], template: '<div v-if="modelValue"><slot /><slot name="actions" /></div>' } }))
vi.mock('@/components/form/base/ESelect.vue', () => ({
  default: {
    props: ['modelValue', 'items'],
    template: '<select :value="modelValue" @change="$emit(\'update:modelValue\', $event.target.value)"><option v-for="i in items" :key="i.value" :value="i.value">{{ i.title }}</option></select>',
  },
}))
vi.mock('@/components/form/base/ETextField.vue', () => ({
  default: { props: ['modelValue', 'label'], template: '<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
}))
vi.mock('@/components/layout/ELoadingState.vue', () => ({ default: { template: '<i />' } }))
vi.mock('@/components/print/PrintLayoutEditor.vue', () => ({ default: { template: '<i />' } }))
vi.mock('@/components/print/PrinterFavoritesBlock.vue', () => ({ default: { template: '<button @click="$emit(\'add\')">neu</button>' } }))
vi.mock('@/components/print/PrintStationBlock.vue', () => ({ default: { template: '<i />' } }))

import DepartmentPrintSettingsPanel from './DepartmentPrintSettingsPanel.vue'

const media = (id: string, family: string, extra = {}) => ({
  id, catalog_key: id, family, name: id, width_mm: 62, height_mm: 29, cols: 1, rows: 1, is_continuous: false, status: 'published', scope: 'global', ...extra,
})
const model = (id: string, family: string, brand: string, name: string) => ({ id, catalog_key: id, family, brand, name, compatible_media_keys: [] })

let app: ReturnType<typeof createApp>
let el: HTMLElement
const flush = () => new Promise((r) => setTimeout(r, 0))

beforeEach(async () => {
  vi.clearAllMocks()
  mocks.presets.mockResolvedValue([])
  mocks.create.mockResolvedValue({})
  mocks.catalog.mockResolvedValue({
    families: [],
    can_manage_presets: true,
    published_models: [
      model('brother_ql_700', 'brother_ql', 'Brother', 'QL-700'),
      model('brother_ql_820nwb', 'brother_ql', 'Brother', 'QL-820NWB'),
      model('office_a4_laser', 'office_a4', 'Büro', 'Laser'),
    ],
    published_media: [
      media('dk_22205', 'brother_ql', { is_continuous: true, height_mm: null, default_cut_length_mm: 40 }),
      media('avery', 'office_a4', { cols: 3, rows: 7 }),
      media('iso_a4', 'office_a4'),
    ],
  })
  Object.defineProperty(navigator, 'usb', { configurable: true, value: { requestDevice: mocks.usb } })
  el = document.createElement('div')
  app = createApp({ render: () => h(DepartmentPrintSettingsPanel, { departmentId: 'd1', sections: 'devices' }) })
  app.use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await flush()
  await click('neu')
})
afterEach(() => app.unmount())

async function click(text: string) {
  const button = [...el.querySelectorAll('button')].find((b) => b.textContent?.includes(text))
  if (!button) throw new Error(`Kein Knopf «${text}»`)
  button.click()
  await flush()
}

async function change(target: HTMLInputElement | HTMLSelectElement, value: string, event: string) {
  target.value = value
  target.dispatchEvent(new Event(event))
  await flush()
}

it('asks for the kind first', () => {
  expect(el.textContent).toContain('Was für ein Drucker ist es?')
  expect(el.querySelector('select')).toBeNull()
})

it('finds a label printer over USB and saves it with roll and cut length', async () => {
  mocks.usb.mockResolvedValue({ productName: 'QL-820NWB' })
  await click('Etikettendrucker')
  await click('über USB suchen')
  expect(el.textContent).toContain('Gefunden: Brother QL-820NWB')
  await click('Speichern')
  expect(mocks.create).toHaveBeenCalledWith('d1', {
    name: 'Brother QL-820NWB', device_model_id: 'brother_ql_820nwb', media_id: 'dk_22205', cut_length_mm: 40, is_default: true,
  })
})

it('falls back to the list when nothing was picked or recognised', async () => {
  await click('Etikettendrucker')
  mocks.usb.mockRejectedValueOnce(Object.assign(new Error(), { name: 'NotFoundError' }))
  await click('über USB suchen')
  mocks.usb.mockResolvedValueOnce({ productName: 'HL-1' })
  await click('über USB suchen')
  expect(el.textContent).toContain('«HL-1» kennt eMatChef nicht')
  await change(el.querySelector('select')!, 'brother_ql_700', 'change')
  expect(el.querySelector<HTMLInputElement>('[aria-label="Name"]')?.value).toBe('Brother QL-700')
})

it('needs only a name for an ink or laser printer', async () => {
  await click('Tinten- oder Laserdrucker')
  expect(el.textContent).not.toContain('angeschlossen')
  await change(el.querySelector<HTMLInputElement>('[aria-label="Name"]')!, 'Büro', 'input')
  await click('Speichern')
  expect(mocks.create).toHaveBeenCalledWith('d1', {
    name: 'Büro', device_model_id: 'office_a4_laser', media_id: 'iso_a4', cut_length_mm: null, is_default: true,
  })
})
