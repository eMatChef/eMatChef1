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
    mocks.list.mockResolvedValue([])
    const el = await mount()
    expect(el.textContent).toContain(de.settings.warehouseDevices.add)
    expect(el.textContent).toContain(de.settings.warehouseDevices.empty)

    const input = el.querySelector('input')!
    input.value = 'ab23'
    input.dispatchEvent(new Event('input'))
    el.querySelector('form')!.dispatchEvent(new Event('submit'))
    expect(mocks.push).toHaveBeenCalledWith('/connect-device/AB23')
  })

  it('zeigt anderen Lagerrollen nur den eigenen PIN', async () => {
    mocks.list.mockRejectedValue({ response: { status: 403 } })
    const el = await mount()
    expect(el.querySelector('[data-pin]')).not.toBeNull()
    expect(el.textContent).toContain(de.settings.warehouseDevices.noPermission)
    expect(el.textContent).not.toContain(de.settings.warehouseDevices.listTitle)
  })
})
