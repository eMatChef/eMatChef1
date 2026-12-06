import apiClient from './apiClient'

export interface FcalIntegrationStatus {
  fcalApiKeyConfigured: boolean
  authSessionLimitPerMinute: number
  authRefreshLimitPerMinute: number
  autologout: {
    timeoutMs: number
    warningMs: number
    activityThrottleMs: number
    refreshIntervalMs: number
    activityEvents: string
  }
}

export async function getFcalIntegration(): Promise<FcalIntegrationStatus> {
  const { data } = await apiClient.get<{
    fcal_api_key_configured: boolean
    auth_session_limit_per_minute: number
    auth_refresh_limit_per_minute: number
    autologout?: {
      timeout_ms?: number
      warning_ms?: number
      activity_throttle_ms?: number
      refresh_interval_ms?: number
      activity_events?: string[]
    }
  }>('/api/admin/integrations/fcal')
  return {
    fcalApiKeyConfigured: data.fcal_api_key_configured,
    authSessionLimitPerMinute: Number(data.auth_session_limit_per_minute || 120),
    authRefreshLimitPerMinute: Number(data.auth_refresh_limit_per_minute || 30),
    autologout: {
      timeoutMs: Number(data.autologout?.timeout_ms || 1800000),
      warningMs: Number(data.autologout?.warning_ms || 180000),
      activityThrottleMs: Number(data.autologout?.activity_throttle_ms || 5000),
      refreshIntervalMs: Number(data.autologout?.refresh_interval_ms || 1500000),
      activityEvents: String((data.autologout?.activity_events || ['click', 'keydown', 'scroll']).join(',')),
    },
  }
}

/** Nur Superadmin. Leerer String entfernt den gespeicherten Key. */
export async function saveFcalIntegration(
  fcalApiKey: string,
  authSessionLimitPerMinute: number,
  authRefreshLimitPerMinute: number,
  autologout: {
    timeoutMs: number
    warningMs: number
    activityThrottleMs: number
    refreshIntervalMs: number
    activityEvents: string
  }
): Promise<FcalIntegrationStatus> {
  const { data } = await apiClient.put<{
    fcal_api_key_configured: boolean
    auth_session_limit_per_minute: number
    auth_refresh_limit_per_minute: number
    autologout?: {
      timeout_ms?: number
      warning_ms?: number
      activity_throttle_ms?: number
      refresh_interval_ms?: number
      activity_events?: string[]
    }
  }>('/api/admin/integrations/fcal', {
    fcal_api_key: fcalApiKey,
    auth_session_limit_per_minute: authSessionLimitPerMinute,
    auth_refresh_limit_per_minute: authRefreshLimitPerMinute,
    autologout: {
      timeout_ms: autologout.timeoutMs,
      warning_ms: autologout.warningMs,
      activity_throttle_ms: autologout.activityThrottleMs,
      refresh_interval_ms: autologout.refreshIntervalMs,
      activity_events: autologout.activityEvents,
    },
  })
  return {
    fcalApiKeyConfigured: data.fcal_api_key_configured,
    authSessionLimitPerMinute: Number(data.auth_session_limit_per_minute || 120),
    authRefreshLimitPerMinute: Number(data.auth_refresh_limit_per_minute || 30),
    autologout: {
      timeoutMs: Number(data.autologout?.timeout_ms || 1800000),
      warningMs: Number(data.autologout?.warning_ms || 180000),
      activityThrottleMs: Number(data.autologout?.activity_throttle_ms || 5000),
      refreshIntervalMs: Number(data.autologout?.refresh_interval_ms || 1500000),
      activityEvents: String((data.autologout?.activity_events || ['click', 'keydown', 'scroll']).join(',')),
    },
  }
}

export type LoginProviderKey = 'midata' | 'google'

export interface MiDataIntegrationStatus {
  provider: LoginProviderKey
  /** false bei Google: keine Issuer-URL */
  usesIssuer: boolean
  /** database = vom Superadmin gespeichert, env = Umgebungsvariablen (MIDATA_OAUTH_* bzw. GOOGLE_OAUTH_*) */
  source: 'database' | 'env'
  enabled: boolean
  issuer: string
  clientId: string
  clientSecretConfigured: boolean
  clientSecretUnreadable: boolean
  redirectUri: string
  effectiveRedirectUri: string
  configured: boolean
  updatedAt: string | null
  updatedBy: string | null
  knownIssuers: { url: string; label: string }[]
  /** Nur MiData: eMatChef-Organisation des MiData-Bunds (PBS); ohne sie wird keine Abteilung aus MiData eingerichtet. */
  bundOrganisationId: string | null
}

