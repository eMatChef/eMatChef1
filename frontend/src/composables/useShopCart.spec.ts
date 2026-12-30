// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({ put: vi.fn(), rights: ['a', 'b', 'c'], departments: [{ department_id: 'a' }, { department_id: 'b', is_primary: true }, { department_id: 'c' }] }))
vi.mock('@/api/shopCart', () => ({ putShopCart: mocks.put }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ isLoggedIn: true, departments: mocks.departments }) }))
vi.mock('@/composables/useDepartmentPermissions', () => ({ DepartmentPermission: { SUPPLIER_SHOP_USE: 'x' }, useDepartmentPermissions: () => ({ can: (_: string, id: string) => mocks.rights.includes(id) }) }))

/** Neu geladene Seite, wahlweise über einen Link mit Department */
async function visit(query = '') {
  window.history.replaceState(null, '', `/shop${query}`)
  vi.resetModules()
  return (await import('./useShopCart')).useShopCart()
}

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  mocks.rights = ['a', 'b', 'c']
})

describe('Vorgewähltes Department im Shop', () => {
  it('nimmt Link, dann Wahl dieses Besuchs, dann das Primärdepartment', async () => {
    localStorage.setItem('shop-cart-department', 'a')
    const shop = await visit()
    expect(shop.departmentId.value).toBe('b')
    shop.choose('c')
    expect(shop.departmentId.value).toBe('c')
    expect((await visit()).departmentId.value).toBe('c')
    expect((await visit('?department=a')).departmentId.value).toBe('a')
    sessionStorage.clear()
    expect((await visit()).departmentId.value).toBe('b')
  })

  it('lässt wählen, wenn man im Primärdepartment nicht bestellen darf', async () => {
    mocks.rights = ['a', 'c']
    expect((await visit()).departmentId.value).toBe('')
    expect((await visit('?department=b')).departmentId.value).toBe('')
    mocks.rights = ['c']
    expect((await visit()).departmentId.value).toBe('c')
  })

  it('übernimmt den Warenkorb des Browsers in das vorgewählte Department', async () => {
    localStorage.setItem('shop-cart', JSON.stringify([{ shop_id: 's', offer_id: 'o', quantity: 1 }]))
    mocks.put.mockResolvedValue({ labels: null, shops: [], suppliers: [] })
    await (await visit()).load()
    expect(mocks.put).toHaveBeenCalledWith('b', [{ kind: 'offer', ref_id: 'o', quantity: 1 }])
  })
})
