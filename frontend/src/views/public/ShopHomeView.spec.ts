// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import en from '@/locales/en.json'

const api = vi.hoisted(() => ({ getOpenShops: vi.fn() }))
vi.mock('@/api/grossanlassShop', () => api)

vi.mock('@/components/layout/PublicContentPage.vue', () => ({ default: { template: '<div><slot name="hero" /><slot /></div>' } }))

import ShopHomeView from './ShopHomeView.vue'

const apps: ReturnType<typeof createApp>[] = []
afterEach(() => {
  apps.splice(0).forEach((a) => a.unmount())
  document.body.innerHTML = ''
})

async function mount() {
  const el = document.createElement('div')
  document.body.appendChild(el)
  const app = createApp(ShopHomeView).use(createI18n({ legacy: false, locale: 'de', messages: { de, en } as never }))
  apps.push(app)
  app.mount(el)
  await new Promise((r) => setTimeout(r, 0))
  return el
}

describe('Startseite des Shop-Hosts', () => {
  it('lists the open shops with their window and links to each shop', async () => {
    api.getOpenShops.mockResolvedValue([{ id: 'dep1234567890', name: 'Pfingstlager-Shop', opens_at: '2027-06-01T08:00:00+00:00', closes_at: '2027-06-30T12:00:00+00:00' }])
    const el = await mount()
    expect(el.querySelector('[data-testid="open-shop-dep1234567890"]')?.textContent).toContain('Pfingstlager-Shop')
    expect(el.querySelector('a')?.getAttribute('href')).toBe('/shop/dep1234567890')
  })

  it('says that no shop is open when the list is empty', async () => {
    api.getOpenShops.mockResolvedValue([])
    const el = await mount()
    expect(el.querySelector('[data-testid="shop-none"]')?.textContent).toContain('Zurzeit ist kein Shop geöffnet')
  })
})
