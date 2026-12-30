// @vitest-environment jsdom
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ get: vi.fn(), error: vi.fn(), openPdfBlob: vi.fn() }))
vi.mock('vuetify/components/VGrid', () => ({ VSpacer: { template: '<i />' } }))
vi.mock('@/api/apiClient', () => ({ default: { get: mocks.get } }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: mocks.error }) }))
vi.mock('@/utils/openPdfBlob', () => ({ openPdfBlob: mocks.openPdfBlob }))
vi.mock('@/components/form/base', () => ({
  EButton: { template: '<button><slot /></button>' },
  EDialog: { props: ['modelValue'], template: '<div v-if="modelValue"><slot /><slot name="actions" /></div>' },
  ESelect: { template: '<button data-testid="sort" @click="$emit(\'update:modelValue\', \'category\')" />' },
  ESwitch: { props: ['modelValue', 'label'], template: '<button data-testid="switch" @click="$emit(\'update:modelValue\', !modelValue)">{{ label }}</button>' },
}))

import ActivityPackListPrintDialog from './ActivityPackListPrintDialog.vue'

let app: ReturnType<typeof createApp>
let el: HTMLElement
const closed = vi.fn()

beforeEach(() => {
  vi.clearAllMocks()
  el = document.createElement('div')
  app = createApp({ render: () => h(ActivityPackListPrintDialog, { activityId: 'a1', modelValue: true, 'onUpdate:modelValue': closed }) })
  app.use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
})
afterEach(() => app.unmount())

async function print() {
  await nextTick()
  const button = [...el.querySelectorAll('button')].find((b) => b.textContent === 'Drucken')
  button?.click()
  await new Promise((r) => setTimeout(r, 0))
}

it('prints by location with parts and signatures by default', async () => {
  const blob = new Blob(['%PDF'])
  mocks.get.mockResolvedValue({ data: blob })
  await print()
  expect(mocks.get).toHaveBeenCalledWith('/api/activities/a1/pack-list-pdf', {
    params: { sort: 'location', parts: 1, signatures: 1 },
    responseType: 'blob',
  })
  expect(mocks.openPdfBlob).toHaveBeenCalledWith(blob, 'packliste.pdf')
  expect(closed).toHaveBeenCalledWith(false)
})

it('sends the changed options', async () => {
  mocks.get.mockResolvedValue({ data: new Blob() })
  el.querySelector<HTMLButtonElement>('[data-testid="sort"]')?.click()
  el.querySelectorAll<HTMLButtonElement>('[data-testid="switch"]').forEach((b) => b.click())
  await print()
  expect(mocks.get.mock.calls[0]?.[1].params).toEqual({ sort: 'category', parts: 0, signatures: 0 })
})

it('stays open and reports an error', async () => {
  mocks.get.mockRejectedValue(new Error('403'))
  await print()
  expect(mocks.error).toHaveBeenCalledWith('Die Packliste konnte nicht erstellt werden.')
  expect(closed).not.toHaveBeenCalled()
})
