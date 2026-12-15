// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import en from '@/locales/en.json'

const api = vi.hoisted(() => ({ getPublicShop: vi.fn(), reserveInPublicShop: vi.fn() }))
vi.mock('@/api/grossanlassShop', () => api)
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { departmentId: 'dep1234567890' } }) }))

vi.mock('@/components/form/base', () => ({
  EButton: { inheritAttrs: false, props: ['loading', 'disabled', 'variant', 'size', 'type'], template: '<button v-bind="$attrs" :disabled="disabled || undefined"><slot /></button>' },
  ETextField: { inheritAttrs: false, props: ['modelValue', 'label', 'type'], emits: ['update:modelValue'], template: '<input v-bind="$attrs" :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
  EDialog: { props: ['modelValue', 'title'], template: '<div v-if="modelValue" class="dialog"><slot /><slot name="actions" /></div>' },
}))

vi.mock('@/components/layout/PublicContentPage.vue', () => ({ default: { template: '<div><slot name="hero" /><slot /></div>' } }))

import ShopView from './ShopView.vue'

const apps: ReturnType<typeof createApp>[] = []
afterEach(() => {
  apps.splice(0).forEach((a) => a.unmount())
  document.body.innerHTML = ''
})

async function mount() {
  const el = document.createElement('div')
  document.body.appendChild(el)
  const app = createApp(ShopView).use(createI18n({ legacy: false, locale: 'de', messages: { de, en } as never }))
  apps.push(app)
  app.mount(el)
  await new Promise((r) => setTimeout(r, 0))
  await nextTick()
  return el
}

describe('Öffentlicher Shop', () => {
  it('shows the closed-window message without offers', async () => {
    api.getPublicShop.mockResolvedValue({ open: false, shop_name: null, closes_at: null, offers: [] })
    const el = await mount()
    expect(el.querySelector('[data-testid="shop-closed"]')?.textContent).toContain('Das Angebotsfenster ist geschlossen')
  })

  it('lists open offers with the available quantity', async () => {
    api.getPublicShop.mockResolvedValue({
      open: true, shop_name: 'Anlass-Shop', closes_at: '2027-06-30T12:00:00+00:00',
      offers: [{ id: 'o1', title: 'Festbank', description: '', price_chf: 12.5, condition: 'good', pickup_place: 'Lager', available: 3 }],
    })
    const el = await mount()
    expect(el.textContent).toContain('Anlass-Shop')
    expect(el.querySelector('[data-testid="shop-offer-o1"]')?.textContent).toContain('3 verfügbar')
  })
})
