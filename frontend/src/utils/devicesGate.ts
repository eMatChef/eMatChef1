import { getWarehouseDeviceState, type WarehouseDeviceState } from '@/api/warehouseDevices'

const CACHE_MS = 30_000

let cached: { at: number; state: WarehouseDeviceState } | null = null

/** Zustand des Lager-Geräts, kurz gecacht (Router fragt bei jeder Navigation). Fehler zählen als «nicht gekoppelt». */
export async function loadWarehouseDeviceState(force = false): Promise<WarehouseDeviceState> {
  if (!force && cached && Date.now() - cached.at < CACHE_MS) return cached.state
  const state = await getWarehouseDeviceState().catch((): WarehouseDeviceState => ({ paired: false }))
  cached = { at: Date.now(), state }
  return state
}

export function forgetWarehouseDeviceState(): void {
  cached = null
}

export type DevicesGateTarget =
  | { name: 'DevicesPair' }
  | { name: 'DevicesUnlock'; query?: { redirect: string } }
  | { path: string }
  | null

/**
 * Wohin eine Navigation auf `devices.` muss (Entscheid PO, 2026-12-17): ungekoppelt → Kopplung, gekoppelt ohne Sitzung →
 * Entsperren, fremdes oder kein Department → das Department des Geräts. `null` = darf weiter.
 */
export function devicesGateTarget(
  state: WarehouseDeviceState,
  loggedIn: boolean,
  path: string,
  departmentId: string | undefined,
): DevicesGateTarget {
  if (!state.paired) return { name: 'DevicesPair' }
  if (!loggedIn) {
    return path === '/' || path === '/login' ? { name: 'DevicesUnlock' } : { name: 'DevicesUnlock', query: { redirect: path } }
  }
  const home = `/${state.department.id}`
  if (path === '/' || path === '/login') return { path: home }
  if (departmentId && departmentId !== state.department.id) return { path: home }
  return null
}
