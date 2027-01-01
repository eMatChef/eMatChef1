// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const api = vi.hoisted(() => ({ getMonitoringScope: vi.fn(), getMonitoringTab: vi.fn() }))
vi.mock('@/api/systemMonitoring', () => api)
vi.mock('vuetify/components/VIcon', () => ({ VIcon: { template: '<i />' } }))

import SystemMonitoringDashboardPanel from './SystemMonitoringDashboardPanel.vue'

const usage = { generated_at: 1, users: 12, active_users: 3, departments: 2 }
const apps: ReturnType<typeof createApp>[] = []

async function mount(): Promise<string> {
  const el = document.createElement('div')
  const i18n = createI18n({ legacy: false, locale: 'de', messages: { de } as never })
  const app = createApp(SystemMonitoringDashboardPanel).use(i18n)
  app.component('router-link', { props: ['to'], template: '<a :href="to"><slot /></a>' })
  apps.push(app)
  app.mount(el)
  await new Promise((resolve) => setTimeout(resolve, 0))
  await nextTick()
  return el.textContent ?? ''
}

describe('SystemMonitoringDashboardPanel', () => {
  beforeEach(() => {
    api.getMonitoringScope.mockReset()
    api.getMonitoringTab.mockReset()
  })
  afterEach(() => apps.splice(0).forEach((app) => app.unmount()))

  it('zeigt Zustand, Warnungen und ausgefallene Dienste der Produktion', async () => {
    api.getMonitoringScope.mockResolvedValue({ configured: true, available: true, environments: ['dev', 'prod'] })
    api.getMonitoringTab.mockResolvedValue({
      available: true,
      open_alerts: 2,
      usage,
      panels: [
        {
          id: 'services', kind: 'table', labels: [], columns: [], range_seconds: 0,
          rows: [
            { labels: { service: 'x-api', instance: 'srv-a' }, cells: {}, state: 'critical' },
            { labels: { service: 'x-db', instance: 'srv-b' }, cells: {}, state: 'ok' },
          ],
        },
        { id: 'disk_max', kind: 'stat', unit: 'percent', value: 42, state: 'ok' },
        { id: 'cpu_max', kind: 'stat', unit: 'percent', value: 17, state: 'ok' },
      ],
    })
    const text = await mount()
    expect(api.getMonitoringTab.mock.calls[0]?.[1]).toMatchObject({ environment: 'prod' })
    expect(text).toContain('Kritisch')
    expect(text).toContain('2 offene Warnungen')
    expect(text).toContain('Nicht erreichbar: x-api (srv-a)')
    expect(text).not.toContain('x-db')
    expect(text).toContain('42 %')
    expect(text).not.toContain('17 %')
  })

  it('zeigt ohne Prometheus den Hinweis und die Zahlen der eigenen Datenbank, aber keinen Zustand', async () => {
    api.getMonitoringScope.mockResolvedValue({ configured: false, available: false, environments: [] })
    api.getMonitoringTab.mockResolvedValue({ available: false, usage })
    const text = await mount()
    expect(text).toContain('noch nicht eingerichtet')
    expect(text).toContain('12')
    expect(text).not.toContain('In Ordnung')
    expect(text).not.toContain('offenen Warnungen')
  })

  it('meldet einen Ladefehler', async () => {
    api.getMonitoringScope.mockRejectedValue(new Error('offline'))
    expect(await mount()).toContain('konnte nicht geladen werden')
  })
})
