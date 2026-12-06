import apiClient from './apiClient'
import type { CreateGrossanlassWishPayload, GrossanlassWishKind } from './grossanlassWishes'

export type GrossanlassProcurementStatus =
  | 'bedarf'
  | 'offerte_eingeholt'
  | 'budgetiert'
  | 'bestellt'
  | 'teilweise_erhalten'
  | 'erhalten'

export type GrossanlassProcurementResponsibility = 'department' | 'central'

export interface GrossanlassProcurementPoolWish {
  id: string
  round_id: string
  round_name: string
  group_id: string
  group_name: string
  wish_kind: GrossanlassWishKind
  label: string
  quantity: number
  location: string
  valid_from: string
  valid_to: string
  notes?: string | null
  category_id?: string | null
  category_name?: string | null
  category_parent_id?: string | null
  category_parent_name?: string | null
  /** null = noch nicht festgelegt */
  procurement_responsibility?: GrossanlassProcurementResponsibility | null
  quantity_unit?: string | null
  created_by_user_id?: string
  created_by_name: string
  created_at: string
  updated_at?: string
  enough_on_hand?: boolean
  enough_on_hand_source?: 'stock' | 'commitment' | null
  enough_on_hand_detail?: string | null
  enough_on_hand_ref_id?: string | null
  status?: string
  timeframe_notes?: string | null
  custom_values?: Record<string, unknown>
  received_quantity?: number
}

export interface GrossanlassProcurementQuoteSupplierAddress {
  id: string
  type: string
  name: string | null
  company: string | null
  email: string | null
  phone: string | null
  city_line: string
}

export interface GrossanlassProcurementQuote {
  /** Anfrage, auf die die Offerte antwortet. */
  inquiry_id?: string | null
  id: string
  procurement_line_id: string
  supplier: string
  supplier_address_id: string | null
  supplier_address: GrossanlassProcurementQuoteSupplierAddress | null
  amount_chf: number
  notes: string | null
  delivery_at: string | null
  lead_days: number | null
  inbound_mode?: 'pickup' | 'delivery' | null
  return_needed?: boolean
  return_at?: string | null
  selected: boolean
  pdf_filename: string | null
  pdf_url: string | null
  created_at: string
  updated_at: string
}

export interface GrossanlassProcurementQuoteContactExtract {
  text: string
  company: string | null
  name: string | null
  email: string | null
  phone: string | null
  street: string | null
  postal_code: string | null
  city: string | null
  amount_chf: number | null
}

export type GrossanlassProcurementOrderStatus = 'confirmed' | 'cancelled'
/** Grundlage der Bestellung: Offerte oder (Ausnahme, z. B. Webshop) ohne Offerte mit Begründung. */
export type GrossanlassProcurementBasisKind = 'quote' | 'no_quote'

export interface GrossanlassProcurementOrder {
  id: string
  procurement_line_id: string
  status?: GrossanlassProcurementOrderStatus
  basis_kind?: GrossanlassProcurementBasisKind
  no_quote_reason?: string | null
  /** Über der Freigrenze der Stammdaten wartet die Bestellung auf die Freigabeperson. */
  approval_status?: 'approved' | 'pending'
  approved_by_user_id?: string | null
  approved_at?: string | null
  quote_id?: string | null
  supplier?: string | null
  ordered_at: string
  delivery_at: string | null
  cost_chf: number
  order_ref: string | null
  /** Bestellte Teilmenge; null bei Bestellungen ohne Mengenangabe (= ganze Positionsmenge). */
  quantity?: number | null
  /** Wirksam bestellte Menge (0 bei Storno). */
  ordered_quantity?: number
  received_quantity?: number
  missing_quantity?: number
  /** Kauf-Charge dieser Bestellung; hier wird der Wareneingang gebucht. */
  commitment_id?: string | null
  inbound_mode?: 'pickup' | 'delivery' | null
  return_needed?: boolean
  cancelled_at?: string | null
  cancel_reason?: string | null
  notes: string | null
  created_at: string
  updated_at: string
}

/** Auswirkung geänderter Wünsche auf eine Position; verändert nie Menge, Bestellung oder Zusagen. */
export interface GrossanlassProcurementSourceChange {
  decision_required: boolean
  reasons: Array<'quantity' | 'unit'>
  source_quantity: number
  accepted_quantity: number
  line_quantity: number
  delta: number
  binding: boolean
  frozen: boolean
  can_adopt: boolean
}

