import { describe, expect, it, vi } from 'vitest'
import { useShopOrders } from './useShopOrders'
import { userFieldsFromDirectMessage } from '@/utils/notificationSender'

const label = (id: string, status: string, day: number) => ({ id, number: id, status, created_at: `2026-12-${day}T10:00:00+01:00` })
vi.mock('@/api/labelShop', () => ({ getLabelShop: async (id: string) => ({ orders: id === 'd1' ? [label('ET-1', 'shipped', 10), label('ET-2', 'received', 12)] : [] }) }))
vi.mock('@/api/supplierOrders', () => ({
  getDepartmentOrders: async (id: string) => (id === 'd1' ? [
    { ...label('BA-1', 'offered', 13), delivery_status: null },
    { ...label('BA-2', 'confirmed', 11), delivery_status: 'draft' },
    { ...label('BA-3', 'confirmed', 9), delivery_status: 'submitted' },
    { ...label('BA-4', 'confirmed', 8), delivery_status: 'imported' },
  ] : []),
}))

describe('Bestellungen im Shop', () => {
  it('mischt alle Anbieter, neueste zuerst, und zählt nur, was eine Aktion braucht', async () => {
    const { orders, actions, load } = useShopOrders()
    await load('d1')
    expect(orders.value?.map((o) => [o.number, o.open, o.action])).toEqual([
      ['BA-1', true, true], ['ET-2', false, false], ['BA-2', true, false], ['ET-1', true, true], ['BA-3', true, true], ['BA-4', false, false],
    ])
    expect(actions.value).toBe(3)
  })

  it('zeigt nach dem Wechsel nie Bestellungen des vorherigen Departments', async () => {
    const { orders, load } = useShopOrders()
    const slow = load('d1')
    await Promise.all([load('d2'), slow])
    expect(orders.value).toEqual([])
  })
})

it('bildet die Initialen einer Firma aus ihrem Namen', () => {
  expect(userFieldsFromDirectMessage({ sender_name: 'Demo Lieferant' } as never).avatar_initials).toBe('DL')
})
