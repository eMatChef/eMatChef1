import { normalizeDeptRole } from '@/utils/departmentMemberRoles'

/** Frontend-Spiegel der Backend-Matrix GrossanlassAccessRoles (§4). */

export function gaRole(role: string | null | undefined): string {
  return normalizeDeptRole(String(role || ''))
}

export function gaIsMaterialwart(role: string | null | undefined): boolean {
  return gaRole(role) === 'mw'
}

/** Überblick über alle Firmenkontakte (Anfragen, Verlauf): Postfach-Rollen und die OK-Leitung, `dc` nur lesend. */
export function gaCanSeeCompanyContacts(role: string | null | undefined): boolean {
  return gaCanWorkMailbox(role) || gaRole(role) === 'dc'
}

export function gaCanWorkMailbox(role: string | null | undefined): boolean {
  return ['mw', 'cmw', 'komm', 'spon'].includes(gaRole(role))
}

export function gaCanTakeInquiry(role: string | null | undefined): boolean {
  return ['mw', 'cmw'].includes(gaRole(role))
}

export function gaCanCreateMailDrafts(role: string | null | undefined): boolean {
  return gaRole(role) === 'mw'
}

export function gaCanSendMail(role: string | null | undefined): boolean {
  return gaRole(role) === 'mw'
}

export function gaCanConnectGmail(role: string | null | undefined): boolean {
  return gaRole(role) !== ''
}

export function gaCanManageProcurement(role: string | null | undefined): boolean {
  return ['mw', 'cmw'].includes(gaRole(role))
}

export function gaCanSeeAnlassOverview(role: string | null | undefined): boolean {
  return ['mw', 'cmw', 'dc', 'lw', 'clw'].includes(gaRole(role))
}

/** Planung/Ressorts anlassweit — Materialwart-Rollen und OK-Leitung. */
export function gaCanManagePlanung(role: string | null | undefined): boolean {
  return ['mw', 'cmw', 'dc'].includes(gaRole(role))
}

/** MW/CMW: voller Anlass-Zugriff über Dept-Rolle — keine Ressort-Flags nötig. */
export function gaDeptRoleSkipsGroupFlags(role: string | null | undefined): boolean {
  return ['mw', 'cmw'].includes(gaRole(role))
}

/** MW/CMW überall, OK-Leitung nur als Leitung dieses Ressorts oder eines Eltern-Ressorts. */
export function gaCanSetBuildStatus(
  role: string | null | undefined,
  userId: string | null | undefined,
  group: { id: string; parent_id?: string | null; leaders?: Array<{ user_id: string }>; members?: Array<{ user_id: string; is_leader?: boolean }> } | null | undefined,
  groups: Array<{ id: string; parent_id?: string | null; leaders?: Array<{ user_id: string }>; members?: Array<{ user_id: string; is_leader?: boolean }> }>,
): boolean {
  const normalized = gaRole(role)
  if (normalized === 'mw' || normalized === 'cmw') return true
  if (normalized !== 'dc' || !userId || !group) return false
  const byId = new Map(groups.map((row) => [row.id, row]))
  let current: (typeof groups)[number] | undefined = group
  const seen = new Set<string>()
  while (current && !seen.has(current.id)) {
    seen.add(current.id)
    const full: (typeof groups)[number] = byId.get(current.id) ?? current
    const leaders = full.leaders ?? full.members?.filter((member) => member.is_leader) ?? []
    if (leaders.some((member) => member.user_id === userId)) return true
    current = full.parent_id ? byId.get(full.parent_id) : undefined
  }
  return false
}

/** OK-Leitung (`dc`): Anlass-Überblick, kein Materialbetrieb. */
export function gaIsOkLeitung(role: string | null | undefined): boolean {
  return gaRole(role) === 'dc'
}

/** Bereichsleitung (`bl`): eigener Ast, Einsätze einreichen — nicht anlassweit. */
export function gaIsBereichsleitung(role: string | null | undefined): boolean {
  return gaRole(role) === 'bl'
}

/** Mitglied/Helfer (`u`, `h`): Mein Ressort, eigene Einsätze, gefilterte Aufgaben — kein Planung/Postfach. */
export function gaIsGrossanlassHelper(role: string | null | undefined): boolean {
  return ['u', 'h'].includes(gaRole(role))
}

/** Komm/Spon: Postfach + Vorlagen, ohne Beschaffungs-Kommando. */
export function gaIsMailboxOnly(role: string | null | undefined): boolean {
  return gaCanWorkMailbox(role) && !gaCanManageProcurement(role)
}

/** Benutzer-Gefahrenzone: Dept-Rollen vergeben — nur MW. */
export function gaCanManageDepartmentUsers(role: string | null | undefined): boolean {
  return gaRole(role) === 'mw'
}

/** Ressorts/Bauprojekte und Mitglieder anlassweit — MW/CMW/OK, nicht Planung. */
export function gaCanManageStruktur(role: string | null | undefined): boolean {
  return ['mw', 'cmw', 'dc'].includes(gaRole(role))
}

export function gaCanOperateAusgabe(role: string | null | undefined): boolean {
  return ['mw', 'cmw'].includes(gaRole(role))
}

/** Mini-Icon unten links am Ressort-Avatar (Anzeige, gesetzt unter Benutzer). */
export type GaDeptStageBadge = { short: string; role: string }

