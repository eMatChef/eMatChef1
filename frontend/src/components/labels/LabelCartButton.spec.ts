// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ can: vi.fn(), get: vi.fn() }))
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('@/api/apiClient', () => ({ default: { get: mocks.get } }))
vi.mock('@/composables/useDepartmentPermissions', () => ({
  DepartmentPermission: { SUPPLIER_SHOP_USE: 'supplier_shop.use' },
  useDepartmentPermissions: () => ({ can: mocks.can }),
}))
vi.mock('@/components/form/base', async () => {
  const { h } = await import('vue')
  return { EButton: { inheritAttrs: true, setup: (_: unknown, { slots }: { slots: { default?: () => unknown } }) => () => h('a', slots.default?.() as never) } }
})

import LabelCartButton from './LabelCartButton.vue'

let app: ReturnType<typeof createApp> | undefined
afterEach(() => { app?.unmount(); vi.clearAllMocks() })
const settle = () => new Promise((resolve) => setTimeout(resolve))

async function mount(labels: number, can = true, departmentId = 'odp1') {
  mocks.can.mockReturnValue(can)
  mocks.get.mockResolvedValue({ data: { labels, blanks: [] } })
  const el = document.createElement('div')
  app = createApp(LabelCartButton, { departmentId }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await settle()
  return el
}

describe('Knopf «Etiketten-Warenkorb»', () => {
  it('führt mit Inhalt in den Warenkorb und verschwindet nach der Bestellung in einem anderen Tab', async () => {
    const el = await mount(3)
    expect(el.textContent).toContain('Etiketten-Warenkorb (3)')
    expect(el.querySelector('a')?.getAttribute('href')).toContain('/shop/cart?department=odp1')
    mocks.get.mockResolvedValue({ data: { labels: 0, blanks: [] } })
    document.dispatchEvent(new Event('visibilitychange'))
    await settle()
    expect(el.querySelector('a')).toBeNull()
  })

  it('bleibt leer oder ohne Shop-Recht weg', async () => {
    expect((await mount(0)).querySelector('a')).toBeNull()
    app?.unmount()
    mocks.get.mockClear()
    expect((await mount(3, false)).querySelector('a')).toBeNull()
    expect(mocks.get).not.toHaveBeenCalled()
  })
})
