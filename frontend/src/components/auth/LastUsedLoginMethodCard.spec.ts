// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import LastUsedLoginMethodCard from '@/components/auth/LastUsedLoginMethodCard.vue'

vi.mock('vuetify/components/VIcon', () => ({ VIcon: { template: '<i />' } }))
vi.mock('@/components/form/base', () => ({
  EButton: { props: ['disabled'], template: '<button type="button" :disabled="disabled"><slot /></button>' },
}))

const apps: ReturnType<typeof createApp>[] = []

describe('LastUsedLoginMethodCard', () => {
  afterEach(() => apps.splice(0).forEach((app) => app.unmount()))

  it('renders masked email and badge', async () => {
    const el = document.createElement('div')
    const i18n = createI18n({ legacy: false, locale: 'de', messages: { de } as never })
    const app = createApp(LastUsedLoginMethodCard, {
      entry: { method: 'google', maskedEmail: 'm•••@gmail.com', usedAt: Date.now() },
    }).use(i18n)
    apps.push(app)
    app.mount(el)
    await nextTick()
    const text = el.textContent ?? ''
    expect(text).toContain('m•••@gmail.com')
    expect(text).toContain('Zuletzt verwendet')
  })
})
