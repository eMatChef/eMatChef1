// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, ref } from 'vue'

// Vuetify-Komponenten werden im Node-Test durch einfache Elemente ersetzt; geprüft wird die angezeigte Uhrzeit.
vi.mock('vuetify/components', async () => {
  const { h } = await import('vue')
  return {
    VTextField: {
      props: ['modelValue'],
      emits: ['update:modelValue'],
      setup(props: { modelValue?: string }, { slots, emit }: { slots: { default?: () => unknown }; emit: (e: 'update:modelValue', v: string) => void }) {
        const onInput = (e: Event) => emit('update:modelValue', (e.target as HTMLInputElement).value)
        return () => h('div', [h('input', { 'data-testid': 'time', value: props.modelValue, onInput }), slots.default?.() as never])
      },
    },
    VMenu: { render: () => h('span') },
    VTimePicker: { render: () => h('span') },
  }
})

import ETimeField from './ETimeField.vue'

const mounted: Array<() => void> = []

function mountField(value: string): HTMLInputElement {
  const host = document.createElement('div')
  document.body.appendChild(host)
  const model = ref(value)
  const app = createApp({ render: () => h(ETimeField, { modelValue: model.value, 'onUpdate:modelValue': (v: string) => (model.value = v) }) })
  app.mount(host)
  mounted.push(() => {
    app.unmount()
    host.remove()
  })

  return host.querySelector('[data-testid="time"]') as HTMLInputElement
}

const shown = (value: string): string => mountField(value).value

async function typed(text: string): Promise<string> {
  const input = mountField('13:00')
  input.value = text
  input.dispatchEvent(new Event('input'))
  await nextTick()
  input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))
  await nextTick()

  return input.value
}

afterEach(() => {
  mounted.splice(0).forEach((fn) => fn())
})

describe('ETimeField', () => {
  it('zeigt 23:59 unverändert und nicht als 00:00', () => {
    expect(shown('23:59')).toBe('23:59')
  })

  it('zeigt Zeiten auf dem Raster unverändert', () => {
    expect(shown('13:00')).toBe('13:00')
    expect(shown('16:15')).toBe('16:15')
  })

  it('zeigt Zeiten ausserhalb des Rasters ohne Rundung', () => {
    expect(shown('12:52')).toBe('12:52')
  })

  it('übernimmt eingetippte Zeiten im 15-Minuten-Raster', async () => {
    expect(await typed('9')).toBe('09:00')
    expect(await typed('930')).toBe('09:30')
    expect(await typed('9.30')).toBe('09:30')
    expect(await typed('16:20')).toBe('16:15')
    expect(await typed('23:59')).toBe('23:45')
  })

  it('behält die bisherige Zeit bei unlesbarer Eingabe', async () => {
    expect(await typed('25:00')).toBe('13:00')
    expect(await typed('abc')).toBe('13:00')
  })
})
