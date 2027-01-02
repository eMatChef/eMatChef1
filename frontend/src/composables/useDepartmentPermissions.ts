import { useAuthStore } from '@/stores/auth'

/**
 * Rechte-Schlüssel des Backends (Spiegel von `Security/Permission/DepartmentPermission` und `GrossanlassPermission`).
 * Wer sie hat, entscheidet allein das Backend; das Frontend liest sie aus der Session und steuert damit nur Menü und Anzeige.
 */
export const DepartmentPermission = {
  DEPARTMENT_MANAGE: 'department.manage',
  DEPARTMENT_DATA_RESET: 'department.data_reset',
  GROUPS_VIEW_ALL: 'groups.view_all',
  MEMBERS_MANAGE: 'members.manage',
  GROUPS_MANAGE_ALL: 'groups.manage_all',
  JOIN_REQUESTS_MANAGE: 'join_requests.manage',
  INVENTORY_MANAGE: 'inventory.manage',
  REPAIR_TEMPLATES_MANAGE: 'repair_templates.manage',
  CALENDAR_MANAGE: 'calendar.manage',
  DEPARTMENT_INBOX_MANAGE: 'department_inbox.manage',
  FOUND_ITEMS_MANAGE: 'found_items.manage',
  ACCOUNTING_MANAGE: 'accounting.manage',
  ACCOUNTING_VIEW: 'accounting.view',
  ADDRESSES_MANAGE: 'addresses.manage',
  SUPPLIER_SHOP_USE: 'supplier_shop.use',
  SUPPLIER_DELIVERIES_VIEW: 'supplier_deliveries.view',
  MATERIAL_MANAGE: 'material.manage',
  MATERIAL_OWNERSHIP_CHANGE: 'material.ownership.change',
  MATERIAL_REMOVAL_BOOK: 'material.removal.book',
  MATERIAL_PHOTOS_MANAGE: 'material.photos.manage',
  MATERIAL_IMPORT: 'material.import',
  TEMPLATES_IMPORT_EXPORT: 'templates.import_export',
  WORKSHOP_MANAGE: 'workshop.manage',
  WORKSHOP_PHOTOS_UPLOAD: 'workshop.photos.upload',
  ISSUE_PHOTOS_MANAGE: 'issue.photos.manage',
  PRINT_CATALOG_MANAGE: 'print_catalog.manage',
  DISPLAYS_MANAGE: 'displays.manage',
  ACTIVITIES_MANAGE_ALL: 'activities.manage_all',
  ACTIVITIES_CREATE_CAMP_EVENT: 'activities.create_camp_event',
  ACTIVITIES_SELECT_GROUP_LEVEL: 'activities.select_group_level',
} as const

export const GrossanlassPermission = {
  SETUP_MANAGE: 'ga.setup.manage',
  SETUP_RELEASE: 'ga.setup.release',
  STAFFING_MANAGE: 'ga.staffing.manage',
  STAFFING_VIEW: 'ga.staffing.view',
  MAILBOX_WORK: 'ga.mailbox.work',
  COMPANY_CONTACTS_VIEW: 'ga.company_contacts.view',
  INQUIRY_TAKE: 'ga.inquiry.take',
  MAIL_DRAFT: 'ga.mail.draft',
  MAIL_SEND: 'ga.mail.send',
  GMAIL_CONNECT: 'ga.gmail.connect',
  EINSATZ_APPROVE: 'ga.einsatz.approve',
  PROCUREMENT_MANAGE: 'ga.procurement.manage',
  OVERVIEW_VIEW: 'ga.overview.view',
  MATERIAL_VIEW: 'ga.material.view',
  STRUKTUR_MANAGE: 'ga.struktur.manage',
  MAIL_SETTINGS_VIEW: 'ga.mail_settings.view',
  AUSGABE_OPERATE: 'ga.ausgabe.operate',
  DRIVE_CARD_VERIFY: 'ga.drive_card.verify',
  DRIVE_DETAILS_VIEW: 'ga.drive_details.view',
  DESK_SHIFT_MANAGE: 'ga.desk_shift.manage',
  TRIP_RELEASE: 'ga.trip.release',
  CLOSURE_VIEW: 'ga.closure.view',
  OWN_ASSIGNMENTS_VIEW: 'ga.own_assignments.view',
  /** Kontextabhängig: Ressort-Mitgliedschaft mit `can_procure` (Beschaffung im eigenen Zweig). */
  PROCUREMENT_DELEGATE: 'ga.procurement.delegate',
} as const

/**
 * Rechte eines Admins im Scope ohne Mitgliedschaft (Spiegel von `DepartmentPermissionMatrix::adminScopePermissions()`).
 * Der Superadmin hat sie in jedem Department; sein globaler Kontext liefert keine Scopes.
 */
export const ADMIN_SCOPE_PERMISSIONS = [
  DepartmentPermission.DEPARTMENT_DATA_RESET,
  DepartmentPermission.DEPARTMENT_MANAGE,
  DepartmentPermission.GROUPS_MANAGE_ALL,
  DepartmentPermission.GROUPS_VIEW_ALL,
  DepartmentPermission.JOIN_REQUESTS_MANAGE,
  DepartmentPermission.MEMBERS_MANAGE,
] as const

export type PermissionKey =
  | (typeof DepartmentPermission)[keyof typeof DepartmentPermission]
  | (typeof GrossanlassPermission)[keyof typeof GrossanlassPermission]

type PermissionSource = Pick<
  ReturnType<typeof useAuthStore>,
  'departmentPermissions' | 'adminContexts' | 'accessibleDepartmentIds' | 'globalAdminRole'
>

/**
 * Rechte der Person in einem Department: Mitgliedschafts-Rechte aus der Session, vereinigt mit den Rechten der
 * Verwaltungs-Scopes, die das Department abdecken (`accessible_department_ids` = aufgelöster Scope). Der Superadmin hat
 * überall die Admin-Zusätze, alles Weitere (auch `ga.*`) nur über eine Mitgliedschaft.
 */
export function departmentPermissionsFor(source: PermissionSource, departmentId: string | null | undefined): Set<string> {
  const granted = new Set<string>()
  if (!departmentId) return granted
  for (const key of source.departmentPermissions[departmentId] ?? []) granted.add(key)
  if (source.globalAdminRole === 'superadmin') {
    for (const key of ADMIN_SCOPE_PERMISSIONS) granted.add(key)
    return granted
  }
  const scopes = source.adminContexts?.scopes ?? []
  if (scopes.length > 0 && (source.accessibleDepartmentIds ?? []).includes(departmentId)) {
    for (const scope of scopes) for (const key of scope.permissions ?? []) granted.add(key)
  }
  return granted
}

/** `can(key)` / `canAny(keys)` für das aktive Department oder eine angegebene Department-ID. */
export function useDepartmentPermissions() {
  const authStore = useAuthStore()

  function can(key: PermissionKey, departmentId: string | null = authStore.activeDepartmentId): boolean {
    return departmentPermissionsFor(authStore, departmentId).has(key)
  }

  function canAny(keys: readonly PermissionKey[], departmentId: string | null = authStore.activeDepartmentId): boolean {
    const granted = departmentPermissionsFor(authStore, departmentId)
    return keys.some((key) => granted.has(key))
  }

  return { can, canAny }
}
