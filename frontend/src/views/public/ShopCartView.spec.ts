// @vitest-environment jsdom
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({
  api: { getShopCart: vi.fn(), putShopCart: vi.fn(), removeFromShopCart: vi.fn(), checkoutShopCart: vi.fn(), getBrowserCart: vi.fn(), checkoutBrowserCart: vi.fn() },
  auth: { isLoggedIn: false, departments: [] as unknown[], profile: null as unknown, loadUserSessionFromCookie: vi.fn() },
}))
vi.mock('@/api/shopCart', () => mocks.api)
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('vue-router', () => ({ useRoute: () => ({ query: {}, fullPath: '/shop/cart' }) }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => mocks.auth }))
vi.mock('@/composables/useDepartmentPermissions', () => ({ DepartmentPermission: { SUPPLIER_SHOP_USE: 'x' }, useDepartmentPermissions: () => ({ can: () => true }) }))
vi.mock('@/components/labels/LabelCartPanel.vue', () => ({ __esModule: true, default: { render: () => null } }))
vi.mock('@/components/form/base', async () => {
  const { h: el } = await import('vue')
  const field = { props: ['modelValue', 'label'], emits: ['update:modelValue'], setup: (props: { modelValue: string; label: string }, { emit }: { emit: (name: string, value: string) => void }) => () => el('input', { 'aria-label': props.label, value: props.modelValue, onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }) }
  return { EButton: { setup: (_: unknown, { slots }: { slots: { default?: () => unknown } }) => () => el('button', slots.default?.() as never) }, ESelect: { render: () => null }, ETextField: field, ETextarea: field }
})

const offer = (id: string, problem: string | null = null) => ({ id, offer_id: id, title: id, quantity: 2, available: 5, price_cents: 1250, pickup_place: '', path: null, problem })
const shop = (id: string, ...items: ReturnType<typeof offer>[]) => ({ id, name: `Shop ${id}`, closes_at: null, items, total_cents: items.filter((i) => !i.problem).length * 2500 })
const own = (shopId: string, id: string) => ({ shop_id: shopId, shop_name: `Shop ${shopId}`, offer_id: id, title: id, quantity: 2 })
const settle = () => new Promise((resolve) => setTimeout(resolve, 5))
const contact = { Name: 'Eva', 'E-Mail': 'eva@example.org', Telefon: '079', Adresse: 'Bern' }
let app: App | undefined