export type GrossanlassProcurementLineSource = 'from_wish' | 'direct'

export interface GrossanlassProcurementLine {
  id: string
  department_id: string
  group_id: string
  group_name: string
  wish_kind: GrossanlassWishKind
  label: string
  quantity: number
  quantity_unit?: 'Stk' | 'm' | string | null
  location: string
  notes: string | null
  category_id: string | null
  category_name: string | null
  category_parent_id: string | null
  category_parent_name: string | null
  status: GrossanlassProcurementStatus
  source: GrossanlassProcurementLineSource
  cost_kind?: GrossanlassCostKind | null
  supply_mode?: 'open' | 'partner' | 'buy'
  self_organized: boolean
  organizer?: { group_id: string; group_name: string; user_id: string | null; user_name: string | null } | null
  pickup_need?: 'can' | 'must' | null
  pickup_place?: string | null
  return_needed?: boolean
  created_by_user_id: string | null
  quantity_asked: number | null
  extra_wishes?: string[]
  quantity_current: number
  quantity_delta: number | null
  merge_frozen: boolean
  wish_line_ids: string[]
  wish_count: number
  source_wishes: GrossanlassProcurementPoolWish[]
  source_vehicles?: Array<{
    id: string
    group_id: string
    group_name: string
    vehicle_label: string
    task_label: string
    quantity: number
  }>
  source_quantity_sum: number
  received_quantity_sum: number
  quantity_loaned?: number
  quantity_ordered?: number
  quantity_open?: number
  quantity_donated?: number
  quantity_covered?: number
  quantity_received?: number
  quantity_awaiting?: number
  /** Überdeckung: mehr gedeckt als Bedarf. */
  quantity_over?: number
  source_change?: GrossanlassProcurementSourceChange | null
  need_from?: string | null
  need_to?: string | null
  quotes: GrossanlassProcurementQuote[]
  selected_quote_id: string | null
  budget_chf: number | null
  /** Erste aktive Bestellung (Kompatibilität); alle Bestellungen stehen in `orders`. */
  order: GrossanlassProcurementOrder | null
  orders?: GrossanlassProcurementOrder[]
  created_at: string
  updated_at: string
}

export interface GrossanlassProcurementCategory {
  id: string
  department_id: string
  parent_id: string | null
  parent_name: string | null
  path?: string
  name: string
  sort_order: number
  rahmen_chf: number | null
  system_key: string | null
  kind?: 'package' | 'item' | string | null
}

export interface GrossanlassProcurementBundleSuggestion {
  /** «gleich»: dieselbe Bezeichnung; «ähnlich»: durch die Ähnlichkeitssuche zusammengeführt. */
  match?: 'equal' | 'similar'
  key: string
  suggested_label: string
  wish_ids: string[]
  quantity_sum: number
  wish_count: number
  wishes: GrossanlassProcurementPoolWish[]
}

export interface GrossanlassCollectorAnswer {
  label: string
  value: string
}

export interface GrossanlassCollectorItem {
  id: string
  form_purpose: 'company_tip' | 'free' | string
  round_id: string
  round_name: string
  group_id: string
  group_name: string
  label: string
  quantity: number
  location: string
  notes?: string | null
  email?: string
  suggested_categories: string[]
  answers: GrossanlassCollectorAnswer[]
  created_by_name: string
  created_at: string
}

export interface GrossanlassCollectorRoundOption {
  id: string
  name: string
}

export interface GrossanlassBedarfOverview {
  pool: GrossanlassProcurementPoolWish[]
  /** Vom Ressort selbst beschaffte Wünsche (nicht im zentralen Pool). */
  department_wishes?: GrossanlassProcurementPoolWish[]
  lines: GrossanlassProcurementLine[]
  categories: GrossanlassProcurementCategory[]
  suggestions: GrossanlassProcurementBundleSuggestion[]
  company_tips?: GrossanlassCollectorItem[]
  free_ideas?: GrossanlassCollectorItem[]
  material_rounds?: GrossanlassCollectorRoundOption[]
}

