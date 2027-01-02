import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { ScanResolveResult } from './useScanResolve'

const m = vi.hoisted(() => ({
  resolveScanInput: vi.fn(),
  getStorageOverview: vi.fn(),
  toastError: vi.fn(),
  material: vi.fn(),
  activity: vi.fn(),
  workshop: vi.fn(),
  newWithLabel: vi.fn(),
  toastInfo: vi.fn(),
}))
const router = { push: vi.fn() }

vi.mock('vue-router', () => ({ useRouter: () => router }))
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: m.toastError, info: m.toastInfo }) }))
vi.mock('@/composables/scan/useScanResolve', () => ({ resolveScanInput: m.resolveScanInput }))
vi.mock('@/api/storageLocations', () => ({ getStorageOverview: m.getStorageOverview }))
vi.mock('@/utils/qrAppNavigation', () => ({
  navigateToAppMaterialDetail: m.material,
  navigateToAppActivityDetail: m.activity,
  navigateToAppWorkshopTicket: m.workshop,
  navigateToAppNewMaterialWithLabel: m.newWithLabel,
}))

import { useScanShowMaterial } from './useScanShowMaterial'

const DEPT = 'odp1'
const dept = { id: DEPT, name: 'N' }

function setup() {
  const setSearchText = vi.fn()
  const setStorageFilter = vi.fn()
  const { handleScan } = useScanShowMaterial({ departmentId: () => DEPT, setSearchText, setStorageFilter })
  return { handleScan, setSearchText, setStorageFilter }
}

function qr(type: string, data: Record<string, unknown>, target: unknown): ScanResolveResult {
  return {
    kind: 'qr',
    code: 'C',
    target: target as never,
    response: { state: 'ok', view: 'internal', type: type as never, department: dept, data },
  }
}

describe('useScanShowMaterial', () => {
  beforeEach(() => vi.clearAllMocks())

  it('opens material and batch of a batch QR code', async () => {
    m.resolveScanInput.mockResolvedValue(qr('batch', { material_id: 'm1', batch_id: 'b1' }, { kind: 'batch' }))
    const s = setup()
    await s.handleScan('C')
    expect(m.material).toHaveBeenCalledWith(router, DEPT, 'm1', 'b1')
  })

  it('opens the batch of a material code (EAN)', async () => {
    m.resolveScanInput.mockResolvedValue({ kind: 'material_code', lookup: { material: { id: 'm2' }, batch: { id: 'b2' } } })
    await setup().handleScan('7612345678901')
    expect(m.material).toHaveBeenCalledWith(router, DEPT, 'm2', 'b2')
  })

  it('opens the article without a batch when several of its batches carry the EAN', async () => {
    m.resolveScanInput.mockResolvedValue({ kind: 'material', material: { id: 'm2', name: 'Batterien' } })
    await setup().handleScan('7612345678900')
    expect(m.material).toHaveBeenCalledWith(router, DEPT, 'm2')
  })

  it('opens activities and workshop tickets', async () => {
    m.resolveScanInput.mockResolvedValue(qr('activity', { activity_id: 'a1' }, { kind: 'activity' }))
    await setup().handleScan('C')
    expect(m.activity).toHaveBeenCalledWith(router, DEPT, 'a1')
    m.resolveScanInput.mockResolvedValue(qr('workshop', { workshop_ticket_id: 'w1' }, { kind: 'other' }))
    await setup().handleScan('C')
    expect(m.workshop).toHaveBeenCalledWith(router, DEPT, 'w1')
  })

  it('filters the list by a scanned rack and clears the search text', async () => {
    m.resolveScanInput.mockResolvedValue(
      qr('storage_rack', { entity_id: 'r1', label: 'Lager / Regal A' }, { kind: 'storage', level: 'r', data: { entity_id: 'r1', label: 'Lager / Regal A' } }),
    )
    m.getStorageOverview.mockResolvedValue({
      racks: [
        { id: 'r1', name: 'A', slots: [{ id: 's1', name: '1', contents: [{ material_id: 'm1' }] }, { id: null, name: '', contents: [{ material_id: 'm2' }] }] },
        { id: 'r2', name: 'B', slots: [{ id: 's2', name: '1', contents: [{ material_id: 'm3' }] }] },
      ],
    })
    const s = setup()
    await s.handleScan('C')
    expect(s.setSearchText).toHaveBeenCalledWith('')
    expect(s.setStorageFilter).toHaveBeenCalledWith({ label: 'Lager / Regal A', materialIds: new Set(['m1', 'm2']) })
  })

  it('opens the wizard for a free label only for people who may assign it here', async () => {
    const reserved = (department?: { id: string; name: string }): ScanResolveResult => {
      const response = { state: 'reserved' as const, department }
      return { kind: 'qr', code: 'C', target: { kind: 'none', reason: 'reserved', response }, response }
    }
    m.resolveScanInput.mockResolvedValue(reserved(dept))
    await setup().handleScan('C')
    expect(m.newWithLabel).toHaveBeenCalledWith(router, DEPT, 'C')
    // Anderes Department oder ohne Recht: nur der Hinweis.
    for (const other of [undefined, { id: 'other', name: 'X' }]) {
      m.resolveScanInput.mockResolvedValue(reserved(other))
      await setup().handleScan('C')
    }
    expect(m.newWithLabel).toHaveBeenCalledTimes(1)
    expect(m.toastInfo).toHaveBeenCalledTimes(2)
    expect(m.toastError).not.toHaveBeenCalled()
  })

  it('keeps an ambiguous code as search text', async () => {
    m.resolveScanInput.mockResolvedValue({ kind: 'material_code_ambiguous', batchIds: ['b1', 'b2'] })
    const s = setup()
    await s.handleScan('761')
    expect(s.setSearchText).toHaveBeenCalledWith('761')
    expect(m.toastError).not.toHaveBeenCalled()
  })

  it('shows a toast for unknown text and foreign codes', async () => {
    m.resolveScanInput.mockResolvedValue({ kind: 'text', text: 'Zelt' })
    const s = setup()
    await s.handleScan('Zelt')
    m.resolveScanInput.mockResolvedValue({
      kind: 'qr', code: 'C', target: { kind: 'none', reason: 'foreign' }, response: { state: 'ok', view: 'internal', department: { id: 'other', name: 'X' } },
    })
    await s.handleScan('C')
    expect(m.toastError).toHaveBeenCalledTimes(2)
    expect(s.setSearchText).not.toHaveBeenCalled()
  })
})
