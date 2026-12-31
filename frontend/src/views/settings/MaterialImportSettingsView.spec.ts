// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, type SetupContext } from 'vue'

const mocks = vi.hoisted(() => ({ setup: vi.fn(), can: vi.fn() }))
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { departmentId: 'd1' } }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn() }) }))
vi.mock('@/composables/useDepartmentPermissions', () => ({
  DepartmentPermission: { MATERIAL_MANAGE: 'material.manage' },
  useDepartmentPermissions: () => ({ can: mocks.can }),
}))
vi.mock('@/api/materials', () => ({ getMaterials: vi.fn().mockResolvedValue([]) }))
vi.mock('@/api/materialImport', () => ({ importMaterials: vi.fn() }))
vi.mock('@/api/addresses', () => ({
  getAddresses: vi.fn().mockResolvedValue({ addresses: [{ id: 'a1', name: 'Pfadiheim' }, { id: 'a2', name: 'Keller' }] }),
  getMaterialWizardSuppliers: vi.fn().mockResolvedValue({ addresses: [] }),
}))
vi.mock('@/api/storageLocations', () => ({ getStorageSetup: mocks.setup }))
vi.mock('vuetify/components/VTabs', () => ({ VTabs: { render: () => null }, VTab: { render: () => null } }))
vi.mock('vuetify/components/VSelect', () => ({ VSelect: { render: () => null } }))
vi.mock('@/components/material/ImportStoragePickerModal.vue', () => ({ default: () => null }))
vi.mock('@/components/layout/PageShell.vue', () => ({ default: (_: unknown, { slots }: SetupContext) => h('div', slots.default?.()) }))
vi.mock('@/components/layout/EEmptyState.vue', () => ({
  default: (props: { title: string }, { slots }: SetupContext) => h('div', { class: 'notice' }, [props.title, slots.description?.(), slots.actions?.()]),
}))
vi.mock('@/components/form/base', () => ({
  EDialog: () => null,
  EButton: (props: Record<string, unknown>, { slots }: SetupContext) =>
    h('button', { disabled: props.disabled, 'data-testid': props['data-testid'], 'data-to': (props.to as { name: string } | undefined)?.name }, slots.default?.()),
  ESelect: (props: Record<string, unknown>) =>
    h('select', { onChange: (e: Event) => (props['onUpdate:modelValue'] as (v: string) => void)((e.target as HTMLSelectElement).value) },
      ['', 'a1', 'a2'].map((value) => h('option', { value }))),
}))

import MaterialImportSettingsView from './MaterialImportSettingsView.vue'

async function mountView() {
  const el = document.createElement('div')
  createApp(MaterialImportSettingsView).mount(el)
  await vi.waitFor(() => expect(el.querySelector('select')).not.toBeNull())
  const choose = async (id: string) => {
    const select = el.querySelector('select')!
    select.value = id
    select.dispatchEvent(new Event('change'))
    await nextTick()
  }
  const uploadLocked = () => el.querySelector<HTMLButtonElement>('[data-testid="import-upload"]')!.disabled
  return { el, choose, uploadLocked }
}

describe('MaterialImportSettingsView', () => {
  beforeEach(() => {
    mocks.can.mockReturnValue(true)
    mocks.setup.mockResolvedValue({ missing: null, addresses: [{ id: 'a1', missing: null }, { id: 'a2', missing: 'rack' }] })
  })

  it('gibt den Upload erst mit einem Lagerstandort frei, der ein Gestell mit Fach hat', async () => {
    const { el, choose, uploadLocked } = await mountView()
    expect(uploadLocked()).toBe(true)

    await choose('a2')
    expect(uploadLocked()).toBe(true)
    expect(el.querySelector('.notice')?.textContent).toContain('storageSetup.rackTitle')
    expect(el.querySelector('[data-to="SettingsStorage"]')).not.toBeNull()

    await choose('a1')
    expect(uploadLocked()).toBe(false)
    expect(el.querySelector('.notice')).toBeNull()
  })

  it('zeigt ohne Recht den Verweis statt des Knopfs', async () => {
    mocks.can.mockReturnValue(false)
    const { el, choose } = await mountView()
    await choose('a2')
    expect(el.querySelector('.notice')?.textContent).toContain('storageSetup.askManager')
    expect(el.querySelector('[data-to]')).toBeNull()
  })
})