export interface GrossanlassProcurementOverview {
  can_manage?: boolean
  logistics_group_id?: string | null
  logistics_group_name?: string | null
  totals: {
    line_count: number
    rahmen_chf: number | null
    soll_chf: number
    ist_chf: number
    cash_chf?: number
    netto_chf?: number
    delta_chf: number
    rahmen_minus_ist_chf: number | null
    rahmen_minus_cash_chf?: number | null
    rahmen_minus_soll_chf: number | null
    open_quotes_count: number
    ordered_not_received_count: number
  }
  by_status: Record<string, number>
  by_kind?: GrossanlassCostKindRow[]
  by_payer?: GrossanlassCostPayerRow[]
  by_requester?: GrossanlassCostRequesterRow[]
  by_group: Array<{
    group_id: string
    group_name: string
    soll_chf: number
    ist_chf: number
    cash_chf?: number
    netto_chf?: number
    line_count: number
  }>
  by_category: Array<{
    category_id: string | null
    category_name: string | null
    parent_id: string | null
    parent_name: string | null
    rahmen_chf: number | null
    soll_chf: number
    ist_chf: number
    cash_chf?: number
    netto_chf?: number
    line_count: number
  }>
  costs?: GrossanlassCost[]
  budgets?: GrossanlassBudget[]
}

export type GrossanlassCostKind = 'purchase' | 'rental' | 'loan' | 'buy_resale' | 'ancillary'
export type GrossanlassCostStatus =
  | 'planned'
  | 'committed'
  | 'paid'
  | 'for_sale'
  | 'sold'
  | 'returned'
  | 'cancelled'
export type GrossanlassAssetTreatment = 'expense' | 'inventory'

export interface GrossanlassCostKindRow {
  cost_kind: GrossanlassCostKind
  cash_chf: number
  netto_chf: number
  soll_chf: number
  line_count: number
}

export interface GrossanlassCostPayerRow {
  payer_group_id: string | null
  payer_name: string
  rahmen_chf: number | null
  cash_chf: number
  netto_chf: number
  soll_chf: number
  line_count: number
}

export interface GrossanlassCostRequesterRow {
  group_id: string
  group_name: string
  soll_chf: number
  ist_chf: number
  cash_chf: number
  netto_chf: number
  line_count: number
}

export interface GrossanlassBudget {
  id?: string
  payer_group_id: string | null
  payer_name: string | null
  rahmen_chf: number | null
  updated_at?: string
}

export interface GrossanlassCost {
  id: string
  department_id: string
  procurement_line_id: string | null
  commitment_id: string | null
  cost_kind: GrossanlassCostKind
  asset_treatment: GrossanlassAssetTreatment | null
  requesting_group_id: string | null
  requesting_group_name: string | null
  payer_group_id: string | null
  payer_group_name: string | null
  category_id: string | null
  category_name: string | null
  label: string
  partner_address_id: string | null
  soll_chf: number | null
  cash_out_chf: number | null
  deposit_chf: number | null
  deposit_returned_chf: number | null
  proceeds_expected_chf: number | null
  proceeds_actual_chf: number | null
  status: GrossanlassCostStatus
  notes: string | null
  cash_chf: number
  netto_chf: number
  created_at: string
  updated_at: string
}

export type GrossanlassCostPayload = Partial<{
  label: string
  cost_kind: GrossanlassCostKind
  asset_treatment: GrossanlassAssetTreatment | null
  status: GrossanlassCostStatus
  procurement_line_id: string | null
  commitment_id: string | null
  requesting_group_id: string | null
  payer_group_id: string | null
  category_id: string | null
  partner_address_id: string | null
  soll_chf: number | null
  cash_out_chf: number | null
  deposit_chf: number | null
  deposit_returned_chf: number | null
  proceeds_expected_chf: number | null
  proceeds_actual_chf: number | null
  notes: string | null
}>

export async function getGrossanlassBedarfOverview(departmentId: string): Promise<GrossanlassBedarfOverview> {
  const response = await apiClient.get<GrossanlassBedarfOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/bedarf`,
  )
  return response.data
}

export async function assignGrossanlassCollectorToInquiry(
  departmentId: string,
  wishId: string,
  data: Partial<{ name: string; email: string; place: string; category_ids: string[] }> = {},
): Promise<GrossanlassBedarfOverview> {
  const response = await apiClient.post<GrossanlassBedarfOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/collector/${wishId}/to-inquiry`,
    data,
  )
  return response.data
}

