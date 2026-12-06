import apiClient from './apiClient'

export type GrossanlassInquiryStatus =
  | 'entwurf'
  | 'gesendet'
  | 'antwort'
  | 'zusage'
  | 'absage'
  | 'vorschlag'

export type GrossanlassInquiryAgreementItem = {
  id: string
  label: string
  quantity: number
  category_name?: string
  yes: boolean | null
  count: number
  unit: 'Stk' | 'm'
  period: string
  size: string
  price: string
  kind: 'loan' | 'rental' | 'purchase' | ''
  note: string
  delivery_at?: string
  inbound_mode?: 'pickup' | 'delivery' | ''
  return_needed?: boolean
  return_at?: string
  lead_days?: number | string | null
}

export type GrossanlassInquiryAgreement = {
  collaborate: boolean | null
  reason?: string
  items: GrossanlassInquiryAgreementItem[]
}

export type GrossanlassInquiryThreadEntry = {
  who: 'ok' | 'firm' | string
  text: string
  at?: string
  from?: string
  subject?: string
  kind?: string
  via?: 'phone' | 'mail' | 'mailbox' | string
  deal?: 'open' | 'loan' | 'rental' | 'purchase' | 'no' | string
  agreement?: GrossanlassInquiryAgreement
  gmail_message_id?: string
}

export type GrossanlassInquiryConversationMessage = {
  who: 'ok' | 'firm' | string
  text: string
  at?: string
  from?: string
  subject?: string
}

export type GrossanlassInquiryConversation = {
  sent: GrossanlassInquiryConversationMessage[]
  replies: GrossanlassInquiryConversationMessage[]
  history: { text: string; at?: string }[]
  gmail_open_url: string | null
}

export type GrossanlassGmailUnmatched = {
  id: string
  gmail_message_id: string
  gmail_thread_id: string
  from_email: string
  from_name: string
  subject: string
  body: string
  received_at: string
  gmail_open_url: string | null
}

export type GrossanlassGmailSyncResult = {
  updated: GrossanlassInquiry[]
  unmatched: GrossanlassGmailUnmatched[]
  ignored: number
}

export type GrossanlassInquiry = {
  id: string
  reference?: string
  name: string
  email: string
  place: string
  latitude?: number | null
  longitude?: number | null
  website: string
  offering: string
  notes: string
  contact_name?: string
  contact_salutation?: string
  contact_first_name?: string
  contact_last_name?: string
  phone: string
  category_ids: string[]
  line_ids?: string[]
  asked_via?: 'phone' | 'mail' | 'mailbox' | null
  asked_at?: string | null
  asked_lines?: Array<{ id: string; label: string; quantity: number }>
  status: GrossanlassInquiryStatus
  tip_from: string | null
  tip_wish_id: string | null
  tip_submitted_by: {
    user_id: string
    name: string
    email: string
  } | null
  thread: GrossanlassInquiryThreadEntry[]
  gmail_draft_id?: string | null
  gmail_thread_id?: string | null
  gmail_message_id?: string | null
  gmail_open_url?: string | null
  /** Dieselbe Firma (gleiche E-Mail) wurde schon angeschrieben. */
  already_in_contact?: boolean
  contact_inquiry_ids?: string[]
  created_at: string
  updated_at: string
}

export type GrossanlassInquiryWrite = {
  name: string
  email?: string
  place?: string
  latitude?: number | null
  longitude?: number | null
  website?: string
  offering?: string
  notes?: string
  contact_name?: string
  contact_salutation?: string
  contact_first_name?: string
  contact_last_name?: string
  phone?: string
  category_ids?: string[] | string
  line_ids?: string[]
  status?: GrossanlassInquiryStatus
}

export async function getGrossanlassInquiries(departmentId: string): Promise<GrossanlassInquiry[]> {
  const response = await apiClient.get<GrossanlassInquiry[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen`,
  )
  return response.data
}

export type GrossanlassInquirySuggestion = { asked: boolean; inquiry: GrossanlassInquiry }

/** Firmen, deren Kategorie zur Kategorie der Bedarfsposition passt (schon Angefragte am Ende). */
export async function suggestGrossanlassInquiries(departmentId: string, lineId: string): Promise<GrossanlassInquirySuggestion[]> {
  const response = await apiClient.get<GrossanlassInquirySuggestion[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/suggest`,
    { params: { line_id: lineId } },
  )
  return response.data
}

