/**
 * Lager-Subdomain devices.ematchef.ch (lokal: devices.ematchef.test).
 */

import { normalizeDeptRole } from '@/utils/departmentMemberRoles'

const devicesHost = (import.meta.env.VITE_DEVICES_HOST || '').trim().toLowerCase()

export function getDevicesHost(): string {
  return devicesHost
}

export function isDevicesHost(): boolean {
  if (typeof window === 'undefined') return false
  const host = window.location.hostname.toLowerCase()
  if (devicesHost && host === devicesHost) return true
  return host.startsWith('devices.')
}

/** Origin der Lager-Subdomain (gleicher Port wie aktuelle Seite). */
export function getDevicesOrigin(): string {
  if (typeof window === 'undefined') return ''
  const protocol = window.location.protocol || 'http:'
  const port = window.location.port
  const host = devicesHost || (window.location.hostname.toLowerCase().startsWith('devices.')
    ? window.location.hostname.toLowerCase()
    : '')
  if (!host) return ''
  return `${protocol}//${host}${port ? `:${port}` : ''}`
}

/** Vollständige URL auf devices.-Host (Pfad mit führendem Slash). */
export function buildDevicesUrl(path: string): string {
  const origin = getDevicesOrigin()
  const normalized = path.startsWith('/') ? path : `/${path}`
  if (!origin) return normalized
  return `${origin}${normalized}`
}

export function getDevicesHomeUrl(departmentId: string): string {
  const dept = departmentId.trim()
  return buildDevicesUrl(`/${encodeURIComponent(dept)}`)
}

export function getDevicesPackSessionUrl(departmentId: string, activityId: string): string {
  const dept = departmentId.trim()
  const act = activityId.trim()
  return buildDevicesUrl(`/${encodeURIComponent(dept)}/dep/pack/${encodeURIComponent(act)}`)
}

/** Lagerrollen mit Zugriff auf devices. (Entscheid PO, 2026-12-17); Admins nicht automatisch. */
export const DEVICES_WAREHOUSE_ROLES = ['mw', 'cmw', 'dc', 'lw', 'clw'] as const

/** Lager-Geräte koppeln und verwalten: nur mw und dc. */
export function canManageWarehouseDevices(departmentRole: string | null | undefined): boolean {
  return ['mw', 'dc'].includes(normalizeDeptRole(String(departmentRole || '')))
}

export function canAccessDevicesWarehouse(departmentRole: string | null | undefined): boolean {
  // Neuaufbau-Rollen kommen mit Präfix (`dep-mw`, `ga-dc`), die Liste rechnet in Kurzform.
  const role = normalizeDeptRole(String(departmentRole || ''))
  return DEVICES_WAREHOUSE_ROLES.some((r) => r === role)
}

const PINNED_DEPT_KEY = 'devices_pinned_department_id'

export function getPinnedDepartmentId(): string | null {
  const raw = localStorage.getItem(PINNED_DEPT_KEY)
  return raw && raw.trim() !== '' ? raw.trim() : null
}

export function setPinnedDepartmentId(departmentId: string): void {
  localStorage.setItem(PINNED_DEPT_KEY, departmentId.trim())
}

export function clearPinnedDepartmentId(): void {
  localStorage.removeItem(PINNED_DEPT_KEY)
}

/**
 * Auf devices.-Host: Marketing/Admin-Pfade nicht anzeigen; Login bleibt.
 */
export function applyDevicesHostRedirects(path: string): boolean {
  if (!isDevicesHost() || typeof window === 'undefined') return false

  const mainSite = (import.meta.env.VITE_MAIN_SITE_ORIGIN || 'https://ematchef.ch').trim().replace(/\/$/, '')

  if (['/impressum', '/tos', '/blog', '/faq', '/datenschutz'].includes(path)) {
    if (mainSite) {
      window.location.replace(mainSite + (path === '/datenschutz' ? '/tos#datenschutz' : path))
      return true
    }
  }

  return false
}