export async function assignGrossanlassCollectorToMaterial(
  departmentId: string,
  wishId: string,
  data: Partial<{
    target_round_id: string
    label: string
    quantity: number
    location: string
    wish_kind: GrossanlassWishKind
  }> = {},
): Promise<GrossanlassBedarfOverview> {
  const response = await apiClient.post<GrossanlassBedarfOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/collector/${wishId}/to-material`,
    data,
  )
  return response.data
}

export async function discardGrossanlassCollectorItem(
  departmentId: string,
  wishId: string,
): Promise<GrossanlassBedarfOverview> {
  const response = await apiClient.post<GrossanlassBedarfOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/collector/${wishId}/discard`,
  )
  return response.data
}

export async function updateGrossanlassBedarfWish(
  departmentId: string,
  wishLineId: string,
  data: Partial<CreateGrossanlassWishPayload> & {
    category_id?: string | null
    procurement_responsibility?: GrossanlassProcurementResponsibility | null
  },
): Promise<GrossanlassBedarfOverview> {
  const response = await apiClient.put<GrossanlassBedarfOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/wishes/${wishLineId}`,
    data,
  )
  return response.data
}

export async function categorizeGrossanlassBedarfWishes(
  departmentId: string,
  data: {
    wish_line_ids: string[]
    category_id?: string | null
    procurement_responsibility?: GrossanlassProcurementResponsibility | null
    overwrite?: boolean
  },
): Promise<GrossanlassBedarfOverview> {
  const response = await apiClient.post<GrossanlassBedarfOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/wishes/categorize`,
    data,
  )
  return response.data
}

export type GrossanlassProcurementMatchTier = 'exact' | 'similar' | 'possible'

export interface GrossanlassProcurementLineMatch {
  line_id: string
  tier: GrossanlassProcurementMatchTier
  score: number
  reasons: string[]
  unit_compatible: boolean
  label: string
  category_id: string | null
  category_name: string | null
  category_parent_name: string | null
  quantity: number
  quantity_unit: string
  cost_kind: string | null
  supply_mode: string
  status: string
  merge_frozen: boolean
}

export async function getGrossanlassSimilarProcurementLines(
  departmentId: string,
  wishLineIds: string[],
): Promise<Record<string, GrossanlassProcurementLineMatch[]>> {
  const response = await apiClient.post<{ matches: Record<string, GrossanlassProcurementLineMatch[]> }>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/wishes/similar-lines`,
    { wish_line_ids: wishLineIds },
  )
  return response.data.matches
}

export async function getGrossanlassProcurementOverview(
  departmentId: string,
): Promise<GrossanlassProcurementOverview> {
  const response = await apiClient.get<GrossanlassProcurementOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/overview`,
  )
  return response.data
}

export async function saveGrossanlassProcurementRahmen(
  departmentId: string,
  data: {
    rahmen_chf: number | null
    categories: Array<{ category_id: string; rahmen_chf: number | null }>
    payer_budgets?: Array<{ payer_group_id: string | null; rahmen_chf: number | null }>
  },
): Promise<GrossanlassProcurementOverview> {
  const response = await apiClient.put<GrossanlassProcurementOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/overview/rahmen`,
    data,
  )
  return response.data
}

export async function listGrossanlassProcurementLines(
  departmentId: string,
  options?: { status?: string; scope?: 'direct' | 'own' },
): Promise<GrossanlassProcurementLine[]> {
  const params: Record<string, string> = {}
  if (options?.status) params.status = options.status
  if (options?.scope) params.scope = options.scope
  const response = await apiClient.get<GrossanlassProcurementLine[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines`,
    { params: Object.keys(params).length ? params : undefined },
  )
  return response.data
}

export async function createGrossanlassProcurementLine(
  departmentId: string,
  data: {
    wish_line_ids?: string[]
    vehicle_need_ids?: string[]
    label?: string
    quantity?: number
    location?: string
    group_id?: string
    wish_kind?: GrossanlassWishKind
    notes?: string | null
    category_id?: string | null
    cost_kind?: GrossanlassCostKind
    payer_group_id?: string | null
    asset_treatment?: GrossanlassAssetTreatment | null
  },
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines`,
    data,
  )
  return response.data
}

export async function createGrossanlassProcurementLineDirect(
  departmentId: string,
  data: {
    group_id: string
    label: string
    quantity?: number
    location: string
    wish_kind?: GrossanlassWishKind
    notes?: string | null
    category_id?: string | null
    cost_kind?: GrossanlassCostKind
  },
): Promise<GrossanlassProcurementLine> {
  return createGrossanlassProcurementLine(departmentId, {
    wish_line_ids: [],
    ...data,
  })
}

export async function addWishesToGrossanlassProcurementLine(
  departmentId: string,
  lineId: string,
  data: {
    wish_line_ids: string[]
    vehicle_need_ids?: string[]
    label?: string
    quantity?: number
    category_id?: string | null
    confirm_quantity_change?: boolean
  },
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/wishes`,
    data,
  )
  return response.data
}

