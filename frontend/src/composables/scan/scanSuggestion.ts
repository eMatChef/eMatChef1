import type { SearchSuggestion } from '@/composables/useSearchNavigation'
import { gaChargePath } from '@/utils/qrAppNavigation'
import { qrInternalTarget } from '@/utils/qrRoute'
import type { ScanResolveResult } from './useScanResolve'

function nameOf(value: unknown): string | null {
  if (!value || typeof value !== 'object') return null
  const o = value as Record<string, unknown>
  const name = o.name ?? o.title
  return typeof name === 'string' && name.trim() ? name.trim() : null
}

/** Header-Suche: aufgelöster Scan als Vorschlag (Material/Charge, Aktivität, Reparatur). null = normale Textsuche. */
export function scanResultToSuggestion(result: ScanResolveResult, departmentId: string): SearchSuggestion | null {
  if (result.kind === 'material_code') {
    const { material, batch } = result.lookup
    return {
      id: batch.id,
      label: material.name,
      type: 'material',
      path: `/${departmentId}/dep/materials/${material.id}?batch=${encodeURIComponent(batch.id)}`,
    }
  }
  if (result.kind === 'material') {
    const { id, name } = result.material
    return { id, label: name, type: 'material', path: `/${departmentId}/dep/materials/${id}` }
  }
  if (result.kind !== 'qr') return null
  const target = qrInternalTarget(result.response)
  if (!target || target.departmentId !== departmentId) return null
  const data = result.response.data ?? {}
  if (target.kind === 'material') {
    const query = target.batchId ? `?batch=${encodeURIComponent(target.batchId)}` : ''
    return {
      id: target.batchId ?? target.materialId,
      label: nameOf(data.material) ?? result.code,
      type: 'material',
      path: `/${departmentId}/dep/materials/${target.materialId}${query}`,
    }
  }
  if (target.kind === 'ga_charge') {
    return { id: target.commitmentId, label: nameOf(data.material) ?? result.code, type: 'material', path: gaChargePath(departmentId, target.commitmentId) }
  }
  if (target.kind === 'activity') {
    return { id: target.activityId, label: nameOf(data.activity) ?? result.code, type: 'activity', path: `/${departmentId}/dep/activities/${target.activityId}` }
  }
  return {
    id: target.ticketId,
    label: nameOf(data.workshop) ?? result.code,
    type: 'reparatur',
    path: `/${departmentId}/dep/workshop?ticket=${encodeURIComponent(target.ticketId)}`,
  }
}
