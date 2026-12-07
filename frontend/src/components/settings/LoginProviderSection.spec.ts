// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const api = vi.hoisted(() => ({
  getMiDataIntegration: vi.fn(),
  saveMiDataIntegration: vi.fn(),
  deleteMiDataIntegration: vi.fn(),
  testMiDataIntegration: vi.fn(),
}))
vi.mock('@/api/adminIntegrations', () => api)
const organisationsApi = vi.hoisted(() => ({ getOrganisations: vi.fn() }))
vi.mock('@/api/organisations', () => organisationsApi)
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ success: vi.fn(), error: vi.fn() }) }))
vi.mock('@/components/layout/ELoadingState.vue', () => ({ default: { template: '<div />' } }))
vi.mock('@/components/OrganisationModal.vue', () => ({
  default: {
    props: ['isOpen'],
    emits: ['saved', 'close'],
    template:
      '<button v-if="isOpen" data-testid="org-modal-save" @click="$emit(\'saved\', { id: \'org-neu\', name: \'Neue Org\' })">anlegen</button>',
  },
}))
vi.mock('@/components/form/base', () => ({
  ESwitch: {
    props: ['modelValue', 'label'],
    emits: ['update:modelValue'],
    template:
      '<input type="checkbox" :aria-label="label" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)" />',
  },
  ETextField: {
    props: ['modelValue', 'type', 'label', 'id'],
    emits: ['update:modelValue'],
    template: '<input :id="id" :type="type" :aria-label="label" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
  },
  ESelect: {
    inheritAttrs: false,
    props: ['modelValue', 'items', 'label'],
    emits: ['update:modelValue'],
    template:
      '<select v-bind="$attrs" :aria-label="label" :value="modelValue" @change="$emit(\'update:modelValue\', $event.target.value)"><option value=""></option><option v-for="i in items" :key="i.value" :value="i.value">{{ i.title }}</option></select>',
  },
  EButton: {
    inheritAttrs: false,
    props: ['loading', 'disabled', 'variant', 'size'],
    template: '<button v-bind="$attrs" :disabled="disabled || undefined"><slot /></button>',
  },
}))

import LoginProviderSection from './LoginProviderSection.vue'

const stored = {
  provider: 'midata',
  usesIssuer: true,
  source: 'database',
  enabled: true,
  issuer: 'https://pbs.puzzle.ch',
  clientId: 'client-uid',
  clientSecretConfigured: true,
  clientSecretUnreadable: false,
  redirectUri: '',
  effectiveRedirectUri: 'https://dev.ematchef.ch/api/auth/midata/callback',
  configured: true,
  updatedAt: null,
  updatedBy: null,
  knownIssuers: [{ url: 'https://pbs.puzzle.ch', label: 'MiData Testinstanz (Puzzle)' }],
  bundOrganisationId: null,
}

const apps: ReturnType<typeof createApp>[] = []
afterEach(() => apps.splice(0).forEach((app) => app.unmount()))
beforeEach(() => {
  vi.clearAllMocks()
  api.getMiDataIntegration.mockResolvedValue({ ...stored })
  organisationsApi.getOrganisations.mockResolvedValue([{ id: 'org-pbs', name: 'Pfadibewegung Schweiz' }])
  api.saveMiDataIntegration.mockImplementation(async (input) => ({ ...stored, ...input }))
})

async function mount(provider: 'midata' | 'google' = 'midata') {
  const el = document.createElement('div')
  const i18n = createI18n({ legacy: false, locale: 'de', fallbackLocale: 'de', messages: { de } as never })
  const app = createApp(LoginProviderSection, { provider }).use(i18n)
  apps.push(app)
  app.mount(el)
  await new Promise((r) => setTimeout(r, 0))
  await nextTick()
  return el
}

function input(el: HTMLElement, id: string): HTMLInputElement {
  return el.querySelector(`#${id}`) as HTMLInputElement
}

function button(el: HTMLElement, text: string): HTMLButtonElement {
  return Array.from(el.querySelectorAll('button')).find((b) => b.textContent?.includes(text)) as HTMLButtonElement
}

