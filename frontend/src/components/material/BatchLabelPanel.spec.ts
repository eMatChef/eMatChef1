// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, type App } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

vi.mock('vuetify/components/VIcon', () => ({ VIcon: { render: () => null } }))
vi.mock('@/composables/useDepartmentPermissions', () => ({ DepartmentPermission: { SUPPLIER_SHOP_USE: 'x' }, useDepartmentPermissions: () => ({ can: () => true }) }))

import BatchLabelPanel from './BatchLabelPanel.vue'

let app: App | undefined
afterEach(() => app?.unmount())

function mount(sticker: object) {
  const el = document.createElement('div')
  app = createApp({ render: () => h(BatchLabelPanel, { departmentId: 'd', sticker: sticker as never }) }).use(createI18n({ legacy: false, locale: 'de', messages: { de } as never }))
  app.mount(el)
  return el
}

describe('Etikett im QR-Dialog', () => {
  it('zeigt bei einer Bestellung Nummer und was bis zur Lieferung klebt, ohne Auswahl', () => {
    const el = mount({ origin: 'ordered', stuck: 'self', since: null, order: { number: 'ET-1' } })
    expect(el.textContent).toContain('Bestellt, ET-1')
    expect(el.textContent).toContain('Bis zur Lieferung klebt: Selbst gedruckt')
    expect(el.querySelector('input, select, button')).toBeNull()
  })

  it('verweist nur bei «Unbekannt» in den Shop', () => {
    expect(mount({ origin: 'unknown', stuck: null, since: null, order: null }).querySelector('a')?.getAttribute('href')).toContain('view=named')
    app?.unmount()
    expect(mount({ origin: 'none', stuck: null, since: null, order: null }).querySelector('a')).toBeNull()
  })
})
