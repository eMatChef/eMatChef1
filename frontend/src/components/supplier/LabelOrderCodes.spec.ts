// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const load = vi.hoisted(() => vi.fn())
vi.mock('@/api/labelShop', () => ({ getLabelOrderCodes: load }))
vi.mock('@/composables/useDepartmentPermissions', () => ({ DepartmentPermission: { MATERIAL_MANAGE: 'x' }, useDepartmentPermissions: () => ({ can: () => true }) }))
vi.mock('@/utils/appLoginUrl', () => ({ getAppEntryTarget: () => 'https://app.test/' }))
vi.mock('@/components/form/base', () => ({
  EButton: { inheritAttrs: false, template: '<button v-bind="$attrs"><slot /></button>' },
  ESearchField: { props: ['label'], template: '<input :aria-label="label" />' },
}))

import LabelOrderCodes from './LabelOrderCodes.vue'

let app: App | undefined
beforeEach(() => load.mockReset())
afterEach(() => app?.unmount())

async function open(order: Record<string, unknown>, departmentId?: string) {
  const el = document.createElement('div')
  document.body.appendChild(el)
  app = createApp({ render: () => h(LabelOrderCodes, { order: { id: 'o1', named: false, status: 'received', codes: 2, ...order } as never, departmentId }) })
    .use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  const details = el.querySelector('details')
  if (details) {
    expect(load).not.toHaveBeenCalled()
    details.open = true
    details.dispatchEvent(new Event('toggle'))
    await new Promise((r) => setTimeout(r))
    await nextTick()
  }
  return el
}

const code = { code: 'A1A0MV1NT-B11DM7441', status: 'free', replaced_by: null, title: null, detail: null, material_id: null, copies: 1, qty: null, pack_unit: null, place: null }
const counts = { free: 1, assigned: 1, blocked: 1 }

describe('LabelOrderCodes', () => {
  it('lädt erst beim Aufklappen, verlinkt das Material und blättert', async () => {
    load.mockResolvedValue({ codes: [{ ...code, status: 'assigned', title: 'Beil', detail: 'Neu', material_id: 'm1', qty: 4, place: 'Lager · A', copies: 5 }, { ...code, code: 'A1A0MV1NT-B11DM7442' }, { ...code, code: 'X', status: 'blocked', replaced_by: 'Y' }], total: 60, counts, assignable: true })
    const el = await open({ codes: 60 }, 'd1')
    expect(load).toHaveBeenCalledWith('o1', 'd1', '', 0)
    expect(el.querySelector('a')?.getAttribute('href')).toBe('https://app.test/d1/dep/materials/m1')
    expect(el.textContent).toContain('BeilNeu · 4 Stk. · Lager · A · 5 Etiketten')
    expect(el.textContent).toContain('1 frei, 1 zugeordnet, 1 gesperrt')
    expect([...el.querySelectorAll('a')].map((a) => a.getAttribute('href')).slice(1)).toEqual(['', '&assign=1'].map((end) => `https://app.test/d1/dep/materials?new=1&label=A1A0MV1NTB11DM7442${end}`))
    expect(el.textContent).toContain('ersetzt durch Y')
    expect(el.querySelector('input')).not.toBeNull()
    el.querySelector('button')!.click()
    expect(load).toHaveBeenLastCalledWith('o1', 'd1', '', 3)
  })

  it('erklärt vor dem Annehmen, dass es noch keine Codes gibt', async () => {
    const el = await open({ status: 'submitted' }, 'd1')
    expect(el.textContent).toContain('sobald eMatChef die Bestellung annimmt')
    expect(load).not.toHaveBeenCalled()
    app?.unmount()
    expect((await open({ status: 'cancelled' }, 'd1')).querySelector('details')).toBeNull()
  })
})
