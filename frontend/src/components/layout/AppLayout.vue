<template>
  <SidebarNavigation v-if="!isStudio" v-model="drawerOpen" />
  <TopHeader v-if="!isStudio && !headerScrollsWithContent" v-model:drawer-open="drawerOpen" />

  <v-main
    class="page-main"
    :class="{
      'page-main--studio': isStudio,
      'page-main--activity-detail': isActivityDetailView,
      'page-main--einsaetze': isEinsaetzeView,
      'page-main--material-detail': isMaterialDetailView,
    }"
  >
    <TopHeader
      v-if="!isStudio && headerScrollsWithContent"
      v-model:drawer-open="drawerOpen"
      scroll-with-content
    />
    <div
      class="page-content"
      :class="{
        'page-content--studio': isStudio,
        'page-content--activity-detail': isActivityDetailView,
        'page-content--material-detail': isMaterialDetailView,
      }"
    >
      <PendingDepartmentInvitesPanel
        v-if="!isStudio && showGlobalPendingInvites"
        :compact="!isPendingAssignmentRoute"
        class="pending-invites-global"
      />
      <router-view v-slot="{ Component }">
        <keep-alive :include="['MaterialsView', 'ActivitiesView']" :max="8">
          <component :is="Component" :key="layoutViewKey(route, clockStore.revision)" />
        </keep-alive>
      </router-view>
    </div>
  </v-main>

  <ProfileModal v-if="!isStudio" />

  <button
    v-if="!isStudio && showHelpShortcut"
    type="button"
    class="help-shortcut-btn"
    :title="t('layout.header.helpTitle')"
    :aria-label="t('layout.header.helpAria')"
    @click="openHelp"
  >
    <v-icon icon="mdi-help-circle-outline" size="20" aria-hidden="true" />
    <span>{{ t('layout.header.helpTitle') }}</span>
  </button>

  <GrossanlassHelpModal v-if="!isStudio" />
  <DepartmentQuickHelpModal v-if="!isStudio" />

  <OnboardingTourOverlay v-if="!isStudio && (canUseTours || canUseGaSetupTour)" />
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { canUseGrossanlassSetupTour } from '@/utils/onboardingGate'
import { useBusinessClockStore } from '@/stores/businessClock'
import { useUnsavedChangesReminder } from '@/composables/useUnsavedChangesReminder'
import ProfileModal from '@/components/profile/ProfileModal.vue'
import { layoutViewKey } from '@/utils/profileReturn'
import { useDepartmentOnboardingAccess } from '@/composables/useDepartmentOnboardingAccess'
import { useHelpShortcut } from '@/composables/useHelpShortcut'
import { refreshOnboardingCompletionStatus } from '@/utils/onboardingChecklist'
import OnboardingTourOverlay from '@/components/onboarding/OnboardingTourOverlay.vue'
import GrossanlassHelpModal from '@/components/grossanlass/GrossanlassHelpModal.vue'
import DepartmentQuickHelpModal from '@/components/help/DepartmentQuickHelpModal.vue'
import { provideGrossanlassEventPeriod } from '@/composables/useGrossanlassEventPeriod'
import SidebarNavigation from './SidebarNavigation.vue'
import TopHeader from './TopHeader.vue'
import PendingDepartmentInvitesPanel from '@/components/dashboard/PendingDepartmentInvitesPanel.vue'

const route = useRoute()
const clockStore = useBusinessClockStore()
const { t } = useI18n()
const authStore = useAuthStore()

const isActivityDetailView = computed(() => {
  const name = route.name
  return name === 'ActivityDetail' || name === 'ActivityDetailTab' || name === 'ActivityPackJourney'
})

/** Vollflächige Arbeitsansichten (Infoscreen-Studio): ohne Sidebar, Header und Hilfen. */
const isStudio = computed(() => route.meta.studio === true)
const isEinsaetzeView = computed(() => route.name === 'GrossanlassPlanungBelegung')
const headerScrollsWithContent = computed(() => isActivityDetailView.value || isEinsaetzeView.value)

const isMaterialDetailView = computed(() => {
  if (route.name === 'MaterialDetail') return true
  return typeof route.params.materialId === 'string' && route.params.materialId.length > 0
})

