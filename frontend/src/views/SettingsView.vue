<template>
  <div class="settings-view" :class="{ 'settings-view--desktop': mdAndUp }">
    <!-- Mobile: Hamburger + schwebendes Menü -->
    <header v-if="!mdAndUp" class="settings-view__mobile-bar">
      <v-menu
        v-model="mobileMenuOpen"
        location="bottom start"
        :close-on-content-click="true"
        offset="8"
        scroll-strategy="reposition"
        content-class="settings-mobile-menu-overlay"
      >
        <template #activator="{ props: menuProps }">
          <v-btn
            v-bind="menuProps"
            icon
            variant="text"
            size="small"
            class="settings-view__menu-btn"
            :aria-label="t('layout.header.menuAria')"
            :aria-expanded="mobileMenuOpen"
          >
            <v-icon icon="mdi-menu" size="24" />
          </v-btn>
        </template>
        <v-card class="settings-mobile-menu-card" elevation="12" rounded="lg" :style="mobileMenuCardStyle">
          <SettingsSubnavList
            :items="visibleMenuItems"
            :get-link="navLinkForItem"
            :is-active="isSettingsItemActive"
            list-density="default"
            @navigate="mobileMenuOpen = false"
          />
        </v-card>
      </v-menu>
      <span class="settings-view__mobile-title">{{ t('settings.menuTitle') }}</span>
    </header>

    <!-- Tablet/Desktop: Subnav links, sticky — bleibt beim Scrollen sichtbar -->
    <aside
      v-if="mdAndUp"
      class="settings-subnav-rail"
      :class="{ 'settings-subnav-rail--expanded': desktopNavExpanded }"
      @mouseenter="onDesktopNavEnter"
      @mouseleave="onDesktopNavLeave"
    >
      <div class="settings-subnav-rail__panel" @click="onDesktopRailBackgroundClick">
        <SettingsSubnavList
          :items="visibleMenuItems"
          :get-link="navLinkForItem"
          :is-active="isSettingsItemActive"
          show-title
          @navigate="onDesktopNavClick"
        />
      </div>
    </aside>

    <div class="settings-view__content">
      <router-view v-slot="{ Component }">
        <transition name="fade" mode="out-in">
          <component :is="Component" />
        </transition>
      </router-view>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useDisplay } from 'vuetify'
import { useAuthStore } from '@/stores/auth'
import { useDepartmentMemberRole } from '@/composables/useDepartmentMemberRole'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { gaCanSeeAnlassOverview, gaIsMailboxOnly } from '@/utils/grossanlassAccess'
import { canAccessDevicesWarehouse } from '@/utils/devicesHost'
import SettingsSubnavList from '@/components/settings/SettingsSubnavList.vue'
import '@/styles/views/settings-shell.css'

const route = useRoute()
const authStore = useAuthStore()
const { t } = useI18n()
const { mdAndUp } = useDisplay()
const { isUserRole, canManageMaterials } = useDepartmentMemberRole()
const { can } = useDepartmentPermissions()

const mobileMenuOpen = ref(false)
const desktopNavHovered = ref(false)
const desktopNavPinned = ref(false)
let desktopNavLeaveTimer: ReturnType<typeof setTimeout> | null = null

const desktopNavExpanded = computed(() => desktopNavPinned.value || desktopNavHovered.value)

const departmentId = computed(() => {
  return (route.params.departmentId as string) || authStore.activeDepartmentId || ''
})

/** Gleiche Oberfläche unter /:id/dep/settings (Department) und /:id/ga/settings (Grossanlass). */
const settingsBase = computed(() => (route.path.startsWith(`/${departmentId.value}/ga/settings`) ? 'ga' : 'dep'))

function getSettingsLink(path: string): string {
  if (!departmentId.value) return '#'
  return `/${departmentId.value}/${settingsBase.value}/settings${path}`
}

function navLinkForItem(itemId: string): string {
  return getSettingsLink(`/${itemId}`)
}