export interface MiDataIntegrationInput {
  enabled: boolean
  issuer: string
  clientId: string
  /** undefined = bisheriges Secret behalten, '' = entfernen */
  clientSecret?: string
  redirectUri: string
  /** Nur MiData; undefined = unverändert */
  bundOrganisationId?: string
}

export interface MiDataConnectionTest {
  ok: boolean
  issuer: string
  redirectUri: string
  checks: { key: string; ok: boolean; detail: string }[]
}

interface MiDataIntegrationResponse {
  provider?: LoginProviderKey
  uses_issuer?: boolean
  source: 'database' | 'env'
  enabled: boolean
  issuer: string
  client_id: string
  client_secret_configured: boolean
  client_secret_unreadable: boolean
  redirect_uri: string
  effective_redirect_uri: string
  configured: boolean
  updated_at: string | null
  updated_by: string | null
  known_issuers?: { url: string; label: string }[]
  bund_organisation_id?: string | null
}

function mapMiData(data: MiDataIntegrationResponse, provider: LoginProviderKey): MiDataIntegrationStatus {
  return {
    provider: data.provider ?? provider,
    usesIssuer: data.uses_issuer ?? provider === 'midata',
    source: data.source,
    enabled: Boolean(data.enabled),
    issuer: data.issuer || '',
    clientId: data.client_id || '',
    clientSecretConfigured: Boolean(data.client_secret_configured),
    clientSecretUnreadable: Boolean(data.client_secret_unreadable),
    redirectUri: data.redirect_uri || '',
    effectiveRedirectUri: data.effective_redirect_uri || '',
    configured: Boolean(data.configured),
    updatedAt: data.updated_at ?? null,
    updatedBy: data.updated_by ?? null,
    knownIssuers: data.known_issuers ?? [],
    bundOrganisationId: data.bund_organisation_id ?? null,
  }
}

/** Nur Superadmin. */
export async function getMiDataIntegration(provider: LoginProviderKey = 'midata'): Promise<MiDataIntegrationStatus> {
  const { data } = await apiClient.get<MiDataIntegrationResponse>(`/api/admin/integrations/${provider}`)
  return mapMiData(data, provider)
}

/** Nur Superadmin; verlangt bei jeder Änderung den zweiten Faktor (Step-up-Dialog über apiClient). */
export async function saveMiDataIntegration(
  input: MiDataIntegrationInput,
  provider: LoginProviderKey = 'midata'
): Promise<MiDataIntegrationStatus> {
  const body: Record<string, unknown> = {
    enabled: input.enabled,
    issuer: input.issuer.trim(),
    client_id: input.clientId.trim(),
    redirect_uri: input.redirectUri.trim(),
  }
  if (input.clientSecret !== undefined) {
    body.client_secret = input.clientSecret
  }
  if (input.bundOrganisationId) {
    body.bund_organisation_id = input.bundOrganisationId
  }
  const { data } = await apiClient.put<MiDataIntegrationResponse>(`/api/admin/integrations/${provider}`, body)
  return mapMiData(data, provider)
}

/** Gespeicherte Konfiguration löschen: danach gelten die Umgebungsvariablen. */
export async function deleteMiDataIntegration(provider: LoginProviderKey = 'midata'): Promise<MiDataIntegrationStatus> {
  const { data } = await apiClient.delete<MiDataIntegrationResponse>(`/api/admin/integrations/${provider}`)
  return mapMiData(data, provider)
}

export async function testMiDataIntegration(provider: LoginProviderKey = 'midata'): Promise<MiDataConnectionTest> {
  const { data } = await apiClient.get<{
    ok: boolean
    issuer: string
    redirect_uri: string
    checks: { key: string; ok: boolean; detail: string }[]
  }>(`/api/admin/integrations/${provider}/test`)
  return { ok: data.ok, issuer: data.issuer, redirectUri: data.redirect_uri, checks: data.checks ?? [] }
}