export async function updateGrossanlassProcurementLine(
  departmentId: string,
  lineId: string,
  data: Partial<{
    label: string
    quantity: number
    location: string
    group_id: string
    notes: string | null
    category_id: string | null
    pickup_need: 'can' | 'must' | null
    supply_mode: 'open' | 'partner' | 'buy'
    cost_kind: GrossanlassCostKind
    pickup_place: string | null
    return_needed?: boolean
    quantity_unit?: string | null
  }>,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.put<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}`,
    data,
  )
  return response.data
}

export async function deleteGrossanlassProcurementLine(
  departmentId: string,
  lineId: string,
): Promise<void> {
  await apiClient.delete(`/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}`)
}

export async function listGrossanlassProcurementCategories(
  departmentId: string,
): Promise<GrossanlassProcurementCategory[]> {
  const response = await apiClient.get<GrossanlassProcurementCategory[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/categories`,
  )
  return response.data
}

export async function createGrossanlassProcurementCategory(
  departmentId: string,
  data: {
    name: string
    parent_id?: string | null
    sort_order?: number
  },
): Promise<GrossanlassProcurementCategory> {
  const response = await apiClient.post<GrossanlassProcurementCategory>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/categories`,
    data,
  )
  return response.data
}

export async function updateGrossanlassProcurementCategory(
  departmentId: string,
  categoryId: string,
  data: Partial<{
    name: string
    parent_id: string | null
    sort_order: number
  }>,
): Promise<GrossanlassProcurementCategory> {
  const response = await apiClient.put<GrossanlassProcurementCategory>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/categories/${categoryId}`,
    data,
  )
  return response.data
}

export type GrossanlassCategoryUsageLine = {
  id: string
  label: string
  quantity: number
  group_name: string
  status: string
  category_id: string
  category_name: string | null
}

export type GrossanlassCategoryUsageInquiry = {
  id: string
  name: string
}

export type GrossanlassCategoryUsage = {
  lines: GrossanlassCategoryUsageLine[]
  inquiries: GrossanlassCategoryUsageInquiry[]
}

export async function getGrossanlassProcurementCategoryUsage(
  departmentId: string,
  categoryId: string,
): Promise<GrossanlassCategoryUsage> {
  const response = await apiClient.get<GrossanlassCategoryUsage>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/categories/${categoryId}/usage`,
  )
  return response.data
}

export async function deleteGrossanlassProcurementCategory(
  departmentId: string,
  categoryId: string,
  data?: { reassign_to?: string | null },
): Promise<void> {
  await apiClient.delete(
    `/api/departments/${departmentId}/grossanlass/beschaffung/categories/${categoryId}`,
    { data: data?.reassign_to ? { reassign_to: data.reassign_to } : {} },
  )
}

export async function removeWishFromGrossanlassProcurementLine(
  departmentId: string,
  lineId: string,
  wishLineId: string,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.delete<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/wishes/${wishLineId}`,
  )
  return response.data
}

export async function createGrossanlassProcurementQuote(
  departmentId: string,
  lineId: string,
  data: {
    supplier: string
    supplier_address_id?: string | null
    inquiry_id?: string | null
    amount_chf: number
    notes?: string | null
    delivery_at?: string | null
    lead_days?: number | null
    inbound_mode?: 'pickup' | 'delivery' | null
    return_needed?: boolean
    return_at?: string | null
  },
): Promise<GrossanlassProcurementQuote> {
  const response = await apiClient.post<GrossanlassProcurementQuote>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/quotes`,
    data,
  )
  return response.data
}

export async function updateGrossanlassProcurementQuote(
  departmentId: string,
  lineId: string,
  quoteId: string,
  data: Partial<{
    supplier: string
    supplier_address_id: string | null
    amount_chf: number
    notes: string | null
    delivery_at: string | null
    lead_days: number | null
    inbound_mode?: 'pickup' | 'delivery' | null
    return_needed?: boolean
    return_at?: string | null
    agreement_item?: {
      count: number
      unit: 'Stk' | 'm'
      size: string
      note: string
      price: string
      delivery_at?: string
      inbound_mode?: 'pickup' | 'delivery'
      return_needed?: boolean
      return_at?: string
      lead_days?: string | number | null
    }
  }>,
): Promise<GrossanlassProcurementQuote> {
  const response = await apiClient.put<GrossanlassProcurementQuote>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/quotes/${quoteId}`,
    data,
  )
  return response.data
}

