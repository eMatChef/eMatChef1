// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest'
import type { AxiosResponse } from 'axios'
import apiClient from './apiClient'
import { setSupplierRepairCompanyFavorite } from './supplierShop'
import { setSupplierFavoriteDepartment } from './supplierCompanies'

describe('Favoriten Verein ↔ Firma', () => {
  const original = apiClient.defaults.adapter
  afterEach(() => {
    apiClient.defaults.adapter = original
  })

  function capture(data: unknown): Array<string> {
    const calls: string[] = []
    apiClient.defaults.adapter = (config) => {
      calls.push(`${config.method} ${config.url}`)
      return Promise.resolve({ data, status: 200, statusText: '', headers: {}, config } as AxiosResponse)
    }
    return calls
  }

  it('markiert und entfernt eine Firma als Favorit des Departments', async () => {
    const companies = [{ id: 'sc1', name: 'A', manufacturer_key: null, is_favorite: true }]
    const calls = capture({ companies })
    expect(await setSupplierRepairCompanyFavorite('dep1', 'sc1', true)).toEqual(companies)
    await setSupplierRepairCompanyFavorite('dep1', 'sc1', false)
    expect(calls).toEqual([
      'put /api/departments/dep1/supplier-shop/repair-companies/sc1/favorite',
      'delete /api/departments/dep1/supplier-shop/repair-companies/sc1/favorite',
    ])
  })

  it('markiert und entfernt ein Department als Favorit der Firma', async () => {
    const departments = [{ id: 'dep1', name: 'Pfadi', organisation_name: 'Org' }]
    const calls = capture({ departments })
    expect(await setSupplierFavoriteDepartment('sc1', 'dep1', true)).toEqual(departments)
    await setSupplierFavoriteDepartment('sc1', 'dep1', false)
    expect(calls).toEqual([
      'put /api/supplier-companies/sc1/favorite-departments/dep1',
      'delete /api/supplier-companies/sc1/favorite-departments/dep1',
    ])
  })
})
