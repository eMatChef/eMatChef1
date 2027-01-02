import { createApp } from 'vue'
import { watch } from 'vue'
import './style.css'
import './styles/components/global-toast.css'
import './styles/components/global-confirm-prompt.css'
import 'vuetify/styles'
import 'vuetify/lib/components/VDatePicker/VDatePicker.css'
import 'vuetify/lib/components/VDatePicker/VDatePickerControls.css'
import 'vuetify/lib/components/VDatePicker/VDatePickerHeader.css'
import 'vuetify/lib/components/VDatePicker/VDatePickerMonth.css'
import 'vuetify/lib/components/VBadge/VBadge.css'
import 'vuetify/lib/components/VTooltip/VTooltip.css'
import 'vuetify/lib/components/VMenu/VMenu.css'
import 'vuetify/lib/components/VOverlay/VOverlay.css'
import 'vuetify/lib/components/VTimePicker/VTimePicker.css'
import 'vuetify/lib/components/VTimePicker/VTimePickerClock.css'
import 'vuetify/lib/components/VTimePicker/VTimePickerControls.css'
import 'vuetify/lib/components/VPicker/VPicker.css'
import './styles/ui/e-alert.css'
import 'vuetify/lib/components/VField/VField.css'
import 'vuetify/lib/components/VInput/VInput.css'
import 'vuetify/lib/components/VSlideGroup/VSlideGroup.css'
import 'vuetify/lib/components/VTabs/VTab.css'
import 'vuetify/lib/components/VTabs/VTabs.css'
import 'vuetify/lib/components/VWindow/VWindow.css'
import 'vuetify/lib/components/VDialog/VDialog.css'
import 'vuetify/lib/components/VCard/VCard.css'
import '@mdi/font/css/materialdesignicons.css'
import './styles/views/activities/pack-workflow-modals.css'
import App from './App.vue'
import router from './router'
import { syncDocumentHead } from './composables/usePageHead'
import { createPinia } from 'pinia'
import { useAuthStore } from './stores/auth'
import { useToastStore } from './stores/toast'
import { setSessionExpiredHandler, setApiSuccessRefreshCallback, setAdminMfaHandlers } from './api/apiClient'
import { useStepUpStore } from './stores/stepUp'
import { useTotpGateStore } from './stores/totpGate'
import { shouldProbeUserSession, shouldSkipLoginRedirect, loginRedirectUrl } from './api/unauthorizedRedirect'
import { isStaleChunkError, reloadForStaleChunk } from './utils/staleChunkReload'
import { applyCrossSubdomainLogoutSync } from './utils/authCrossOrigin'
import { purgeLegacyAuthSecrets } from './utils/authStorage'
import { commitPendingLoginMethod } from './utils/lastLoginMethodPreference'
import { i18n, setLocale } from './i18n'
import { loadHelpTextEdits } from './composables/useHelpTextEdits'
import vuetify from './plugins/vuetify'

const app = createApp(App)
const pinia = createPinia()
app.use(pinia)

const authStore = useAuthStore()

watch(
  () => authStore.profile?.language,
  (language) => {
    if (language) {
      setLocale(language)
    }
  },
  { immediate: true },
)

setApiSuccessRefreshCallback(() => {
  useAuthStore().refreshTokenProactively()
})

async function redirectToLoginAfterSessionEnd(): Promise<void> {
  const path = window.location.pathname
  if (shouldSkipLoginRedirect(path)) return
  const fullPath = router.currentRoute.value?.fullPath || path + window.location.search
  const target = loginRedirectUrl(fullPath)
  try {
    await router.replace(target)
  } catch {
    window.location.assign(target)
  }
}

setSessionExpiredHandler(async () => {
  useToastStore().warning(i18n.global.t('errors.sessionExpired'), 5000)
  await useAuthStore().logout()
  await redirectToLoginAfterSessionEnd()
})

// Admin-MFA: Step-up-Dialog bzw. Sperrbildschirm zur TOTP-Einrichtung
setAdminMfaHandlers({
  stepUp: () => useStepUpStore().request(),
  // Admin ohne 2FA: Sperrbildschirm mit der Einrichtung (TotpSetupGate) statt Toast und Umleitung.
  setupRequired: () => void useTotpGateStore().refresh(),
})

// Nach einem Deploy fehlen die Chunks der alten Version: Zielseite einmal neu laden statt hängen zu bleiben.
window.addEventListener('vite:preloadError', (event) => {
  if (reloadForStaleChunk()) event.preventDefault()
})
router.onError((error, to) => {
  if (isStaleChunkError(error)) reloadForStaleChunk(to.fullPath)
})

function syncCrossSubdomainLogoutToStore(): boolean {
  if (!applyCrossSubdomainLogoutSync()) return false
  authStore.clearAuthState()
  return true
}

function setupCrossSubdomainLogoutListener(): void {
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible') return
    if (!syncCrossSubdomainLogoutToStore()) return
    void redirectToLoginAfterSessionEnd()
  })
}

async function bootstrapUserSession(): Promise<void> {
  if (!shouldProbeUserSession()) {
    return
  }

  purgeLegacyAuthSecrets()
  syncCrossSubdomainLogoutToStore()

  try {
    await authStore.loadUserSessionFromCookie()
    if (authStore.isLoggedIn) {
      commitPendingLoginMethod(authStore.profile?.email)
    }
  } catch {
    authStore.clearAuthState()
  }
}

async function initApp() {
  await bootstrapUserSession()

  app.use(router)
  app.use(i18n)
  app.use(vuetify)

  setupCrossSubdomainLogoutListener()
  // Bearbeitete Hilfetexte im Hintergrund nachladen; die App wartet nicht darauf.
  void loadHelpTextEdits()

  app.mount('#app')

  await router.isReady()
  syncDocumentHead(router.currentRoute.value)
}

void initApp()
