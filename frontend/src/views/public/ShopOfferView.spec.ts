// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import en from '@/locales/en.json'

const api = vi.hoisted(() => ({ getPublicShopOffer: vi.fn(), reserveInPublicShop: vi.fn() }))
const replace = vi.hoisted(() => vi.fn())
vi.mock('@/api/grossanlassShop', () => api)
vi.mock('vue-router', () => ({
  useRoute: () => ({ path: '/shop/alt/name-3EK9DWB65NNA0QJM9R', params: { shopName: 'alt', offerSlug: 'name-3EK9DWB65NNA0QJM9R' } }),
  useRouter: () => ({ replace }),
}))
vi.mock('@/components/form/base', () => ({
  EButton: { inheritAttrs: false, props: ['loading', 'disabled', 'variant', 'size', 'type'], template: '<button v-bind="$attrs" :disabled="disabled || undefined"><slot /></button>' },
  ETextField: { props: ['modelValue'], template: '<input />' },
  EDialog: { props: ['modelValue'], template: '<div v-if="modelValue"><slot /></div>' },
}))

vi.mock('@/components/layout/PublicContentPage.vue', () => ({ default: { template: '<div><slot name="hero" /><slot /></div>' } }))

import ShopOfferView from './ShopOfferView.vue'

const apps: ReturnType<typeof createApp>[] = []
afterEach(() => {
  apps.splice(0).forEach((a) => a.unmount())
  document.body.innerHTML = ''
  replace.mockReset()
})

async function mount() {
  const el = document.createElement('div')
  document.body.appendChild(el)
  const app = createApp(ShopOfferView).use(createI18n({ legacy: false, locale: 'de', messages: { de, en } as never }))
  apps.push(app)
  app.mount(el)
  await new Promise((r) => setTimeout(r, 0))
  await nextTick()
  return el
}

const offer = { id: 'o1', title: 'Festbank', description: '', price_chf: 12.5, condition: 'good', pickup_place: 'Lager', available: 3 }

describe('Angebotsseite des Shops', () => {
  it('resolves the offer by the code at the end of the address and redirects to the right address', async () => {
    api.getPublicShopOffer.mockResolvedValue({ open: true, department_id: 'dep1234567890', shop_name: 'Anlass-Shop', closes_at: null, offer, path: '/shop/anlass-shop/festbank-3EK9DWB65NNA0QJM9R' })
    const el = await mount()
    expect(api.getPublicShopOffer).toHaveBeenCalledWith('3EK9DWB65NNA0QJM9R')
    expect(el.querySelector('[data-testid="shop-offer"]')?.textContent).toContain('Festbank')
    expect(replace).toHaveBeenCalledWith('/shop/anlass-shop/festbank-3EK9DWB65NNA0QJM9R')
  })

  it('shows the closed message for an unknown or hidden offer', async () => {
    api.getPublicShopOffer.mockResolvedValue({ open: false, department_id: null, shop_name: null, closes_at: null, offer: null, path: null })
    const el = await mount()
    expect(el.querySelector('[data-testid="shop-offer-closed"]')).not.toBeNull()
    expect(replace).not.toHaveBeenCalled()
  })
})
