// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, type SetupContext } from 'vue'

const api = vi.hoisted(() => ({ getMaterial: vi.fn(), assign: vi.fn(), confirm: vi.fn() }))
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }))
vi.mock('@/api/materials', () => ({ getMaterial: api.getMaterial }))
vi.mock('@/api/publicCodeBlocks', () => ({ assignLabelToBatch: api.assign }))
vi.mock('@/composables/useConfirm', () => ({ useConfirm: () => ({ confirm: api.confirm }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }))
vi.mock('@/components/common/GlobalSearchInput.vue', () => ({ default: { emits: ['select'], render(this: { $emit: (e: string, v: unknown) => void }) { return h('input', { onClick: () => this.$emit('select', { id: 'm1' }) }) } } }))
vi.mock('@/components/form/base/EButton.vue', () => ({ default: (_: unknown, { slots }: SetupContext) => h('button', slots.default?.()) }))
vi.mock('@/components/form/base/EDialog.vue', () => ({ default: (_: unknown, { slots }: SetupContext) => h('div', slots.default?.()) }))
vi.mock('@/components/layout/ELoadingState.vue', () => ({ default: () => null }))

import AssignLabelDialog from './AssignLabelDialog.vue'

afterEach(() => { document.body.innerHTML = '' })

async function clickBatch(publicCode: string | null) {
  api.getMaterial.mockResolvedValue({
    id: 'm1', name: 'Beil', tracking_type: 'bulk',
    batches: [{ id: 'b1', qty: 3, acquired_on: '2026-12-29', public_code: publicCode }],
  })
  const el = document.body.appendChild(document.createElement('div'))
  const app = createApp({ render: () => h(AssignLabelDialog, { modelValue: true, departmentId: 'd1', code: '3RF1TVR83TNQ0P9QKB' }) })
  app.mount(el)
  el.querySelector('input')?.click()
  await vi.waitFor(() => expect(el.querySelector('li button')).not.toBeNull())
  el.querySelector<HTMLElement>('li button')?.click()
  await new Promise((resolve) => setTimeout(resolve))
  app.unmount()
}

describe('AssignLabelDialog', () => {
  beforeEach(() => vi.clearAllMocks())

  it('fragt nach, bevor ein bestehender Code ersetzt wird', async () => {
    api.confirm.mockResolvedValue(false)
    await clickBatch('4A7E441870PG55PGJE')
    expect(api.confirm).toHaveBeenCalledOnce()
    expect(api.assign).not.toHaveBeenCalled()

    api.confirm.mockResolvedValue(true)
    await clickBatch('4A7E441870PG55PGJE')
    expect(api.assign).toHaveBeenCalledWith('d1', { code: '3RF1TVR83TNQ0P9QKB', batch_id: 'b1', replace_existing: true })
  })

  it('ordnet einer Charge ohne Code direkt zu', async () => {
    await clickBatch(null)
    expect(api.confirm).not.toHaveBeenCalled()
    expect(api.assign).toHaveBeenCalledWith('d1', { code: '3RF1TVR83TNQ0P9QKB', batch_id: 'b1', replace_existing: false })
  })
})