export function gaDeptStageBadge(role: string | null | undefined): GaDeptStageBadge | null {
  const r = gaRole(role)
  switch (r) {
    case 'mw':
      return { short: 'MW', role: r }
    case 'cmw':
      return { short: 'CMW', role: r }
    case 'dc':
      return { short: 'OK', role: r }
    case 'bl':
      return { short: 'BL', role: r }
    case 'komm':
      return { short: 'KOM', role: r }
    case 'spon':
      return { short: 'SPON', role: r }
    case 'lw':
      return { short: 'LW', role: r }
    case 'clw':
      return { short: 'CLW', role: r }
    case 'hv':
      return { short: 'HV', role: r }
    case 'subhv':
      return { short: 'SUBHV', role: r }
    case 'u':
      return { short: 'U', role: r }
    case 'h':
      return { short: 'H', role: r }
    default:
      return null
  }
}

/**
 * Helferpool: Helfer, Verfügbarkeit, Zuteilungen und Ausnahmen.
 * GA-HV/GA-SUBHV immer; GA-MW und GA-OK (`dc`) standardmässig, je per GA-Einstellung abschaltbar.
 * Nur Vorabschätzung der UI — massgeblich ist `can_manage` der Backend-Antwort.
 */
export function gaCanManageStaffing(
  role: string | null | undefined,
  allowed: { mw?: boolean; ok?: boolean } = {},
): boolean {
  const r = gaRole(role)
  if (r === 'hv' || r === 'subhv') return true
  if (r === 'mw') return allowed.mw !== false
  if (r === 'dc') return allowed.ok !== false
  return false
}

/** Personalbedarf und Deckung lesen (ohne Helfernamen): GA-HV/GA-SUBHV und die GA-Leitung. */
export function gaCanSeeStaffing(role: string | null | undefined): boolean {
  return gaCanManageStaffing(role) || ['mw', 'cmw', 'dc', 'lw', 'clw'].includes(gaRole(role))
}

/** Fahrt freigeben: Logistik; MW/CMW nur, wenn Material und Logistik ein Ressort sind. */
export function gaCanReleaseTrip(role: string | null | undefined, logisticsSeparate = false): boolean {
  return (logisticsSeparate ? ['lw', 'clw'] : ['lw', 'clw', 'mw', 'cmw']).includes(gaRole(role))
}

/** Router `requiredRoles` für Beschaffung ohne Postfach. */
export const GA_PROCUREMENT_ROUTE_ROLES = ['matwart', 'mw', 'cmw'] as const

/** Abschluss und Archivierung: sehen darf die Leitung (Freigeben nur mw, dc und der Rollenchef von lw). */
export const GA_CLOSURE_ROUTE_ROLES = ['matwart', 'mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv'] as const

export function gaCanSeeClosure(role: string | null | undefined): boolean {
  return (GA_CLOSURE_ROUTE_ROLES as readonly string[]).includes(gaRole(role))
}

/** Router: Anfragen / Vorlagen / Gmail-Inbox (`dc` nur lesend: Überblick über die Firmenkontakte). */
export const GA_MAILBOX_ROUTE_ROLES = ['matwart', 'mw', 'cmw', 'komm', 'spon', 'dc'] as const

/** Router: Standard-Mailtexte in Einstellungen (Postfach + OK-Überblick). */
export const GA_MAIL_SETTINGS_ROUTE_ROLES = [...GA_MAILBOX_ROUTE_ROLES, 'depchef', 'dc'] as const

export function gaCanSeeMailSettings(role: string | null | undefined): boolean {
  return gaCanWorkMailbox(role) || ['mw', 'cmw', 'dc'].includes(gaRole(role))
}

/** Router: Materialübersicht / Einsätze. */
export const GA_UEBERSICHT_ROUTE_ROLES = ['matwart', 'mw', 'cmw', 'depchef', 'dc'] as const

/** Router: Materialübersicht (MW/CMW/OK + Bereichsleitung). */
export const GA_MATERIAL_ROUTE_ROLES = [...GA_UEBERSICHT_ROUTE_ROLES, 'bl'] as const

/** Router: Stammdaten-Materialien — Ansicht wie Materialübersicht, Schreiben bleibt MW/CMW. */
export const GA_MATERIALS_ROUTE_ROLES = [...GA_MATERIAL_ROUTE_ROLES] as const

/** Router: Planung / Struktur / Freigabe. */
export const GA_PLANUNG_ROUTE_ROLES = [...GA_UEBERSICHT_ROUTE_ROLES] as const

/** Router: Helferpool (Verwaltung hv/subhv, Personalbedarf lesen auch MW/CMW/OK-Leitung). */
export const GA_HELFERPOOL_ROUTE_ROLES = ['matwart', 'mw', 'cmw', 'depchef', 'dc', 'hv', 'subhv', 'lw', 'clw'] as const

/** Router: Meine Einsätze (Helfer). */
export const GA_HELPER_ROUTE_ROLES = ['user', 'u', 'h'] as const

/** Stern = Chef in diesem Ressort, nicht die Systemrolle BL. */
export function gaIsChefFromGroups(
  userId: string | null | undefined,
  groups: Array<{ members?: Array<{ user_id: string; is_leader?: boolean }> }>,
): boolean {
  if (!userId) return false
  return groups.some((group) =>
    group.members?.some((member) => member.user_id === userId && member.is_leader === true),
  )
}

/** @deprecated Nutze gaIsChefFromGroups — Stern ist nicht mehr BL. */
export function gaIsBereichsleitungFromGroups(
  userId: string | null | undefined,
  groups: Array<{ members?: Array<{ user_id: string; is_leader?: boolean }> }>,
): boolean {
  return gaIsChefFromGroups(userId, groups)
}

export function gaIsHelperHomeView(
  role: string | null | undefined,
  _isBereichsleitung = false,
): boolean {
  return gaIsGrossanlassHelper(role)
}

export function gaCanSeeMaterial(
  role: string | null | undefined,
  _isBereichsleitung = false,
): boolean {
  return gaCanSeeAnlassOverview(role) || gaIsBereichsleitung(role)
}
