import apiClient from './apiClient'
import type { SupplierCatalogItem } from './supplierCatalog'

export interface SupplierShopCompany {
  id: string
  name: string
  manufacturer_key: string | null
  capabilities: string[]
}

export interface SupplierShopTemplate {
  id: string
  supplier_company_id: string
  supplier_company_name?: string
  name: string
  material_type: string
  unit_price: number | null
  currency: string
  component_count: number
}

export interface WatchlistItem {
  catalog_item_id: string
  name: string
  sku: string | null
  qty: number
  unit_price: number | null
  currency: string
  tracking_type: 'bulk' | 'serialized'
  supplier_company_id: string
  supplier_company_name: string
}

export interface CatalogImportPayload {
  catalog_item_id: string
  qty: number
  category_id?: string | null
  storage_address_id?: string | null
  purchase_date?: string | null
  serial_numbers?: string[]
}

export interface DeliveryImportPayload {
  category_id?: string | null
  storage_address_id?: string | null
  purchase_date?: string | null
  lines?: Array<{
    line_id: string
    serial_numbers?: string[]
  }>
}

export interface TemplateImportPayload {
  supplier_material_template_id: string
  name?: string
  category_id?: string | null
  storage_address_id?: string | null
  purchase_date?: string | null
  serial_number?: string | null
  components?: Array<{
    component_type: string
    serial_number?: string
    qty?: number
  }>
}

export async function listSupplierShopCompanies(
  departmentId: string,
): Promise<SupplierShopCompany[]> {
  const { data } = await apiClient.get<{ companies: SupplierShopCompany[] }>(
    `/api/departments/${departmentId}/supplier-shop/companies`,
  )
  return data.companies
}

/** Ob der Shop Artikel von Firmen bzw. Etiketten von eMatChef anbietet (für Nav-Sichtbarkeit). */
export async function getSupplierShopAvailability(
  departmentId: string,
): Promise<{ has_articles: boolean; has_labels: boolean }> {
  const { data } = await apiClient.get<{ has_articles: boolean; has_labels: boolean }>(
    `/api/departments/${departmentId}/supplier-shop/availability`,
  )
  return data
}

export interface SupplierRepairCompany {
  id: string
  name: string
  manufacturer_key: string | null
  is_favorite: boolean
  /** Vorschlag der Firma für das Kostendach (CHF) */
  default_cost_cap: string | null
}

/** Reparaturfirmen für die Werkstatt, Favoriten des Departments zuerst. */
export async function listSupplierRepairCompanies(departmentId: string): Promise<SupplierRepairCompany[]> {
  const { data } = await apiClient.get<{ companies: SupplierRepairCompany[] }>(
    `/api/departments/${departmentId}/supplier-shop/repair-companies`,
  )
  return data.companies
}

/** Firma als Favorit des Departments markieren oder entfernen; liefert die neue Liste. */
export async function setSupplierRepairCompanyFavorite(
  departmentId: string,
  companyId: string,
  favorite: boolean,
): Promise<SupplierRepairCompany[]> {
  const url = `/api/departments/${departmentId}/supplier-shop/repair-companies/${companyId}/favorite`
  const { data } = favorite
    ? await apiClient.put<{ companies: SupplierRepairCompany[] }>(url)
    : await apiClient.delete<{ companies: SupplierRepairCompany[] }>(url)
  return data.companies
}

export async function listSupplierShopCatalog(
  departmentId: string,
  supplierCompanyId?: string,
): Promise<SupplierCatalogItem[]> {
  const params = supplierCompanyId ? { supplier_company_id: supplierCompanyId } : undefined
  const { data } = await apiClient.get<{ catalog_items: SupplierCatalogItem[] }>(
    `/api/departments/${departmentId}/supplier-shop/catalog`,
    { params },
  )
  return data.catalog_items
}

export async function listSupplierShopTemplates(
  departmentId: string,
  supplierCompanyId?: string,
): Promise<SupplierShopTemplate[]> {
  const params = supplierCompanyId ? { supplier_company_id: supplierCompanyId } : undefined
  const { data } = await apiClient.get<{ material_templates: SupplierShopTemplate[] }>(
    `/api/departments/${departmentId}/supplier-shop/templates`,
    { params },
  )
  return data.material_templates
}

export async function importSupplierCatalogItem(
  departmentId: string,
  payload: CatalogImportPayload,
): Promise<{ material: Record<string, unknown>; message: string }> {
  const { data } = await apiClient.post(
    `/api/departments/${departmentId}/supplier-shop/catalog-import`,
    payload,
  )
  return data
}

export async function importSupplierTemplate(
  departmentId: string,
  payload: TemplateImportPayload,
): Promise<{ material: Record<string, unknown>; message: string }> {
  const { data } = await apiClient.post(
    `/api/departments/${departmentId}/supplier-shop/template-import`,
    payload,
  )
  return data
}

export async function importSupplierDelivery(
  departmentId: string,
  deliveryId: string,
  payload: DeliveryImportPayload = {},
): Promise<{ delivery: Record<string, unknown>; materials: Record<string, unknown>[]; message: string }> {
  const { data } = await apiClient.post(
    `/api/departments/${departmentId}/supplier-deliveries/${deliveryId}/import`,
    payload,
  )
  return data
}

const WATCHLIST_KEY = 'supplierShopWatchlist'

export function loadWatchlist(departmentId: string): WatchlistItem[] {
  try {
    const raw = localStorage.getItem(`${WATCHLIST_KEY}:${departmentId}`)
    if (!raw) return []
    const parsed = JSON.parse(raw)
    return Array.isArray(parsed) ? parsed : []
  } catch {
    return []
  }
}

export function saveWatchlist(departmentId: string, items: WatchlistItem[]): void {
  localStorage.setItem(`${WATCHLIST_KEY}:${departmentId}`, JSON.stringify(items))
}

export function watchlistBudgetTotal(items: WatchlistItem[]): number {
  return items.reduce((sum, item) => sum + (item.unit_price ?? 0) * item.qty, 0)
}
