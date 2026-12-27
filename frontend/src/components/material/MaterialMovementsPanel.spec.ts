// @vitest-environment jsdom
import { afterEach, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const api = vi.hoisted(() => ({ getMaterialMovements: vi.fn(), reverseMaterialMovement: vi.fn() }))
vi.mock('@/api/materials', () => api)
vi.mock('vuetify/components/VTable', () => ({ VTable: { template: '<table><slot /></table>' } }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: vi.fn() }) }))
vi.mock('@/components/form/base', () => ({
  EButton: { props: ['disabled', 'loading'], template: '<button :disabled="disabled"><slot /></button>' },
  EDialog: { props: ['modelValue'], template: '<div v-if="modelValue"><slot /><slot name="actions" /></div>' },
  ESelect: { template: '<div />' },
  ETextField: { props: ['modelValue'], template: '<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
}))

import MaterialMovementsPanel from './MaterialMovementsPanel.vue'

const movement = (id: string, extra: Record<string, unknown>) => ({
  id, kind: 'inventory_diff', qty: -2, balance: 8, occurred_at: '2026-12-26T10:00:00+00:00', reason: 'gezählt', ref_type: null, ref_id: null,
  batch: { id: 'b1', label: null, serial_number: null, acquired_on: '2026-01-02' }, user_name: 'Anna Muster', reversed: false, reversible: true, ...extra,
})

let app: ReturnType<typeof createApp>
afterEach(() => app.unmount())

const flush = async () => {
  await new Promise((r) => setTimeout(r, 0))
  await nextTick()
}

it('lists movements and reverses one only with a reason', async () => {
  api.getMaterialMovements.mockResolvedValue({
    items: [movement('m2', {}), movement('m1', { kind: 'opening', qty: 10, balance: 10, reason: null, reversible: false })],
    next_offset: null,
  })
  api.reverseMaterialMovement.mockResolvedValue(undefined)
  const changed = vi.fn()
  const el = document.createElement('div')
  const i18n = createI18n({ legacy: false, locale: 'de', messages: { de } as never })
  app = createApp({ render: () => h(MaterialMovementsPanel, { materialId: 'i1', batches: [], canManage: true, onChanged: changed }) }).use(i18n)
  app.component('VTable', { template: '<table><slot /></table>' })
  app.mount(el)
  await flush()

  const rows = el.querySelectorAll('[data-testid="movement-row"]')
  expect(rows[0].textContent).toContain('Inventurdifferenz')
  expect(rows[0].textContent).toContain('gezählt')
  expect(rows[1].textContent).toContain('+10')
  expect(el.querySelectorAll('[data-testid="movement-reverse"]')).toHaveLength(1)

  el.querySelector<HTMLElement>('[data-testid="movement-reverse"]')!.click()
  await nextTick()
  const confirm = el.querySelector<HTMLButtonElement>('[data-testid="movement-confirm"]')!
  expect(confirm.disabled).toBe(true)
  const input = el.querySelector<HTMLInputElement>('[data-testid="movement-reason"]')!
  input.value = ' verzählt '
  input.dispatchEvent(new Event('input'))
  await nextTick()
  confirm.click()
  await flush()
  expect(api.reverseMaterialMovement).toHaveBeenCalledWith('i1', 'm2', 'verzählt')
  expect(changed).toHaveBeenCalledOnce()
})
