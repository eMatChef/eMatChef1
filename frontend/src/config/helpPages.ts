/**
 * Verzeichnis aller benannten Routen für die Hilfe (drei Stufen, Entscheid PO 2026-10-28): Schnellhilfe der Seite →
 * interne Hilfe mit Touren → Docs-Seite auf docs.ematchef.ch.
 *
 * - `area` trennt die Docs-Struktur: `/de/hilfe/department|grossanlass/<topic>`; `account` (Profil) liegt unter
 *   `department`, `admin`/`supplier`/`public`/`dev` haben keine Schnellhilfe.
 * - `topic` ist die Kennung der Schnellhilfe: Grossanlass → `GA_HELP_TOPICS` (`config/gaHelp.ts`), Department und
 *   Profil → `DEPARTMENT_HELP_TOPICS` unten (Texte unter `help.quick.topics.<id>`). Ohne `topic` hat die Seite noch
 *   keine eigene Schnellhilfe (GA: Ersatzthema `overview`); `helpPages.spec.ts` zählt diese Lücken.
 * - Jede neue Route braucht hier einen Eintrag (Test schlägt sonst fehl).
 */
export type HelpArea = 'department' | 'grossanlass' | 'account' | 'admin' | 'supplier' | 'public' | 'dev'

export type HelpPage = { area: HelpArea; topic?: string }

/** Themen der Schnellhilfe ausserhalb des Grossanlasses (Department, Profil). */
export const DEPARTMENT_HELP_TOPICS = [
  'dashboard', 'activities', 'activityPack', 'materials', 'accounting', 'contacts', 'tasks', 'notifications',
  'search', 'workshop', 'statistics', 'devices', 'mail', 'verwaltung', 'profile',
] as const

export type DepartmentHelpTopic = (typeof DEPARTMENT_HELP_TOPICS)[number]

