import { ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const m = vi.hoisted(() => ({ lookup: vi.fn(), resolveQr: vi.fn() }))
vi.mock('vue-i18n', () => ({ useI18n: () => ({ t: (k: string) => k }) }))
vi.mock('@/composables/useToast', () => ({ useToast: () => ({ error: vi.fn(), info: vi.fn() }) }))
vi.mock('@/api/materials', () => ({ lookupMaterialByScanCode: m.lookup }))
vi.mock('@/api/qr', () => ({ resolveQr: m.resolveQr }))

import { useMaterialJourneyScan } from './useMaterialJourneyScan'

const DEPT = 'odp1'
const batch = { id: 'b1', is_container: false }
const material = { id: 'm1', name: 'Batterien', is_container: false }
const department = { id: DEPT, name: 'N' }

function setup() {
  return useMaterialJourneyScan({
    activityId: ref('a1'),
    departmentId: ref(DEPT),
    journeyStep: ref('pack'),
    listCtx: ref({}),
    packItems: ref([]),
    packContainers: ref([]),
    containerItemsByContainerId: ref({}),
    listEditable: ref(true),
  } as unknown as Parameters<typeof useMaterialJourneyScan>[0])
}

describe('useMaterialJourneyScan', () => {
  beforeEach(() => {
    m.lookup.mockReset().mockResolvedValue({ batch, material, department })
    m.resolveQr.mockReset().mockResolvedValue({ state: 'ok', view: 'internal', type: 'batch', department, data: { batch, material } })
  })

  it('finds a consumable by its printed EAN like by its label', async () => {
    const byEan = await setup().submitQuery('7612345678900')
    expect(m.lookup).toHaveBeenCalledWith(DEPT, '7612345678900')
    expect(m.resolveQr).not.toHaveBeenCalled()
    const byLabel = await setup().submitQuery('7K2Q9X4DE8M3P6R1TD')
    expect(byEan?.externalBarcodeMatch).toBe(true)
    expect([byEan?.title, byEan?.type]).toEqual([byLabel?.title, byLabel?.type])
  })

  it('searches a shipping code as a barcode, not as an eMatChef code', async () => {
    await setup().submitQuery('376123450000000018')
    expect(m.lookup).toHaveBeenCalledWith(DEPT, '376123450000000018')
    expect(m.resolveQr).not.toHaveBeenCalled()
  })
})
