import { describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({ resolveQr: vi.fn() }))
vi.mock('@/api/qr', () => ({ resolveQr: mocks.resolveQr }))

import { executeDevicesHinMove } from './useDevicesPackHin'

const scan = (state: string) => {
  mocks.resolveQr.mockResolvedValue({ state })
  return executeDevicesHinMove({
    activityId: 'a',
    departmentId: 'odp1',
    activityType: 'activity',
    activityStatus: 'packing',
    isPackListEditable: true,
    packItems: [],
    scan: { type: 'qr', code: '7K2Q9X4DE8M3P6R1TD' } as never,
    canManageMaterials: true,
  })
}

describe('Packen am Lager-Gerät', () => {
  it('names a free label instead of «not found»', async () => {
    expect(await scan('reserved')).toEqual({ ok: false, code: 'label_unassigned' })
    expect(await scan('unknown')).toEqual({ ok: false, code: 'lookup_failed' })
  })
})
