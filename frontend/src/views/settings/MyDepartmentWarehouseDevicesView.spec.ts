// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, defineComponent, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const mocks = vi.hoisted(() => ({ list: vi.fn(), push: vi.fn() }))
vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { departmentId: 'd1' }, query: {} }),
  useRouter: () => ({ push: mocks.push }),
}))
vi.mock('@/api/warehouseDevices', () => ({ listWarehouseDevices: mocks.list, revokeWarehouseDevice: vi.fn() }))
vi.mock('@/composables/useConfirm', () => ({ useConfirm: () => ({ confirm: vi.fn() }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: vi.fn() }) }))
vi.mock('@/components/settings/DevicesPinSection.vue', () => ({ default: { template: '<div data-pin />' } }))
vi.mock('@/components/common/BarcodeScannerPanel.vue', () => ({
  default: defineComponent({
    emits: ['detected'],
    setup: (_p, { emit }) => () => h('i', { 'data-scan': '', onClick: (e: Event) => emit('detected', { text: (e.target as HTMLElement).title }) }),
  }),
}))
vi.mock('@/components/layout/ELoadingState.vue', () => ({ default: { template: '<div />' } }))
vi.mock('@/components/form/base', () => {
  const EDialog = defineComponent({ setup: (_p, { slots }) => () => h('div', slots.default?.()) })
  const EButton = defineComponent({ setup: (_p, { slots }) => () => h('button', slots.default?.()) })
  const ETextField = defineComponent({
    props: ['modelValue'],
    emits: ['update:modelValue'],
    setup: (_p, { emit }) => () =>
      h('input', { onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }),
  })
  return { EDialog, EButton, ETextField }
})

import View from './MyDepartmentWarehouseDevicesView.vue'

let app: ReturnType<typeof createApp> | undefined
afterEach(() => app?.unmount())

async function mount() {
  const el = document.createElement('div')
  app = createApp(View)
  app.use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await new Promise((r) => setTimeout(r))
  await nextTick()
  return el
}

describe('Einstellungen → Lager-Geräte', () => {
  it('zeigt mw/dc die Liste und öffnet mit dem Kontrollcode die Freigabeseite', async () => {
    mocks.list.mockResolvedValue({ can_manage: true, devices: [] })
    const el = await mount()
    expect(el.textContent).toContain(de.settings.warehouseDevices.add)
    expect(el.textContent).toContain(de.settings.warehouseDevices.empty)

    const input = el.querySelector('input')!
    input.value = 'ab23'
    input.dispatchEvent(new Event('input'))
    el.querySelector('form')!.dispatchEvent(new Event('submit'))
    expect(mocks.push).toHaveBeenCalledWith('/connect-device/AB23')
  })

  it('übernimmt aus dem gescannten QR-Code nur das Token', async () => {
    mocks.push.mockClear()
    mocks.list.mockResolvedValue({ can_manage: true, devices: [] })
    const el = await mount()
    const scan = el.querySelector<HTMLElement>('[data-scan]')!
    scan.title = 'https://example.org/etwas'
    scan.click()
    await nextTick()
    expect(mocks.push).not.toHaveBeenCalled()
    expect(el.textContent).toContain(de.settings.warehouseDevices.scanInvalid)
    scan.title = 'https://app.ematchef.test/connect-device/abc_-123'
    scan.click()
    expect(mocks.push).toHaveBeenCalledWith('/connect-device/abc_-123')
  })

  it('zeigt anderen Lagerrollen die Geräte mit PIN, aber ohne Koppeln und Entkoppeln', async () => {
    const at = '2026-12-26T10:00:00+01:00'
    mocks.list.mockResolvedValue({
      can_manage: false,
      devices: [{ id: 'g1', name: 'Handscanner', created_at: at, created_by: null, expires_at: at, last_seen_at: null, last_unlock_at: null, last_unlock_by: null, active: true, has_my_pin: false, pin_users: [] }],
    })
    const el = await mount()
    expect(el.textContent).toContain('Handscanner')
    expect(el.querySelector('[data-pin]')).not.toBeNull()
    const buttons = [...el.querySelectorAll('button')].map((b) => b.textContent?.trim())
    expect(buttons).not.toContain(de.settings.warehouseDevices.add)
    expect(buttons).not.toContain(de.settings.warehouseDevices.revoke)
  })
})
