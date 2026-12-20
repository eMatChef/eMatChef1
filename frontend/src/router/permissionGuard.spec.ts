// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

vi.mock('@/api/departmentSettings', () => ({ getGeneralSettings: vi.fn().mockResolvedValue({ timezone: 'Europe/Zurich' }) }))

import * as api from '@/api/auth'
import type { ServerSessionResponse } from '@/api/auth'
import { DepartmentPermission as DP, GrossanlassPermission as GP } from '@/composables/useDepartmentPermissions'
import router from './index'
import { requirePermissionRedirect } from './permissionGuard'
import { useAuthStore } from '@/stores/auth'

function session(role: string, permissions: string[], grossanlass = true): ServerSessionResponse {
  return {
    user: { id: 'u1', state: 'active', profile_id: 'p1' },
    profile: { id: 'p1', email: 'x@demo.ematchef.ch', language: 'de', roles: ['ROLE_USER'] },
    departments: [{ id: 'ga1', name: 'Anlass', organisation_id: 'o1', role, is_primary: true, is_grossanlass: grossanlass, permissions }],
    primary_department: 'ga1',
    last_used_department: 'ga1',
  }
}

async function storeWith(s: ServerSessionResponse) {
  vi.spyOn(api, 'loadSessionFromServer').mockResolvedValue(s)
  vi.spyOn(api, 'saveLastUsedDepartment').mockResolvedValue(undefined as never)
  const store = useAuthStore()
  await store.loadUserSessionFromCookie(true)
  return store
}

describe('route meta requirePermission', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.restoreAllMocks()
  })

  it('maps the GA routes to backend permission keys', () => {
    expect(router.resolve('/ga1/ga/material/stock').meta.requirePermission).toBe(GP.MATERIAL_VIEW)
    expect(router.resolve('/ga1/ga/helper-pool').meta.requirePermission).toBe(GP.STAFFING_VIEW)
    expect(router.resolve('/ga1/ga/procurement/inquiries').meta.requirePermission).toBe(GP.COMPANY_CONTACTS_VIEW)
    expect(router.resolve('/ga1/ga/procurement/orders').meta.requirePermission).toBe(GP.PROCUREMENT_MANAGE)
    expect(router.resolve('/ga1/ga/activity-settings/users').meta.requirePermission).toBe(DP.MEMBERS_MANAGE)
    expect(router.resolve('/ga1/ga/activity-settings/units').meta.requirePermission).toBe(GP.STRUKTUR_MANAGE)
    expect(router.resolve('/ga1/ga/activity-settings/inquiry-email').meta.requirePermission).toBe(GP.MAIL_SETTINGS_VIEW)
    expect(router.resolve('/ga1/dep/settings/my-department/fixed-dates').meta.requirePermission).toBe(DP.CALENDAR_MANAGE)
    // Keine Route verlangt zusätzlich noch eine alte GA-Rollenliste (to.meta vereint Eltern und Kind).
    for (const r of router.getRoutes()) {
      if (r.meta.requirePermission) expect(r.meta.requiredRoles, r.path).toBeUndefined()
    }
  })

  it('lets the route open when the session grants the key (logistics sees the material overview)', async () => {
    const store = await storeWith(session('ga-lw', [GP.MATERIAL_VIEW, GP.OVERVIEW_VIEW]))
    expect(requirePermissionRedirect(router.resolve('/ga1/ga/material/stock'), store)).toBeNull()
    expect(requirePermissionRedirect(router.resolve('/ga1/ga/helper-pool'), store)).toEqual('/ga1/ga/dashboard')
  })

  it('accepts any key of a list and leaves routes without the meta alone', async () => {
    const store = await storeWith(session('ga-komm', [GP.COMPANY_CONTACTS_VIEW]))
    const route = router.resolve('/ga1/ga/material/stock')
    expect(requirePermissionRedirect({ ...route, meta: { requirePermission: [GP.MATERIAL_VIEW, GP.COMPANY_CONTACTS_VIEW] } }, store)).toBeNull()
    expect(requirePermissionRedirect({ ...route, meta: {} }, store)).toBeNull()
  })

  it('redirects to the GA home or the configured deny target when the key is missing', async () => {
    const store = await storeWith(session('ga-komm', [GP.COMPANY_CONTACTS_VIEW]))
    expect(requirePermissionRedirect(router.resolve('/ga1/ga/material/stock'), store)).toBe('/ga1/ga/procurement/inquiries')

    const plain = await storeWith(session('dep-u', [], false))
    expect(requirePermissionRedirect(router.resolve('/ga1/dep/settings/my-department/fixed-dates'), plain)).toEqual({
      name: 'SettingsMyDepartment',
      params: { departmentId: 'ga1' },
    })
  })
})
