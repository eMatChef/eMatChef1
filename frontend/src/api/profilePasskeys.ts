import apiClient from './apiClient'
import type { PasskeyCredentialJson } from '@/utils/passkey'

export type Passkey = {
  id: string
  name: string
  created_at: string
  last_used_at: string | null
}

const base = (profileId: string) => `/api/profiles/${encodeURIComponent(profileId)}/security/passkeys`

export async function listPasskeys(profileId: string): Promise<Passkey[]> {
  const { data } = await apiClient.get<{ passkeys: Passkey[] }>(base(profileId))
  return data.passkeys
}

/** Start des Hinzufügens (step-up-pflichtig): WebAuthn-Optionen für navigator.credentials.create(). */
export async function startPasskeyRegistration(profileId: string): Promise<Record<string, unknown>> {
  const { data } = await apiClient.post<{ options: Record<string, unknown> }>(`${base(profileId)}/options`)
  return data.options
}

export async function finishPasskeyRegistration(profileId: string, credential: PasskeyCredentialJson, name: string): Promise<Passkey[]> {
  const { data } = await apiClient.post<{ passkeys: Passkey[] }>(base(profileId), { credential, name })
  return data.passkeys
}

export async function renamePasskey(profileId: string, passkeyId: string, name: string): Promise<Passkey[]> {
  const { data } = await apiClient.patch<{ passkeys: Passkey[] }>(`${base(profileId)}/${encodeURIComponent(passkeyId)}`, { name })
  return data.passkeys
}

export async function removePasskey(profileId: string, passkeyId: string): Promise<Passkey[]> {
  const { data } = await apiClient.delete<{ passkeys: Passkey[] }>(`${base(profileId)}/${encodeURIComponent(passkeyId)}`)
  return data.passkeys
}