export async function deleteGrossanlassProcurementQuote(
  departmentId: string,
  lineId: string,
  quoteId: string,
): Promise<void> {
  await apiClient.delete(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/quotes/${quoteId}`,
  )
}

export async function selectGrossanlassProcurementQuote(
  departmentId: string,
  lineId: string,
  quoteId: string,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/quotes/${quoteId}/select`,
  )
  return response.data
}

export async function extractGrossanlassProcurementQuoteContact(
  departmentId: string,
  file: File,
): Promise<GrossanlassProcurementQuoteContactExtract> {
  const formData = new FormData()
  formData.append('pdf', file)
  const response = await apiClient.post<GrossanlassProcurementQuoteContactExtract>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/quotes/extract-contact`,
    formData,
    {
      transformRequest: [(data, headers) => {
        if (headers && typeof headers === 'object') {
          delete (headers as Record<string, unknown>)['Content-Type']
        }
        return data
      }],
    },
  )
  return response.data
}

export async function uploadGrossanlassProcurementQuotePdf(
  departmentId: string,
  lineId: string,
  quoteId: string,
  file: File,
): Promise<GrossanlassProcurementQuote> {
  const formData = new FormData()
  formData.append('pdf', file)
  const response = await apiClient.post<GrossanlassProcurementQuote>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/quotes/${quoteId}/pdf`,
    formData,
    {
      transformRequest: [(data, headers) => {
        if (headers && typeof headers === 'object') {
          delete (headers as Record<string, unknown>)['Content-Type']
        }
        return data
      }],
    },
  )
  return response.data
}

export interface GrossanlassProcurementOrderPayload {
  /** Grundlage: Offerte der Position; ohne Offerte `supplier` (telefonische Absprache). */
  quote_id?: string | null
  supplier?: string | null
  cost_chf: number
  order_ref?: string | null
  notes?: string | null
  ordered_at?: string
  delivery_at?: string | null
  /** Bestellte Teilmenge; ohne Angabe der noch offene Bedarf. */
  quantity?: number
  inbound_mode?: 'pickup' | 'delivery' | ''
  return_needed?: boolean | null
  /** Überdeckung (Leihe/Spende/andere Bestellung plus diese) bewusst bestätigen; sonst 409 `overcoverage_confirmation_required`. */
  confirm_overcoverage?: boolean
}

/** Überdeckung braucht Bestätigung (HTTP 409). */
export interface GrossanlassOvercoverageInfo {
  code: 'overcoverage_confirmation_required'
  need: number
  already_covered: number
  requested: number
  open: number
  over: number
}

export function overcoverageInfoFromError(error: unknown): GrossanlassOvercoverageInfo | null {
  const response = (error as { response?: { status?: number; data?: GrossanlassOvercoverageInfo } })?.response
  return response?.status === 409 && response.data?.code === 'overcoverage_confirmation_required' ? response.data : null
}

const linesBase = (departmentId: string) => `/api/departments/${departmentId}/grossanlass/beschaffung/lines`

/** Neue Bestellung (Teilmenge) einer Position. */
export async function createGrossanlassProcurementOrder(
  departmentId: string,
  lineId: string,
  data: GrossanlassProcurementOrderPayload,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(`${linesBase(departmentId)}/${lineId}/orders`, data)
  return response.data
}

export async function updateGrossanlassProcurementOrder(
  departmentId: string,
  lineId: string,
  orderId: string,
  data: GrossanlassProcurementOrderPayload,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.put<GrossanlassProcurementLine>(`${linesBase(departmentId)}/${lineId}/orders/${orderId}`, data)
  return response.data
}

/** Storno mit Grund; nur ohne Wareneingang und Zuteilung. */
export async function approveGrossanlassProcurementOrder(
  departmentId: string,
  lineId: string,
  orderId: string,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(`${linesBase(departmentId)}/${lineId}/orders/${orderId}/approve`)
  return response.data
}

