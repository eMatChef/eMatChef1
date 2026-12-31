// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

vi.mock('vuetify/components/VIcon', () => ({ VIcon: { template: '<i />' } }))

import LabelBadge from './LabelBadge.vue'

let app: App | undefined
afterEach(() => app?.unmount())

function badge(labels: { self: number; delivered: number; other: number } | null) {
  const el = document.createElement('div')
  app = createApp({ render: () => h(LabelBadge, { labels }) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  const icon = el.querySelector('[role="img"]')
  return icon && [icon.className.includes('--delivered') ? 'delivered' : 'self', icon.getAttribute('aria-label')]
}

describe('LabelBadge', () => {
  it('zeigt gekauft nur, wenn nichts selbst Gedrucktes dabei ist, und nennt die Aufteilung', () => {
    expect(badge(null)).toBeNull()
    expect(badge({ self: 0, delivered: 0, other: 1 })).toBeNull()
    expect(badge({ self: 1, delivered: 0, other: 0 })).toEqual(['self', 'Selbst gedruckt'])
    expect(badge({ self: 0, delivered: 1, other: 0 })).toEqual(['delivered', 'Vom Etikettenservice'])
    expect(badge({ self: 0, delivered: 2, other: 1 })).toEqual(['delivered', '2 vom Etikettenservice, 1 ohne bekanntes Etikett'])
    expect(badge({ self: 1, delivered: 2, other: 0 })).toEqual(['self', '2 vom Etikettenservice, 1 selbst gedruckt'])
  })
})
