// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import SupplierOrderAnswer from './SupplierOrderAnswer.vue'

vi.mock('@/components/form/base', async () => {
  const { h: el } = await import('vue')
  const field = { props: ['modelValue', 'label'], emits: ['update:modelValue'], setup: (props: { modelValue: string; label: string }, { emit }: { emit: (name: string, value: string) => void }) => () => el('input', { 'aria-label': props.label, value: props.modelValue, onInput: (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value) }) }
  return { EButton: { setup: (_: unknown, { slots }: { slots: { default?: () => unknown } }) => () => el('button', slots.default?.() as never) }, ETextField: field, ETextarea: field }
})

let app: App | undefined
afterEach(() => app?.unmount())

function mount(asked: number | null) {
  const answers: unknown[] = []
  const order = { id: 'o', lines: [{ catalog_item_id: 'c', name: 'Zelt', sku: null, quantity: 2, asked_cents: asked, price_cents: asked }], shipping_cents: 0, reply: null } as never
  const el = document.createElement('div')
  app = createApp({ render: () => h(SupplierOrderAnswer, { order, busy: false, onConfirm: (answer: unknown) => answers.push(answer) }) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  const type = async (label: string, value: string) => {
    const input = [...el.querySelectorAll('input')].find((i) => i.getAttribute('aria-label')?.startsWith(label))!
    input.value = value
    input.dispatchEvent(new Event('input'))
    await nextTick()
  }
  return { el, answers, type, send: () => el.querySelector('form')!.dispatchEvent(new Event('submit')) }
}

describe('Antwort der Firma', () => {
  it('bestätigt unverändert und macht aus einer Abweichung ein Angebot', async () => {
    const { el, answers, type, send } = mount(25010)
    expect(el.textContent).toContain('Bestellung bestätigen')
    send()
    await type('Lieferkosten', '12.50')
    expect(el.textContent).toContain('Angebot senden')
    send()
    expect(answers).toEqual([{ prices: [25010], shipping_cents: 0, reply: '' }, { prices: [25010], shipping_cents: 1250, reply: '' }])
  })

  it('verlangt einen Preis, wenn keiner im Katalog steht', async () => {
    const { answers, type, send } = mount(null)
    send()
    expect(answers).toEqual([])
    await type('Preis', '9.95')
    send()
    expect(answers).toEqual([{ prices: [995], shipping_cents: 0, reply: '' }])
  })
})
