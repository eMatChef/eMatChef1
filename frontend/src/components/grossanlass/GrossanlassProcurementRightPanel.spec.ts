// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, type App } from 'vue'

const update = vi.hoisted(() => vi.fn())
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }))
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (key: string) => key }) }))
vi.mock('@/api/grossanlassGroups', () => ({ updateGrossanlassGroupMember: update }))
vi.mock('@/composables/useToast', () => ({ useToast: () => toast }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ userId: 'me' }) }))
vi.mock('@/components/form/base', async () => {
  const { h: render } = await import('vue')
  return {
    ESwitch: {
      props: ['modelValue', 'label', 'disabled'],
      emits: ['update:modelValue'],
      setup: (props: { modelValue: boolean; label: string }, { emit }: { emit: (name: string, value: boolean) => void }) =>
        () => render('button', { onClick: () => emit('update:modelValue', !props.modelValue) }, props.label),
    },
  }
})

import GrossanlassProcurementRightPanel from './GrossanlassProcurementRightPanel.vue'

const groups = [
  { id: 'g1', name: 'Bau', members: [{ user_id: 'me', name: 'Ich', can_procure: true }, { user_id: 'u2', name: 'Kim', can_procure: false }] },
  { id: 'g2', name: 'Leer', members: [{ user_id: 'me', name: 'Ich' }] },
]
const changed = vi.fn()
let app: App | null = null
let host: HTMLElement

function render() {
  host = document.createElement('div')
  app = createApp({ render: () => h(GrossanlassProcurementRightPanel, { departmentId: 'ga1', groups: groups as never, onChanged: changed }) })
  app.mount(host)
}

async function toggle() {
  host.querySelector('button')!.click()
  await new Promise((resolve) => setTimeout(resolve))
}

describe('GrossanlassProcurementRightPanel', () => {
  beforeEach(() => vi.clearAllMocks())
  afterEach(() => app?.unmount())

  it('lists other members only and hides groups without any', () => {
    render()
    expect([...host.querySelectorAll('button')].map((b) => b.textContent)).toEqual(['Kim'])
    expect(host.textContent).not.toContain('Leer')
  })

  it('sends nothing but can_procure and asks for a reload', async () => {
    update.mockResolvedValue({})
    render()
    await toggle()
    expect(update).toHaveBeenCalledWith('ga1', 'g1', 'u2', { can_procure: true })
    expect(changed).toHaveBeenCalledTimes(1)
  })

  it('shows the server message when the change is refused', async () => {
    update.mockRejectedValue({ response: { data: { error: 'Keine Berechtigung' } } })
    render()
    await toggle()
    expect(toast.error).toHaveBeenCalledWith('Keine Berechtigung')
    expect(changed).toHaveBeenCalledTimes(1)
  })
})
