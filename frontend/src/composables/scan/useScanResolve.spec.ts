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
    const result = await resolveScanInput(`https://qr.ematchef.ch/${CODE}`, DEPT)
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

  it('resolves the QR address and the raw Code 128 to the same object', async () => {
    resolveQr.mockResolvedValue({ state: 'ok', view: 'internal', code: CODE, type: 'batch', department: { id: DEPT, name: 'N' }, data: { batch_id: 'b1' } })
    const fromQr = await resolveScanInput(`https://qr.ematchef.ch/${CODE}`, DEPT)
    expect(await resolveScanInput(CODE, DEPT)).toEqual(fromQr)
    expect(resolveQr.mock.calls).toEqual([[CODE], [CODE]])
  })

  it('looks up shipping codes and foreign addresses, never as an eMatChef code', async () => {
    const lookup = { material: { id: 'm1' }, batch: { id: 'b1' } }
    lookupMaterialByScanCode.mockResolvedValue(lookup)
    for (const raw of ['376123450000000018', '000000000000000000', '00376123450000000018', `https://example.org/${CODE}`]) {
      expect(await resolveScanInput(raw, DEPT)).toEqual({ kind: 'material_code', lookup })
    }
    expect(resolveQr).not.toHaveBeenCalled()
  })

  it('keeps the check character hint for a typo without a barcode match', async () => {
    lookupMaterialByScanCode.mockRejectedValue(httpError(404))
    resolveQr.mockResolvedValue({ state: 'invalid', faulty_block: 2 })
    expect(await resolveScanInput('7K2Q9X4DE-8M3P6R1TE', DEPT)).toMatchObject({ kind: 'qr', response: { state: 'invalid', faulty_block: 2 } })
  })

  it('maps 409 to ambiguous with batch ids', async () => {
    lookupMaterialByScanCode.mockRejectedValue(httpError(409, { batch_ids: ['b1', 'b2'] }))
    expect(await resolveScanInput('761', DEPT)).toEqual({ kind: 'material_code_ambiguous', batchIds: ['b1', 'b2'] })
  })

  it('knows the article when all batches with the code belong to it', async () => {
    const material = { id: 'm1', name: 'Batterien' }
    lookupMaterialByScanCode.mockRejectedValue(httpError(409, { batch_ids: ['b1', 'b2'], material }))
    expect(await resolveScanInput('7612345678900', DEPT)).toEqual({ kind: 'material', material })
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