function isSettingsItemActive(itemId: string): boolean {
  const base = departmentId.value ? `/${departmentId.value}/${settingsBase.value}/settings`.replace(/\/$/, '') : ''
  const p = (route.path || '').replace(/\/$/, '') || '/'
  if (itemId === 'my-department') {
    return (
      p === base ||
      p === `${base}/my-department` ||
      p === `${base}/my-department/storage-locations` ||
      p === `${base}/my-department/billing-address` ||
      p === `${base}/my-department/join-code` ||
      p === `${base}/users` ||
      p === `${base}/groups`
    )
  }
  if (itemId === 'module') {
    return p === `${base}/module`
  }
  if (itemId === 'zeit') {
    return p === `${base}/zeit`
  }
  if (itemId === 'my-department/fixed-dates') {
    return p === `${base}/my-department/fixed-dates`
  }
  if (itemId === 'my-department/display-screens') {
    return p === `${base}/my-department/display-screens`
  }
  if (itemId === 'my-department/warehouse-devices') {
    return p === `${base}/my-department/warehouse-devices`
  }
  if (itemId === 'my-department/public-material-page') {
    return p === `${base}/my-department/public-material-page`
  }
  return p === `${base}/${itemId}` || p.startsWith(`${base}/${itemId}/`)
}

function onDesktopNavEnter() {
  if (desktopNavLeaveTimer) {
    clearTimeout(desktopNavLeaveTimer)
    desktopNavLeaveTimer = null
  }
  desktopNavHovered.value = true
}

function onDesktopNavLeave() {
  if (desktopNavPinned.value) return
  if (desktopNavLeaveTimer) clearTimeout(desktopNavLeaveTimer)
  // Kurz verzögern: Layout-Shift beim Aufklappen soll nicht sofort wieder schliessen
  desktopNavLeaveTimer = setTimeout(() => {
    desktopNavHovered.value = false
    desktopNavLeaveTimer = null
  }, 160)
}

function onDesktopRailBackgroundClick(event: MouseEvent) {
  const target = event.target as HTMLElement
  if (target.closest('.v-list-item') || target.closest('a')) return
  desktopNavPinned.value = !desktopNavPinned.value
}

function onDesktopNavClick() {
  if (!desktopNavPinned.value) {
    desktopNavHovered.value = false
  }
}

onUnmounted(() => {
  if (desktopNavLeaveTimer) clearTimeout(desktopNavLeaveTimer)
})

/** Protokoll: Leitung des Departments und Verwaltungszuständige, auch im Grossanlass. */
const LOG_ID = 'log'

const allMenuItems = computed(() => [
  { id: 'my-department', label: t('settings.nav.myDepartment'), mdiIcon: 'mdi-view-grid' },
  { id: 'categories', label: t('settings.nav.categories'), mdiIcon: 'mdi-shape-outline' },
  { id: 'storage', label: t('settings.nav.storage'), mdiIcon: 'mdi-package-variant' },
  { id: 'media', label: t('settings.nav.media'), mdiIcon: 'mdi-image-multiple-outline' },
  {
    id: 'my-department/fixed-dates',
    label: t('settings.nav.fixedDates'),
    mdiIcon: 'mdi-calendar-range',
    requiresMaterialManage: true,
  },
  { id: 'print', label: t('settings.nav.print'), mdiIcon: 'mdi-printer-outline' },
  { id: 'my-department/display-screens', label: t('settings.nav.displayScreens'), mdiIcon: 'mdi-monitor' },
  { id: 'my-department/warehouse-devices', label: t('settings.nav.warehouseDevices'), mdiIcon: 'mdi-barcode-scan' },
  { id: 'zeit', label: t('settings.nav.timeLocation'), mdiIcon: 'mdi-clock-outline' },
  { id: 'module', label: t('settings.nav.module'), mdiIcon: 'mdi-tune' },
  {
    id: 'my-department/public-material-page',
    label: t('settings.nav.publicMaterialPage'),
    mdiIcon: 'mdi-web',
  },
  { id: 'templates', label: t('settings.nav.templates'), mdiIcon: 'mdi-file-document-multiple-outline' },
  {
    id: 'material-import',
    label: t('settings.nav.materialImport'),
    mdiIcon: 'mdi-database-import',
    requiresMaterialManage: true,
  },
  { id: 'addons', label: t('settings.nav.addons'), mdiIcon: 'mdi-puzzle-outline' },
  { id: LOG_ID, label: t('settings.nav.log'), mdiIcon: 'mdi-history' },
])