export async function getGrossanlassInquiryConversation(
  departmentId: string,
  inquiryId: string,
): Promise<GrossanlassInquiryConversation> {
  const response = await apiClient.get<GrossanlassInquiryConversation>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}/conversation`,
  )
  return {
    sent: Array.isArray(response.data.sent) ? response.data.sent : [],
    replies: Array.isArray(response.data.replies) ? response.data.replies : [],
    history: Array.isArray(response.data.history) ? response.data.history : [],
    gmail_open_url: response.data.gmail_open_url ?? null,
  }
}

export async function createGrossanlassInquiry(
  departmentId: string,
  data: GrossanlassInquiryWrite,
): Promise<GrossanlassInquiry> {
  const response = await apiClient.post<GrossanlassInquiry>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen`,
    data,
  )
  return response.data
}

export async function updateGrossanlassInquiry(
  departmentId: string,
  inquiryId: string,
  data: Partial<GrossanlassInquiryWrite>,
): Promise<GrossanlassInquiry> {
  const response = await apiClient.patch<GrossanlassInquiry>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}`,
    data,
  )
  return response.data
}

export async function deleteGrossanlassInquiry(departmentId: string, inquiryId: string): Promise<void> {
  await apiClient.delete(`/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}`)
}

export async function deleteGrossanlassInquiries(
  departmentId: string,
  ids: string[],
): Promise<{ ok: true; deleted: string[] }> {
  const response = await apiClient.post<{ ok: true; deleted: string[] }>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/bulk-delete`,
    { ids },
  )
  return response.data
}

export async function importGrossanlassInquiryTips(departmentId: string): Promise<GrossanlassInquiry[]> {
  const response = await apiClient.post<GrossanlassInquiry[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/from-tips`,
  )
  return response.data
}

export type GrossanlassInquiryCsvResult = {
  created: GrossanlassInquiry[]
  skipped: number
  errors: { line: number; message: string }[]
}

export async function importGrossanlassInquiryCsv(
  departmentId: string,
  csv: string,
): Promise<GrossanlassInquiryCsvResult> {
  const response = await apiClient.post<GrossanlassInquiryCsvResult>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/import-csv`,
    { csv },
  )
  return {
    created: Array.isArray(response.data.created) ? response.data.created : [],
    skipped: Number(response.data.skipped) || 0,
    errors: Array.isArray(response.data.errors) ? response.data.errors : [],
  }
}

export async function downloadGrossanlassInquiryMaterialPdf(
  departmentId: string,
  inquiryId: string,
): Promise<{ blob: Blob; filename: string }> {
  const response = await apiClient.get<Blob>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}/material-pdf`,
    { responseType: 'blob' },
  )
  const header = String(response.headers['content-disposition'] ?? '')
  const match = /filename="([^"]+)"/.exec(header)
  return {
    blob: response.data,
    filename: match?.[1] || 'materialliste.pdf',
  }
}

export async function markGrossanlassInquiriesSent(
  departmentId: string,
  ids: string[],
  manual = false,
  via?: 'phone' | 'mail',
): Promise<GrossanlassInquiry[]> {
  const response = await apiClient.post<GrossanlassInquiry[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/mark-sent`,
    { ids, manual, ...(via ? { via } : {}) },
  )
  return response.data
}

export async function recordGrossanlassInquiryChannel(
  departmentId: string,
  inquiryId: string,
  data: {
    via: 'phone' | 'mail'
    text?: string
    deal?: string
    reply?: string
    agreement?: GrossanlassInquiryAgreement
  },
): Promise<GrossanlassInquiry> {
  const response = await apiClient.post<GrossanlassInquiry>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}/channel-note`,
    data,
  )
  return response.data
}

export async function recordGrossanlassInquiryReply(
  departmentId: string,
  inquiryId: string,
  text?: string,
): Promise<GrossanlassInquiry> {
  const response = await apiClient.post<GrossanlassInquiry>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}/reply`,
    { text },
  )
  return response.data
}

