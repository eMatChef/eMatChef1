// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { createPinia, setActivePinia } from 'pinia'
import de from '@/locales/de.json'

const api = vi.hoisted(() => ({
  LOG_AREAS: ['material', 'activity', 'workshop', 'member', 'mail', 'security'],
  getLog: vi.fn(),
  getDepartmentLog: vi.fn(),
  getMyLog: vi.fn(),
}))
vi.mock('@/api/log', () => api)
vi.mock('@/api/departments', () => ({ getDepartmentMembers: vi.fn().mockResolvedValue([{ user_id: 'u1', name: 'Anna Muster' }]) }))
vi.mock('@/components/form/base', () => ({
  EButton: { inheritAttrs: false, template: '<button v-bind="$attrs"><slot /></button>' },
  EDateField: { props: ['modelValue', 'label'], emits: ['update:modelValue'], template: '<input :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)">' },
  ESelect: {
    props: ['modelValue', 'items', 'label'],
    emits: ['update:modelValue'],
    template: '<select :aria-label="label" :value="modelValue" @change="$emit(\'update:modelValue\', $event.target.value)"><option v-for="i in items" :key="i.value" :value="i.value">{{ i.title }}</option></select>',
  },
}))

import LogOverview from './LogOverview.vue'

const entry = (id: string, over: Record<string, unknown> = {}) => ({
  id,
  occurred_at: '2027-01-02T10:00:00+00:00',
  actor: { id: 'u1', name: 'Anna Muster' },
  actor_kind: 'user',
  action: 'material.updated',
  subject: { type: 'material', id: 'm1' },
  related: [],
  changes: { name: { old: 'Zelt', new: '=1+1' } },
  note: null,
  area: 'material',
  department_id: 'd1',
  ...over,
})
const page = (items: unknown[], next: string | null = null) => ({ items, names: { m1: 'Spatz "gross"' }, next_cursor: next })

let app: ReturnType<typeof createApp> | undefined
afterEach(() => {
  app?.unmount()
  document.body.innerHTML = ''
  vi.restoreAllMocks()
})

async function flush() {
  for (let i = 0; i < 3; i++) {
    await new Promise((r) => setTimeout(r, 0))
    await nextTick()
  }
}

async function mount(props = {}) {
  const el = document.createElement('div')
  document.body.appendChild(el)
  app = createApp({ render: () => h(LogOverview, props) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  await flush()
  return el
}

const field = (el: HTMLElement, label: string) => el.querySelector<HTMLSelectElement>(`[aria-label="${label}"]`)
async function choose(el: HTMLElement, label: string, value: string) {
  const input = field(el, label)!
  input.value = value
  input.dispatchEvent(new Event(input.tagName === 'SELECT' ? 'change' : 'input'))
  await flush()
}

describe('LogOverview', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    api.getDepartmentLog.mockReset().mockResolvedValue(page([entry('l1')]))
    api.getMyLog.mockReset().mockResolvedValue(page([entry('s1', { action: 'login_success', area: 'security', subject: { type: 'user', id: 'u1' }, changes: {} })]))
  })

  it('filters the department log and names the object', async () => {
    const el = await mount({ departmentId: 'd1' })
    expect(el.querySelector('[data-testid="log-history-object"]')?.textContent).toBe('Spatz "gross"')
    expect([...field(el, 'Bereich')!.options].map((o) => o.value)).not.toContain('security')

    await choose(el, 'Bereich', 'material')
    expect([...field(el, 'Aktion')!.options].map((o) => o.value)).toContain('batch.moved')
    expect([...field(el, 'Aktion')!.options].map((o) => o.value)).not.toContain('activity.created')
    await choose(el, 'Aktion', 'material.updated')
    await choose(el, 'Person', 'u1')
    await choose(el, 'Von', '2027-01-01')
    expect(api.getDepartmentLog).toHaveBeenLastCalledWith('d1', { area: 'material', action: 'material.updated', actor: 'u1', from: '2027-01-01', to: undefined }, null)

    // Anderer Bereich: die Aktion passt nicht mehr
    await choose(el, 'Bereich', 'activity')
    expect(api.getDepartmentLog.mock.lastCall?.[1].action).toBeUndefined()
  })

  it('exports all pages as CSV without executable formulas', async () => {
    const el = await mount({ departmentId: 'd1' })
    api.getDepartmentLog.mockReset().mockResolvedValueOnce(page([entry('l1')], 'c1')).mockResolvedValueOnce(page([entry('l2', { actor: null, actor_kind: 'system', note: '=CMD()' })]))
    let blob: Blob | undefined
    URL.createObjectURL = vi.fn((b: Blob) => ((blob = b), 'blob:x'))
    URL.revokeObjectURL = vi.fn()
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => undefined)
    el.querySelector<HTMLElement>('[data-testid="log-overview-export"]')!.click()
    await flush()

    expect(api.getDepartmentLog.mock.calls.map((c) => c[2])).toEqual([null, 'c1'])
    const text = await new Promise<string>((resolve) => {
      const reader = new FileReader()
      reader.onload = () => resolve(String(reader.result))
      reader.readAsText(blob!)
    })
    const lines = text.trim().split('\r\n')
    expect(lines).toHaveLength(3)
    expect(lines[0]).toContain('"Zeitpunkt";"Person";"Bereich";"Aktion";"Objekt";"Änderungen";"Notiz"')
    expect(lines[1]).toContain('"Anna Muster";"Material";"Aktualisiert";"Spatz ""gross""";"Name: Zelt → =1+1";""')
    expect(lines[2]).toContain('"System"')
    expect(lines[2]).toContain(`"'=CMD()"`)
  })

  it('shows my own log with sign-ins, without person filter and export', async () => {
    const el = await mount()
    expect(api.getMyLog).toHaveBeenCalled()
    expect(api.getDepartmentLog).not.toHaveBeenCalled()
    expect(el.querySelector('[data-testid="log-history-row"]')?.textContent).toContain('Anmeldung')
    expect([...field(el, 'Bereich')!.options].map((o) => o.value)).toContain('security')
    expect(field(el, 'Person')).toBeNull()
    expect(el.querySelector('[data-testid="log-overview-export"]')).toBeNull()
  })
})
