import { describe, expect, it } from 'vitest'
import { DepartmentPermission as DP, GrossanlassPermission as GP } from '@/composables/useDepartmentPermissions'
import { canUseDepartmentOnboarding, canUseHelpTours, onboardingTourViewer } from './onboardingGate'

type Store = Parameters<typeof canUseHelpTours>[0]

function store(role: string | null, permissions: string[], extra: Record<string, unknown> = {}): Store {
  return {
    isLoggedIn: true,
    profileId: 'p1',
    userRoles: ['ROLE_USER'],
    departments: role ? [{ department_id: 'd1', role }] : [],
    departmentPermissions: { d1: permissions },
    adminContexts: null,
    accessibleDepartmentIds: [],
    globalAdminRole: null,
    isDepartmentGrossanlass: () => false,
    ...extra,
  } as unknown as Store
}

describe('onboarding gate', () => {
  it('opens tours for every member, the checklist only with inventory.manage', () => {
    const member = store('dep-u', [])
    expect(canUseHelpTours(member, 'd1')).toBe(true)
    expect(canUseDepartmentOnboarding(member, 'd1')).toBe(false)
    expect(canUseDepartmentOnboarding(store('dep-mw', [DP.INVENTORY_MANAGE]), 'd1')).toBe(true)
    expect(canUseHelpTours(store(null, []), 'd1')).toBe(false)
  })

  it('opens tours in a Grossanlass only with ga.setup.manage', () => {
    const ga = { isDepartmentGrossanlass: () => true }
    expect(canUseHelpTours(store('ga-cmw', [GP.SETUP_MANAGE], ga), 'd1')).toBe(true)
    expect(canUseHelpTours(store('ga-lw', [GP.OVERVIEW_VIEW], ga), 'd1')).toBe(false)
  })

  it('takes the admin role from the profile and the chief from the membership', () => {
    const admin = store(null, [], { userRoles: ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'] })
    expect(canUseHelpTours(admin, 'd1')).toBe(true)
    expect(onboardingTourViewer(admin, 'd1')).toMatchObject({ isMember: false, adminRole: 'organisationschef' })
    expect(onboardingTourViewer(store('dep-dc', []), 'd1').isDepartmentChief).toBe(true)
  })
})
