import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { getTotpStatus } from '@/api/profileTotp'

const GLOBAL_ADMIN_ROLES = ['ROLE_SUPERADMIN', 'ROLE_ORGANISATIONSCHEF', 'ROLE_SUBORGCHEF']

/**
 * Sperre für globale Admins ohne eingerichtete 2FA: die App ist gesperrt, bis TOTP aktiv ist.
 * Die eigentliche Sperre macht der Server (AdminMfaPolicy LEVEL_SETUP); das hier ist nur die Oberfläche dazu.
 */
export const useTotpGateStore = defineStore('totpGate', () => {
  const blocked = ref(false)

  async function refresh(): Promise<void> {
    const authStore = useAuthStore()
    const profileId = authStore.profileId
    if (!authStore.isLoggedIn || !profileId || !authStore.userRoles.some((r) => GLOBAL_ADMIN_ROLES.includes(r))) {
      blocked.value = false
      return
    }
    try {
      blocked.value = (await getTotpStatus(profileId)).admin_blocked
    } catch {
      // Status nicht lesbar: Server sperrt weiterhin selbst; Oberfläche nicht grundlos blockieren.
      blocked.value = false
    }
  }

  return { blocked, refresh }
})