/** Lager-Geräte (Liste und eigener PIN): alle Lagerrollen, auch im Grossanlass. */
const WAREHOUSE_DEVICES_ID = 'my-department/warehouse-devices'

const USER_ALLOWED_MENU_IDS = new Set(['my-department'])

/** Grossanlass-Dept: Mein Department + Zeit/Print für MW/CMW/OK-L; Komm/Spon nur Mein Department */
const GROSSANLASS_MW_MENU_IDS = new Set(['my-department', 'zeit', 'my-department/fixed-dates', 'print', 'user-karten'])
const GROSSANLASS_MAILBOX_MENU_IDS = new Set(['my-department'])
const GROSSANLASS_USER_MENU_IDS = new Set(['my-department'])

const isGrossanlassDept = computed(() => authStore.isDepartmentGrossanlass(departmentId.value))

const visibleMenuItems = computed(() => {
  if (isGrossanlassDept.value) {
    const allowedIds = isUserRole.value
      ? GROSSANLASS_USER_MENU_IDS
      : gaIsMailboxOnly(authStore.currentDepartmentRole) || !gaCanSeeAnlassOverview(authStore.currentDepartmentRole)
        ? GROSSANLASS_MAILBOX_MENU_IDS
        : GROSSANLASS_MW_MENU_IDS
    const items = allMenuItems.value
      .filter((item) => allowedIds.has(item.id))
      .map((item) => {
        if (item.id === 'my-department' && isUserRole.value) {
          return {
            ...item,
            label: t('grossanlass.settings.meinRessortNav'),
            mdiIcon: 'mdi-home-group',
          }
        }
        return item
      })
    const warehouse = allMenuItems.value.find((item) => item.id === WAREHOUSE_DEVICES_ID)
    const log = allMenuItems.value.find((item) => item.id === LOG_ID)
    if (warehouse && canAccessDevicesWarehouse(authStore.currentDepartmentRole)) items.push(warehouse)
    if (allowedIds.has('user-karten')) {
      items.push({
        id: 'user-karten',
        label: t('settings.nav.userKarten'),
        mdiIcon: 'mdi-card-account-details',
      })
    }
    if (log && can(DepartmentPermission.DEPARTMENT_MANAGE, departmentId.value)) items.push(log)
    return items
  }

  let items = isUserRole.value
    ? allMenuItems.value.filter((item) => USER_ALLOWED_MENU_IDS.has(item.id))
    : allMenuItems.value.filter((item) => item.id !== 'zeit')
  if (!canManageMaterials.value) {
    items = items.filter((item) => !(item as { requiresMaterialManage?: boolean }).requiresMaterialManage)
  }
  if (!canAccessDevicesWarehouse(authStore.currentDepartmentRole)) {
    items = items.filter((item) => item.id !== WAREHOUSE_DEVICES_ID)
  }
  if (!can(DepartmentPermission.DEPARTMENT_MANAGE, departmentId.value)) {
    items = items.filter((item) => item.id !== LOG_ID)
  }
  return items
})

const SETTINGS_NAV_ITEM_ROW_PX = 46
const SETTINGS_NAV_TITLE_PX = 40
const SETTINGS_NAV_PADDING_PX = 16

function settingsNavContentHeight(itemCount: number): number {
  return SETTINGS_NAV_TITLE_PX + itemCount * SETTINGS_NAV_ITEM_ROW_PX + SETTINGS_NAV_PADDING_PX
}

const mobileMenuCardStyle = computed(() => {
  const contentH = settingsNavContentHeight(visibleMenuItems.value.length)
  const maxH = Math.round((typeof window !== 'undefined' ? window.innerHeight : 800) * 0.75)
  return {
    minHeight: `${Math.min(contentH, maxH)}px`,
    maxHeight: `${maxH}px`,
  }
})

watch(
  () => route.path,
  () => {
    mobileMenuOpen.value = false
    desktopNavPinned.value = false
    desktopNavHovered.value = false
  },
)
</script>
