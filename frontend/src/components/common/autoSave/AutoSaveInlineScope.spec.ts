// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, reactive, type App } from 'vue'

// Die Vuetify-Importe lösen CSS-Dateien aus; geprüft wird nur das Verhalten der Hülle.
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('vuetify/components/VTextarea', () => ({ VTextarea: { render: () => null } }))
vi.mock('vuetify/components/VSelect', () => ({ VSelect: { render: () => null } }))
vi.mock('vuetify/components/VCheckbox', () => ({ VCheckbox: { render: () => null } }))
vi.mock('vuetify/components/VTextField', () => ({ VTextField: { render: () => null } }))

import AutoSaveField from './AutoSaveField.vue'
import AutoSaveInlineScope from './AutoSaveInlineScope.vue'

vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('@/composables/useExclusiveOverlay', () => ({ useExclusiveOverlay: () => {} }))

let app: App
let host: HTMLElement
const form = reactive({ name: 'Zelt', model: '' })
const save = vi.fn(async (_value: unknown) => {})

const action = () => host.querySelector<HTMLButtonElement>('.autosave-inline-action')
const input = () => host.querySelector<HTMLInputElement>('.test-input')
const inputs = () => host.querySelectorAll('.test-input')
const flush = async () => {
  await vi.advanceTimersByTimeAsync(0)
  await nextTick()
}

function type(value: string) {
  input()!.value = value
  input()!.dispatchEvent(new Event('input'))
}

function field(key: 'name' | 'model') {
  return h(
    AutoSaveField,
    {
      modelValue: form[key],
      label: key,
      save,
      'onUpdate:modelValue': (v: unknown) => (form[key] = String(v ?? '')),
    },
    {
      default: ({ onInput }: { onInput: (e: Event) => void }) =>
        h('input', { class: 'test-input', value: form[key], onInput }),
    },
  )
}

function mount(disabled = false) {
  app = createApp({
    render: () => h(AutoSaveInlineScope, { label: 'Material', disabled }, { default: () => [field('name'), field('model')] }),
  })
  app.mount(host)
}

beforeEach(() => {
  vi.useFakeTimers()
  save.mockReset().mockResolvedValue(undefined)
  Object.assign(form, { name: 'Zelt', model: '' })
  host = document.createElement('div')
  document.body.appendChild(host)
})

afterEach(() => {
  app.unmount()
  host.remove()
  vi.useRealTimers()
})

describe('AutoSaveInlineScope', () => {
  it('goes pencil → disk → X after autosave, back to the disk on new input', async () => {
    mount()
    expect(input()).toBeNull()
    expect(host.textContent).toContain('Zelt')
    expect(action()!.classList).toContain('is-edit')

    action()!.click()
    await flush()
    expect(action()!.classList).toContain('is-save')

    type('Zelt A')
    await vi.advanceTimersByTimeAsync(800)
    await flush()
    expect(save).toHaveBeenCalledExactlyOnceWith('Zelt A')
    expect(action()!.classList).toContain('is-close')

    type('Zelt B')
    await flush()
    expect(action()!.classList).toContain('is-save')

    // Diskette: genau einmal speichern und schliessen
    action()!.click()
    await vi.advanceTimersByTimeAsync(1000)
    await flush()
    expect(save).toHaveBeenCalledTimes(2)
    expect(input()).toBeNull()
    expect(host.textContent).toContain('Zelt B')
  })

  it('stays open with the input when saving fails', async () => {
    save.mockRejectedValue(new Error('kaputt'))
    mount()
    action()!.click()
    await flush()
    type('Zelt A')
    await flush()
    action()!.click()
    await flush()
    expect(input()!.value).toBe('Zelt A')
    expect(host.textContent).toContain('kaputt')
  })

  it('shows empty fields only while the card is being edited, none editable without permission', async () => {
    mount()
    expect(host.querySelectorAll('.autosave-field')).toHaveLength(1)
    action()!.click()
    await flush()
    expect(inputs()).toHaveLength(2)
    expect(host.querySelector('.autosave-inline-scope')!.classList).toContain('is-editing')
    app.unmount()

    mount(true)
    expect(action()).toBeNull()
    expect(inputs()).toHaveLength(0)
  })
})
