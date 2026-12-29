// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const CODE = 'QYFF1VWRSD9NVEHYEC'
const mocks = vi.hoisted(() => ({
  resolveQr: vi.fn(),
  push: vi.fn(),
  auth: { isLoggedIn: false, loadUserSessionFromCookie: vi.fn() },
}))
vi.mock('@/api/qr', () => ({ resolveQr: mocks.resolveQr }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => mocks.auth }))
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { code: CODE } }), useRouter: () => ({ push: mocks.push }) }))
vi.mock('@/utils/publicCodeFormat', async (original) => ({
  ...(await original<object>()),
  normalizePublicCode: (c: string) => c,
  faultyBlock: () => null,
}))
vi.mock('./PublicMaterialView.vue', () => ({ default: {} }))
vi.mock('./PublicActivityView.vue', () => ({ default: {} }))
vi.mock('./PublicWorkshopView.vue', () => ({ default: {} }))
vi.mock('@/components/brand/EmcLogoMark.vue', () => ({ default: { render: () => null } }))

import QrResolveView from './QrResolveView.vue'

let app: ReturnType<typeof createApp> | null = null
afterEach(() => {
  app?.unmount()
  document.body.innerHTML = ''
})

async function mount(isLoggedIn: boolean, department?: { id: string; name: string }) {
  mocks.auth.isLoggedIn = isLoggedIn
  mocks.resolveQr.mockResolvedValue({ state: 'reserved', code: CODE, department })
  const el = document.body.appendChild(document.createElement('div'))
  app = createApp(QrResolveView).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await new Promise((r) => setTimeout(r, 0))
  return el
}

describe('Etikett auf Vorrat', () => {
  it('offers the login to visitors and keeps the code', async () => {
    const el = await mount(false)
    expect(el.textContent).toContain('noch keinem Material zugeordnet')
    expect(el.querySelector('a.qr-button')?.textContent).toBe('Anmelden')
    expect(el.querySelector('a.qr-button')?.getAttribute('href')).toContain(`/login?redirect=%2F${CODE}`)
    expect(mocks.push).not.toHaveBeenCalled()
  })

  it('opens the material wizard for people who may assign it', async () => {
    await mount(true, { id: 'odp1', name: 'Pfadi Nord' })
    expect(mocks.push).toHaveBeenCalledWith({ path: '/odp1/dep/materials', query: { new: '1', label: CODE } })
  })
})
