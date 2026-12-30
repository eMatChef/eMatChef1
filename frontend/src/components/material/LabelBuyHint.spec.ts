// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ can: vi.fn(), availability: vi.fn() }))
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('@/api/supplierShop', () => ({ getSupplierShopAvailability: mocks.availability }))
vi.mock('@/composables/useDepartmentPermissions', () => ({
  DepartmentPermission: { SUPPLIER_SHOP_USE: 'supplier_shop.use' },
  useDepartmentPermissions: () => ({ can: mocks.can }),
}))

import LabelBuyHint from './LabelBuyHint.vue'

let app: ReturnType<typeof createApp> | null = null
beforeEach(() => localStorage.clear())
afterEach(() => app?.unmount())

async function mount(can = true, labels = true) {
  mocks.can.mockReturnValue(can)
  mocks.availability.mockReset().mockResolvedValue({ has_articles: true, has_labels: labels })
  const el = document.createElement('div')
  app = createApp(LabelBuyHint, { departmentId: 'odp1' }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await new Promise((r) => setTimeout(r, 0))
  return el
}

describe('Hinweis «Etiketten kaufen»', () => {
  it('links to the shop in a new tab and stays hidden once dismissed', async () => {
    const el = await mount()
    const link = el.querySelector('a')
    expect(link?.getAttribute('href')).toMatch(/^https?:\/\/[^/]+\/shop\?department=odp1$/)
    expect(link?.target).toBe('_blank')
    el.querySelector('button')?.click()
    app?.unmount()
    expect((await mount()).querySelector('a')).toBeNull()
  })

  it('needs the shop permission and offered labels', async () => {
    expect((await mount(false)).querySelector('a')).toBeNull()
    expect(mocks.availability).not.toHaveBeenCalled()
    app?.unmount()
    expect((await mount(true, false)).querySelector('a')).toBeNull()
  })
})
