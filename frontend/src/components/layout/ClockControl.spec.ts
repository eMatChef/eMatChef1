// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick, reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const clock = reactive({
  canTravel: true,
  mode: 'demo',
  presets: [],
  displayNow: new Date(2027, 6, 7, 20, 0),
  events: [
    { key: 'pfila', label: 'Pfingstlager', start: '2027-05-14T16:00:00', end: '2027-05-17T15:00:00', points: [{ key: 'created', at: '2027-03-06T10:00:00' }, { key: 'completed', at: '2027-05-20T19:00:00' }] },
    { key: 'sola', label: 'Sommerlager', start: '2027-07-10T10:00:00', end: '2027-07-24T14:00:00', points: [{ key: 'packing', at: '2027-07-07T19:00:00' }, { key: 'during', at: '2027-07-17T12:00:00' }] },
  ],
  load: vi.fn(),
  travelToWall: vi.fn().mockResolvedValue(undefined),
})
vi.mock('@/stores/businessClock', async () => {
  const pad = (n: number) => String(n).padStart(2, '0')
  return {
    useBusinessClockStore: () => clock,
    formatWallClock: (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`,
    parseWallClock: (v: string) => new Date(v),
  }
})
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ activeDepartmentId: 'dep' }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: vi.fn() }) }))
// vite-plugin-vuetify importiert die Komponenten samt CSS; im Test durch einfache Elemente ersetzt.
const { pass } = vi.hoisted(() => ({
  pass: (tag: string) => ({
    render(this: { $slots: Record<string, (() => unknown) | undefined> }) {
      return h(tag, [this.$slots.default?.() as never, this.$slots.append?.() as never])
    },
  }),
}))
vi.mock('vuetify/components/VMenu', () => ({ VMenu: pass('div') }))
vi.mock('vuetify/components/VCard', () => ({ VCard: pass('div'), VCardText: pass('div'), VCardTitle: pass('div'), VCardActions: pass('div') }))
vi.mock('vuetify/components/VDialog', () => ({ VDialog: { render: () => null } }))
vi.mock('vuetify/components/VGrid', () => ({ VSpacer: pass('div') }))
vi.mock('vuetify/components/VBtn', () => ({ VBtn: pass('button') }))
vi.mock('vuetify/components/VIcon', () => ({ VIcon: pass('i') }))
vi.mock('vuetify/components/VList', () => ({ VList: pass('ul'), VListItem: pass('li') }))
vi.mock('vuetify/components/VChip', () => ({ VChip: pass('span') }))
vi.mock('@/components/form/base', () => ({
  EDateField: { render: () => null },
  ETimeField: { render: () => null },
  EButton: pass('button'),
  EDialog: {
    props: ['modelValue', 'title'],
    setup: (p: { modelValue: boolean; title: string }, { slots }: { slots: { default?: () => unknown } }) => () => (p.modelValue ? h('section', [p.title, slots.default?.() as never]) : null),
  },
}))

import ClockControl from './ClockControl.vue'

const byId = (id: string) => document.querySelector<HTMLElement>(`[data-testid="${id}"]`)

describe('ClockControl: Lager und Anlässe', () => {
  let unmount: () => void

  beforeEach(() => {
    clock.travelToWall.mockClear()
    const host = document.createElement('div')
    document.body.appendChild(host)
    const app = createApp(ClockControl)
    app.use(createI18n({ legacy: false, locale: 'de', messages: { de } }))
    app.mount(host)
    unmount = () => { app.unmount(); host.remove() }
  })
  afterEach(() => unmount())

  it('öffnet je Lager die Zeitpunkte, markiert den aktuellen und springt zur Wahl', async () => {
    expect(byId('clock-event-dialog')).toBeNull()
    byId('clock-event-sola')!.click()
    await nextTick()

    expect(byId('clock-event-dialog')!.textContent).toContain('Sommerlager')
    expect(byId('clock-point-packing')!.textContent).toContain('Aktueller Stand')
    expect(byId('clock-point-during')!.textContent).not.toContain('Aktueller Stand')

    byId('clock-point-during')!.click()
    await nextTick()
    expect(clock.travelToWall).toHaveBeenCalledWith('2027-07-17T12:00:00', false)
    expect(byId('clock-event-dialog')).toBeNull()
  })

  it('springt mit «Nächstes» zum nächsten Zeitpunkt über alle Lager', async () => {
    expect(byId('clock-next')!.textContent).toMatch(/Sommerlager.*Während dem Anlass/)
    byId('clock-next')!.click()
    await nextTick()
    expect(clock.travelToWall).toHaveBeenCalledWith('2027-07-17T12:00:00', false)
  })
})
