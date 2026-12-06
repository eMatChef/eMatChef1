// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest'
import { createApp, h, nextTick, provide } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'
import en from '@/locales/en.json'
import DepartmentWidget from './DepartmentWidget.vue'
import { LAYOUT_DEPARTMENT_DATA_KEY, type DepartmentWidgetData } from '../layoutContext'

const apps: ReturnType<typeof createApp>[] = []
afterEach(() => {
  apps.splice(0).forEach((a) => a.unmount())
  document.body.innerHTML = ''
})

async function mount(widget: string, data: DepartmentWidgetData | null) {
  const el = document.createElement('div')
  document.body.appendChild(el)
  const Host = { setup: () => { provide(LAYOUT_DEPARTMENT_DATA_KEY, () => data); return () => h(DepartmentWidget, { widget, config: {} }) } }
  const app = createApp(Host).use(createI18n({ legacy: false, locale: 'de', messages: { de, en } as never }))
  apps.push(app)
  app.mount(el)
  await nextTick()
  return el
}

const data: DepartmentWidgetData = {
  activities: [{ id: 'a1', name: 'Pfingstlager', status: 'planned', venue_label: 'Pfadiheim' }],
  workshop: [{ id: 'w1', title: 'Zeltstange', priority_label: 'Hoch', phase_label: 'In Arbeit' }],
  statistics: { activities_by_status: { planned: 2 }, workshop_by_phase: { in_progress: 1 } },
}

describe('Department-Bausteine', () => {
  it('lists activities and workshop tickets from the screen data', async () => {
    expect((await mount('dep_activities', data)).textContent).toContain('Pfingstlager')
    expect((await mount('dep_workshop', data)).textContent).toContain('Zeltstange')
  })

  it('shows statistics counts and a loading hint without data', async () => {
    expect((await mount('dep_statistics', data)).textContent).toContain('2')
    expect((await mount('dep_activities', null)).querySelector('[role="status"]')).not.toBeNull()
  })
})
