// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ can: true, select: {} as Record<string, unknown> }))
vi.mock('@/api/labelShop', () => ({ setLabelOrigin: vi.fn() }))
vi.mock('@/components/form/base', async () => {
  const { defineComponent } = await import('vue')
  return { ESelect: defineComponent({ inheritAttrs: false, setup: (_, { attrs }) => () => { mocks.select = attrs; return null } }) }
})
vi.mock('@/composables/useToast', () => ({ useToast: () => ({}) }))
vi.mock('@/composables/useDepartmentPermissions', () => ({ DepartmentPermission: { SUPPLIER_SHOP_USE: 'x' }, useDepartmentPermissions: () => ({ can: () => mocks.can }) }))

import BatchLabelPanel from './BatchLabelPanel.vue'

const ordered = { origin: 'ordered', stuck: 'self', since: null, order: { number: 'ET-1', status: 'accepted', created_at: '2026-12-30T10:00:00Z' } }
let app: App | undefined
afterEach(() => app?.unmount())

function mount(can: boolean, sticker: object) {
  mocks.can = can
  mocks.select = {}
  const el = document.createElement('div')
  app = createApp({ render: () => h(BatchLabelPanel, { departmentId: 'd', batchId: 'b', sticker: sticker as never }) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  return el
}

describe('Etikett im QR-Dialog', () => {
  it('ist mit dem Stand vorbelegt; «Bestellt» ist sichtbar, aber nicht wählbar', () => {
    const el = mount(true, ordered)
    expect(mocks.select.modelValue ?? mocks.select['model-value']).toBe('ordered')
    expect((mocks.select.items as { value: string; props: { disabled: boolean } }[]).map((item) => [item.value, item.props.disabled])).toEqual([['ordered', true], ['none', false], ['self', false], ['delivered', false]])
    expect(el.textContent).toContain('ET-1')
    expect(el.textContent).toContain('Selbst gedruckt')
  })

  it('zeigt ohne Recht nur Text', () => {
    const el = mount(false, { origin: 'self', stuck: 'self', since: null, order: null })
    expect(mocks.select).toEqual({})
    expect(el.textContent).toBe('Etikett: Selbst gedruckt')
  })
})
