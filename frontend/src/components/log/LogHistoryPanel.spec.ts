// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createApp, h, nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import { createPinia, setActivePinia } from 'pinia'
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

async function mount(subject = 'material:m1', props = {}) {
  const el = document.createElement('div')
  document.body.appendChild(el)
  const i18n = createI18n({ legacy: false, locale: 'de', messages: { de } as never })
  const app = createApp({ render: () => h(LogHistoryPanel, { subject, ...props }) }).use(i18n)
  apps.push(app)
  app.mount(el)
  await flush()
  return el
}

describe('LogHistoryPanel', () => {
  beforeEach(() => {
    api.getLog.mockReset()
  })

  it('lists entries and shows old → new of the selected entry', async () => {
    api.getLog.mockResolvedValue({
      items: [entry('l2', 'material.updated', { name: { old: 'Zelt', new: 'Zelt gross' } }, 'Umbenannt')],
      names: {},
      next_cursor: null,
    })
    const el = await mount()
    expect(api.getLog).toHaveBeenCalledWith('material:m1', null, undefined)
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

  it('shows the group at the member, translates roles and never the raw date', async () => {
    api.getLog.mockResolvedValue({
      items: [
        { ...entry('l3', 'group.member_added', { user_id: 'u9', role: { old: null, new: 'leader' } }), subject: { type: 'group', id: 'g1' } },
        { ...entry('l2', 'member.role_changed', { role: { old: 'dep-u', new: 'dep-mw' } }), subject: { type: 'member', id: 'u9' } },
        { ...entry('l1', 'address.created', { address_type: { old: null, new: 'storage' }, phone: { updated: true }, start_date: { old: null, new: '2027-01-05' } }), subject: { type: 'address', id: 'a1' } },
      ],
      names: { g1: 'Wölfe', u9: 'Beat Beispiel' },
      next_cursor: null,
    })
    setActivePinia(createPinia())
    const el = await mount('member:u9:d1')
    const rows = el.querySelectorAll<HTMLElement>('[data-testid="log-history-row"]')
    const open = async (index: number) => {
      rows[index]!.click()
      await nextTick()
      return el.textContent ?? ''
    }
    const group = await open(0)
    expect(group).toContain('Gruppe: Wölfe')
    expect(group).toContain('Gruppenchef')
    expect(group).toContain('Beat Beispiel')
    const role = await open(1)
    expect(role).toContain('Materialchef')
    expect(el.querySelector('[data-testid="log-history-origin"]')).toBeNull()
    const address = await open(2)
    expect(address).toContain('Lagerstandort')
    expect(address).toContain('05.01.2027')
    expect(address).toContain('geändert')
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

  it('shows label events with batch, code and order, without a person of the label service', async () => {
    const label = { batch_id: 'b1', public_code: 'A1A0MV1NTB11DM7441' }
    api.getLog.mockResolvedValue({
      items: [
        { ...entry('l3', 'batch.label_cancelled', { order_number: 'ET-1', labels: [{ ...label, copies: 5, product: 'Kiste' }] }), actor: null, actor_kind: 'label_service' },
        entry('l2', 'batch.label_origin', { labels: [{ ...label, old: 'unknown', new: 'delivered' }] }),
        { ...entry('l1', 'batch.qr_printed', { public_code: { old: null, new: label.public_code } }), related: [{ type: 'batch', id: 'b1' }] },
      ],
      names: { 'batch:b1': 'K-01' },
      next_cursor: null,
    })
    const el = await mount()
    const rows = el.querySelectorAll<HTMLElement>('[data-testid="log-history-row"]')
    expect(rows[0].textContent).toContain('Etikettenservice')
    const lines = async (index: number) => {
      rows[index].click()
      await nextTick()
      return [...el.querySelectorAll('.log-history-lines li')].map((li) => li.textContent)
    }
    expect(await lines(0)).toEqual(['Bestellung ET-1', 'K-01 · A1A0MV1NT-B11DM7441 · 5 × Kiste'])
    expect(await lines(1)).toEqual(['K-01 · A1A0MV1NT-B11DM7441 · Unbekannt → Vom Etikettenservice'])
    await lines(2)
    expect(el.textContent).toContain('Charge: K-01')
    expect(el.textContent).toContain('A1A0MV1NT-B11DM7441')
  })

  it('loads older entries with the cursor', async () => {
    api.getLog
      .mockResolvedValueOnce({ items: [entry('l2', 'material.updated', {})], names: {}, next_cursor: 'c1' })
      .mockResolvedValueOnce({ items: [entry('l1', 'material.created', {})], names: {}, next_cursor: null })
    const el = await mount()
    el.querySelector<HTMLElement>('.more')!.click()
    await flush()
    expect(api.getLog).toHaveBeenLastCalledWith('material:m1', 'c1', undefined)
    expect(el.querySelectorAll('[data-testid="log-history-row"]')).toHaveLength(2)
    expect(el.querySelector('.more')).toBeNull()
  })

  it('groups pack moves of one step and shows where a material entry comes from', async () => {
    const move = (id: string, at: string, name: string) => ({
      ...entry(id, 'activity.pack_move', { material_name: name, quantity: 2, journey_step: 'pack', source: 'scan' }),
      occurred_at: at,
      subject: { type: 'activity', id: 'a1' },
    })
    api.getLog.mockResolvedValue({
      items: [
        move('p3', '2026-12-21T10:01:30+00:00', 'Seil'),
        move('p2', '2026-12-21T10:00:00+00:00', 'Zelt'),
        move('p1', '2026-12-21T09:00:00+00:00', 'Lampe'),
      ],
      names: { a1: 'Pfila' },
      next_cursor: null,
    })
    const el = await mount()
    const rows = el.querySelectorAll<HTMLElement>('[data-testid="log-history-row"]')
    expect(rows).toHaveLength(2)
    expect(rows[0].textContent).toContain('2 Positionen')
    rows[0].click()
    await nextTick()
    const lines = [...el.querySelectorAll('.log-history-lines li')].map((li) => li.textContent)
    expect(lines).toHaveLength(2)
    expect(lines[0]).toContain('Seil · ×2')
    expect(lines[0]).toContain('(Scan)')
    expect(el.querySelector('[data-testid="log-history-origin"]')?.textContent).toContain('Pfila')
  })

  it('translates workshop values, resolves names and hides technical fields', async () => {
    api.getLog.mockResolvedValue({
      items: [
        entry('w1', 'workshop.completed', {
          status: { old: 'in_progress', new: 'completed' },
          phase: { old: 'in_progress', new: 'completed' },
          assigned_to_user_id: { old: null, new: 'u9' },
          writeoff_batch_id: 'mba1',
          parts_consumed: [{ material_name: 'Schraube', quantity: 2, stock: { old: 5, new: 3 } }],
        }),
      ],
      names: { u9: 'Berta Beispiel' },
      next_cursor: null,
    })
    const el = await mount('workshop_ticket:t1')
    el.querySelector<HTMLElement>('[data-testid="log-history-row"]')!.click()
    await nextTick()
    const text = [...el.querySelectorAll('[data-testid="log-history-change"]')].map((c) => c.textContent)
    expect(text).toHaveLength(3)
    expect(text[0]).toContain('Abgeschlossen')
    expect(text[1]).toContain('Berta Beispiel')
    expect(text[2]).toContain('2× Schraube (Bestand 5 → 3)')
  })

  it('filters pack entries through the API', async () => {
    api.getLog.mockResolvedValue({ items: [], names: {}, next_cursor: null })
    const el = await mount('activity:a1', { packFilter: true })
    el.querySelector<HTMLElement>('[data-testid="log-history-filter-pack"]')!.click()
    await flush()
    expect(api.getLog).toHaveBeenLastCalledWith('activity:a1', null, 'activity.pack_')
  })

  it('shows an error instead of the empty state when loading fails', async () => {
    api.getLog.mockRejectedValue(new Error('500'))
    const el = await mount()
    expect(el.querySelector('[role="alert"]')?.textContent).toContain('konnte nicht geladen werden')
    expect(el.textContent).not.toContain('Noch keine Änderungen')
  })

  it('shows the empty state', async () => {
    api.getLog.mockResolvedValue({ items: [], names: {}, next_cursor: null })
    const el = await mount()
    expect(el.textContent).toContain('Noch keine Änderungen protokolliert')
  })
})