async function mount(items: ReturnType<typeof own>[]) {
  localStorage.setItem('shop-cart', JSON.stringify(items))
  vi.resetModules()
  const { default: View } = await import('./ShopCartView.vue')
  const el = document.createElement('div')
  app = createApp({ render: () => h(View) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.component('RouterLink', { render: () => null })
  app.mount(el)
  await settle()
  return el
}

async function send(el: HTMLElement, fill = true) {
  if (fill) {
    for (const [label, value] of Object.entries(contact)) {
      const input = el.querySelector<HTMLInputElement>(`form [aria-label="${label}"]`)!
      input.value = value
      input.dispatchEvent(new Event('input'))
    }
  }
  el.querySelector('form')!.dispatchEvent(new Event('submit'))
  await settle()
}

// Das erste Laden der Seite dauert auf einem belasteten Rechner Sekunden und soll nicht zur Testzeit zählen.
beforeAll(() => import('./ShopCartView.vue'), 60_000)
beforeEach(() => { vi.stubGlobal('scrollTo', () => undefined) })
afterEach(() => {
  app?.unmount()
  vi.resetAllMocks()
  localStorage.clear()
  Object.assign(mocks.auth, { isLoggedIn: false, departments: [], profile: null })
})

describe('Warenkorb des Shops', () => {
  it('behält ohne Anmeldung, was gescheitert ist, und speichert keine Kontaktdaten', async () => {
    mocks.api.getBrowserCart.mockResolvedValue([shop('a', offer('bank')), shop('b', offer('zelt'), offer('weg', 'gone'))])
    mocks.api.checkoutBrowserCart.mockResolvedValue([
      { provider: 'a', ok: true, message: null, numbers: [], offers: ['bank'] },
      { provider: 'b', ok: false, message: 'Preis geändert', numbers: [], offers: [] },
    ])
    const el = await mount([own('a', 'bank'), own('b', 'zelt'), own('b', 'weg')])
    expect(el.textContent).toContain('CHF 50.00')
    expect(el.textContent).not.toContain('Etiketten')
    mocks.api.getBrowserCart.mockResolvedValue([shop('b', offer('zelt'), offer('weg', 'gone'))])
    await send(el)
    expect(mocks.api.checkoutBrowserCart.mock.calls[0][1]).toMatchObject({ expected: { a: 2500, b: 2500 }, contact: { name: 'Eva', address: 'Bern' } })
    expect(el.querySelector('[data-testid="shop-cart-done"]')?.textContent).toContain('Shop a')
    expect(el.querySelector('[data-testid="shop-cart-b"]')?.textContent).toContain('Preis geändert')
    expect(JSON.parse(localStorage.getItem('shop-cart')!).map((item: { offer_id: string }) => item.offer_id)).toEqual(['zelt', 'weg'])
    expect(JSON.stringify(localStorage)).not.toMatch(/Eva|eva@|079|Bern/)
  })

  it('sendet nach einem Unterbruch mit demselben Schlüssel, nach einer klaren Antwort mit einem neuen', async () => {
    mocks.api.getBrowserCart.mockResolvedValue([shop('a', offer('bank'))])
    mocks.api.checkoutBrowserCart
      .mockRejectedValueOnce(new Error('Network Error'))
      .mockRejectedValueOnce({ response: { status: 502 } })
      .mockRejectedValueOnce({ response: { status: 429, data: { error: 'Bitte kurz warten' } } })
      .mockResolvedValue([])
    const el = await mount([own('a', 'bank')])
    await send(el)
    for (let i = 0; i < 3; i++) await send(el, false)
    const keys = mocks.api.checkoutBrowserCart.mock.calls.map((call) => call[1].key)
    expect(keys[1]).toBe(keys[0])
    expect(keys[2]).toBe(keys[0])
    expect(keys[3]).not.toBe(keys[0])
  })

  it('übernimmt den Inhalt des Browsers nach der Anmeldung in das Department', async () => {
    Object.assign(mocks.auth, { isLoggedIn: true, departments: [{ department_id: 'd1', department: { name: 'Pfadi Test' } }] })
    mocks.auth.loadUserSessionFromCookie.mockResolvedValue(true)
    mocks.api.putShopCart.mockResolvedValue({ labels: { items: [], blanks: [], products: [], labels: 0, codes: 0, price_cents: 0, shipping_cents: 0, address: 'Lagerweg 1' }, shops: [shop('a', offer('bank'))], suppliers: [] })
    const el = await mount([own('a', 'bank')])
    expect(mocks.api.putShopCart).toHaveBeenCalledWith('d1', [{ kind: 'offer', ref_id: 'bank', quantity: 2 }])
    expect(localStorage.getItem('shop-cart')).toBe('[]')
    expect(el.textContent).toContain('Bestellung für Pfadi Test')
    expect(el.querySelector<HTMLInputElement>('form [aria-label="Adresse"]')?.value).toBe('Lagerweg 1')
  })

  it('fragt Artikel bei der Firma an, übernimmt die alte Merkliste und sendet nichts an unerreichbare Firmen', async () => {
    Object.assign(mocks.auth, { isLoggedIn: true, departments: [{ department_id: 'd1', department: { name: 'Pfadi Test' } }] })
    mocks.auth.loadUserSessionFromCookie.mockResolvedValue(true)
    localStorage.setItem('supplierShopWatchlist:d1', JSON.stringify([{ catalog_item_id: 'zelt', qty: 2 }]))
    const labels = { items: [], blanks: [], products: [], labels: 0, codes: 0, price_cents: 0, shipping_cents: 0, address: '' }
    const supplier = (id: string, reachable: boolean) => ({ id, name: `Firma ${id}`, reachable, items: [{ id: `i${id}`, article_id: 'zelt', title: 'Zelt', sku: null, quantity: 2, price_cents: null, problem: null }], total_cents: 0, open_prices: true })
    mocks.api.putShopCart.mockResolvedValue({ labels, shops: [], suppliers: [supplier('x', true), supplier('y', false)] })
    mocks.api.checkoutShopCart.mockResolvedValue({ labels, shops: [], suppliers: [supplier('y', false)], results: [{ provider: 'supplier:x', ok: true, message: null, numbers: ['BA-1'], offers: [] }] })
    const el = await mount([])
    expect(mocks.api.putShopCart).toHaveBeenCalledWith('d1', [{ kind: 'article', ref_id: 'zelt', quantity: 2 }])
    expect(localStorage.getItem('supplierShopWatchlist:d1')).toBeNull()
    expect(el.querySelector('[data-testid="shop-cart-x"]')?.textContent).toContain('Preis auf Anfrage')
    expect(el.querySelector('[data-testid="shop-cart-y"]')?.textContent).toContain('noch nicht erreichbar')
    await send(el)
    expect(mocks.api.checkoutShopCart.mock.calls[0][1].expected).toEqual({ 'supplier:x': 0 })
    expect(el.querySelector('[data-testid="shop-cart-done"]')?.textContent).toMatch(/Firma x.*BA-1/)
  })
})
