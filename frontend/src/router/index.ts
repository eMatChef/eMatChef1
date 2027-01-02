import { nextTick } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import type { NavigationGuardNext, RouteLocationNormalized, RouteRecordRaw } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useDepartmentRoleLabelsStore } from '@/stores/departmentRoleLabels'
import { usePageHeadStore } from '@/stores/pageHead'
import { syncDocumentHead } from '@/composables/usePageHead'
import { getMainSiteOrigin, isAppOrigin } from '@/utils/appLoginUrl'
import { isQrCodePath, QR_CODE_ROUTE_PATTERN } from '@/utils/qrRoute'
import {
  parseInternalRedirectPath,
  resolveAuthenticatedHomePath,
  sanitizeLoginRedirectPath,
} from '@/utils/appHomeRedirect'
import { shouldProbeUserSession } from '@/api/unauthorizedRedirect'
import { isDisplayHost } from '@/utils/displayHost'
import { getShopHostUrl, isShopHost } from '@/utils/shopHost'
import {
  applyDevicesHostRedirects,
  canAccessDevicesWarehouse,
  getPinnedDepartmentId,
  isDevicesHost,
} from '@/utils/devicesHost'
import { devicesGateTarget, loadWarehouseDeviceState } from '@/utils/devicesGate'
import {
  DEPARTMENT_BASIC_MEMBER_ROLES,
  isDepartmentBasicMemberRole,
} from '@/composables/useDepartmentMemberRole'
import {
  DepartmentPermission as DP,
  GrossanlassPermission as GP,
  departmentPermissionsFor,
} from '@/composables/useDepartmentPermissions'
import { requirePermissionRedirect } from './permissionGuard'
import { isDevToolsEnvironment } from '@/utils/devEnvironmentBanner'
import {
  canUseHelpTours,
  canUseGrossanlassSetupTour,
} from '@/utils/onboardingGate'
import { isGrossanlassSetupAllowedPath } from '@/utils/grossanlassSetupRoutes'
import {
  gaIsGrossanlassHelper,
  gaIsMailboxOnly,
} from '@/utils/grossanlassAccess'
import { gaHomePath, gaResolveHomePath } from '@/utils/grossanlassHome'
import { resolveVerwaltungLandingPath } from '@/utils/verwaltungNavigation'
import { isMiDataOnboardingLanding } from '@/utils/midataOnboarding'
import { carryOAuthReturnParams, PROFILE_SECURITY_RETURN_PARAM } from '@/utils/oauthReturnParams'
import { PROFILE_FROM_PARAM, isProfilePath, profileFromForEntry, sanitizeProfileFrom } from '@/utils/profileReturn'

const AUTH_ENTRY_PATHS = ['/login', '/register', '/forgot-password', '/reset-password']

function isAuthEntryPath(path: string): boolean {
  return AUTH_ENTRY_PATHS.includes(path)
}

/** Alte Links (/login?register=1, /login?forgot=1 aus E-Mails) → globale Auth-URLs. */
function legacyAuthQueryRedirect(to: RouteLocationNormalized) {
  const flag = (v: unknown) => {
    const x = Array.isArray(v) ? v[0] : v
    return x === '1' || (typeof x === 'string' && x.toLowerCase() === 'true')
  }
  const target = flag(to.query.register) ? '/register' : flag(to.query.forgot) ? '/reset-password' : null
  if (!target) return true
  const query = { ...to.query }
  delete query.register
  return { path: target, query, hash: to.hash, replace: true }
}

/** Login-Redirect ohne Tour-Query (sonst nach Relogin Tour-URL statt Dashboard). */
function loginAuthRedirectQuery(fullPath: string): Record<string, string> {
  const target = sanitizeLoginRedirectPath(fullPath)
  return target ? { redirect: target } : {}
}

/** Einladungslink und QR-/Join-Code-Link bleiben auf /pending-assignment, auch wenn schon ein Department da ist. */
function departmentInviteLandingPath(to: RouteLocationNormalized): string | null {
  const rawRedirect = typeof to.query.redirect === 'string' ? to.query.redirect : ''
  const candidate = to.path === '/pending-assignment'
    ? to.fullPath
    : (parseInternalRedirectPath(rawRedirect) || '')
  if (!candidate.startsWith('/pending-assignment')) return null
  try {
    const url = new URL(candidate, 'https://local.invalid')
    const inviteId = (url.searchParams.get('invite_id') || '').trim()
    const departmentId = (url.searchParams.get('department_id') || '').trim()
    const joinCode = (url.searchParams.get('join_code') || '').trim()
    if (!joinCode && (!inviteId || !departmentId)) return null
    return candidate
  } catch {
    return null
  }
}

/** Routen-Sperre für Basissicht (u, l1–l3) — gleich wie früher nur «u». */
const DENY_BASIC_MEMBER_ROLES = [...DEPARTMENT_BASIC_MEMBER_ROLES]

/**
 * route.meta: Titel/Description per vue-i18n (`router.meta.titles.*` / `descriptions.*`).
 * Ohne `descriptionKey` → `router.meta.routeDescriptionDefault`.
 */
function routeHead(titleKey: string, descriptionKey?: string) {
  const meta: { pageTitleKey: string; pageDescriptionKey?: string } = {
    pageTitleKey: `router.meta.titles.${titleKey}`,
  }
  if (descriptionKey) {
    meta.pageDescriptionKey = `router.meta.descriptions.${descriptionKey}`
  }
  return meta
}

function defaultSupplierPath(): string | null {
  const authStore = useAuthStore()
  const companies = authStore.activeSupplierCompanies
  if (companies.length === 0) return null
  const id = authStore.activeSupplierCompanyId || companies[0]?.id
  return id ? `/supplier/${id}/dashboard` : null
}

function hasSupplierCompanyAccess(companyId: string): boolean {
  const authStore = useAuthStore()
  return authStore.activeSupplierCompanies.some((c) => c.id === companyId)
}

function hasSupplierCatalogCapability(companyId: string): boolean {
  const authStore = useAuthStore()
  const company = authStore.activeSupplierCompanies.find((c) => c.id === companyId)
  return company?.capabilities?.includes('catalog') ?? false
}

function hasSupplierDeliveryCapability(companyId: string): boolean {
  const authStore = useAuthStore()
  const company = authStore.activeSupplierCompanies.find((c) => c.id === companyId)
  return company?.capabilities?.includes('delivery') ?? false
}

function hasSupplierTemplatesCapability(companyId: string): boolean {
  const authStore = useAuthStore()
  const company = authStore.activeSupplierCompanies.find((c) => c.id === companyId)
  return company?.capabilities?.includes('templates') ?? false
}

function hasSupplierRepairsCapability(companyId: string): boolean {
  const authStore = useAuthStore()
  const company = authStore.activeSupplierCompanies.find((c) => c.id === companyId)
  return company?.capabilities?.includes('repairs') ?? false
}

function devicesWarehouseRoleOk(departmentId: string): boolean {
  const authStore = useAuthStore()
  const dept = authStore.departments.find((d) => d.department_id === departmentId)
  return canAccessDevicesWarehouse(dept?.role)
}

function devicesModeHostGuard(
  to: RouteLocationNormalized,
  _from: RouteLocationNormalized,
  next: NavigationGuardNext,
) {
  if (!to.meta.devicesMode) {
    return next()
  }
  if (!isDevicesHost()) {
    const deptId = String(to.params.departmentId || '')
    const activityId = String(to.params.activityId || '')
    if (activityId && deptId) {
      return next({
        name: 'ActivityDetailTab',
        params: { departmentId: deptId, activityId, tab: 'packs' },
        replace: true,
      })
    }
    if (deptId) {
      if (to.name === 'Dashboard') {
        return next()
      }
      return next({ name: 'DepartmentEntry', params: { departmentId: deptId }, replace: true })
    }
    return next({ path: '/', replace: true })
  }
  const deptId = String(to.params.departmentId || '')
  if (deptId && !devicesWarehouseRoleOk(deptId)) {
    // Ohne Lagerrolle: Meldung auf der Entsperr-Seite statt Umleitung (sonst Schleife auf devices.).
    return next({ name: 'DevicesUnlock', query: { noAccess: '1' }, replace: true })
  }
  return next()
}

function devicesOnlyGuard(_to: RouteLocationNormalized, _from: RouteLocationNormalized, next: NavigationGuardNext) {
  return isDevicesHost() ? next() : next({ path: '/', replace: true })
}

/**
 * Kinder der Einstellungs-Oberfläche (`SettingsView`). Dieselben Komponenten werden unter
 * `/:departmentId/dep/settings/…` (prefix '') und `/:departmentId/ga/settings/…` (prefix 'Ga') eingehängt.
 */
