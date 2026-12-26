// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import de from '@/locales/de.json'

const api = vi.hoisted(() => ({ getLog: vi.fn() }))
vi.mock('@/api/log', () => api)
vi.mock('@/components/form/base', () => ({
  EButton: { inheritAttrs: false, props: ['loading', 'variant', 'size'], template: '<button v-bind="$attrs" class="more"><slot /></button>' },
}))

import LogHistoryPanel from './LogHistoryPanel.vue'

const entry = (id: string, action: string, changes: Record<string, unknown>, note: string | null = null) => ({
  id,
  occurred_at: '2026-12-21T10:00:00+00:00',
  actor: { id: 'u1', name: 'Anna Muster' },
  actor_kind: 'user',
  action,
  subject: { type: 'material', id: 'm1' },
  related: [],
  changes,
  note,
})

const apps: ReturnType<typeof createApp>[] = []
afterEach(() => {
  apps.splice(0).forEach((a) => a.unmount())
  document.body.innerHTML = ''
})

async function flush() {
  await new Promise((r) => setTimeout(r, 0))
  await nextTick()
}

async function mount(subject = 'material:m1') {
  const el = document.createElement('div')
  document.body.appendChild(el)
  const i18n = createI18n({ legacy: false, locale: 'de', messages: { de } as never })
  const app = createApp({ render: () => h(LogHistoryPanel, { subject }) }).use(i18n)
  apps.push(app)
  app.mount(el)
  await flush()
  return el
}

describe('LogHistoryPanel', () => {
  beforeEach(() => api.getLog.mockReset())

  it('lists entries and shows old → new of the selected entry', async () => {
    api.getLog.mockResolvedValue({
      items: [entry('l2', 'material.updated', { name: { old: 'Zelt', new: 'Zelt gross' } }, 'Umbenannt')],
      names: {},
      next_cursor: null,
    })
    const el = await mount()
    expect(api.getLog).toHaveBeenCalledWith('material:m1', null)
    const row = el.querySelector<HTMLElement>('[data-testid="log-history-row"]')!
    expect(row.textContent).toContain('Anna Muster')

    row.click()
    await nextTick()
    expect(el.querySelector('.history-action-badge')?.textContent).toContain('Aktualisiert')
    expect(el.querySelector('.history-action-badge')?.classList.contains('updated')).toBe(true)
    const change = el.querySelector('[data-testid="log-history-change"]')!
    expect(change.textContent).toContain('Zelt')
    expect(change.textContent).toContain('Zelt gross')
    expect(el.textContent).toContain('Umbenannt')
    expect(el.querySelector('.more')).toBeNull()
  })

  it('shows plain values as new values and unknown actions by key', async () => {
    api.getLog.mockResolvedValue({ items: [entry('l1', 'material.custom', { writeoff_qty: 3 })], names: {}, next_cursor: null })
    const el = await mount()
    el.querySelector<HTMLElement>('[data-testid="log-history-row"]')!.click()
    await nextTick()
    expect(el.querySelector('.history-action-badge')?.textContent).toContain('material.custom')
    expect(el.querySelector('[data-testid="log-history-change"]')?.textContent).toContain('3')
  })

  it('shows names of rack and slot, the ID when the place is gone', async () => {
    api.getLog.mockResolvedValue({
      items: [entry('l1', 'batch.moved', { to_rack_id: { old: null, new: 'mrk1' }, to_slot_id: { old: null, new: 'msl1' } })],
      names: { mrk1: 'Gestell A' },
      next_cursor: null,
    })
    const el = await mount()
    el.querySelector<HTMLElement>('[data-testid="log-history-row"]')!.click()
    await nextTick()
    const [rack, slot] = el.querySelectorAll('[data-testid="log-history-change"]')
    expect(rack.textContent).toContain('Gestell A')
    expect(rack.textContent).not.toContain('mrk1')
    expect(slot.textContent).toContain('msl1')
  })

  it('loads older entries with the cursor', async () => {
    api.getLog
      .mockResolvedValueOnce({ items: [entry('l2', 'material.updated', {})], names: {}, next_cursor: 'c1' })
      .mockResolvedValueOnce({ items: [entry('l1', 'material.created', {})], names: {}, next_cursor: null })
    const el = await mount()
    el.querySelector<HTMLElement>('.more')!.click()
    await flush()
    expect(api.getLog).toHaveBeenLastCalledWith('material:m1', 'c1')
    expect(el.querySelectorAll('[data-testid="log-history-row"]')).toHaveLength(2)
    expect(el.querySelector('.more')).toBeNull()
  })

  it('shows the empty state', async () => {
    api.getLog.mockResolvedValue({ items: [], names: {}, next_cursor: null })
    const el = await mount()
    expect(el.textContent).toContain('Noch keine Änderungen protokolliert')
  })
})