export async function cancelGrossanlassProcurementOrder(
  departmentId: string,
  lineId: string,
  orderId: string,
  reason: string,
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(`${linesBase(departmentId)}/${lineId}/orders/${orderId}/cancel`, { reason })
  return response.data
}

/** Kompatibilität: ändert die einzige aktive Bestellung oder legt die erste an. */
export async function upsertGrossanlassProcurementOrder(
  departmentId: string,
  lineId: string,
  data: GrossanlassProcurementOrderPayload & { order_id?: string },
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.put<GrossanlassProcurementLine>(`${linesBase(departmentId)}/${lineId}/order`, data)
  return response.data
}

export async function decideGrossanlassProcurementSourceChange(
  departmentId: string,
  lineId: string,
  decision: 'adopt' | 'keep',
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/source-change`,
    { decision },
  )
  return response.data
}

export async function recordGrossanlassProcurementReceived(
  departmentId: string,
  lineId: string,
  data: {
    /** Bei mehreren Bestellungen erforderlich: die Bestellung, zu der geliefert wurde. */
    order_id?: string
    /** Diese Lieferung (Teilmenge). */
    quantity?: number
    full?: boolean
    note?: string
    allocations?: Array<{ wish_line_id: string; quantity: number }>
  },
): Promise<GrossanlassProcurementLine> {
  const response = await apiClient.post<GrossanlassProcurementLine>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/lines/${lineId}/received`,
    data,
  )
  return response.data
}

export async function listGrossanlassBudgets(departmentId: string): Promise<GrossanlassBudget[]> {
  const response = await apiClient.get<GrossanlassBudget[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/budgets`,
  )
  return response.data
}

export type GrossanlassBudgetAreaKey = 'total' | 'material' | 'logistik'

export interface GrossanlassBudgetAreaFigures {
  planned_chf: number
  expected_chf: number
  offers_chf: number
  commitments_chf: number
  ordered_chf: number
  actual_chf: number
  committed_chf: number
  remaining_chf: number
  overrun_committed_chf: number
  overrun_expected_chf: number
  over_budget: boolean
  position_count: number
  stages: Record<'bedarf' | 'offerte' | 'zusage' | 'bestellt' | 'effektiv', number>
}

export type GrossanlassBudgetAreaOverview = Record<GrossanlassBudgetAreaKey, GrossanlassBudgetAreaFigures> & {
  can_manage: boolean
}

export async function getGrossanlassBudgetAreas(departmentId: string): Promise<GrossanlassBudgetAreaOverview> {
  const response = await apiClient.get<GrossanlassBudgetAreaOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/budget-bereiche`,
  )
  return response.data
}

export async function saveGrossanlassBudgetAreaLimits(
  departmentId: string,
  data: { material_chf: number | null; logistik_chf: number | null },
): Promise<GrossanlassBudgetAreaOverview> {
  const response = await apiClient.put<GrossanlassBudgetAreaOverview>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/budget-bereiche`,
    data,
  )
  return response.data
}

export async function listGrossanlassCosts(
  departmentId: string,
  params?: Record<string, string | undefined>,
): Promise<GrossanlassCost[]> {
  const response = await apiClient.get<GrossanlassCost[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/costs`,
    { params },
  )
  return response.data
}

export async function createGrossanlassCost(
  departmentId: string,
  data: GrossanlassCostPayload,
): Promise<GrossanlassCost> {
  const response = await apiClient.post<GrossanlassCost>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/costs`,
    data,
  )
  return response.data
}

export async function updateGrossanlassCost(
  departmentId: string,
  costId: string,
  data: GrossanlassCostPayload,
): Promise<GrossanlassCost> {
  const response = await apiClient.patch<GrossanlassCost>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/costs/${costId}`,
    data,
  )
  return response.data
}

export async function deleteGrossanlassCost(departmentId: string, costId: string): Promise<void> {
  await apiClient.delete(`/api/departments/${departmentId}/grossanlass/beschaffung/costs/${costId}`)
}

export function formatChf(amount: number | null | undefined): string {
  if (amount == null || Number.isNaN(amount)) return '–'
  return new Intl.NumberFormat('de-CH', { style: 'currency', currency: 'CHF' }).format(amount)
}
