// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ get: vi.fn(), action: vi.fn(), print: vi.fn(), route: { query: {} as Record<string, string> } }))
vi.mock('@/api/labelShop', async (original) => ({ ...(await original<object>()), getLabelService: mocks.get, runLabelOrderAction: mocks.action, printLabelOrder: mocks.print }))
vi.mock('@/api/publicCodeBlocks', async (original) => ({ ...(await original<object>()), saveLabelPdf: vi.fn() }))
vi.mock('vue-router', () => ({ useRoute: () => mocks.route, useRouter: () => ({ replace: ({ query }: { query: Record<string, string> }) => { mocks.route.query = query } }) }))
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('@/composables/useConfirm', () => ({ useConfirm: () => ({ confirm: () => Promise.resolve(true) }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }))
vi.mock('@/components/labels/MisprintDialog.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/layout/ELoadingState.vue', () => ({ default: { render: () => null } }))
vi.mock('@/components/form/base', async () => {
  const { h } = await import('vue')
  const none = { render: () => null }
  return {
    EButton: { emits: ['click'], setup: (_: unknown, { slots, emit }: { slots: { default?: () => unknown }; emit: (e: 'click') => void }) => () => h('button', { onClick: () => emit('click') }, slots.default?.() as never) },
    ESubTabs: { props: ['items'], emits: ['update:modelValue'], setup: (props: { items: { value: string; label: string }[] }, { emit }: { emit: (e: 'update:modelValue', v: string) => void }) => () => props.items.map((i) => h('button', { onClick: () => emit('update:modelValue', i.value) }, i.label)) },
    ECheckbox: none, EDialog: none, ESearchField: none, ESelect: none, ETextField: none,
  }
})

import LabelServiceView from './LabelServiceView.vue'

const order = (data: object) => ({ id: 'o1', number: 'AB12CD34', product_name: 'Polyester', size: '50x25', quantity: 100, price_cents: 1000, shipping_cents: 700, address: 'Weg 1', status: 'accepted', created_at: '2026-12-30T08:00:00+00:00', accepted_at: null, printed_at: null, shipped_at: null, received_at: null, paid_at: null, cancelled_at: null, department_name: 'Pfadi Test', free: 100, unprinted: 100, ...data })
const answer = (row: object) => ({ orders: [order(row)], counts: { new: 3, print: 1, ship: 0, shipped: 12, done: 40 }, more: false, products: [] })
let app: ReturnType<typeof createApp> | undefined

async function mount(row: object, tab = 'print') {
  mocks.route = reactive({ query: { tab } })
  mocks.get.mockResolvedValue(answer(row))
  const el = document.createElement('div')
  app = createApp(LabelServiceView).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await vi.waitFor(() => expect(el.textContent).toContain('Pfadi Test'))
  return el
}
const button = (el: HTMLElement, text: string) => [...el.querySelectorAll('button')].find((b) => b.textContent?.trim() === text)

afterEach(() => { app?.unmount(); vi.clearAllMocks() })

describe('Etikettenservice', () => {
  it('keeps the tab in the address, shows the counts and loads the chosen tab', async () => {
    const el = await mount({})
    expect(mocks.get).toHaveBeenLastCalledWith(expect.objectContaining({ tab: 'print' }))
    button(el, 'Versendet (12)')?.click()
    await vi.waitFor(() => expect(mocks.get).toHaveBeenLastCalledWith(expect.objectContaining({ tab: 'shipped' })))
    expect(mocks.route.query.tab).toBe('shipped')
  })

  it('does not take the PDF for a successful print', async () => {
    const el = await mount({})
    mocks.get.mockResolvedValue(answer({ unprinted: 0 }))
    button(el, 'PDF drucken')?.click()
    await vi.waitFor(() => expect(button(el, 'Als gedruckt markieren')).toBeTruthy())
    expect(mocks.print).toHaveBeenCalledWith('o1', false)
    expect(mocks.action).not.toHaveBeenCalled()
    button(el, 'Als gedruckt markieren')?.click()
    await vi.waitFor(() => expect(mocks.action).toHaveBeenCalledWith('o1', 'printed'))
  })

  it('offers shipping only for printed orders and shows the history when opened', async () => {
    const el = await mount({ unprinted: 0, printed_at: '2026-12-30T09:00:00+00:00' }, 'ship')
    expect(button(el, 'Versendet')).toBeTruthy()
    expect(button(el, 'Nochmals drucken')).toBeUndefined()
    el.querySelector<HTMLButtonElement>('[aria-expanded="false"]')?.click()
    await vi.waitFor(() => expect(button(el, 'Nochmals drucken')).toBeTruthy())
    expect(el.querySelector('ol')?.textContent).toContain('Gedruckt')
  })
})
