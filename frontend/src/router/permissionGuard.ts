import type { RouteLocationNormalized, RouteLocationRaw } from 'vue-router'
import { departmentPermissionsFor } from '@/composables/useDepartmentPermissions'
import type { useAuthStore } from '@/stores/auth'
import { gaHomePath } from '@/utils/grossanlassHome'

/**
 * Route-Meta `requirePermission` (Schlüssel oder Liste, einer genügt) gegen die Rechte der Session. Liefert das
 * Umleitungsziel oder null. Nur Navigation; das Backend autorisiert jede Anfrage selbst.
 */
export function requirePermissionRedirect(
  to: Pick<RouteLocationNormalized, 'meta' | 'params'>,
  authStore: ReturnType<typeof useAuthStore>,
): RouteLocationRaw | null {
  if (!to.meta.requirePermission) return null
  const deptId = String(to.params.departmentId || authStore.activeDepartmentId || '')
  const granted = departmentPermissionsFor(authStore, deptId)
  if (([] as string[]).concat(to.meta.requirePermission).some((key) => granted.has(key))) return null
  if (!deptId) return '/login'
  if (to.meta.denyRedirectTo?.name) return { name: to.meta.denyRedirectTo.name, params: { departmentId: deptId } }
  return authStore.isDepartmentGrossanlass(deptId)
    ? gaHomePath(deptId, authStore.currentDepartmentRole)
    : `/${deptId}/dep/settings`
}