describe('LoginProviderSection', () => {
  it('is a closed accordion whose header shows whether the login is active', async () => {
    const el = await mount()
    const details = el.querySelector('details') as HTMLDetailsElement
    expect(details.open).toBe(false)
    expect(details.querySelector('summary')?.textContent).toContain('MiData-Login ist aktiv')
  })

  it('shows the stored values but never a secret, and the effective redirect URI', async () => {
    const el = await mount()
    expect(input(el, 'midata-issuer').value).toBe('https://pbs.puzzle.ch')
    expect(input(el, 'midata-client-id').value).toBe('client-uid')
    expect(input(el, 'midata-client-secret').value).toBe('')
    expect(input(el, 'midata-client-secret').type).toBe('password')
    expect(el.textContent).toContain('Ein Secret ist hinterlegt')
    expect(el.textContent).toContain('https://dev.ematchef.ch/api/auth/midata/callback')
  })

  it('keeps the stored secret when the secret field stays empty', async () => {
    const el = await mount()
    const clientId = input(el, 'midata-client-id')
    clientId.value = 'new-uid'
    clientId.dispatchEvent(new Event('input'))
    await nextTick()
    button(el, 'Speichern').click()
    await nextTick()
    expect(api.saveMiDataIntegration).toHaveBeenCalledWith(
      expect.objectContaining({ clientId: 'new-uid', clientSecret: undefined, issuer: 'https://pbs.puzzle.ch' }),
      'midata'
    )
  })

  it('sends a newly entered secret and clears the field afterwards', async () => {
    const el = await mount()
    const secret = input(el, 'midata-client-secret')
    secret.value = 'neues-geheimnis'
    secret.dispatchEvent(new Event('input'))
    await nextTick()
    button(el, 'Speichern').click()
    await new Promise((r) => setTimeout(r, 0))
    await nextTick()
    expect(api.saveMiDataIntegration).toHaveBeenCalledWith(expect.objectContaining({ clientSecret: 'neues-geheimnis' }), 'midata')
    expect(input(el, 'midata-client-secret').value).toBe('')
  })

  it('shows Google without issuer and saves to the google provider', async () => {
    api.getMiDataIntegration.mockResolvedValue({
      ...stored,
      provider: 'google',
      usesIssuer: false,
      issuer: '',
      clientId: 'google-client',
      effectiveRedirectUri: 'https://dev.ematchef.ch/api/auth/google/callback',
    })
    const el = await mount('google')
    expect(api.getMiDataIntegration).toHaveBeenCalledWith('google')
    expect(el.querySelector('[data-testid="midata-bund-organisation"]')).toBeNull()
    expect(organisationsApi.getOrganisations).not.toHaveBeenCalled()
    expect(el.querySelector('#google-issuer')).toBeNull()
    expect(el.textContent).toContain('Google-Login')
    const secret = input(el, 'google-client-secret')
    secret.value = 'g-secret'
    secret.dispatchEvent(new Event('input'))
    await nextTick()
    button(el, 'Speichern').click()
    await nextTick()
    expect(api.saveMiDataIntegration).toHaveBeenCalledWith(expect.objectContaining({ clientSecret: 'g-secret' }), 'google')
  })

  it('asks for the MiData Bund organisation and saves it', async () => {
    const el = await mount()
    expect(el.textContent).toContain('Noch keine Organisation gewählt')
    const select = el.querySelector('[data-testid="midata-bund-organisation"]') as HTMLSelectElement
    select.value = 'org-pbs'
    select.dispatchEvent(new Event('change'))
    await nextTick()
    button(el, 'Speichern').click()
    await new Promise((r) => setTimeout(r, 0))
    await nextTick()
    expect(api.saveMiDataIntegration).toHaveBeenCalledWith(expect.objectContaining({ bundOrganisationId: 'org-pbs' }), 'midata')
    expect(el.textContent).not.toContain('Noch keine Organisation gewählt')
  })

  it('creates a new organisation from the plus button and selects it', async () => {
    const el = await mount()
    ;(el.querySelector('[data-testid="midata-bund-organisation-create"]') as HTMLButtonElement).click()
    await nextTick()
    ;(el.querySelector('[data-testid="org-modal-save"]') as HTMLButtonElement).click()
    await nextTick()
    const select = el.querySelector('[data-testid="midata-bund-organisation"]') as HTMLSelectElement
    expect(select.value).toBe('org-neu')
    expect(select.textContent).toContain('Neue Org')
  })

  it('lists the connection test checks', async () => {
    api.testMiDataIntegration.mockResolvedValue({
      ok: false,
      issuer: 'https://pbs.puzzle.ch',
      redirectUri: '',
      checks: [
        { key: 'discovery', ok: true, detail: '' },
        { key: 'scopes', ok: false, detail: 'Scopes nicht angeboten: people' },
      ],
    })
    const el = await mount()
    button(el, 'Verbindung testen').click()
    await new Promise((r) => setTimeout(r, 0))
    await nextTick()
    const checks = el.querySelector('[data-testid="midata-checks"]')
    expect(checks?.textContent).toContain('MiData erreichbar')
    expect(checks?.textContent).toContain('Scopes nicht angeboten: people')
  })
})