const isDashboardRoute = computed(() => {
  const p = (route.path.split('?')[0] || '').replace(/\/$/, '') || '/'
  if (p === '/dashboard') return true
  const deptId = String(route.params.departmentId || '').trim()
  if (!deptId) return false
  return p === `/${deptId}/dept/dashboard` || p === `/${deptId}/ga/dashboard`
})

const isPendingAssignmentRoute = computed(() => route.name === 'PendingAssignment')

const showGlobalPendingInvites = computed(
  () => authStore.isLoggedIn && !isDashboardRoute.value && route.name !== 'Login',
)

useUnsavedChangesReminder()
const drawerOpen = ref(false)

const { departmentId, profileId, canUseOnboarding, canUseTours } = useDepartmentOnboardingAccess()
/** Einrichtungs-Tour im Grossanlass: dort ist `canUseTours` (Pfadi-Touren) bewusst aus. */
const canUseGaSetupTour = computed(() => canUseGrossanlassSetupTour(authStore, departmentId.value))
const { showFloatingButton: showHelpShortcut, openHelp } = useHelpShortcut()
provideGrossanlassEventPeriod()

watch(
  [departmentId, profileId, () => authStore.isLoggedIn, () => authStore.currentDepartmentRole],
  ([depId, profId, loggedIn]) => {
    if (!loggedIn || !depId || !canUseOnboarding.value || !profId) return
    void refreshOnboardingCompletionStatus(profId, depId).catch(() => {})
  },
  { immediate: true }
)
</script>

<style scoped>
.page-main {
  flex: 1 1 auto !important;
  min-height: 0 !important;
  overflow-y: auto !important;
}

.page-main--activity-detail,
.page-main--einsaetze {
  --v-layout-top: 0px !important;
  padding-top: 0 !important;
  display: flex !important;
  flex-direction: column !important;
}

.page-main--activity-detail .page-content--activity-detail {
  flex: 1 1 auto;
  min-height: 0;
}

.page-content {
  padding: 8px 24px calc(24px + var(--emc-safe-bottom));
}

.page-content :deep(.v-container.page-shell) {
  padding: 0 !important;
}

@media (max-width: 599px) {
  .page-content {
    padding: 8px 12px calc(12px + var(--emc-safe-bottom));
  }
}

.page-content--activity-detail {
  padding: 0;
  padding-bottom: calc(12px + var(--emc-safe-bottom));
}

.page-main--material-detail {
  overflow: hidden !important;
  display: flex !important;
  flex-direction: column !important;
  min-height: 0 !important;
}

.page-main--material-detail :deep(.v-main__wrap) {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-height: 0;
  overflow: hidden;
}

.page-content--material-detail {
  flex: 1;
  min-height: 0;
  height: 100%;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  padding: 0;
  padding-bottom: var(--emc-safe-bottom);
}

.page-content--material-detail > * {
  flex: 1;
  min-height: 0;
  display: flex;
  flex-direction: column;
}

/* Studio: die Arbeitsfläche belegt den ganzen Browserbereich, gescrollt wird nur in den eigenen Panels. */
.page-main--studio {
  --v-layout-top: 0px !important;
  --v-layout-left: 0px !important;
  padding: 0 !important;
  overflow: hidden !important;
  display: flex !important;
  flex-direction: column !important;
}

.page-main--studio :deep(.v-main__wrap) {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-height: 0;
  overflow: hidden;
}

.page-content--studio {
  flex: 1;
  min-height: 0;
  height: 100%;
  padding: 0;
  display: flex;
  flex-direction: column;
}

.page-content--studio > * {
  flex: 1;
  min-height: 0;
}

.pending-invites-global {
  margin: 12px 16px 0;
  max-width: 980px;
  width: calc(100% - 32px);
  margin-left: auto;
  margin-right: auto;
}

.help-shortcut-btn {
  position: fixed;
  right: calc(18px + var(--emc-safe-right));
  bottom: calc(18px + var(--emc-safe-bottom));
  z-index: 1100;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: none;
  border-radius: 999px;
  padding: 10px 14px;
  background: #0284c7;
  color: #fff;
  font-weight: 600;
  font-size: 14px;
  cursor: pointer;
  box-shadow: 0 8px 24px rgba(2, 132, 199, 0.35);
}

.help-shortcut-btn:hover {
  background: #0369a1;
}

.help-shortcut-btn:focus-visible {
  outline: 2px solid #0ea5e9;
  outline-offset: 2px;
}
</style>