function buildSettingsChildren(prefix: string): RouteRecordRaw[] {
  return [
    {
      path: '',
      redirect: { name: prefix + 'SettingsMyDepartment' },
    },
    {
      path: 'module',
      name: prefix + 'SettingsModule',
      component: () => import('@/views/settings/ModuleSettingsView.vue'),
      meta: {
        ...routeHead('settingsModule'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'zeit',
      name: prefix + 'SettingsZeit',
      component: () => import('@/views/settings/GeneralSettingsView.vue'),
      meta: {
        ...routeHead('settingsTime'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'categories',
      name: prefix + 'SettingsCategories',
      component: () => import('@/views/settings/CategoriesSettingsView.vue'),
      meta: {
        ...routeHead('settingsCategories'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'my-department',
      name: prefix + 'SettingsMyDepartment',
      component: () => import('@/views/settings/MyDepartmentSettingsView.vue'),
      meta: {
        ...routeHead('settingsMyDepartment'),
      }
    },
    {
      path: 'my-department/join-code',
      name: prefix + 'SettingsMyDepartmentJoinCode',
      component: () => import('@/views/settings/MyDepartmentJoinCodeView.vue'),
      meta: {
        ...routeHead('settingsJoinCode'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'my-department/fixed-dates',
      name: prefix + 'SettingsMyDepartmentFixedDates',
      component: () => import('@/views/settings/MyDepartmentFixedDatesView.vue'),
      meta: {
        ...routeHead('settingsFixedDates'),
        requirePermission: DP.CALENDAR_MANAGE,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'print',
      name: prefix + 'SettingsPrint',
      component: () => import('@/views/settings/PrintSettingsView.vue'),
      meta: {
        ...routeHead('settingsPrint'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'user-karten',
      name: prefix + 'SettingsGrossanlassUserKarten',
      component: () => import('@/views/grossanlass/GrossanlassUserKartenView.vue'),
      meta: {
        requiresGrossanlassDepartment: true,
        requirePermission: GP.OVERVIEW_VIEW,
        ...routeHead('grossanlassUserKarten'),
      }
    },
    {
      path: 'my-department/display-screens',
      name: prefix + 'SettingsMyDepartmentDisplayScreens',
      component: () => import('@/views/settings/MyDepartmentDisplayScreensView.vue'),
      meta: {
        ...routeHead('settingsDisplayScreens'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'my-department/warehouse-devices',
      name: prefix + 'SettingsMyDepartmentWarehouseDevices',
      component: () => import('@/views/settings/MyDepartmentWarehouseDevicesView.vue'),
      meta: {
        ...routeHead('settingsDisplayScreens'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      // Layout-Editor eines Department-Bildschirms (derselbe Editor wie im Grossanlass, nur Department-Bausteine).
      path: 'my-department/display-screens/:screenId/layout',
      name: prefix + 'SettingsDisplayLayoutEditor',
      component: () => import('@/views/settings/DisplayLayoutEditorView.vue'),
      meta: {
        studio: true,
        ...routeHead('displayLayoutEditor'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'my-department/storage-locations',
      name: prefix + 'SettingsMyDepartmentStorageLocations',
      component: () => import('@/views/settings/MyDepartmentAddressSettingsView.vue'),
      meta: {
        ...routeHead('settingsStorageLocations'),
        addressKind: 'storage',
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'my-department/billing-address',
      name: prefix + 'SettingsMyDepartmentBillingAddress',
      component: () => import('@/views/settings/MyDepartmentAddressSettingsView.vue'),
      meta: {
        ...routeHead('settingsBillingAddress'),
        addressKind: 'billing',
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'my-department/public-material-page',
      name: prefix + 'SettingsMyDepartmentPublicMaterialPage',
      component: () => import('@/views/settings/MyDepartmentPublicMaterialPageView.vue'),
      meta: {
        ...routeHead('settingsPublicMaterialPage'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'addons',
      name: prefix + 'SettingsAddons',
      component: () => import('@/views/settings/AddonsSettingsView.vue'),
      meta: {
        ...routeHead('settingsAddons'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'users',
      name: prefix + 'SettingsUsers',
      component: () => import('@/views/settings/UsersSettingsView.vue'),
      meta: {
        ...routeHead('settingsUsers'),
        denyDepartmentRoles: ['u', 'user'],
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'groups',
      name: prefix + 'SettingsGroups',
      component: () => import('@/views/settings/GroupsSettingsView.vue'),
      meta: {
        ...routeHead('settingsGroups'),
      }
    },
    {
      path: 'storage',
      name: prefix + 'SettingsStorage',
      component: () => import('@/views/settings/StorageSettingsView.vue'),
      meta: {
        ...routeHead('settingsStorage'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'log',
      name: prefix + 'SettingsLog',
      component: () => import('@/views/settings/DepartmentLogView.vue'),
      meta: { ...routeHead('settingsLog'), requirePermission: DP.DEPARTMENT_MANAGE },
    },
    {
      path: 'media',
      name: prefix + 'SettingsMedia',
      component: () => import('@/views/settings/MediaLibraryView.vue'),
      meta: {
        ...routeHead('settingsMedia'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'templates',
      name: prefix + 'SettingsTemplates',
      component: () => import('@/views/settings/TemplatesSettingsView.vue'),
      meta: {
        ...routeHead('settingsTemplates'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
    {
      path: 'material-import',
      name: prefix + 'SettingsMaterialImport',
      component: () => import('@/views/settings/MaterialImportSettingsView.vue'),
      meta: {
        ...routeHead('settingsMaterialImport'),
        denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
        denyRedirectTo: { name: prefix + 'SettingsMyDepartment' },
      }
    },
  ]
}

const routes: RouteRecordRaw[] = [
  {
    // Entwicklungsansicht: offizielle Infoscreen-Vorlage mit dem echten Renderer (Grundlage der Vorschaubilder).
    path: '/dev/display-template/:templateId',
    name: 'DevDisplayTemplate',
    component: () => import('@/views/dev/DisplayTemplateRenderView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('displayLayoutEditor'),
    },
  },
  {
    // Shop mit dem schlanken Kopf der QR-Seiten (Logo, Login bzw. Benutzer-Chip).
    path: '/shop',
    component: () => import('@/components/layout/ShopSiteLayout.vue'),
    meta: { requiresAuth: false },
    children: [
      {
        // Warenkorb und Checkout für alle Anbieter; `?department=` wählt das Department (Links aus der App).
        path: 'cart',
        name: 'ShopCart',
        component: () => import('@/views/public/ShopCartView.vue'),
        meta: {
          requiresAuth: false,
          ...routeHead('shopCart'),
        },
      },
      {
        // Bestellungen eines Departments bei allen Anbietern; `?order=` zeigt eine bestimmte (Mails, Nachrichten, QR-Dialog).
        path: 'orders',
        name: 'ShopOrders',
        component: () => import('@/views/public/ShopOrdersView.vue'),
        meta: {
          requiresAuth: false,
          ...routeHead('shopOrders'),
        },
      },
      {
        // Öffentlicher Weiterverkaufs-Shop eines Anlasses (shop.ematchef.ch/shop/{Anlass}).
        path: ':departmentId',
        name: 'ShopPublic',
        component: () => import('@/views/public/ShopView.vue'),
        meta: {
          requiresAuth: false,
          ...routeHead('shopPublic'),
        },
      },
      {
        // Startseite des Shop-Hosts: offene Weiterverkäufe, angemeldet (mw/dc) auch Etiketten und Lieferanten.
        path: '',
        name: 'ShopHome',
        component: () => import('@/views/public/ShopHomeView.vue'),
        meta: {
          requiresAuth: false,
          ...routeHead('shopHome'),
        },
      },
      {
        // Angebot im Weiterverkaufs-Shop: shop.ematchef.ch/shop/{shop-name}/{angebotsname}-{public-code}; massgebend ist allein der Code.
        path: ':shopName/:offerSlug',
        name: 'ShopOfferPublic',
        component: () => import('@/views/public/ShopOfferView.vue'),
        meta: {
          requiresAuth: false,
          ...routeHead('shopPublic'),
        },
      },
    ],
  },
  {
    // Einmalzugang für Helfer ohne Login (Link per Mail, 24 Stunden).
    path: '/helfer/:token',
    name: 'HelperAccessPublic',
    component: () => import('@/views/public/HelperAccessView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('helperAccess'),
    },
  },
  {
    path: '/qr-demo/material',
    name: 'QrMaterialDemo',
    component: () => import('@/views/public/QrMaterialDemoView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('qrMaterialDemo'),
    },
  },
  {
    path: '/qr-demo/material/:offerId',
    name: 'QrMaterialDemoDetail',
    component: () => import('@/views/public/QrMaterialDemoView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('qrMaterialDemo'),
    },
  },
  {
    path: QR_CODE_ROUTE_PATTERN,
    name: 'QrResolve',
    component: () => import('@/views/public/QrResolveView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('publicLookup', 'publicLookup'),
    },
  },
  {
    path: '/display',
    name: 'PublicDisplayEntry',
    component: () => import('@/views/DisplayEntryView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('displayEntry', 'displayEntry'),
    },
  },
  {
    // Startseite von display.ematchef.ch (Host-Guard leitet "/" hierher): TV zeigt den Kopplungs-QR.
    path: '/display/connect',
    name: 'DisplayHome',
    component: () => import('@/views/DisplayHomeView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('displayEntry', 'displayEntry'),
    },
  },
  {
    // Anzeige eines gekoppelten Geräts (Credential-Cookie): Autostart, Warteseite, Offline-Betrieb.
    path: '/display/device',
    name: 'DisplayDevice',
    component: () => import('@/views/DepartmentDisplayView.vue'),
    meta: {
      requiresAuth: false,
      displayDevice: true,
      ...routeHead('departmentDisplay', 'departmentDisplay'),
    },
  },
  {
    // Smartphone: QR-Kopplung bestätigen (normale App-Anmeldung). Bewusst nicht unter /display/…,
    // dort gilt der Kiosk-Modus ohne User-Session.
    path: '/connect-display/:token',
    name: 'DisplayPairConfirm',
    component: () => import('@/views/DisplayPairConfirmView.vue'),
    meta: {
      requiresAuth: true,
      ...routeHead('displayEntry', 'displayEntry'),
    },
  },
  {
    // App: Kopplung eines Lager-Geräts (devices.) freigeben; Gerät wird an ein Department gebunden.
    path: '/connect-device/:token',
    name: 'DevicesPairConfirm',
    component: () => import('@/views/devices/DevicesPairConfirmView.vue'),
    meta: {
      requiresAuth: true,
      ...routeHead('devicesHome', 'devicesHome'),
    },
  },
  {
    // devices.: Gerät koppeln (ohne Login).
    path: '/pair',
    name: 'DevicesPair',
    component: () => import('@/views/devices/DevicesPairView.vue'),
    meta: { devicesGate: true, ...routeHead('devicesHome', 'devicesHome') },
    beforeEnter: devicesOnlyGuard,
  },
  {
    // devices.: Person wählen + PIN (ersetzt dort das Passwort-Login).
    path: '/unlock',
    name: 'DevicesUnlock',
    component: () => import('@/views/devices/DevicesUnlockView.vue'),
    meta: { devicesGate: true, ...routeHead('devicesHome', 'devicesHome') },
    beforeEnter: devicesOnlyGuard,
  },
  {
    // Vorschau für Verwalter: gleiche Anzeige-Engine, Daten über User-Berechtigung, keine Display-Sitzung.
    path: '/display-preview/:departmentId/:screenId',
    name: 'DisplayPreview',
    component: () => import('@/views/DepartmentDisplayView.vue'),
    meta: {
      requiresAuth: true,
      displayPreview: true,
      ...routeHead('departmentDisplay', 'departmentDisplay'),
    },
  },
  {
    path: '/display/:publicId',
    name: 'PublicDepartmentDisplay',
    component: () => import('@/views/DepartmentDisplayView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('departmentDisplay', 'departmentDisplay'),
    },
  },
  {
    path: '/',
    component: () => import('@/components/layout/PublicSiteLayout.vue'),
    meta: { requiresAuth: false },
    children: [
      {
        path: '',
        name: 'LandingHome',
        component: () => import('@/views/public/LandingHomeView.vue'),
        meta: {
          publicMarketing: true,
          requiresAuth: false,
          ...routeHead('landingHome', 'landingHome'),
        }
      },
      {
        path: 'blog',
        name: 'Blog',
        component: () => import('@/views/public/BlogView.vue'),
        meta: {
          publicMarketing: true,
          requiresAuth: false,
          ...routeHead('blog', 'blog'),
        }
      },
      {
        path: 'blog/:slug',
        name: 'BlogPost',
        component: () => import('@/views/public/BlogView.vue'),
        meta: {
          publicMarketing: true,
          requiresAuth: false,
          ...routeHead('blog', 'blog'),
        }
      },
      {
        path: 'faq',
        name: 'Faq',
        component: () => import('@/views/public/FaqView.vue'),
        meta: {
          publicMarketing: true,
          requiresAuth: false,
          ...routeHead('faq', 'faq'),
        }
      },
      {
        path: 'tos',
        name: 'Tos',
        component: () => import('@/views/public/TosView.vue'),
        meta: {
          publicMarketing: true,
          requiresAuth: false,
          ...routeHead('tos', 'tos'),
        }
      },
      {
        path: 'impressum',
        name: 'Impressum',
        component: () => import('@/views/public/ImpressumView.vue'),
        meta: {
          publicMarketing: true,
          requiresAuth: false,
          ...routeHead('impressum', 'impressum'),
        }
      },
      {
        path: 'datenschutz',
        redirect: () => ({ path: '/tos', hash: '#datenschutz' }),
      },
    ],
  },
  {
    path: '/login',
    name: 'Login',
    component: () => import('@/views/LoginView.vue'),
    beforeEnter: (to) => legacyAuthQueryRedirect(to),
    meta: {
      requiresAuth: false,
      publicMarketing: true,
      ...routeHead('login', 'login'),
    }
  },
  // Global auth entry points: same LoginView, no department in the URL.
  {
    path: '/register',
    name: 'Register',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false, publicMarketing: true, ...routeHead('login', 'login') },
  },
  {
    path: '/forgot-password',
    name: 'ForgotPassword',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false, publicMarketing: true, ...routeHead('login', 'login') },
  },
  {
    path: '/reset-password',
    name: 'ResetPassword',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false, publicMarketing: true, ...routeHead('login', 'login') },
  },
  {
    path: '/sandbox',
    redirect: () => {
      const authStore = useAuthStore()
      const id =
        authStore.activeDepartmentId ||
        authStore.departments.find((d) => d.is_primary)?.department_id ||
        authStore.departments[0]?.department_id
      if (id) {
        return { name: 'DevUiPlayground', params: { departmentId: id } }
      }
      return { path: '/login', query: { redirect: '/sandbox' } }
    },
  },
  {
    // «Bearbeiten» auf den Doku-Seiten von docs.ematchef.ch (`<gruppe>-<seite>`), wie unten ohne Department in der URL.
    path: '/hilfe-bearbeiten/seiten/:page?',
    redirect: (to) => {
      const auth = useAuthStore()
      const departmentId = auth.activeDepartmentId || auth.departments[0]?.department_id
      if (!auth.isLoggedIn || !departmentId) return { path: '/login', query: { redirect: to.fullPath } }
      return { name: 'HelpDocsPageEditor', params: { departmentId, page: to.params.page } }
    },
  },
  {
    // Einstieg von docs.ematchef.ch («Bearbeiten»): ohne Department in der URL, führt in den Editor des aktiven Departments.
    path: '/hilfe-bearbeiten/:area(department|grossanlass)/:topic',
    redirect: (to) => {
      const auth = useAuthStore()
      const departmentId = auth.activeDepartmentId || auth.departments[0]?.department_id
      if (!auth.isLoggedIn || !departmentId) return { path: '/login', query: { redirect: to.fullPath } }
      return { name: 'HelpTextEditor', params: { departmentId, area: to.params.area, topic: to.params.topic } }
    },
  },
  {
    path: '/etikettenservice',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true, requiresLabelService: true },
    children: [
      {
        path: '',
        name: 'LabelService',
        component: () => import('@/views/LabelServiceView.vue'),
        meta: routeHead('labelService'),
      },
    ],
  },
  {
    path: '/site-inhalt',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true, requiresSiteEditor: true },
    children: [
      {
        path: '',
        component: () => import('@/views/site/WebsiteContentLayout.vue'),
        children: [
          {
            path: '',
            redirect: { name: 'SitePageEditor', params: { slug: 'landing' } },
          },
          {
            path: 'allgemein',
            redirect: { name: 'SiteGeneralEditor', params: { tab: 'faq' } },
          },
          {
            path: 'allgemein/:tab',
            name: 'SiteGeneralEditor',
            component: () => import('@/views/site/SiteGeneralEditorView.vue'),
            meta: {
              requiresSiteEditor: true,
              ...routeHead('siteGeneralEditor'),
            },
          },
          {
            path: 'faq',
            redirect: { name: 'SiteGeneralEditor', params: { tab: 'faq' } },
          },
          {
            path: 'tos',
            redirect: { name: 'SiteGeneralEditor', params: { tab: 'tos' } },
          },
          {
            path: 'impressum',
            redirect: { name: 'SiteGeneralEditor', params: { tab: 'impressum' } },
          },
          {
            path: ':slug',
            name: 'SitePageEditor',
            component: () => import('@/views/site/SitePageEditorView.vue'),
            meta: {
              requiresSiteEditor: true,
              ...routeHead('sitePageEditor'),
            }
          },
        ],
      },
    ],
  },
  {
    path: '/verify',
    name: 'VerifyEmail',
    component: () => import('@/views/VerifyEmailView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('verifyEmail'),
    }
  },
  {
    // «Das war ich nicht» aus einer Sicherheitsmail (signierter Link, 7 Tage gültig).
    path: '/sicherheit/das-war-ich-nicht',
    name: 'SecurityAlertReport',
    component: () => import('@/views/SecurityAlertReportView.vue'),
    meta: {
      requiresAuth: false,
      ...routeHead('securityAlert'),
    }
  },
  {
    path: '/pending-assignment',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'PendingAssignment',
        component: () => import('@/views/PendingAssignmentView.vue'),
        meta: {
          ...routeHead('pendingAssignment'),
        }
      }
    ]
  },
  /** Superadmin ohne Department: Home ohne Verwaltungs-Subnavigation (nicht /admin-dashboard/verwaltung/…) */
  {
    path: '/dashboard',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'SuperadminHomeDashboard',
        component: () => import('@/views/DashboardView.vue'),
        meta: {
          ...routeHead('dashboard'),
        }
      }
    ]
  },
  {
    path: '/admin-dashboard',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true, requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'] },
    children: [
      {
        path: 'verwaltung',
        alias: '',
        component: () => import('@/views/VerwaltungView.vue'),
        children: [
          {
            path: '',
            redirect: (to) => {
              const authStore = useAuthStore()
              return resolveVerwaltungLandingPath(authStore, { isAdminDashboard: true })
            },
          },
          {
            path: 'global-addresses',
            name: 'AdminGlobalAddresses',
            component: () => import('@/views/GlobalAddressesView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('globalAddresses'),
            }
          },
          {
            path: 'supplier-global-review',
            name: 'AdminSupplierGlobalReview',
            component: () => import('@/views/SupplierGlobalReviewView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('supplierGlobalReview'),
            }
          },
          {
            path: 'js-leihkatalog',
            name: 'AdminJsLeihkatalog',
            component: () => import('@/views/JsLeihkatalogAdminView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('jsLeihkatalog'),
            }
          },
          {
            path: 'supplier-companies',
            name: 'AdminSupplierCompanies',
            component: () => import('@/views/SupplierCompaniesAdminView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('supplierCompaniesAdmin'),
            }
          },
          {
            path: 'public-code-blocks',
            name: 'AdminPublicCodeBlocks',
            component: () => import('@/views/PublicCodeBlocksAdminView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('publicCodeBlocks'),
            }
          },
          {
            path: 'print-catalog',
            name: 'AdminPrintCatalog',
            component: () => import('@/views/PrintCatalogAdminView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('printCatalogAdmin'),
            }
          },
          {
            path: 'dashboard',
            name: 'AdminDashboard',
            component: () => import('@/views/DashboardView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('dashboard'),
            }
          },
          {
            path: 'support-requests',
            name: 'AdminSupportRequests',
            component: () => import('@/views/SupportRequestsView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('supportRequests'),
            }
          },
          {
            path: 'jobs',
            name: 'AdminJobs',
            component: () => import('@/views/JobsView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('systemJobs'),
            }
          },
          {
            path: 'integrations',
            name: 'AdminIntegrations',
            component: () => import('@/views/settings/IntegrationsSettingsView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('integrations'),
            }
          },
          {
            path: 'security-monitoring',
            name: 'AdminSecurityMonitoring',
            component: () => import('@/views/settings/SecurityMonitoringView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('securityMonitoring'),
            }
          },
          {
            path: 'security-monitoring/alerts',
            name: 'AdminSecurityMonitoringAlerts',
            component: () => import('@/views/settings/SecurityMonitoringView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('securityMonitoring'),
            }
          },
          {
            path: 'security-monitoring/settings',
            name: 'AdminSecurityMonitoringSettings',
            component: () => import('@/views/settings/SecurityMonitoringView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('securityMonitoring'),
            }
          },
          {
            path: 'system-monitoring/:tab?',
            name: 'AdminSystemMonitoring',
            component: () => import('@/views/settings/SystemMonitoringView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('systemMonitoring'),
            }
          },
          {
            path: 'organisations',
            name: 'AdminSettingsOrganisations',
            component: () => import('@/views/settings/OrganisationsSettingsView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('organisations'),
            }
          },
          {
            path: 'departments',
            name: 'AdminSettingsDepartments',
            component: () => import('@/views/settings/DepartmentsSettingsView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('departments'),
            }
          },
          {
            path: 'users',
            name: 'AdminSettingsUsers',
            component: () => import('@/views/settings/AdminUsersSettingsView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('usersAdmin'),
            }
          },
          {
            path: 'global-admin-roles',
            redirect: (to) => ({
              path: '/admin-dashboard/verwaltung/users',
              query: { ...to.query, focus: to.query.focus ?? 'verwaltung' },
            }),
          },
          {
            path: 'user-org-overview',
            name: 'AdminUserOrgOverview',
            component: () => import('@/views/settings/UserOrgOverviewView.vue'),
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('userOrgOverview'),
            }
          },
          {
            path: 'mail-templates',
            redirect: (to) => ({ path: to.path.replace(/\/mail-templates\/?$/, '/mail/versand') }),
          },
          {
            path: 'mail',
            component: () => import('@/views/mail/MailVerwaltungLayout.vue'),
            redirect: { name: 'AdminMailVersand' },
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('mailRoot'),
            },
            children: [
              {
                path: 'versand',
                name: 'AdminMailVersand',
                component: () => import('@/views/settings/MailTemplatesSettingsView.vue'),
                meta: {
                  requiredRoles: ['superadmin'],
                  ...routeHead('mailTemplates'),
                },
              },
              {
                path: 'einstellungen',
                name: 'AdminMailEinstellungen',
                component: () => import('@/views/mail/MailOutboundSettingsView.vue'),
                meta: {
                  requiredRoles: ['superadmin'],
                  ...routeHead('mailSettings'),
                },
              },
              {
                path: 'log',
                name: 'AdminMailLog',
                component: () => import('@/views/mail/MailSendLogView.vue'),
                meta: {
                  requiredRoles: ['superadmin'],
                  ...routeHead('mailLog'),
                },
              },
            ],
          },
          {
            path: 'permissions',
            name: 'AdminVerwaltungPermissions',
            component: () => import('@/views/settings/PermissionsSettingsView.vue'),
            meta: {
              requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
              ...routeHead('permissions'),
            }
          },
          {
            path: 'templates',
            name: 'AdminGlobalTemplates',
            component: () => import('@/views/settings/TemplatesSettingsView.vue'),
            props: { mode: 'global-admin' },
            meta: {
              requiredRoles: ['superadmin'],
              ...routeHead('globalMaterialTemplates'),
            }
          }
        ]
      }
    ]
  },
  {
    path: '/supplier/:companyId',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        redirect: (to) => ({
          name: 'SupplierDashboard',
          params: { companyId: to.params.companyId },
        }),
      },
      {
        path: 'dashboard',
        name: 'SupplierDashboard',
        component: () => import('@/views/supplier/SupplierDashboardView.vue'),
        meta: {
          requiresSupplierAccess: true,
          ...routeHead('supplierDashboard'),
        },
      },
      {
        path: 'profile',
        name: 'SupplierProfile',
        component: () => import('@/views/supplier/SupplierProfileView.vue'),
        meta: {
          requiresSupplierAccess: true,
          ...routeHead('supplierProfile'),
        },
      },
      {
        path: 'team',
        name: 'SupplierTeam',
        component: () => import('@/views/supplier/SupplierTeamView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierAdmin: true,
          ...routeHead('supplierTeam'),
        },
      },
      {
        path: 'catalog',
        name: 'SupplierCatalog',
        component: () => import('@/views/supplier/SupplierCatalogView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierCatalog: true,
          ...routeHead('supplierCatalog'),
        },
      },
      {
        path: 'orders',
        name: 'SupplierOrders',
        component: () => import('@/views/supplier/SupplierOrdersView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierCatalog: true,
          ...routeHead('supplierOrders'),
        },
      },
      {
        path: 'deliveries',
        name: 'SupplierDeliveries',
        component: () => import('@/views/supplier/SupplierDeliveriesView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierDelivery: true,
          ...routeHead('supplierDeliveries'),
        },
      },
      {
        path: 'templates',
        name: 'SupplierTemplates',
        component: () => import('@/views/supplier/SupplierTemplatesView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierTemplates: true,
          ...routeHead('supplierTemplates'),
        },
      },
      {
        path: 'repairs',
        name: 'SupplierRepairs',
        component: () => import('@/views/supplier/SupplierRepairsView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierRepairs: true,
          ...routeHead('supplierRepairs'),
        },
      },
      {
        path: 'repair-orders',
        name: 'SupplierRepairOrders',
        component: () => import('@/views/supplier/SupplierRepairOrdersView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierRepairs: true,
          ...routeHead('supplierRepairOrders'),
        },
      },
      {
        path: 'repair-templates',
        name: 'SupplierRepairTemplates',
        component: () => import('@/views/supplier/SupplierRepairTemplatesView.vue'),
        meta: {
          requiresSupplierAccess: true,
          requiresSupplierRepairs: true,
          ...routeHead('supplierRepairTemplates'),
        },
      },
    ],
  },
  {
    // Globales Profil: unabhängig von Department und Grossanlass, nur Anmeldung nötig.
    // Steht vor '/:departmentId', damit «profile» nie als Department-ID gelesen wird.
    path: '/profile',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true, globalProfile: true },
    children: [
      {
        path: '',
        component: () => import('@/views/profile/ProfileLayout.vue'),
        meta: { globalProfile: true },
        children: [
          {
            path: '',
            name: 'Profile',
            component: () => import('@/views/profile/ProfileBasicsView.vue'),
            meta: { globalProfile: true, ...routeHead('profile') },
          },
          {
            path: 'login',
            name: 'ProfileLogin',
            component: () => import('@/views/profile/ProfileLoginView.vue'),
            meta: { globalProfile: true, ...routeHead('profileLogin') },
          },
          {
            path: 'devices',
            name: 'ProfileDevices',
            component: () => import('@/views/profile/ProfileDevicesView.vue'),
            meta: { globalProfile: true, ...routeHead('profileDevices') },
          },
          {
            path: 'activity',
            name: 'ProfileActivity',
            component: () => import('@/views/profile/ProfileActivityView.vue'),
            meta: { globalProfile: true, ...routeHead('profileActivity') },
          },
          // Frühere Tabs (Links, OAuth-Rückweg, 2FA-Hinweis): Ziel samt Query weiterleiten.
          { path: 'security', name: 'ProfileSecurity', redirect: (to) => ({ name: 'ProfileLogin', query: to.query, hash: to.hash }) },
          { path: 'emails', name: 'ProfileEmails', redirect: (to) => ({ name: 'ProfileLogin', query: to.query, hash: to.hash }) },
          { path: 'identities', name: 'ProfileIdentities', redirect: (to) => ({ name: 'ProfileLogin', query: to.query, hash: to.hash }) },
          {
            path: 'departments',
            name: 'ProfileDepartments',
            component: () => import('@/views/profile/ProfileDepartmentsView.vue'),
            meta: { globalProfile: true, ...routeHead('profileDepartments') },
          },
        ],
      },
    ],
  },
  {
    path: '/:departmentId/dep/pack/:activityId',
    name: 'DevicesPackSession',
    component: () => import('@/views/devices/DevicesPackSessionView.vue'),
    meta: {
      requiresAuth: true,
      devicesMode: true,
      ...routeHead('devicesPack', 'devicesPack'),
    },
    beforeEnter: devicesModeHostGuard,
  },
  {
    path: '/:departmentId',
    component: () => import('@/components/layout/AppLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'DepartmentEntry',
        component: () => import('@/views/DashboardView.vue'),
        // Echter Einstieg: wählt abhängig vom Department-Typ die kanonische Start-URL (GA oder Department).
        beforeEnter: async (to) => {
          const authStore = useAuthStore()
          const deptId = String(to.params.departmentId || '')
          if (!deptId) return true
          if (!authStore.isDepartmentGrossanlass(deptId)) {
            return { path: `/${deptId}/dep/dashboard`, query: to.query, hash: to.hash, replace: true }
          }
          const home = await gaResolveHomePath(
            deptId,
            authStore.currentDepartmentRole,
            authStore.userId,
          )
          return { path: home, query: to.query, hash: to.hash, replace: true }
        },
      },
      {
        path: 'ga',
        children: [
          {
            path: 'dashboard',
            name: 'GrossanlassDashboard',
            component: () => import('@/views/DashboardView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('dashboard'),
            },
          },
          {
            path: 'notifications',
            name: 'GrossanlassNotificationsCenter',
            component: () => import('@/views/NotificationsCenterView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('notificationsCenter'),
            },
          },
          {
            path: 'tasks',
            component: () => import('@/views/TasksShellView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('tasks'),
            },
            children: [
              {
                path: '',
                name: 'TasksGaMine',
                component: () => import('@/views/grossanlass/aufgaben/GrossanlassAufgabenMasterView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  ...routeHead('tasksGaMine'),
                },
              },
              {
                path: 'all',
                name: 'TasksGaMaster',
                component: () => import('@/views/grossanlass/aufgaben/GrossanlassAufgabenMasterView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  ...routeHead('tasksGaMaster'),
                },
              },
              { path: 'mine', redirect: (to) => ({ name: 'TasksGaMine', params: to.params }) },
            ],
          },
          {
            path: 'department-material',
            name: 'GrossanlassAbteilungsmat',
            component: () => import('@/views/grossanlass/GrossanlassAbteilungsmatView.vue'),
            meta: {
              ...routeHead('grossanlassAbteilungsmat'),
            },
          },
          {
            path: 'my-unit',
            name: 'GrossanlassMeinRessort',
            component: () => import('@/views/grossanlass/GrossanlassMeinRessortView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('grossanlassMeinRessort'),
            },
          },
          {
            path: 'my-assignments',
            name: 'GrossanlassMeineEinsaetze',
            component: () => import('@/views/grossanlass/GrossanlassMeineEinsaetzeView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.OWN_ASSIGNMENTS_VIEW,
              ...routeHead('grossanlassMeineEinsaetze'),
            },
          },
          {
            path: 'helper-job/:groupId',
            name: 'GrossanlassHelferauftragPrint',
            component: () => import('@/views/grossanlass/GrossanlassHelferauftragPrintView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('grossanlassHelferauftrag'),
            },
          },
          {
            path: 'planning/vehicles',
            name: 'GrossanlassFahrzeugWuensche',
            component: () => import('@/views/grossanlass/GrossanlassFahrzeugWuenscheView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              ...routeHead('grossanlassRoundDetail'),
            },
          },
          {
            path: 'planning/rounds/:roundId',
            name: 'GrossanlassRoundDetail',
            component: () => import('@/views/grossanlass/GrossanlassRoundDetailView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              ...routeHead('grossanlassRoundDetail'),
            },
          },
          {
            path: 'guest-preview',
            name: 'GrossanlassGastVorschau',
            component: () => import('@/views/grossanlass/GrossanlassGastVorschauView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.OVERVIEW_VIEW,
              ...routeHead('grossanlassGastVorschau'),
            },
          },
          {
            path: 'help/ga/:topic?',
            name: 'GrossanlassHilfe',
            component: () => import('@/views/grossanlass/GrossanlassHilfeView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('grossanlassHilfe'),
            },
          },
          {
            path: 'planning',
            component: () => import('@/views/grossanlass/GrossanlassPlanungView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              ...routeHead('grossanlassPlanung'),
            },
            children: [
              {
                path: '',
                name: 'GrossanlassPlanung',
                redirect: (to) => ({ path: `/${to.params.departmentId}/ga/planning/jobs` }),
              },
              {
                path: 'requests',
                name: 'GrossanlassPlanungWuensche',
                component: () => import('@/views/grossanlass/GrossanlassPlanungRoundsPane.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  planungTab: 'requests',
                  ...routeHead('grossanlassPlanungWuensche'),
                },
              },
              {
                path: 'jobs',
                name: 'GrossanlassPlanungAuftraege',
                component: () => import('@/views/grossanlass/auftraege/GrossanlassAuftraegeView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  planungTab: 'jobs',
                  ...routeHead('grossanlassPlanungAuftraege'),
                },
              },
              {
                path: 'transports',
                name: 'GrossanlassPlanungTransporte',
                component: () => import('@/views/grossanlass/GrossanlassFahrauftraegeView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  planungTab: 'transports',
                  ...routeHead('grossanlassPlanungTransporte'),
                },
              },
              {
                path: 'occupancy',
                name: 'GrossanlassPlanungBelegung',
                component: () => import('@/views/grossanlass/GrossanlassMaterialEinsaetzeView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  planungTab: 'occupancy',
                  ...routeHead('grossanlassPlanungBelegung'),
                },
              },
              {
                path: 'conflicts',
                name: 'GrossanlassPlanungKonflikte',
                component: () => import('@/views/grossanlass/GrossanlassMaterialKonflikteView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  planungTab: 'conflicts',
                  ...routeHead('grossanlassPlanungKonflikte'),
                },
              },
            ],
          },
          {
            path: 'activity-settings',
            component: () => import('@/views/grossanlass/GrossanlassEinstellungenView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('grossanlassEinstellungen'),
            },
            children: [
              {
                path: '',
                redirect: (to) => {
                  const authStore = useAuthStore()
                  const deptId = String(to.params.departmentId)
                  if (gaIsMailboxOnly(authStore.currentDepartmentRole)) {
                    return { path: `/${deptId}/ga/activity-settings/inquiry-email` }
                  }
                  return { name: 'GrossanlassPlanungStammdaten' }
                },
              },
              {
                path: 'general',
                name: 'GrossanlassPlanungStammdaten',
                component: () => import('@/views/grossanlass/GrossanlassPlanungStammdatenView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.STRUKTUR_MANAGE,
                  einstellungenTab: 'general',
                  ...routeHead('grossanlassPlanungStammdaten'),
                },
              },
              {
                path: 'units',
                name: 'GrossanlassRessorts',
                component: () => import('@/views/grossanlass/GrossanlassRessortsTab.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.STRUKTUR_MANAGE,
                  einstellungenTab: 'units',
                  ...routeHead('grossanlassRessorts'),
                },
              },
              {
                path: 'locations',
                name: 'GrossanlassEinstellungenStandorte',
                component: () => import('@/views/grossanlass/GrossanlassEinstellungenStandorteView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.STRUKTUR_MANAGE,
                  einstellungenTab: 'locations',
                  ...routeHead('grossanlassEinstellungenStandorte'),
                },
              },
              {
                path: 'categories',
                name: 'GrossanlassEinstellungenKategorien',
                component: () => import('@/views/grossanlass/GrossanlassEinstellungenKategorienView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.PROCUREMENT_MANAGE,
                  einstellungenTab: 'categories',
                  ...routeHead('grossanlassEinstellungenKategorien'),
                },
              },
              {
                path: 'inquiry-email',
                name: 'GrossanlassEinstellungenAnfragenEmail',
                component: () => import('@/views/grossanlass/GrossanlassEinstellungenAnfragenEmailView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MAIL_SETTINGS_VIEW,
                  einstellungenTab: 'inquiry-email',
                  ...routeHead('grossanlassEinstellungenAnfragenEmail'),
                },
              },
              {
                path: 'participants',
                name: 'GrossanlassPlanungStruktur',
                component: () => import('@/views/grossanlass/GrossanlassPlanungStrukturView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.STRUKTUR_MANAGE,
                  einstellungenTab: 'participants',
                  ...routeHead('grossanlassPlanungStruktur'),
                },
              },
              {
                path: 'approval',
                name: 'GrossanlassPlanungFreigabe',
                component: () => import('@/views/grossanlass/GrossanlassPlanungFreigabeView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.STRUKTUR_MANAGE,
                  einstellungenTab: 'approval',
                  ...routeHead('grossanlassPlanungFreigabe'),
                },
              },
              {
                path: 'users',
                name: 'GrossanlassEinstellungenBenutzer',
                component: () => import('@/views/grossanlass/GrossanlassEinstellungenBenutzerView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: DP.MEMBERS_MANAGE,
                  einstellungenTab: 'users',
                  ...routeHead('settingsUsers'),
                },
              },
            ],
          },
          {
            path: 'settings',
            component: () => import('@/views/SettingsView.vue'),
            meta: { requiresGrossanlassDepartment: true },
            children: buildSettingsChildren('Ga'),
          },
          {
            path: 'closure',
            name: 'GrossanlassAbschluss',
            component: () => import('@/views/grossanlass/GrossanlassAbschlussView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.CLOSURE_VIEW,
              ...routeHead('grossanlassAbschluss'),
            },
          },
          {
            path: 'costs',
            name: 'GrossanlassKosten',
            component: () => import('@/views/grossanlass/GrossanlassBeschaffungFinanzenView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: [GP.PROCUREMENT_MANAGE, GP.PROCUREMENT_DELEGATE],
              ...routeHead('grossanlassKosten'),
            },
          },
          {
            path: 'procurement',
            component: () => import('@/views/grossanlass/GrossanlassBeschaffungView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              ...routeHead('grossanlassBeschaffung'),
            },
            children: [
              {
                path: '',
                redirect: (to) => {
                  const authStore = useAuthStore()
                  const deptId = String(to.params.departmentId)
                  if (gaIsMailboxOnly(authStore.currentDepartmentRole)) {
                    return { path: `/${deptId}/ga/procurement/inquiries` }
                  }
                  return { name: 'GrossanlassBeschaffungBedarf' }
                },
              },
              {
                path: 'demand',
                name: 'GrossanlassBeschaffungBedarf',
                component: () => import('@/views/grossanlass/GrossanlassBeschaffungBedarfView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.PROCUREMENT_MANAGE,
                  beschaffungTab: 'demand',
                  ...routeHead('grossanlassBeschaffungBedarf'),
                },
              },
              {
                path: 'inquiries',
                name: 'GrossanlassBeschaffungAnfragen',
                component: () => import('@/views/grossanlass/GrossanlassBeschaffungAnfragenView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.COMPANY_CONTACTS_VIEW,
                  beschaffungTab: 'inquiries',
                  ...routeHead('grossanlassBeschaffungAnfragen'),
                },
              },
              {
                path: 'offers',
                name: 'GrossanlassBeschaffungOfferten',
                component: () => import('@/views/grossanlass/GrossanlassBeschaffungOffertenView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: [GP.PROCUREMENT_MANAGE, GP.PROCUREMENT_DELEGATE],
                  beschaffungTab: 'offers',
                  ...routeHead('grossanlassBeschaffungOfferten'),
                },
              },
              {
                path: 'commitments',
                name: 'GrossanlassBeschaffungZusagen',
                component: () => import('@/views/grossanlass/GrossanlassBeschaffungZusagenView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.PROCUREMENT_MANAGE,
                  beschaffungTab: 'commitments',
                  ...routeHead('grossanlassBeschaffungZusagen'),
                },
              },
              {
                path: 'orders',
                name: 'GrossanlassBeschaffungBestellungen',
                component: () => import('@/views/grossanlass/GrossanlassBeschaffungBestellungenView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.PROCUREMENT_MANAGE,
                  beschaffungTab: 'orders',
                  ...routeHead('grossanlassBeschaffungBestellungen'),
                },
              },
              {
                path: 'budget',
                name: 'GrossanlassBeschaffungBudget',
                // Budget und Finanzen gehören zu den Kosten, nicht in die Beschaffung.
                redirect: (to) => ({ path: `/${to.params.departmentId}/ga/costs` }),
              },
            ],
          },
          {
            path: 'vehicles',
            component: () => import('@/views/grossanlass/GrossanlassFahrzeugeShell.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              ...routeHead('grossanlassFahrzeuge'),
            },
            children: [
              {
                path: '',
                redirect: (to) => ({ path: `/${to.params.departmentId}/ga/vehicles/requests` }),
              },
              {
                path: 'requests',
                name: 'GrossanlassFahrzeugeWuensche',
                component: () => import('@/views/grossanlass/GrossanlassFahrzeugWuenscheView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  fahrzeugeTab: 'requests',
                  ...routeHead('grossanlassFahrzeuge'),
                },
              },
              {
                path: 'fleet',
                name: 'GrossanlassFahrzeugeFuhrpark',
                component: () => import('@/views/grossanlass/GrossanlassFahrzeugeView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  fahrzeugeTab: 'fleet',
                  ...routeHead('grossanlassFahrzeuge'),
                },
              },
              {
                path: 'items/:itemId',
                name: 'GrossanlassFahrzeugArtikel',
                component: () => import('@/views/grossanlass/GrossanlassMaterialsPreviewDetail.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  ...routeHead('grossanlassFahrzeuge'),
                },
              },
            ],
          },
          {
            path: 'material',
            component: () => import('@/views/grossanlass/GrossanlassMaterialView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              ...routeHead('grossanlassMaterial'),
            },
            children: [
              {
                path: '',
                redirect: (to) => ({
                  path: `/${to.params.departmentId}/ga/material/stock`,
                  query: to.query,
                }),
              },
              {
                path: 'stock',
                component: () => import('@/views/grossanlass/GrossanlassMaterialBestandView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialTab: 'stock',
                  ...routeHead('grossanlassMaterial'),
                },
                children: [
                  {
                    path: '',
                    name: 'GrossanlassMaterial',
                    component: () => import('@/views/grossanlass/GrossanlassMaterialBestandAllesView.vue'),
                    meta: {
                      requiresGrossanlassDepartment: true,
                      requirePermission: GP.MATERIAL_VIEW,
                      materialTab: 'stock',
                      bestandSubTab: 'alles',
                      ...routeHead('grossanlassMaterial'),
                    },
                  },
                  {
                    path: 'own',
                    name: 'GrossanlassMaterials',
                    component: () => import('@/views/grossanlass/GrossanlassMaterialsTab.vue'),
                    meta: {
                      requiresGrossanlassDepartment: true,
                      requirePermission: GP.MATERIAL_VIEW,
                      materialTab: 'stock',
                      materialsTab: 'eigen',
                      bestandSubTab: 'eigen',
                      ...routeHead('grossanlassMaterials'),
                    },
                  },
                  {
                    path: 'loaned',
                    name: 'GrossanlassMaterialsLeihweise',
                    component: () => import('@/views/grossanlass/GrossanlassMaterialsTab.vue'),
                    meta: {
                      requiresGrossanlassDepartment: true,
                      requirePermission: GP.MATERIAL_VIEW,
                      materialTab: 'stock',
                      materialsTab: 'leihweise',
                      bestandSubTab: 'leihweise',
                      ...routeHead('grossanlassMaterialsLeihweise'),
                    },
                  },
                  {
                    path: 'guests',
                    name: 'GrossanlassMaterialsGaeste',
                    component: () => import('@/views/grossanlass/GrossanlassMaterialsGaesteView.vue'),
                    meta: {
                      requiresGrossanlassDepartment: true,
                      requirePermission: GP.MATERIAL_VIEW,
                      materialTab: 'stock',
                      materialsTab: 'gaeste',
                      bestandSubTab: 'gaeste',
                      ...routeHead('grossanlassMaterialsGaeste'),
                    },
                  },
                  {
                    path: 'js',
                    name: 'GrossanlassMaterialsJs',
                    component: () => import('@/views/grossanlass/GrossanlassMaterialsJsView.vue'),
                    meta: {
                      requiresGrossanlassDepartment: true,
                      requirePermission: GP.MATERIAL_VIEW,
                      materialTab: 'stock',
                      materialsTab: 'js',
                      bestandSubTab: 'js',
                      ...routeHead('grossanlassMaterialsJs'),
                    },
                  },
                ],
              },
              {
                path: 'items/:itemId',
                name: 'GrossanlassMaterialsArtikel',
                component: () => import('@/views/grossanlass/GrossanlassMaterialsPreviewDetail.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialsTab: 'detail',
                  ...routeHead('grossanlassMaterialsArtikel'),
                },
              },
              {
                path: 'goods-receipt',
                name: 'GrossanlassMaterialWareneingang',
                component: () => import('@/views/grossanlass/GrossanlassMaterialWareneingangView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialTab: 'goods-receipt',
                  ...routeHead('grossanlassMaterialWareneingang'),
                },
              },
              {
                path: 'issue',
                name: 'GrossanlassMaterialAusgabe',
                component: () => import('@/views/grossanlass/GrossanlassMaterialAusgabeView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.AUSGABE_OPERATE,
                  materialTab: 'issue',
                  ...routeHead('grossanlassMaterialAusgabe'),
                },
              },
              {
                path: 'pack',
                name: 'GrossanlassMaterialPack',
                component: () => import('@/views/grossanlass/GrossanlassMaterialPackView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialTab: 'pack',
                  ...routeHead('grossanlassMaterialPack'),
                },
              },
              {
                path: 'resale',
                name: 'GrossanlassMaterialWeiterverkauf',
                component: () => import('@/views/grossanlass/weiterverkauf/GrossanlassMaterialWeiterverkaufView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialTab: 'resale',
                  ...routeHead('grossanlassMaterialWeiterverkauf'),
                },
              },
              {
                path: 'shop',
                name: 'GrossanlassMaterialShop',
                component: () => import('@/views/grossanlass/weiterverkauf/GrossanlassShopView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialTab: 'shop',
                  ...routeHead('grossanlassMaterialShop'),
                },
              },
              {
                path: 'teardown',
                name: 'GrossanlassMaterialRueckbau',
                component: () => import('@/views/grossanlass/GrossanlassMaterialRueckbauView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  requirePermission: GP.MATERIAL_VIEW,
                  materialTab: 'teardown',
                  ...routeHead('grossanlassMaterialRueckbau'),
                },
              },
            ],
          },
          {
            // Zentrale Infoscreen-Verwaltung (gleiche Komponente wie in den Department-Einstellungen).
            path: 'displays',
            name: 'GrossanlassDisplays',
            component: () => import('@/views/settings/MyDepartmentDisplayScreensView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              ...routeHead('grossanlassDisplays'),
            },
          },
          {
            // WYSIWYG-Editor für das Layout eines Infoscreens (Entwurf, Vorschau, Veröffentlichung).
            path: 'displays/:screenId/layout',
            name: 'GrossanlassDisplayLayoutEditor',
            component: () => import('@/views/settings/DisplayLayoutEditorView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.MATERIAL_VIEW,
              studio: true,
              ...routeHead('displayLayoutEditor'),
            },
          },
          {
            path: 'helper-pool',
            name: 'GrossanlassHelferpool',
            component: () => import('@/views/grossanlass/helferpool/GrossanlassHelferpoolView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.STAFFING_VIEW,
              ...routeHead('grossanlassHelferpool'),
            },
          },
          {
            path: 'logistics',
            component: () => import('@/views/grossanlass/GrossanlassLogistikView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.OVERVIEW_VIEW,
              denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
              ...routeHead('grossanlassLogistik'),
            },
            children: [
              {
                path: '',
                name: 'GrossanlassLogistik',
                redirect: (to) => ({ path: `/${to.params.departmentId}/ga/logistics/dispatch` }),
              },
              {
                path: 'dispatch',
                name: 'GrossanlassLogistikDisposition',
                component: () => import('@/views/grossanlass/logistik/GrossanlassDispositionView.vue'),
                meta: {
                  requiresGrossanlassDepartment: true,
                  ...routeHead('grossanlassLogistikDisposition'),
                },
              },
            ],
          },
          {
            path: 'workshop',
            name: 'GrossanlassWerkstatt',
            component: () => import('@/views/grossanlass/GrossanlassWerkstattView.vue'),
            meta: {
              requiresGrossanlassDepartment: true,
              requirePermission: GP.OVERVIEW_VIEW,
              denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
              ...routeHead('grossanlassWerkstatt'),
            },
          },
        ],
      },
      {
        path: 'dep',
        children: [
          {
            path: 'dashboard',
            name: 'Dashboard',
            component: () => import('@/views/DashboardView.vue'),
            meta: {
              ...routeHead('dashboard'),
            },
          },
          {
            path: 'verwaltung',
            component: () => import('@/views/VerwaltungView.vue'),
            children: [
              {
                path: '',
                redirect: (to) => {
                  const authStore = useAuthStore()
                  const departmentId = to.params.departmentId as string | undefined
                  return resolveVerwaltungLandingPath(authStore, { departmentId })
                },
              },
              {
                path: 'global-addresses',
                name: 'DepartmentGlobalAddresses',
                component: () => import('@/views/GlobalAddressesView.vue'),
                meta: {
                  requiredRoles: ['superadmin'],
                  ...routeHead('globalAddresses'),
                }
              },
              {
                path: 'jobs',
                name: 'Jobs',
                component: () => import('@/views/JobsView.vue'),
                meta: {
                  requiredRoles: ['superadmin'],
                  ...routeHead('systemJobs'),
                }
              },
              {
                path: 'support-requests',
                name: 'SupportRequests',
                component: () => import('@/views/SupportRequestsView.vue'),
                meta: {
                  requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
                  ...routeHead('supportRequests'),
                }
              },
              {
                path: 'organisations',
                name: 'DepartmentVerwaltungOrganisations',
                component: () => import('@/views/settings/OrganisationsSettingsView.vue'),
                meta: {
                  requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
                  ...routeHead('organisations'),
                }
              },
              {
                path: 'departments',
                name: 'DepartmentVerwaltungDepartments',
                component: () => import('@/views/settings/DepartmentsSettingsView.vue'),
                meta: {
                  requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
                  ...routeHead('departments'),
                }
              },
              {
                path: 'mail-templates',
                redirect: (to) => ({ path: to.path.replace(/\/mail-templates\/?$/, '/mail/versand') }),
              },
              {
                path: 'mail',
                component: () => import('@/views/mail/MailVerwaltungLayout.vue'),
                redirect: { name: 'DepartmentMailVersand' },
                meta: {
                  requiredRoles: ['superadmin'],
                  ...routeHead('mailRoot'),
                },
                children: [
                  {
                    path: 'versand',
                    name: 'DepartmentMailVersand',
                    component: () => import('@/views/settings/MailTemplatesSettingsView.vue'),
                    meta: {
                      requiredRoles: ['superadmin'],
                      ...routeHead('mailTemplates'),
                    },
                  },
                  {
                    path: 'einstellungen',
                    name: 'DepartmentMailEinstellungen',
                    component: () => import('@/views/mail/MailOutboundSettingsView.vue'),
                    meta: {
                      requiredRoles: ['superadmin'],
                      ...routeHead('mailSettings'),
                    },
                  },
                  {
                    path: 'log',
                    name: 'DepartmentMailLog',
                    component: () => import('@/views/mail/MailSendLogView.vue'),
                    meta: {
                      requiredRoles: ['superadmin'],
                      ...routeHead('mailLog'),
                    },
                  },
                ],
              },
              {
                path: 'permissions',
                name: 'DepartmentVerwaltungPermissions',
                component: () => import('@/views/settings/PermissionsSettingsView.vue'),
                meta: {
                  requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
                  ...routeHead('permissions'),
                }
              },
              {
                path: 'supplier-global-review',
                redirect: '/admin-dashboard/verwaltung/supplier-global-review',
              },
              {
                path: 'js-leihkatalog',
                redirect: '/admin-dashboard/verwaltung/js-leihkatalog',
              },
              {
                path: 'print-catalog',
                name: 'DepartmentPrintCatalog',
                component: () => import('@/views/PrintCatalogAdminView.vue'),
                meta: {
                  requiredRoles: ['superadmin', 'organisationschef', 'suborgchef'],
                  ...routeHead('printCatalogAdmin'),
                }
              },
            ]
          },
          {
            path: 'activities',
            name: 'Activities',
            component: () => import('@/views/ActivitiesView.vue'),
            meta: {
              ...routeHead('activities'),
            },
            children: [
              {
                path: ':activityId/packlist',
                redirect: (to) => ({
                  name: 'ActivityDetailTab',
                  params: {
                    departmentId: to.params.departmentId,
                    activityId: to.params.activityId,
                    tab: 'packs',
                  },
                }),
              },
              {
                path: ':activityId/pack-journey/:step?',
                name: 'ActivityPackJourney',
                component: () => import('@/views/ActivityPackJourneyView.vue'),
                meta: {
                  ...routeHead('activityPackJourney'),
                },
              },
              {
                path: ':activityId',
                name: 'ActivityDetail',
                component: () => import('@/views/ActivitiesView.vue'),
                meta: {
                  ...routeHead('activityDetail'),
                }
              },
              {
                path: ':activityId/:tab',
                name: 'ActivityDetailTab',
                component: () => import('@/views/ActivitiesView.vue'),
                meta: {
                  ...routeHead('activityDetail'),
                }
              }
            ]
          },
          {
            path: 'materials',
            name: 'Materials',
            component: () => import('@/views/MaterialsView.vue'),
            meta: {
              ...routeHead('materials'),
            },
            beforeEnter: (to) => {
              const authStore = useAuthStore()
              const deptId = String(to.params.departmentId || '')
              if (deptId && authStore.isDepartmentGrossanlass(deptId)) {
                return { path: `/${deptId}/ga/material` }
              }
            },
            children: [
              {
                path: 'alle',
                name: 'MaterialsTabAll',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialsAll'),
                }
              },
              {
                path: 'kombos',
                name: 'MaterialsTabCombos',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialsCombos'),
                }
              },
              {
                path: 'virtuelle-kombis',
                name: 'MaterialsTabVirtualCombos',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialsVirtualCombos'),
                }
              },
              {
                path: 'verbrauchsmaterial',
                name: 'MaterialsTabConsumables',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialsConsumables'),
                }
              },
              {
                path: 'esswaren',
                name: 'MaterialsTabFood',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialsFood'),
                }
              },
              {
                path: 'regale',
                name: 'MaterialsTabStorage',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialsStorage'),
                }
              },
              {
                path: ':materialId',
                name: 'MaterialDetail',
                component: () => import('@/views/MaterialsView.vue'),
                meta: {
                  ...routeHead('materialDetail', 'materialDetail'),
                }
              }
            ]
          },
          {
            path: 'accounting',
            component: () => import('@/views/accounting/AccountingShellView.vue'),
            meta: {
              ...routeHead('accounting'),
            },
            children: [
              {
                path: '',
                name: 'AccountingOverview',
                component: () => import('@/views/accounting/AccountingOverviewView.vue'),
                meta: {
                  requirePermission: DP.ACCOUNTING_MANAGE,
                  denyRedirectTo: { name: 'AccountingGroupCosts' },
                  ...routeHead('accounting'),
                },
              },
              {
                path: 'kostenstellen',
                name: 'AccountingCostCenters',
                component: () => import('@/views/accounting/AccountingCostCentersView.vue'),
                meta: {
                  requirePermission: DP.ACCOUNTING_MANAGE,
                  denyRedirectTo: { name: 'AccountingGroupCosts' },
                  ...routeHead('accountingCostCenters'),
                },
              },
              {
                path: 'buchungen',
                name: 'AccountingBookings',
                component: () => import('@/views/accounting/AccountingBookingsView.vue'),
                meta: {
                  requirePermission: DP.ACCOUNTING_MANAGE,
                  denyRedirectTo: { name: 'AccountingGroupCosts' },
                  ...routeHead('accountingBookings'),
                },
              },
              {
                path: 'gruppen',
                name: 'AccountingGroupCosts',
                component: () => import('@/views/accounting/AccountingGroupCostsView.vue'),
                meta: {
                  // `accounting.view` oder Gruppenchef (★): kein Schlüssel in der Session, darum prüft AccountingShellView.
                  ...routeHead('accountingGroupCosts'),
                },
              },
              {
                path: 'materialkosten',
                name: 'AccountingMaterialCosts',
                component: () => import('@/views/accounting/AccountingMaterialCostsView.vue'),
                meta: {
                  requirePermission: DP.ACCOUNTING_MANAGE,
                  denyRedirectTo: { name: 'AccountingGroupCosts' },
                  ...routeHead('accountingMaterialCosts'),
                },
              },
              {
                path: 'abschreibung',
                name: 'AccountingAmortization',
                component: () => import('@/views/accounting/AccountingAmortizationView.vue'),
                meta: {
                  requirePermission: DP.ACCOUNTING_MANAGE,
                  denyRedirectTo: { name: 'AccountingGroupCosts' },
                  ...routeHead('accountingAmortization'),
                },
              },
              {
                path: 'budget',
                name: 'AccountingBudget',
                component: () => import('@/views/accounting/AccountingBudgetView.vue'),
                meta: {
                  requirePermission: DP.ACCOUNTING_MANAGE,
                  denyRedirectTo: { name: 'AccountingGroupCosts' },
                  ...routeHead('accountingBudget'),
                },
              },
            ],
          },
          {
            path: 'contacts',
            name: 'Contacts',
            component: () => import('@/views/ContactsView.vue'),
            meta: {
              ...routeHead('contacts'),
            },
            children: [
              {
                path: ':contactId',
                name: 'ContactDetail',
                component: () => import('@/views/ContactsView.vue'),
                meta: {
                  ...routeHead('contactDetail'),
                }
              }
            ]
          },
          {
            path: 'tasks',
            name: 'Tasks',
            component: () => import('@/views/TasksShellView.vue'),
            redirect: { name: 'TasksGeneral' },
            meta: {
              ...routeHead('tasks'),
            },
            children: [
              {
                path: 'allgemein',
                name: 'TasksGeneral',
                component: () => import('@/views/TasksGeneralView.vue'),
                meta: {
                  ...routeHead('tasksGeneral'),
                },
              },
              {
                path: 'inventory',
                name: 'TasksInventory',
                component: () => import('@/views/TasksInventoryView.vue'),
                meta: {
                  ...routeHead('tasksInventory'),
                  denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
                  denyRedirectTo: { name: 'TasksGeneral' },
                },
              },
              {
                path: 'inventory/:taskId',
                name: 'TasksInventoryCount',
                component: () => import('@/views/TasksInventoryCountView.vue'),
                meta: {
                  ...routeHead('tasksInventory'),
                  denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
                  denyRedirectTo: { name: 'TasksGeneral' },
                },
              },
              {
                path: 'druck',
                name: 'TasksPrint',
                component: () => import('@/views/TasksPrintView.vue'),
                meta: {
                  ...routeHead('tasksPrint'),
                  denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
                  denyRedirectTo: { name: 'TasksGeneral' },
                },
              },
            ],
          },
          {
            path: 'notifications',
            name: 'NotificationsCenter',
            component: () => import('@/views/NotificationsCenterView.vue'),
            meta: {
              ...routeHead('notificationsCenter'),
            }
          },
          {
            path: 'search',
            name: 'GlobalSearch',
            component: () => import('@/views/GlobalSearchView.vue'),
            meta: {
              ...routeHead('globalSearch'),
            }
          },
          {
            path: 'dev/ui-playground',
            name: 'DevUiPlayground',
            component: () => import('@/views/dev/DevUiPlaygroundView.vue'),
            meta: {
              devToolsOnly: true,
              ...routeHead('devUiSandbox'),
            },
          },
          {
            path: 'workshop',
            name: 'Workshop',
            component: () => import('@/views/WorkshopView.vue'),
            meta: {
              ...routeHead('workshop'),
              denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
            }
          },
          {
            path: 'statistics',
            name: 'Statistics',
            component: () => import('@/views/StatisticsView.vue'),
            meta: {
              ...routeHead('statistics'),
              denyDepartmentRoles: DENY_BASIC_MEMBER_ROLES,
            }
          },
          {
            path: 'settings',
            component: () => import('@/views/SettingsView.vue'),
            children: buildSettingsChildren(''),
          },
          {
            path: 'help',
            component: () => import('@/views/HelpView.vue'),
            meta: {
              ...routeHead('helpOverview'),
            },
            children: [
              {
                path: '',
                name: 'HelpRoot',
                redirect: (to) => ({
                  name: 'HelpDokumentation',
                  params: { departmentId: to.params.departmentId },
                }),
              },
              {
                path: 'tours',
                name: 'HelpTours',
                alias: ['einrichtung'],
                component: () => import('@/views/onboarding/OnboardingHubView.vue'),
                meta: {
                  ...routeHead('helpTours'),
                },
              },
              {
                path: 'department/:topic?',
                name: 'HelpDokumentation',
                component: () => import('@/views/help/HelpDokumentationView.vue'),
                meta: routeHead('helpOverview'),
              },
              {
                // Doku-Seiten von docs.ematchef.ch bearbeiten (gleiches Recht wie unten).
                path: 'bearbeiten/seiten/:page?',
                name: 'HelpDocsPageEditor',
                component: () => import('@/views/help/HelpDocsPageEditorView.vue'),
                meta: routeHead('helpDocsEditor'),
              },
              {
                // Hilfetexte bearbeiten (Recht «Hilfe bearbeiten», Entscheid PO 2026-12-08); Prüfung in der Ansicht und im Backend.
                path: 'bearbeiten/:area(department|grossanlass)/:topic',
                name: 'HelpTextEditor',
                component: () => import('@/views/help/HelpTextEditorView.vue'),
                meta: routeHead('helpEditor'),
              },
              {
                // Alte Pfade (Bookmarks, Links): Weiterleitung auf die Department-Hilfe.
                path: ':legacy(dokumentation|overview)',
                redirect: (to) => ({
                  name: 'HelpDokumentation',
                  params: { departmentId: to.params.departmentId },
                  query: to.query,
                  hash: to.hash,
                }),
              },
            ],
          },
        ],
      },
    ]
  },
  /** Nach AppLayout: sonst fängt DevicesHome jedes /:departmentId auf der App-Domain ab (Redirect-Schleife). */
  {
    path: '/:departmentId',
    name: 'DevicesHome',
    component: () => import('@/views/devices/DevicesHomeView.vue'),
    meta: {
      requiresAuth: true,
      devicesMode: true,
      ...routeHead('devicesHome', 'devicesHome'),
    },
    beforeEnter: devicesModeHostGuard,
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to) {
    if (to.hash) {
      return { el: to.hash, behavior: 'smooth' }
    }
    return { left: 0, top: 0 }
  },
})

/**
 * QR-Subdomain: gedruckte Codes (`/{CODE}`) bleiben dort, Login & Rechtstexte auf anderen Origins.
 * Konfiguration: VITE_QR_PUBLIC_HOST, VITE_APP_ORIGIN, VITE_MAIN_SITE_ORIGIN (siehe .env.example).
 */
function applyQrHostRedirects(to: RouteLocationNormalized): boolean {
  const qrHost = (import.meta.env.VITE_QR_PUBLIC_HOST || '').trim().toLowerCase()
  const mainSite = (import.meta.env.VITE_MAIN_SITE_ORIGIN || 'https://ematchef.ch').trim().replace(/\/$/, '')

  if (!qrHost || typeof window === 'undefined') return false

  const host = window.location.hostname.toLowerCase()
  if (host !== qrHost) return false

  const path = to.path

  // Die Auflösung eines gedruckten Codes (`/{CODE}`) bleibt auf der QR-Domain (kein automatischer Sprung zur App).
  if (isQrCodePath(path)) return false

  // Start & Login → Hauptdomain (ematchef.*), nicht app.*
  if ((path === '/' || isAuthEntryPath(path)) && mainSite) {
    window.location.replace(`${mainSite}${to.fullPath}`)
    return true
  }

  // Rechtstexte & Marketing auf der Hauptdomain
  if (['/impressum', '/tos', '/blog', '/faq'].includes(path)) {
    window.location.replace(`${mainSite}${path}${to.hash || ''}`)
    return true
  }
  if (path === '/datenschutz') {
    window.location.replace(`${mainSite}/tos#datenschutz`)
    return true
  }

  return false
}

async function resolveLoggedInHomePath(
  authStore: ReturnType<typeof useAuthStore>,
): Promise<string> {
  const home = resolveAuthenticatedHomePath(authStore)
  const deptId =
    authStore.activeDepartmentId
    || authStore.departments.find((d) => d.is_primary)?.department_id
    || authStore.departments[0]?.department_id
  if (!deptId || !authStore.isDepartmentGrossanlass(deptId)) return home
  return gaResolveHomePath(deptId, authStore.currentDepartmentRole, authStore.userId)
}

/**
 * devices.-Subdomain: Rechtstexte auf Hauptdomain; Lager-Routen bleiben hier.
 */
function applyDevicesHostRouting(to: RouteLocationNormalized): boolean {
  if (!isDevicesHost() || typeof window === 'undefined') return false
  return applyDevicesHostRedirects(to.path)
}

/** app.ematchef.ch: / und /login → Login oder App-Home; Marketing-Pfade → Hauptdomain. */
async function handleAppOriginRouting(
  to: RouteLocationNormalized,
  authStore: ReturnType<typeof useAuthStore>,
  next: NavigationGuardNext,
): Promise<boolean> {
  if (!isAppOrigin()) return false

  const isEntryPath = to.path === '/' || isAuthEntryPath(to.path)

  if (!isEntryPath && to.meta.publicMarketing) {
    const mainSiteOrigin = getMainSiteOrigin()
    if (mainSiteOrigin) {
      window.location.replace(mainSiteOrigin + to.fullPath)
      next(false)
      return true
    }
    return false
  }

  if (!isEntryPath) return false

  if (!authStore.isLoggedIn) {
    try {
      await authStore.loadUserSessionFromCookie()
    } catch {
      // Kein gültiges Session-Cookie
    }
  }

  if (authStore.isLoggedIn) {
    const redirectQuery = parseInternalRedirectPath(to.query.redirect)
    if (redirectQuery && isAuthEntryPath(to.path) && !isAuthEntryPath(redirectQuery.split(/[?#]/)[0] || '')) {
      next(redirectQuery)
      return true
    }
    const home = await resolveLoggedInHomePath(authStore)
    if (to.path !== home) {
      next({ path: home, replace: true })
      return true
    }
    return false
  }

  if (to.path === '/') {
    next({ path: '/login', query: to.query, replace: true })
    return true
  }

  return false
}

// Navigation Guard
router.beforeEach(async (to, from, nextRaw) => {
  // Rückweg aus dem Identitäts-Verknüpfen übersteht Redirects dieser Navigation (siehe oauthReturnParams).
  const next = carryOAuthReturnParams(to, nextRaw)
  // shop.-Host: ausschliesslich der Shop (Startseite, `/shop/{Anlass}`); alles andere führt zur Hauptseite.
  if (isShopHost()) {
    if (to.path === '/') {
      return next({ name: 'ShopHome', replace: true })
    }
    if (to.path !== '/shop' && !to.path.startsWith('/shop/')) {
      // Pfad mitnehmen: Blog, FAQ usw. aus dem gemeinsamen Kopf landen auf der gleichen Seite der Hauptdomain.
      window.location.replace((import.meta.env.VITE_MAIN_SITE_ORIGIN || 'https://ematchef.ch').trim().replace(/\/$/, '') + to.fullPath)
      return next(false)
    }
    return next()
  }
  // display.-Host: ausschliesslich Infoscreen-Oberfläche; alles andere führt zur Kopplungs-Startseite.
  if (isDisplayHost()) {
    const path = to.path.replace(/\/$/, '') || '/'
    if (path === '/') {
      return next({ name: 'DisplayHome', replace: true })
    }
    if (path !== '/display' && !path.startsWith('/display/')) {
      return next({ name: 'DisplayHome', replace: true })
    }
    return next()
  }
  // Der Shop erscheint nur auf seinem Host; ohne Subdomain (localhost) bleibt er hier.
  if (to.path === '/shop' || to.path.startsWith('/shop/')) {
    const shopUrl = getShopHostUrl(to.fullPath)
    if (!shopUrl.startsWith(window.location.origin + '/')) {
      window.location.replace(shopUrl)
      return next(false)
    }
  }
  if (applyQrHostRedirects(to)) {
    return next(false)
  }
  if (applyDevicesHostRouting(to)) {
    return next(false)
  }

  const authStore = useAuthStore()
  if (await handleAppOriginRouting(to, authStore, next)) {
    return
  }

  // Infoscreen-Kiosk: kein App-Login, keine Session-Probe (Display-Cookie separat).
  if (!shouldProbeUserSession(to.path)) {
    return next()
  }

  const roleLabelsStore = useDepartmentRoleLabelsStore()
  const isSuperAdmin = () => {
    const userRoles = authStore.userRoles || []
    return userRoles.includes('ROLE_SUPERADMIN')
  }
  const isWebAdmin = () => {
    const userRoles = authStore.userRoles || []
    return userRoles.includes('ROLE_WEBADMIN')
  }
  const canEditPublicSite = () => isSuperAdmin() || isWebAdmin()
  /** Verwaltungskontext aktiv (Superadmin global, Orgchef/Suborgchef Verwaltungsbereich): kein Department aktiv. */
  const inAdminContext = () => authStore.isAdminContextActive

  // Lager-Gerät (Entscheid PO, 2026-12-17): nur gekoppelt nutzbar, ohne Sitzung Entsperren statt Passwort-Login.
  if (isDevicesHost() && !to.meta.devicesGate) {
    if (!authStore.isLoggedIn) {
      try {
        await authStore.loadUserSessionFromCookie()
      } catch {
        // Session-Cookie ungültig oder nicht vorhanden
      }
    }
    const state = await loadWarehouseDeviceState()
    const target = devicesGateTarget(state, authStore.isLoggedIn, to.path, to.params.departmentId as string | undefined)
    if (target) return next({ ...target, replace: true })
  }

  // Geschützte Routen: Session über HttpOnly-Cookies (alle Subdomains)
  if (to.meta.requiresAuth && !authStore.isLoggedIn) {
    try {
      await authStore.loadUserSessionFromCookie()
    } catch {
      if (to.path !== '/login') {
        return next({ path: '/login', query: loginAuthRedirectQuery(to.fullPath) })
      }
    }
  }

  // Auth-Requirement prüfen
  if (to.meta.requiresAuth && !authStore.isLoggedIn) {
    if (to.path !== '/login') {
      return next({ path: '/login', query: loginAuthRedirectQuery(to.fullPath) })
    }
    return next()
  }

  // Globales Profil: nur Anmeldung nötig, keine Department-Rolle; keine Umleitung auf Department- oder Pending-Seiten.
  if (to.meta.globalProfile && authStore.isLoggedIn) {
    const profileFrom = profileFromForEntry(to, from)
    if (profileFrom) {
      return next({ path: to.path, query: { ...to.query, [PROFILE_FROM_PARAM]: profileFrom }, hash: to.hash, replace: true })
    }
    return next()
  }

  // Rückweg aus dem Konto-Verknüpfen auf einer Nicht-Profil-Seite (ältere Links): ins Profil weiterleiten.
  if (authStore.isLoggedIn && to.query[PROFILE_SECURITY_RETURN_PARAM] === '1' && !isProfilePath(to.path)) {
    const query: Record<string, string> = { [PROFILE_SECURITY_RETURN_PARAM]: '1' }
    for (const key of ['oauth', 'provider', 'reason']) {
      const value = to.query[key]
      if (typeof value === 'string') query[key] = value
    }
    const from = sanitizeProfileFrom(to.path)
    if (from) query[PROFILE_FROM_PARAM] = from
    return next({ name: 'ProfileIdentities', query, replace: true })
  }

  if (to.meta.devToolsOnly && !isDevToolsEnvironment()) {
    if (authStore.isLoggedIn) {
      const id =
        authStore.activeDepartmentId ||
        authStore.departments.find((d) => d.is_primary)?.department_id ||
        authStore.departments[0]?.department_id
      return next(id ? `/${id}` : '/login')
    }
    return next({ path: '/login', query: loginAuthRedirectQuery(to.fullPath) })
  }

  if ((to.meta.requiresSiteEditor && !canEditPublicSite()) || (to.meta.requiresLabelService && !authStore.canRunLabelService)) {
    const id = authStore.activeDepartmentId || authStore.departments[0]?.department_id
    return next(id ? `/${id}` : '/dashboard')
  }

  /** Seiten, die ohne Abteilung funktionieren; das Recht ist oben geprüft. */
  const withoutDepartment = !!(to.meta.requiresSiteEditor || to.meta.requiresLabelService)

  // Falsche URL: /{departmentId}/admin-dashboard/... → /admin-dashboard/...
  if (to.params.departmentId && to.path.includes('/admin-dashboard')) {
    const correctPath = to.path.replace(/^\/[^/]+\/(admin-dashboard.*)/, '/$1')
    if (correctPath !== to.path) {
      return next(correctPath)
    }
  }

  // Wenn eingeloggt: immer primäre Department-ID verwenden
  if (authStore.isLoggedIn) {
    // Primäre Department-ID ermitteln
    let primaryDepartmentId = authStore.activeDepartmentId
    
    if (!primaryDepartmentId && authStore.departments.length > 0 && !isSuperAdmin() && !inAdminContext()) {
      const primaryDept = authStore.departments.find(d => d.is_primary) || authStore.departments[0]
      if (primaryDept) {
        primaryDepartmentId = primaryDept.department_id
        authStore.setActiveDepartment(primaryDepartmentId)
      }
    }

    // Globales Dashboard nur im Superadmin-Systemkontext; mit aktivem Department immer Abteilungs-Dashboard
    if (to.path === '/dashboard') {
      if (primaryDepartmentId) {
        return next(`/${primaryDepartmentId}`)
      }
      if (isSuperAdmin()) {
        return next()
      }
      if (inAdminContext()) {
        // Orgchef/Suborgchef haben kein globales Dashboard, ihr Kontext ist die Verwaltung
        return next('/admin-dashboard/verwaltung')
      }
      const supplierHome = defaultSupplierPath()
      if (supplierHome) {
        return next(supplierHome)
      }
      return next('/pending-assignment')
    }

    // SA ohne Department: Admin-„Übersicht“ unter /verwaltung/dashboard → schlankes /dashboard
    if (
      isSuperAdmin() &&
      !primaryDepartmentId &&
      (to.path === '/admin-dashboard' || to.path === '/admin-dashboard/verwaltung/dashboard')
    ) {
      return next('/dashboard')
    }

    // User ohne Department werden auf Pending-Seite geleitet (Supplier-only → Supplier-Bereich)
    if (!primaryDepartmentId) {
      if (
        (isSuperAdmin() || inAdminContext()) &&
        (to.path.startsWith('/admin-dashboard') || to.path === '/dashboard')
      ) {
        // Verwaltungskontext ohne Department: Admin-Bereich bzw. (Superadmin) globales Dashboard
      } else if (to.path.startsWith('/supplier/')) {
        // Supplier-Routen — Zugriff unten geprüft
      } else if (authStore.isSupplierOnly && authStore.hasSupplierAccess) {
        const supplierHome = defaultSupplierPath()
        if (supplierHome && to.path !== supplierHome && !to.path.startsWith('/supplier/')) {
          if (!withoutDepartment) {
            return next(supplierHome)
          }
        }
      } else if (to.path !== '/pending-assignment' && !to.meta.devToolsOnly) {
        if (withoutDepartment) {
          /* Webseiten-Editor und Etikettenservice ohne Abteilung (z. B. Superadmin) */
        } else if (to.meta.requiresAuth || isAuthEntryPath(to.path)) {
          const inviteLanding = departmentInviteLandingPath(to)
          if (inviteLanding) return next(inviteLanding)
          return next('/pending-assignment')
        }
      }
    }

    // Wenn Route /app/* ist oder geschützte Department-Route ohne Department-ID: primäre Department-ID verwenden
    // Admin-Dashboard (/admin-dashboard) darf NICHT mit Department-ID versehen werden
    const isAdminPath = to.path.startsWith('/admin-dashboard')
    if (
      !isAdminPath &&
      !withoutDepartment &&
      !to.path.startsWith('/supplier/') &&
      !to.path.startsWith('/connect-display/') &&
      !to.path.startsWith('/connect-device/') &&
      (to.path.startsWith('/app/') ||
        (to.meta.requiresAuth &&
        !to.params.departmentId &&
        to.path !== '/pending-assignment' &&
        !to.meta.devToolsOnly))
    ) {
      if (primaryDepartmentId) {
        // Route mit primärer Department-ID ersetzen
        let newPath = to.path
        if (newPath.startsWith('/app/')) {
          newPath = newPath.replace('/app', `/${primaryDepartmentId}`)
        } else if (!newPath.startsWith(`/${primaryDepartmentId}`)) {
          newPath = `/${primaryDepartmentId}${newPath.startsWith('/') ? newPath : `/${newPath}`}`
        }
        return next(newPath)
      }
    }

    // App-/Devices-Login-Root: eingeloggt → Abteilung oder Dashboard (Hauptdomain-„/“ bleibt Landing)
    const appLoginOrRoot = (isAppOrigin() && to.path === '/') || isAuthEntryPath(to.path)
    if (appLoginOrRoot && !primaryDepartmentId && inAdminContext()) {
      return next(isSuperAdmin() ? '/dashboard' : '/admin-dashboard/verwaltung')
    }

    if (appLoginOrRoot && primaryDepartmentId) {
      const inviteLanding = departmentInviteLandingPath(to)
      if (inviteLanding) return next(inviteLanding)
      return next(`/${primaryDepartmentId}`)
    }

    if (appLoginOrRoot && authStore.hasSupplierAccess) {
      const supplierHome = defaultSupplierPath()
      if (supplierHome) return next(supplierHome)
    }

    if (isDevicesHost() && (to.path === '/' || isAuthEntryPath(to.path))) {
      const pinned =
        getPinnedDepartmentId() ||
        primaryDepartmentId ||
        authStore.departments[0]?.department_id
      if (pinned) {
        return next({ name: 'DevicesHome', params: { departmentId: pinned }, replace: true })
      }
    }

    // Wenn User inzwischen Department hat, Pending-Seite verlassen
    if (to.path === '/pending-assignment' && primaryDepartmentId && !departmentInviteLandingPath(to) && !isMiDataOnboardingLanding(to.query)) {
      return next(`/${primaryDepartmentId}`)
    }

    // Supplier-only: Pending-Seite → Supplier-Bereich
    if (to.path === '/pending-assignment' && authStore.isSupplierOnly && authStore.hasSupplierAccess && !departmentInviteLandingPath(to)) {
      const supplierHome = defaultSupplierPath()
      if (supplierHome) return next(supplierHome)
    }

    // Verwaltungskontext ohne Department: Pending-Seite → Kontext-Startseite (kein Wartebereich wie neue Nutzer)
    if (to.path === '/pending-assignment' && !primaryDepartmentId && inAdminContext()) {
      return next(isSuperAdmin() ? '/dashboard' : '/admin-dashboard/verwaltung')
    }
  }

  if (
    isDevicesHost() &&
    authStore.isLoggedIn &&
    to.params.departmentId &&
    to.meta.requiresAuth &&
    !to.meta.devicesMode
  ) {
    return next({
      name: 'DevicesHome',
      params: { departmentId: String(to.params.departmentId) },
      replace: true,
    })
  }

  // Supplier-Bereich: Membership + optional Admin-Rolle
  if (to.path.startsWith('/supplier/') && authStore.isLoggedIn) {
    const companyId = String(to.params.companyId || '')
    if (!companyId || !hasSupplierCompanyAccess(companyId)) {
      const supplierHome = defaultSupplierPath()
      if (supplierHome) return next(supplierHome)
      return next('/pending-assignment')
    }
    if (authStore.activeSupplierCompanyId !== companyId) {
      authStore.setActiveSupplierCompany(companyId)
    }
    if (to.meta.requiresSupplierAdmin && !authStore.isSupplierCompanyAdmin(companyId)) {
      return next({ name: 'SupplierDashboard', params: { companyId } })
    }
    if (to.meta.requiresSupplierCatalog && !hasSupplierCatalogCapability(companyId)) {
      return next({ name: 'SupplierDashboard', params: { companyId } })
    }
    if (to.meta.requiresSupplierDelivery && !hasSupplierDeliveryCapability(companyId)) {
      return next({ name: 'SupplierDashboard', params: { companyId } })
    }
    if (to.meta.requiresSupplierTemplates && !hasSupplierTemplatesCapability(companyId)) {
      return next({ name: 'SupplierDashboard', params: { companyId } })
    }
    if (to.meta.requiresSupplierRepairs && !hasSupplierRepairsCapability(companyId)) {
      return next({ name: 'SupplierDashboard', params: { companyId } })
    }
  }

  // Department-ID aus Route extrahieren
  if (to.params.departmentId && authStore.isLoggedIn) {
    const departmentId = to.params.departmentId as string

    // Superadmin im Systemkontext (oder bei fremdem Department): Dashboard/Verwaltung ohne Department-Präfix in der URL.
    // Eigene Department-Mitgliedschaften des Superadmins bleiben normale Department-Kontexte.
    if (isSuperAdmin() && !authStore.departments.some((d) => d.department_id === departmentId)) {
      const prefix = `/${departmentId}`
      const suffix = to.path.length > prefix.length ? to.path.slice(prefix.length) : ''
      if (suffix === '' || suffix === '/' || suffix === '/dep/dashboard') {
        return next('/dashboard')
      }
      if (suffix === '/dep/verwaltung' || suffix.startsWith('/dep/verwaltung/')) {
        const tail = suffix.replace(/^\/dep\/verwaltung/, '') || ''
        const target = `/admin-dashboard/verwaltung${tail}`
        if (target !== to.path) {
          return next(target)
        }
      }
    }

    const hasDepartmentAccess =
      isSuperAdmin() || authStore.departments.some((d) => d.department_id === departmentId)
    if (!hasDepartmentAccess) {
      // Kein Zugriff auf fremdes Department
      if (isSuperAdmin()) {
        return next('/dashboard')
      }
      const fallbackDept = authStore.activeDepartmentId || authStore.departments[0]?.department_id
      if (fallbackDept) {
        return next(`/${fallbackDept}`)
      }
      return next('/pending-assignment')
    }
    
    // Department wechseln falls nötig
    if (authStore.activeDepartmentId !== departmentId) {
      authStore.setActiveDepartment(departmentId)
    }
    
    if (departmentId && departmentId !== 'login') {
      roleLabelsStore.load(departmentId)
    }
  } else if (authStore.isLoggedIn && authStore.activeDepartmentId) {
    roleLabelsStore.load(authStore.activeDepartmentId)
  }

  const permissionRedirect = requirePermissionRedirect(to, authStore)
  if (permissionRedirect) return next(permissionRedirect)

  // Department-Rollen, die diese Route nicht öffnen dürfen (z. B. Werkstatt für User)
  if (to.meta.denyDepartmentRoles && Array.isArray(to.meta.denyDepartmentRoles)) {
    const deniedRoles = to.meta.denyDepartmentRoles as string[]
    const currentRole = String(authStore.currentDepartmentRole || '').toLowerCase().trim()
    const isDenied = deniedRoles.some((role) => {
      const r = role.toLowerCase()
      if (currentRole === r) return true
      if ((r === 'u' || r === 'user') && isDepartmentBasicMemberRole(currentRole)) return true
      return false
    })
    if (isDenied) {
      const deptId = to.params.departmentId || authStore.activeDepartmentId
      const denyRedirectTo = to.meta.denyRedirectTo as { name?: string } | undefined
      if (denyRedirectTo?.name && deptId) {
        return next({ name: denyRedirectTo.name, params: { departmentId: String(deptId) } })
      }
      if (deptId) {
        if (authStore.isDepartmentGrossanlass(String(deptId))) {
          return next(gaHomePath(String(deptId), authStore.currentDepartmentRole))
        }
        return next(`/${deptId}`)
      }
      return next('/login')
    }
  }

  // Grossanlass: versteckte Settings-Routen blockieren (README §3.6)
  const deptIdForSettings = to.params.departmentId as string | undefined
  if (
    deptIdForSettings &&
    to.path.includes('/settings') &&
    authStore.isDepartmentGrossanlass(deptIdForSettings)
  ) {
    // Dieselbe Oberfläche unter /dep/settings und /ga/settings.
    const settingsBase = to.path.startsWith(`/${deptIdForSettings}/ga/settings`) ? 'ga' : 'dep'
    const settingsTail = to.path
      .replace(new RegExp(`^/${deptIdForSettings}/(?:dept|ga)/settings/?`), '')
      .replace(/\/$/, '')
    const role = String(authStore.currentDepartmentRole || '').toLowerCase().trim()
    const isBasicUser = isDepartmentBasicMemberRole(role)
    const settingsPermissions = departmentPermissionsFor(authStore, deptIdForSettings)
    const canStructureSettings = settingsPermissions.has(GP.OVERVIEW_VIEW)
    const canUsers = settingsPermissions.has(DP.MEMBERS_MANAGE)
    const allowed =
      settingsTail === '' ||
      settingsTail === 'my-department' ||
      (canUsers && settingsTail === 'users') ||
      (canStructureSettings &&
        (settingsTail === 'zeit' ||
          settingsTail === 'print' ||
          settingsTail === 'user-karten' ||
          settingsTail === 'my-department/fixed-dates' ||
          settingsTail === 'my-department/storage-locations'))
    if (settingsTail === 'groups') {
      return next(
        isBasicUser || gaIsMailboxOnly(role)
          ? `/${deptIdForSettings}/${settingsBase}/settings/my-department`
          : `/${deptIdForSettings}/ga/activity-settings/units`,
      )
    }
    if (settingsTail === 'module') {
      return next(
        canStructureSettings
          ? `/${deptIdForSettings}/${settingsBase}/settings/zeit`
          : `/${deptIdForSettings}/${settingsBase}/settings/my-department`,
      )
    }
    if (!allowed) {
      return next(`/${deptIdForSettings}/${settingsBase}/settings/my-department`)
    }
  }

  if (to.name === 'Workshop') {
    const workshopDeptId = (to.params.departmentId as string) || authStore.activeDepartmentId || ''
    if (workshopDeptId && authStore.isDepartmentGrossanlass(workshopDeptId)) {
      return next({ name: 'GrossanlassWerkstatt', params: { departmentId: workshopDeptId }, replace: true })
    }
  }

  // Grossanlass mit offener Ersteinrichtung: nur Dashboard und Einrichtung (der Server sperrt unabhängig davon).
  const setupDeptId = (to.params.departmentId as string) || ''
  if (
    setupDeptId
    && authStore.isGrossanlassSetupPending(setupDeptId)
    && !isGrossanlassSetupAllowedPath(to.path, setupDeptId, canUseGrossanlassSetupTour(authStore, setupDeptId))
  ) {
    return next({ name: 'Dashboard', params: { departmentId: setupDeptId }, replace: true })
  }

  // Grossanlass-only routes (Planung, Beschaffung)
  if (to.meta.requiresGrossanlassDepartment) {
    const deptId = (to.params.departmentId as string) || authStore.activeDepartmentId || ''
    if (!deptId || !authStore.isDepartmentGrossanlass(deptId)) {
      if (deptId) {
        return next(`/${deptId}`)
      }
      return next('/login')
    }
  }

  // Rollen-basierte Zugriffskontrolle
  if (to.meta.requiredRoles && Array.isArray(to.meta.requiredRoles)) {
    const requiredRoles = to.meta.requiredRoles as string[]
    const currentRole = String(authStore.currentDepartmentRole || '').toLowerCase().trim()
    const userRoles = authStore.userRoles || []
    const roleAliasByRequired: Record<string, string[]> = {
      superadmin: ['sa'],
      organisationschef: ['org'],
      suborgchef: ['sub'],
      matwart: ['mw', 'cmw'],
      depchef: ['dc'],
      leader1: ['l1'],
      leader2: ['l2'],
      leader3: ['l3'],
      user: ['u', 'h'],
      bl: ['bereichsleitung'],
    }
    
    // Prüfe ob User eine der erforderlichen Rollen hat
    const hasRequiredRole = requiredRoles.some(role => {
      const normalizedRequired = role.toLowerCase()
      // Prüfe currentDepartmentRole
      if (currentRole === normalizedRequired) return true
      if ((roleAliasByRequired[normalizedRequired] || []).includes(currentRole)) return true
      // Prüfe Symfony-Rollen
      const symfonyRole = `ROLE_${role.toUpperCase()}`
      if (userRoles.includes(symfonyRole)) return true
      return false
    })
    
    if (!hasRequiredRole) {
      const deptId = to.params.departmentId || authStore.activeDepartmentId
      if (deptId) {
        if (authStore.isDepartmentGrossanlass(String(deptId))) {
          return next(gaHomePath(String(deptId), authStore.currentDepartmentRole))
        }
        return next(`/${deptId}/dep/settings`)
      }
      return next('/login')
    }
  }

  const deptIdForOnboarding = to.params.departmentId as string | undefined
  if (deptIdForOnboarding && authStore.isLoggedIn && !isSuperAdmin()) {
    const onHelpTours = to.name === 'HelpTours'

    if (onHelpTours && !canUseHelpTours(authStore, deptIdForOnboarding)) {
      return next({
        name: 'HelpDokumentation',
        params: { departmentId: deptIdForOnboarding },
        replace: true,
      })
    }
  }

  next()
})

function scrollAppToTop() {
  window.scrollTo(0, 0)
  document.documentElement.scrollTop = 0
  document.body.scrollTop = 0
  document.querySelectorAll('.page-main, .v-application__wrap').forEach((el) => {
    if (el instanceof HTMLElement) el.scrollTop = 0
  })
}

router.afterEach((to) => {
  usePageHeadStore().clearDynamic()
  syncDocumentHead(to)
  if (to.hash) return
  void nextTick(() => {
    scrollAppToTop()
    requestAnimationFrame(scrollAppToTop)
  })
})

export default router
