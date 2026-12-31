// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import en from '@/locales/en.json'

const mocks = vi.hoisted(() => ({
  getOpenShops: vi.fn(),
  loadSession: vi.fn(),
  replace: vi.fn(),
  assign: vi.fn(),
  auth: { isLoggedIn: false, departments: [] as unknown[] },
  route: { query: {} as Record<string, string>, fullPath: '/shop' },
  rights: [] as string[],
  labels: { labels_enabled: true, has_label_orders: false },
}))
vi.mock('@/api/grossanlassShop', () => ({ getOpenShops: mocks.getOpenShops }))
vi.mock('@/api/supplierDeliveries', () => ({ listDepartmentSupplierDeliveries: () => Promise.resolve({ deliveries: [{}, {}] }) }))
vi.mock('@/api/supplierShop', () => ({ getSupplierShopAvailability: () => Promise.resolve(mocks.labels) }))
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('vue-router', () => ({ useRoute: () => mocks.route, useRouter: () => ({ replace: mocks.replace }) }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ ...mocks.auth, loadUserSessionFromCookie: mocks.loadSession }) }))
vi.mock('@/composables/useDepartmentPermissions', () => ({
  DepartmentPermission: { SUPPLIER_SHOP_USE: 'supplier_shop.use' },
  useDepartmentPermissions: () => ({ can: (_: string, id: string) => mocks.rights.includes(id) }),
}))
vi.mock('@/components/form/base', () => ({ ESelect: { props: ['items'], render(this: { items: { value: string }[] }) { return this.items.map((i) => i.value).join(',') } } }))
vi.mock('@/components/supplier/LabelShopSection.vue', () => ({ __esModule: true, default: { props: ['departmentId'], render(this: { departmentId: string }) { return `Etiketten:${this.departmentId}` } } }))
vi.mock('@/components/supplier/SupplierShopPanel.vue', () => ({ __esModule: true, default: { props: ['departmentId'], render(this: { departmentId: string }) { return `Lieferanten:${this.departmentId}` } } }))

import ShopHomeView from './ShopHomeView.vue'

const apps: ReturnType<typeof createApp>[] = []
const dept = (id: string, ga = false) => ({ department_id: id, department: { name: id, is_grossanlass: ga } })

afterEach(() => {
  localStorage.clear()
  apps.splice(0).forEach((a) => a.unmount())
  document.body.innerHTML = ''
  Object.assign(mocks.auth, { isLoggedIn: false, departments: [] })
  Object.assign(mocks.route, { query: {}, fullPath: '/shop' })
  mocks.rights = []
  mocks.labels = { labels_enabled: true, has_label_orders: false }
})

async function mount() {
  mocks.loadSession.mockResolvedValue(mocks.auth.isLoggedIn)
  const el = document.createElement('div')
  document.body.appendChild(el)
  const app = createApp(ShopHomeView).use(createI18n({ legacy: false, locale: 'de', messages: { de, en } as never }))
  apps.push(app)
  app.mount(el)
  await new Promise((r) => setTimeout(r, 20))
  return el
}

const tileIds = (el: HTMLElement) => [...el.querySelectorAll('[data-testid^="shop-tile"]')].map((tile) => tile.getAttribute('data-testid'))

function login(departments: unknown[], rights: string[]) {
  Object.assign(mocks.auth, { isLoggedIn: true, departments })
  mocks.rights = rights
  mocks.getOpenShops.mockResolvedValue([])
}

