import type { Router } from 'vue-router'
import { isQrPublicHost, resolvePublicLinkOrigin } from '@/utils/appLoginUrl'

export { isQrPublicHost }

/**
 * Material-Detail in der App öffnen. Auf der QR-Subdomain volle Navigation zur Hauptdomain
 * (ematchef.*), nicht app.* — localStorage ist origin-gebunden.
 */
export function navigateToAppMaterialDetail(
  router: Router,
  departmentId: string,
  materialId: string,
  batchId?: string | null
): void {
  const path = `/${departmentId}/dep/materials/${materialId}`
  const linkOrigin = resolvePublicLinkOrigin()

  if (linkOrigin && isQrPublicHost()) {
    const params = new URLSearchParams()
    if (batchId) params.set('batch', batchId)
    const qs = params.toString()
    window.location.assign(`${linkOrigin}${path}${qs ? `?${qs}` : ''}`)
    return
  }

  const query: Record<string, string> = {}
  if (batchId) query.batch = batchId
  void router.push({
    path,
    query: Object.keys(query).length ? query : undefined,
  })
}

/** Charge im Grossanlass: Artikel mit offenem Reiter «Charge / Bestand». */
export function gaChargePath(departmentId: string, commitmentId: string): string {
  return `/${departmentId}/ga/material/items/${commitmentId}?tab=stock`
}

export function navigateToAppGaCharge(router: Router, departmentId: string, commitmentId: string): void {
  const path = gaChargePath(departmentId, commitmentId)
  const linkOrigin = resolvePublicLinkOrigin()

  if (linkOrigin && isQrPublicHost()) {
    window.location.assign(`${linkOrigin}${path}`)
    return
  }

  void router.push(path)
}

/**
 * Aktivitäts-Detail in der App öffnen (von qr.ematchef.ch).
 */
export function navigateToAppActivityDetail(
  router: Router,
  departmentId: string,
  activityId: string,
): void {
  const path = `/${departmentId}/dep/activities/${activityId}`
  const linkOrigin = resolvePublicLinkOrigin()

  if (linkOrigin && isQrPublicHost()) {
    window.location.assign(`${linkOrigin}${path}`)
    return
  }

  void router.push(path)
}

/**
 * Werkstatt-Ticket in der App öffnen (von qr.ematchef.ch) — Liste mit Ticket-Modal.
 */
export function navigateToAppWorkshopTicket(
  router: Router,
  departmentId: string,
  ticketId: string,
): void {
  const path = `/${departmentId}/dep/workshop`
  const query = `?ticket=${encodeURIComponent(ticketId)}`
  const linkOrigin = resolvePublicLinkOrigin()

  if (linkOrigin && isQrPublicHost()) {
    window.location.assign(`${linkOrigin}${path}${query}`)
    return
  }

  void router.push({ path, query: { ticket: ticketId } })
}

/** Material-Wizard mit gescanntem, noch freiem Etikett öffnen; der Code wird erst beim Speichern verbraucht. */
export function navigateToAppNewMaterialWithLabel(router: Router, departmentId: string, code: string): void {
  const path = `/${departmentId}/dep/materials`
  const linkOrigin = resolvePublicLinkOrigin()

  if (linkOrigin && isQrPublicHost()) {
    window.location.assign(`${linkOrigin}${path}?new=1&label=${encodeURIComponent(code)}`)
    return
  }

  void router.push({ path, query: { new: '1', label: code } })
}

export function navigateToAppGrossanlassCards(
  router: Router,
  departmentId: string,
): void {
  const path = `/${departmentId}/ga/settings/user-karten`
  const linkOrigin = resolvePublicLinkOrigin()

  if (linkOrigin && isQrPublicHost()) {
    window.location.assign(`${linkOrigin}${path}`)
    return
  }

  void router.push(path)
}
