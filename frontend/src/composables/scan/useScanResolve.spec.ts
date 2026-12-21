import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { QrResolveResponse } from '@/api/qr'
import { resolveScanInput } from './useScanResolve'

const resolveQr = vi.fn()
const lookupMaterialByScanCode = vi.fn()
vi.mock('@/api/qr', () => ({ resolveQr: (...a: unknown[]) => resolveQr(...a) }))
vi.mock('@/api/materials', () => ({ lookupMaterialByScanCode: (...a: unknown[]) => lookupMaterialByScanCode(...a) }))

const DEPT = 'odp00000000000000001'
const CODE = '7K2Q9X4DE8M3P6R1TD'
const httpError = (status: number, data: unknown = {}) => Object.assign(new Error('x'), { response: { status, data } })

describe('resolveScanInput', () => {
  beforeEach(() => {
    resolveQr.mockReset()
    lookupMaterialByScanCode.mockReset()
  })

  it('returns empty for blank input', async () => {
    expect(await resolveScanInput('  ', DEPT)).toEqual({ kind: 'empty' })
    expect(resolveQr).not.toHaveBeenCalled()
  })

  it('resolves a QR code and keeps the raw response', async () => {
    const response: QrResolveResponse = {
      state: 'ok', view: 'internal', code: 'C', type: 'storage_rack', department: { id: DEPT, name: 'N' }, data: { name: 'Regal A' },
    }
    resolveQr.mockResolvedValue(response)
    const result = await resolveScanInput(`https://x.ch/${CODE}`, DEPT)
    expect(result.kind).toBe('qr')
    if (result.kind === 'qr') {
      expect(result.response).toBe(response)
      expect(result.target).toEqual({ kind: 'storage', level: 'r', data: { name: 'Regal A' } })
    }
    expect(lookupMaterialByScanCode).not.toHaveBeenCalled()
  })

  it('looks up other codes as material codes', async () => {
    const lookup = { material: { id: 'm1' }, batch: { id: 'b1' } }
    lookupMaterialByScanCode.mockResolvedValue(lookup)
    expect(await resolveScanInput(' 7612345678901 ', DEPT)).toEqual({ kind: 'material_code', lookup })
    expect(lookupMaterialByScanCode).toHaveBeenCalledWith(DEPT, '7612345678901')
  })

  it('maps 409 to ambiguous with batch ids', async () => {
    lookupMaterialByScanCode.mockRejectedValue(httpError(409, { batch_ids: ['b1', 'b2'] }))
    expect(await resolveScanInput('761', DEPT)).toEqual({ kind: 'material_code_ambiguous', batchIds: ['b1', 'b2'] })
  })

  it.each([404, 400])('maps %i to plain text', async (status) => {
    lookupMaterialByScanCode.mockRejectedValue(httpError(status))
    expect(await resolveScanInput('Zelt', DEPT)).toEqual({ kind: 'text', text: 'Zelt' })
  })

  it('rethrows other errors', async () => {
    lookupMaterialByScanCode.mockRejectedValue(httpError(500))
    await expect(resolveScanInput('Zelt', DEPT)).rejects.toThrow('x')
  })
})