export async function createGrossanlassInquiryDrafts(
  departmentId: string,
  ids: string[],
  overrides?: Record<string, { subject?: string; body?: string; pdf_items?: string[] }>,
): Promise<GrossanlassInquiry[]> {
  const response = await apiClient.post<GrossanlassInquiry[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/create-drafts`,
    { ids, overrides: overrides && Object.keys(overrides).length ? overrides : undefined },
  )
  return response.data
}

export async function syncGrossanlassInquiryGmail(departmentId: string): Promise<GrossanlassGmailSyncResult> {
  const response = await apiClient.post<GrossanlassGmailSyncResult | GrossanlassInquiry[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/sync-gmail`,
  )
  const data = response.data
  if (Array.isArray(data)) {
    return { updated: data, unmatched: [], ignored: 0 }
  }
  return {
    updated: Array.isArray(data.updated) ? data.updated : [],
    unmatched: Array.isArray(data.unmatched) ? data.unmatched : [],
    ignored: Number(data.ignored) || 0,
  }
}

export async function getGrossanlassGmailUnmatched(departmentId: string): Promise<GrossanlassGmailUnmatched[]> {
  const response = await apiClient.get<GrossanlassGmailUnmatched[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/unmatched`,
  )
  return Array.isArray(response.data) ? response.data : []
}

export async function assignGrossanlassGmailUnmatched(
  departmentId: string,
  unmatchedId: string,
  inquiryId: string,
): Promise<{ inquiry: GrossanlassInquiry; unmatched: GrossanlassGmailUnmatched[] }> {
  const response = await apiClient.post<{ inquiry: GrossanlassInquiry; unmatched: GrossanlassGmailUnmatched[] }>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/unmatched/${unmatchedId}/assign`,
    { inquiry_id: inquiryId },
  )
  return response.data
}

export async function discardGrossanlassGmailUnmatched(
  departmentId: string,
  unmatchedId: string,
): Promise<GrossanlassGmailUnmatched[]> {
  const response = await apiClient.post<GrossanlassGmailUnmatched[]>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/unmatched/${unmatchedId}/discard`,
  )
  return Array.isArray(response.data) ? response.data : []
}

export async function unmatchedToGrossanlassInquiry(
  departmentId: string,
  unmatchedId: string,
  data: { name?: string; email?: string; place?: string } = {},
): Promise<{ inquiry: GrossanlassInquiry; unmatched: GrossanlassGmailUnmatched[] }> {
  const response = await apiClient.post<{ inquiry: GrossanlassInquiry; unmatched: GrossanlassGmailUnmatched[] }>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/unmatched/${unmatchedId}/to-inquiry`,
    data,
  )
  return response.data
}

export async function createGrossanlassInquiryReplyDraft(
  departmentId: string,
  inquiryId: string,
  kind: string,
): Promise<GrossanlassInquiry> {
  const response = await apiClient.post<GrossanlassInquiry>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/${inquiryId}/reply-draft`,
    { kind },
  )
  return response.data
}

export type GrossanlassInquiryGeocodeResult = {
  updated: GrossanlassInquiry[]
  geocoded: number
  remaining: number
}

export async function geocodeGrossanlassInquiries(departmentId: string): Promise<GrossanlassInquiryGeocodeResult> {
  const response = await apiClient.post<GrossanlassInquiryGeocodeResult>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/geocode-missing`,
  )
  return {
    updated: Array.isArray(response.data.updated) ? response.data.updated : [],
    geocoded: Number(response.data.geocoded) || 0,
    remaining: Number(response.data.remaining) || 0,
  }
}

export type GrossanlassWebLookupHit = {
  value: string
  source: string
}

export type GrossanlassWebLookupResult = {
  query: string
  search_url: string
  website: string | null
  emails: GrossanlassWebLookupHit[]
  phones: GrossanlassWebLookupHit[]
}

export async function lookupGrossanlassInquiryWeb(
  departmentId: string,
  payload: { name: string; place?: string; website?: string },
): Promise<GrossanlassWebLookupResult> {
  const response = await apiClient.post<GrossanlassWebLookupResult>(
    `/api/departments/${departmentId}/grossanlass/beschaffung/anfragen/web-lookup`,
    payload,
  )
  return {
    query: String(response.data.query || ''),
    search_url: String(response.data.search_url || ''),
    website: response.data.website ? String(response.data.website) : null,
    emails: Array.isArray(response.data.emails) ? response.data.emails : [],
    phones: Array.isArray(response.data.phones) ? response.data.phones : [],
  }
}
