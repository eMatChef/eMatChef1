import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import {
  isOnboardingDone,
  isOnboardingPaused,
} from '@/utils/departmentOnboarding'
import { canUseAdminTours, canUseDepartmentOnboarding, canUseDepartmentTours, onboardingTourViewer } from '@/utils/onboardingGate'

export function useDepartmentOnboardingAccess() {
  const route = useRoute()
  const authStore = useAuthStore()

  // Globale Seiten wie /profile haben keinen departmentId-Parameter: dort gilt das aktive Department (Profil-Tour).
  const departmentId = computed(() => {
    const value = route.params.departmentId
    return typeof value === 'string' && value ? value : authStore.activeDepartmentId || ''
  })

  const profileId = computed(() => authStore.profileId || '')

  const tourViewer = computed(() => onboardingTourViewer(authStore, departmentId.value))

  const isGrossanlassDepartment = computed(() =>
    authStore.isDepartmentGrossanlass(departmentId.value)
  )

  /** Setup-Checkliste (`inventory.manage`: MW/DC). */
  const canUseSetupChecklist = computed(() => canUseDepartmentOnboarding(authStore, departmentId.value))

  /** Hub Hilfe → Touren (Department-Mitglieder und globale Admins), nicht im Grossanlass. */
  const canUseHelpTours = computed(
    () =>
      !!departmentId.value &&
      !isGrossanlassDepartment.value &&
      (canUseAdminTours(authStore) || canUseDepartmentTours(authStore, departmentId.value))
  )

  /** Spotlight-Touren starten. */
  const canUseTours = canUseHelpTours

  /** @deprecated use canUseHelpTours */
  const canUseHelpEinrichtung = canUseHelpTours

  /** @deprecated alias for canUseSetupChecklist (badge / checklist refresh) */
  const canUseOnboarding = canUseSetupChecklist

  const isPausedLocally = computed(() => {
    if (!canUseSetupChecklist.value) return false
    return isOnboardingPaused(profileId.value, departmentId.value)
  })

  const isDoneLocally = computed(() => {
    if (!canUseSetupChecklist.value) return true
    return isOnboardingDone(profileId.value, departmentId.value)
  })

  return {
    departmentId,
    profileId,
    tourViewer,
    canUseOnboarding,
    canUseSetupChecklist,
    canUseTours,
    canUseHelpTours,
    canUseHelpEinrichtung,
    isGrossanlassDepartment,
    isPausedLocally,
    isDoneLocally,
  }
}
