// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, type App } from 'vue'
import type { GaTeardownItem } from '@/api/grossanlassTeardown'
import GrossanlassRueckbauDialog from './GrossanlassRueckbauDialog.vue'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('@/components/form/base', async () => {
  const { h } = await import('vue')
  return {
    EDialog: { render() { const s = (this as never as { $slots: Record<string, () => unknown> }).$slots; return h('div', [s.default!(), s.actions!()] as never) } },
    EButton: { render() { return h('button', { type: 'button' }) } },
    ESelect: { render: () => null },
    ETextField: {
      props: ['modelValue'],
      emits: ['update:modelValue'],
      setup: (props: { modelValue: string }, { emit }: { emit: (name: string, value: string) => void }) => () =>
        h('input', { value: props.modelValue, onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }),
    },
  }
})

const item: GaTeardownItem = {
  commitment_id: 'c1', source: 'einsatz', einsatz_id: 'e1', name: 'Bretter', open: 8, quantity: 10, group_name: 'Bar West', holder: 'Bar West',
  back_at: null, origin: 'buy', owner: null, due: null, due_state: null, resale: false, intended: 'returned_to_store',
  ways: ['returned_to_store', 'to_workshop', 'consumed', 'lost', 'disposed'],
}

let app: App | undefined
afterEach(() => app?.unmount())

describe('GrossanlassRueckbauDialog', () => {
  it('schlägt den vorgesehenen Weg vor und teilt eine Menge auf mehrere Wege auf', async () => {
    const onSave = vi.fn()
    const el = document.createElement('div')
    app = createApp({ render: () => h(GrossanlassRueckbauDialog, { item, places: [], busy: false, onSave }) })
    app.mount(el)
    const field = <T extends HTMLElement = HTMLInputElement>(id: string) => el.querySelector<T>(`[data-testid="ga-teardown-${id}"]`)!
    const save = () => field<HTMLButtonElement>('save')
    const set = async (id: string, value: string) => {
      field(id).value = value
      field(id).dispatchEvent(new Event('input'))
      await nextTick()
    }
    expect(field('returned_to_store').value).toBe('8')
    expect(save().disabled).toBe(false)

    await set('lost', '2')
    expect(save().disabled).toBe(true) // 10 von 8
    await set('returned_to_store', '5')
    expect(save().disabled).toBe(true) // Verlust ohne Grund
    await set('reason-lost', ' nicht gefunden ')
    save().click()

    expect(onSave).toHaveBeenCalledExactlyOnceWith([
      { kind: 'returned_to_store', quantity: 5, place_id: null },
      { kind: 'lost', quantity: 2, note: 'nicht gefunden' },
    ])
  })
})