export const HELP_PAGES: Record<string, HelpPage> = {
  ActivityDetailTab: { area: 'department', topic: 'activities' },
  DepartmentEntry: { area: 'department', topic: 'dashboard' },
  SupplierShop: { area: 'supplier' },
  DevDisplayTemplate: { area: 'dev' },
  GrossanlassDisplayDemo: { area: 'grossanlass', topic: 'displays' },
  HelperAccessPublic: { area: 'public' },
  QrMaterialDemo: { area: 'public' },
  QrMaterialDemoDetail: { area: 'public' },
  QrResolve: { area: 'public' },
  PublicDisplayEntry: { area: 'public' },
  DisplayHome: { area: 'public' },
  DisplayDevice: { area: 'public' },
  DisplayPairConfirm: { area: 'public' },
  DevicesPairConfirm: { area: 'public' },
  DevicesPair: { area: 'public' },
  DevicesUnlock: { area: 'public' },
  DisplayPreview: { area: 'public' },
  PublicDepartmentDisplay: { area: 'public' },
  LandingHome: { area: 'public' },
  Blog: { area: 'public' },
  BlogPost: { area: 'public' },
  Faq: { area: 'public' },
  Tos: { area: 'public' },
  Impressum: { area: 'public' },
  Login: { area: 'public' },
  Register: { area: 'public' },
  ForgotPassword: { area: 'public' },
  ResetPassword: { area: 'public' },
  DevUiPlayground: { area: 'dev' },
  SitePageEditor: { area: 'admin' },
  SiteGeneralEditor: { area: 'admin' },
  VerifyEmail: { area: 'public' },
  PendingAssignment: { area: 'account', topic: 'profile' },
  SuperadminHomeDashboard: { area: 'admin' },
  AdminGlobalAddresses: { area: 'admin' },
  AdminSupplierGlobalReview: { area: 'admin' },
  AdminSupplierCompanies: { area: 'admin' },
  AdminJsLeihkatalog: { area: 'admin' },
  AdminPrintCatalog: { area: 'admin' },
  AdminDashboard: { area: 'admin' },
  AdminSupportRequests: { area: 'admin' },
  AdminJobs: { area: 'admin' },
  AdminIntegrations: { area: 'admin' },
  AdminSecurityMonitoring: { area: 'admin' },
  AdminSecurityMonitoringAlerts: { area: 'admin' },
  AdminSecurityMonitoringSettings: { area: 'admin' },
  AdminSettingsOrganisations: { area: 'admin' },
  AdminSettingsDepartments: { area: 'admin' },
  AdminSettingsUsers: { area: 'admin' },
  AdminUserOrgOverview: { area: 'admin' },
  AdminMailVersand: { area: 'admin' },
  AdminMailEinstellungen: { area: 'admin' },
  AdminMailLog: { area: 'admin' },
  AdminVerwaltungPermissions: { area: 'admin' },
  AdminGlobalTemplates: { area: 'admin' },
  SupplierDashboard: { area: 'supplier' },
  SupplierProfile: { area: 'supplier' },
  SupplierTeam: { area: 'supplier' },
  SupplierCatalog: { area: 'supplier' },
  SupplierDeliveries: { area: 'supplier' },
  SupplierTemplates: { area: 'supplier' },
  SupplierRepairs: { area: 'supplier' },
  SupplierRepairTemplates: { area: 'supplier' },
  Profile: { area: 'account', topic: 'profile' },
  ProfileLogin: { area: 'account', topic: 'profile' },
  ProfileDevices: { area: 'account', topic: 'profile' },
  ProfileSecurity: { area: 'account', topic: 'profile' },
  ProfileEmails: { area: 'account', topic: 'profile' },
  ProfileIdentities: { area: 'account', topic: 'profile' },
  ProfileDepartments: { area: 'account', topic: 'profile' },
  DevicesPackSession: { area: 'department', topic: 'activityPack' },
  GrossanlassDashboard: { area: 'grossanlass', topic: 'overview' },
  GrossanlassNotificationsCenter: { area: 'grossanlass', topic: 'overview' },
  TasksGaMine: { area: 'grossanlass', topic: 'aufgaben' },
  TasksGaMaster: { area: 'grossanlass', topic: 'aufgaben' },
  GrossanlassAbteilungsmat: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMeinRessort: { area: 'grossanlass', topic: 'meinRessort' },
  GrossanlassMeineEinsaetze: { area: 'grossanlass', topic: 'einsaetze' },
  GrossanlassHelferauftragPrint: { area: 'grossanlass', topic: 'einsaetze' },
  GrossanlassFahrzeugWuensche: { area: 'grossanlass', topic: 'vehicles' },
  GrossanlassRoundDetail: { area: 'grossanlass', topic: 'planungsuebersicht' },
  GrossanlassGastVorschau: { area: 'grossanlass', topic: 'gastVorschau' },
  GrossanlassHilfe: { area: 'grossanlass' },
  GrossanlassPlanung: { area: 'grossanlass', topic: 'planungsuebersicht' },
  GrossanlassPlanungWuensche: { area: 'grossanlass', topic: 'wuensche' },
  GrossanlassPlanungAuftraege: { area: 'grossanlass', topic: 'bauauftraege' },
  GrossanlassPlanungTransporte: { area: 'grossanlass', topic: 'dispatch' },
  GrossanlassPlanungBelegung: { area: 'grossanlass', topic: 'planungsuebersicht' },
  GrossanlassPlanungKonflikte: { area: 'grossanlass', topic: 'planungsuebersicht' },
  GrossanlassPlanungStammdaten: { area: 'grossanlass', topic: 'stammdaten' },
  GrossanlassRessorts: { area: 'grossanlass', topic: 'ressorts' },
  GrossanlassEinstellungenStandorte: { area: 'grossanlass', topic: 'standorte' },
  GrossanlassEinstellungenKategorien: { area: 'grossanlass', topic: 'kategorien' },
  GrossanlassEinstellungenAnfragenEmail: { area: 'grossanlass', topic: 'anfragenEmail' },
  GrossanlassPlanungStruktur: { area: 'grossanlass', topic: 'teilnehmer' },
  GrossanlassPlanungFreigabe: { area: 'grossanlass', topic: 'freigabe' },
  GrossanlassEinstellungenBenutzer: { area: 'grossanlass', topic: 'overview' },
  GrossanlassKosten: { area: 'grossanlass', topic: 'kosten' },
  GrossanlassAbschluss: { area: 'grossanlass', topic: 'abschluss' },
  GrossanlassBeschaffungBedarf: { area: 'grossanlass', topic: 'bedarf' },
  GrossanlassBeschaffungAnfragen: { area: 'grossanlass', topic: 'anfragen' },
  GrossanlassBeschaffungOfferten: { area: 'grossanlass', topic: 'offerten' },
  GrossanlassBeschaffungZusagen: { area: 'grossanlass', topic: 'zusagen' },
  GrossanlassBeschaffungBestellungen: { area: 'grossanlass', topic: 'bestellungen' },
  GrossanlassBeschaffungBudget: { area: 'grossanlass', topic: 'kosten' },
  GrossanlassFahrzeugeWuensche: { area: 'grossanlass', topic: 'vehicles' },
  GrossanlassFahrzeugeFuhrpark: { area: 'grossanlass', topic: 'vehicles' },
  GrossanlassFahrzeugArtikel: { area: 'grossanlass', topic: 'vehicles' },
  GrossanlassMaterial: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterials: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialsLeihweise: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialsGaeste: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialsJs: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialsArtikel: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialWareneingang: { area: 'grossanlass', topic: 'wareneingang' },
  GrossanlassMaterialAusgabe: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialPack: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialWeiterverkauf: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassMaterialShop: { area: 'grossanlass', topic: 'shop' },
  ShopPublic: { area: 'public' },
  ShopOfferPublic: { area: 'public' },
  ShopHome: { area: 'public' },
  GrossanlassMaterialRueckbau: { area: 'grossanlass', topic: 'materialflow' },
  GrossanlassDisplays: { area: 'grossanlass', topic: 'displays' },
  GrossanlassDisplayLayoutEditor: { area: 'grossanlass', topic: 'displays' },
  GrossanlassDisplaysDemo: { area: 'grossanlass', topic: 'displays' },
  GrossanlassHelferpool: { area: 'grossanlass', topic: 'helferpool' },
  GrossanlassLogistik: { area: 'grossanlass', topic: 'dispatch' },
  GrossanlassLogistikDisposition: { area: 'grossanlass', topic: 'dispatch' },
  GrossanlassWerkstatt: { area: 'grossanlass', topic: 'werkstatt' },
  Dashboard: { area: 'department', topic: 'dashboard' },
  DepartmentGlobalAddresses: { area: 'department', topic: 'verwaltung' },
  Jobs: { area: 'department', topic: 'verwaltung' },
  SupportRequests: { area: 'department', topic: 'verwaltung' },
  DepartmentVerwaltungOrganisations: { area: 'department', topic: 'verwaltung' },
  DepartmentVerwaltungDepartments: { area: 'department', topic: 'verwaltung' },
  DepartmentMailVersand: { area: 'department', topic: 'mail' },
  DepartmentMailEinstellungen: { area: 'department', topic: 'mail' },
  DepartmentMailLog: { area: 'department', topic: 'mail' },
  DepartmentVerwaltungPermissions: { area: 'department', topic: 'verwaltung' },
  DepartmentPrintCatalog: { area: 'department', topic: 'verwaltung' },
  Activities: { area: 'department', topic: 'activities' },
  ActivityPackJourney: { area: 'department', topic: 'activityPack' },
  ActivityDetail: { area: 'department', topic: 'activities' },
  Materials: { area: 'department', topic: 'materials' },
  MaterialsTabAll: { area: 'department', topic: 'materials' },
  MaterialsTabCombos: { area: 'department', topic: 'materials' },
  MaterialsTabVirtualCombos: { area: 'department', topic: 'materials' },
  MaterialsTabConsumables: { area: 'department', topic: 'materials' },
  MaterialsTabFood: { area: 'department', topic: 'materials' },
  MaterialsTabStorage: { area: 'department', topic: 'materials' },
  MaterialDetail: { area: 'department', topic: 'materials' },
  AccountingOverview: { area: 'department', topic: 'accounting' },
  AccountingCostCenters: { area: 'department', topic: 'accounting' },
  AccountingBookings: { area: 'department', topic: 'accounting' },
  AccountingGroupCosts: { area: 'department', topic: 'accounting' },
  AccountingMaterialCosts: { area: 'department', topic: 'accounting' },
  AccountingAmortization: { area: 'department', topic: 'accounting' },
  AccountingBudget: { area: 'department', topic: 'accounting' },
  Contacts: { area: 'department', topic: 'contacts' },
  ContactDetail: { area: 'department', topic: 'contacts' },
  Tasks: { area: 'department', topic: 'tasks' },
  TasksGeneral: { area: 'department', topic: 'tasks' },
  TasksInventory: { area: 'department', topic: 'tasks' },
  TasksPrint: { area: 'department', topic: 'tasks' },
  NotificationsCenter: { area: 'department', topic: 'notifications' },
  GlobalSearch: { area: 'department', topic: 'search' },
  Workshop: { area: 'department', topic: 'workshop' },
  Statistics: { area: 'department', topic: 'statistics' },
  HelpRoot: { area: 'department' },
  HelpDokumentation: { area: 'department' },
  HelpTours: { area: 'department' },
  HelpTextEditor: { area: 'department' },
  HelpDocsPageEditor: { area: 'department' },
  DevicesHome: { area: 'department', topic: 'devices' },
}

const DOCS_ORIGIN = 'https://docs.ematchef.ch'

export function helpPageForRoute(name: unknown): HelpPage | null {
  return typeof name === 'string' ? (HELP_PAGES[name] ?? null) : null
}

/** Thema der Department-Schnellhilfe für eine Route (nur Bereiche `department`/`account`). */
export function departmentHelpTopicForRoute(name: unknown): DepartmentHelpTopic | null {
  const page = helpPageForRoute(name)
  if (!page?.topic || (page.area !== 'department' && page.area !== 'account')) return null
  return (DEPARTMENT_HELP_TOPICS as readonly string[]).includes(page.topic) ? (page.topic as DepartmentHelpTopic) : null
}

/** Docs-Seite eines Themas; Department und Profil teilen sich den Bereich `department`. */
export function helpDocsUrl(area: 'department' | 'grossanlass', topic?: string | null): string {
  return `${DOCS_ORIGIN}/de/hilfe/${area}/${topic ?? ''}`
}

export const helpQuickKey = {
  title: (id: string) => `help.quick.topics.${id}.title`,
  summary: (id: string) => `help.quick.topics.${id}.summary`,
  point: (id: string, pointId: string) => `help.quick.topics.${id}.${pointId}`,
}
