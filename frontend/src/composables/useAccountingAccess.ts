import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { getGroups, type Group } from '@/api/groups'

/** Buchhaltung: verwalten (`accounting.manage`), Gruppenkosten ansehen (`accounting.view` oder Gruppenchef ★). */
export function useAccountingAccess(departmentId: () => string) {
  const authStore = useAuthStore()
  const { can } = useDepartmentPermissions()

  const groupsLoaded = ref(false)
  const groups = ref<Group[]>([])

  const canManageAccounting = computed(() => can(DepartmentPermission.ACCOUNTING_MANAGE, departmentId()))

  const isGroupLeaderInDepartment = computed(() => {
    const userId = authStore.userId
    if (!userId) return false
    return groups.value.some((g) =>
      g.members?.some((m) => m.user_id === userId && m.is_leader),
    )
  })

  const canViewGroupCosts = computed(
    () => can(DepartmentPermission.ACCOUNTING_VIEW, departmentId()) || isGroupLeaderInDepartment.value,
  )

  async function ensureGroupsForAccess(): Promise<void> {
    const id = departmentId()
    if (!id || groupsLoaded.value) return
    try {
      groups.value = await getGroups(id)
    } catch {
      groups.value = []
    } finally {
      groupsLoaded.value = true
    }
  }

  return {
    canManageAccounting,
    canViewGroupCosts,
    isGroupLeaderInDepartment,
    ensureGroupsForAccess,
  }
}