describe('Startseite des Shop-Hosts', () => {
  it('lists the open shops with their window and links to each shop', async () => {
    mocks.getOpenShops.mockResolvedValue([{ id: 'dep1234567890', name: 'Pfingstlager-Shop', opens_at: '2027-06-01T08:00:00+00:00', closes_at: '2027-06-30T12:00:00+00:00' }])
    const el = await mount()
    expect(el.querySelector('[data-testid="open-shop-dep1234567890"]')?.textContent).toContain('Pfingstlager-Shop')
    expect(el.querySelector('a')?.getAttribute('href')).toBe('/shop/dep1234567890')
    expect(tileIds(el)).toEqual(['shop-tile-resale', 'shop-tile-rentals'])
    expect(el.textContent).not.toMatch(/Etiketten|Lieferanten/)
  })

  it('says that no shop is open when the list is empty', async () => {
    mocks.getOpenShops.mockResolvedValue([])
    const el = await mount()
    expect(el.querySelector('[data-testid="shop-none"]')?.textContent).toContain('Zurzeit ist kein Shop geöffnet')
  })

  it('shows the rentals to everybody as in development', async () => {
    mocks.getOpenShops.mockResolvedValue([])
    mocks.route.query = { area: 'rentals' }
    const el = await mount()
    expect(el.querySelector('[data-testid="shop-tile-rentals"]')?.textContent).toContain('In Entwicklung')
    expect(el.querySelector('[data-testid="shop-rentals"]')).not.toBeNull()
    expect(el.querySelector('[data-testid="shop-none"]')).toBeNull()
  })

  it('hides the labels while the service is off, except for existing orders', async () => {
    login([dept('d1')], ['d1'])
    mocks.labels = { labels_enabled: false, has_label_orders: false }
    expect(tileIds(await mount())).toEqual(['shop-tile-suppliers', 'shop-tile-resale', 'shop-tile-rentals'])
    mocks.labels = { labels_enabled: false, has_label_orders: true }
    expect(tileIds(await mount())[0]).toBe('shop-tile-labels')
  })

  it('offers all tiles and shows only the chosen area, labels first', async () => {
    login([dept('d1'), dept('d2'), dept('ga', true)], ['d1', 'ga'])
    const shown = (el: HTMLElement) => ['Etiketten:d1', 'Lieferanten:d1', 'Zurzeit ist kein Shop geöffnet'].filter((part) => el.textContent?.includes(part))
    const el = await mount()
    expect(shown(el)).toEqual(['Etiketten:d1'])
    expect(el.querySelector('[data-testid="shop-tile-labels"]')?.getAttribute('aria-pressed')).toBe('true')
    expect(tileIds(el)).toEqual(['shop-tile-labels', 'shop-tile-suppliers', 'shop-tile-resale', 'shop-tile-rentals'])
    const suppliers = el.querySelector<HTMLButtonElement>('[data-testid="shop-tile-suppliers"]')
    expect(suppliers?.textContent).toContain('2 offene Lieferungen')
    suppliers?.click()
    expect(mocks.replace).toHaveBeenCalledWith({ query: { area: 'suppliers' } })
    mocks.route.query = { area: 'suppliers' }
    expect(shown(await mount())).toEqual(['Lieferanten:d1'])
    mocks.route.query = { area: 'resale' }
    expect(shown(await mount())).toEqual(['Zurzeit ist kein Shop geöffnet'])
  })

  it('asks for the department first when there are several and takes it from the address', async () => {
    login([dept('d1'), dept('d2')], ['d1', 'd2'])
    expect((await mount()).textContent).not.toContain('Etiketten:')
    mocks.route.query = { department: 'd2' }
    expect((await mount()).textContent).toContain('Etiketten:d2')
  })

  it('shows members without the right only the resales', async () => {
    login([dept('d1')], [])
    const el = await mount()
    expect(tileIds(el)).toEqual(['shop-tile-resale', 'shop-tile-rentals'])
    expect(el.textContent).toContain('Zurzeit ist kein Shop geöffnet')
  })

  it('sends direct links to labels and suppliers through the login and back, resale links not', async () => {
    Object.defineProperty(window, 'location', { value: { hostname: 'shop.ematchef.test', protocol: 'https:', assign: mocks.assign }, writable: true, configurable: true })
    Object.assign(mocks.route, { query: { department: 'd1' }, fullPath: '/shop?department=d1' })
    await mount()
    expect(mocks.assign).toHaveBeenLastCalledWith(expect.stringContaining('/login?redirect=%2Fshop%3Fdepartment%3Dd1'))
    Object.assign(mocks.route, { query: { area: 'suppliers' }, fullPath: '/shop?area=suppliers' })
    await mount()
    expect(mocks.assign).toHaveBeenLastCalledWith(expect.stringContaining('/login?redirect=%2Fshop%3Farea%3Dsuppliers'))
    mocks.assign.mockClear()
    mocks.route.query = { area: 'resale', department: 'd1' }
    await mount()
    expect(mocks.assign).not.toHaveBeenCalled()
  })
})
