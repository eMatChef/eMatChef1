import { getDepartmentOnboardingStatus } from '@/api/departmentSettings'
import { DepartmentPermission, GrossanlassPermission, departmentPermissionsFor } from '@/composables/useDepartmentPermissions'
import type { OnboardingTourViewer } from '@/config/onboardingTours'
import { normalizeDeptRole } from '@/utils/departmentMemberRoles'
import type { useAuthStore } from '@/stores/auth'

type AuthStore = ReturnType<typeof useAuthStore>

const ADMIN_ROLES = [
  ['ROLE_SUPERADMIN', 'superadmin'],
  ['ROLE_ORGANISATIONSCHEF', 'organisationschef'],
  ['ROLE_SUBORGCHEF', 'suborgchef'],
] as const

/** Wer die Touren ansieht: Rechte der Session im Department, Mitgliedschaft und globale Admin-Rolle. */
export function onboardingTourViewer(authStore: AuthStore, departmentId: string): OnboardingTourViewer {
  const membership = authStore.departments.find((d) => d.department_id === departmentId)
  return {
    permissions: departmentPermissionsFor(authStore, departmentId),
    isMember: !!membership?.role,
    isDepartmentChief: normalizeDeptRole(membership?.role ?? '') === 'dc',
    adminRole: ADMIN_ROLES.find(([key]) => authStore.userRoles.includes(key))?.[1] ?? null,
  }
}

/** Persönliche Department-Touren: nicht im Grossanlass und nicht für den Superadmin. */
function baseDepartmentAccess(authStore: AuthStore, departmentId: string): boolean {
  if (!authStore.isLoggedIn || !departmentId || !authStore.profileId) return false
  return !authStore.userRoles.includes('ROLE_SUPERADMIN') && !authStore.isDepartmentGrossanlass(departmentId)
}

/** Setup-Checkliste unter Hilfe → Touren (nur mit `inventory.manage`: MW/DC). */
export function canUseDepartmentOnboarding(authStore: AuthStore, departmentId: string): boolean {
  if (!baseDepartmentAccess(authStore, departmentId)) return false
  return departmentPermissionsFor(authStore, departmentId).has(DepartmentPermission.INVENTORY_MANAGE)
}

/** Spotlight-Touren: jedes Mitglied des Departments. */
export function canUseDepartmentTours(authStore: AuthStore, departmentId: string): boolean {
  if (!baseDepartmentAccess(authStore, departmentId)) return false
  return onboardingTourViewer(authStore, departmentId).isMember
}

/** Org-/Suborg-Admin-Touren (ohne Department-Checkliste). */
export function canUseAdminTours(authStore: AuthStore): boolean {
  if (!authStore.isLoggedIn || !authStore.profileId) return false
  return ADMIN_ROLES.some(([key]) => authStore.userRoles.includes(key))
}

/**
 * Einrichtungs-Tour eines Grossanlasses: wer ihn einrichten darf (`ga.setup.manage`), jederzeit startbar.
 * Unabhängig vom Freigabestatus des Grossanlasses (der Tour-Fortschritt gehört dem Benutzer).
 */
export function canUseGrossanlassSetupTour(authStore: AuthStore, departmentId: string): boolean {
  if (!authStore.isLoggedIn || !departmentId || !authStore.profileId) return false
  if (!authStore.isDepartmentGrossanlass(departmentId)) return false
  return departmentPermissionsFor(authStore, departmentId).has(GrossanlassPermission.SETUP_MANAGE)
}

/** Hub unter Hilfe → Touren (Department- und/oder Admin-Touren). */
export function canUseHelpTours(authStore: AuthStore, departmentId: string): boolean {
  if (canUseGrossanlassSetupTour(authStore, departmentId)) return true
  if (canUseAdminTours(authStore)) return true
  return canUseDepartmentTours(authStore, departmentId)
}

/** @deprecated use canUseHelpTours */
export const canUseHelpEinrichtung = canUseHelpTours

export function isDepartmentHomePath(path: string, departmentId: string): boolean {
  return path === `/${departmentId}` || path === `/${departmentId}/dep/dashboard` || path === `/${departmentId}/ga/dashboard`
}

const doneCache = new Map<string, { done: boolean | null; at: number }>()
const CACHE_MS = 30_000

export async function resolveDepartmentOnboardingDone(departmentId: string): Promise<boolean | null> {
  const cached = doneCache.get(departmentId)
  if (cached && Date.now() - cached.at < CACHE_MS) {
    return cached.done
  }
  try {
    const status = await getDepartmentOnboardingStatus(departmentId)
    doneCache.set(departmentId, { done: status.doneAll, at: Date.now() })
    return status.doneAll
  } catch {
    return null
  }
}

export function invalidateOnboardingDoneCache(departmentId?: string): void {
  if (departmentId) {
    doneCache.delete(departmentId)
    return
  }
  doneCache.clear()
}
