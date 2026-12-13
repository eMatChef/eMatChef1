import apiClient from './apiClient'
import type { PasskeyCredentialJson } from '@/utils/passkey'

export type StepUpResult = { step_up: true; valid_for: number }

/** Frische MFA-Bestätigung der aktuellen Sitzung (TOTP-, Recovery Code oder Passkey). Keine neuen Tokens. */
export async function confirmStepUp(code: string | PasskeyCredentialJson): Promise<StepUpResult> {
  const { data } = await apiClient.post<StepUpResult>('/api/auth/step-up', typeof code === 'string' ? { code } : { credential: code })
  return data
}

/** WebAuthn-Optionen für den Step-up; null, wenn das Konto keinen Passkey hat. */
export async function fetchStepUpPasskeyOptions(): Promise<Record<string, unknown> | null> {
  const { data } = await apiClient.post<{ options: Record<string, unknown> | null }>('/api/auth/step-up/passkey-options')
  return data.options
}
