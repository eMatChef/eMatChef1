// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

vi.mock('@/api/departmentSettings', () => ({ getGeneralSettings: vi.fn().mockResolvedValue({ timezone: 'Europe/Zurich' }) }))

import * as api from '@/api/auth'
import type { ServerSessionResponse } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'
import { ADMIN_SCOPE_PERMISSIONS, DepartmentPermission as DP, GrossanlassPermission as GP, useDepartmentPermissions } from './useDepartmentPermissions'

type Dept = ServerSessionResponse['departments'][number]

function session(roles: string[], departments: Dept[], extra: Partial<ServerSessionResponse> = {}, accessible: string[] | null = null): ServerSessionResponse {
  return {
    user: { id: 'u1', state: 'active', profile_id: 'p1' },
    profile: { id: 'p1', email: 'x@demo.ematchef.ch', language: 'de', roles, accessible_department_ids: accessible } as ServerSessionResponse['profile'],
    departments,
    primary_department: departments[0]?.id ?? null,
    last_used_department: departments[0]?.id ?? null,
    ...extra,
  }
}

async function load(s: ServerSessionResponse) {
  vi.spyOn(api, 'loadSessionFromServer').mockResolvedValue(s)
  vi.spyOn(api, 'saveLastUsedDepartment').mockResolvedValue(undefined as never)
  const store = useAuthStore()
  await store.loadUserSessionFromCookie(true)
  return { store, ...useDepartmentPermissions() }
}

const ga: Dept = { id: 'ga1', name: 'Anlass', organisation_id: 'o1', role: 'ga-lw', is_primary: true, is_grossanlass: true, permissions: [GP.OVERVIEW_VIEW, GP.MATERIAL_VIEW, DP.MATERIAL_MANAGE] }
const dep: Dept = { id: 'd1', name: 'Abteilung', organisation_id: 'o1', role: 'dep-u', is_primary: false, permissions: [DP.ACTIVITIES_CREATE_CAMP_EVENT] }

describe('useDepartmentPermissions', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    vi.restoreAllMocks()
  })

  it('reads the membership rights of the active or a given department', async () => {
    const { can, canAny } = await load(session(['ROLE_USER'], [ga, dep]))

    expect(can(GP.MATERIAL_VIEW)).toBe(true)
    expect(can(GP.STRUKTUR_MANAGE)).toBe(false)
    expect(canAny([GP.STRUKTUR_MANAGE, GP.OVERVIEW_VIEW])).toBe(true)
    expect(can(GP.MATERIAL_VIEW, 'd1')).toBe(false)
    expect(can(DP.ACTIVITIES_CREATE_CAMP_EVENT, 'd1')).toBe(true)
  })

  it('grants nothing without a right, for unknown departments or without a session', async () => {
    const { can, canAny, store } = await load(session(['ROLE_USER'], [{ ...dep, permissions: undefined }]))

    expect(can(DP.MEMBERS_MANAGE, 'd1')).toBe(false)
    expect(canAny([], 'd1')).toBe(false)
    expect(can(DP.MEMBERS_MANAGE, 'fremd')).toBe(false)
    expect(can(DP.MEMBERS_MANAGE, null)).toBe(false)
    store.departmentPermissions = {}
    expect(can(DP.ACTIVITIES_CREATE_CAMP_EVENT, 'd1')).toBe(false)
  })

  it('adds the admin scope rights in departments of the resolved scope only', async () => {
    const { can } = await load(session(['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], [dep, { ...ga, id: 'ga2' }], {
      admin_contexts: {
        global: false,
        role: 'org',
        scopes: [{ kind: 'department', organisation_id: 'o1', department_id: 'd1', name: 'Abteilung', parent_id: null, permissions: [DP.MEMBERS_MANAGE, DP.DEPARTMENT_MANAGE] }],
      },
    }, ['d1', 'd1-kind']))

    expect(can(DP.MEMBERS_MANAGE, 'd1')).toBe(true)
    expect(can(DP.ACTIVITIES_CREATE_CAMP_EVENT, 'd1')).toBe(true)
    expect(can(DP.MEMBERS_MANAGE, 'd1-kind')).toBe(true)
    expect(can(DP.MEMBERS_MANAGE, 'ga2')).toBe(false)
  })

  it('gives the superadmin the admin rights everywhere and everything else only from a membership', async () => {
    const { can } = await load(session(['ROLE_USER', 'ROLE_SUPERADMIN'], [{ ...ga, permissions: [GP.MATERIAL_VIEW] }], {
      admin_contexts: { global: true, role: 'superadmin', scopes: [] },
    }))

    for (const key of ADMIN_SCOPE_PERMISSIONS) expect(can(key, 'fremd')).toBe(true)
    expect(can(DP.INVENTORY_MANAGE, 'fremd')).toBe(false)
    expect(can(GP.STRUKTUR_MANAGE, 'fremd')).toBe(false)
    expect(can(GP.MATERIAL_VIEW, 'ga1')).toBe(true)
  })
})
