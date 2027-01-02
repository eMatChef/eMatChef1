/**
 * Merkt die zuletzt erfolgreiche Anmeldeart lokal (nicht sessiongebunden; bleibt nach Logout).
 * Keine Secrets — nur Methode, maskierte E-Mail und Zeitpunkt.
 */

import type { ExternalLoginProviderKey } from '@/config/externalLoginProviders'
import { isDevicesHost } from '@/utils/devicesHost'

export type LastLoginMethodKey =
  | 'password'
  | 'google'
  | 'midata'
  | 'passkey'
  | ExternalLoginProviderKey

export interface LastLoginMethodEntry {
  method: LastLoginMethodKey
  maskedEmail: string
  usedAt: number
}

const STORAGE_KEY = 'last_login_method'
const SESSION_PENDING_KEY = 'last_login_method_pending'
const MAX_AGE_MS = 90 * 24 * 60 * 60 * 1000
const PENDING_MAX_AGE_MS = 15 * 60 * 1000

const KNOWN_METHODS = new Set<LastLoginMethodKey>([
  'password',
  'google',
  'midata',
  'passkey',
  'cevidb',
  'jubladb',
])

interface PendingLastLoginMethod {
  method: LastLoginMethodKey
  stagedAt: number
}

function storageDisabled(): boolean {
  return typeof window === 'undefined' || isDevicesHost()
}

/** Maskiert für Anzeige und Speicherung (z. B. m•••@gmail.com). */
export function maskEmailForStorage(email: string): string {
  const trimmed = email.trim().toLowerCase()
  const at = trimmed.indexOf('@')
  if (at <= 0) return '•••'
  const local = trimmed.slice(0, at)
  const domain = trimmed.slice(at + 1)
  if (!domain || !domain.includes('.')) return '•••'
  const first = local[0] ?? '•'
  return `${first}•••@${domain}`
}

function isPlausibleMaskedEmail(value: string): boolean {
  const v = value.trim()
  if (!v || v.length > 120) return false
  if (!v.includes('@')) return false
  if (!v.includes('•')) return false
  const at = v.indexOf('@')
  const local = v.slice(0, at)
  return local.length >= 2 && local.length <= 8
}

function parseEntry(raw: string): LastLoginMethodEntry | null {
  try {
    const data = JSON.parse(raw) as Partial<LastLoginMethodEntry>
    const method = data.method
    if (typeof method !== 'string' || !KNOWN_METHODS.has(method as LastLoginMethodKey)) return null
    if (typeof data.maskedEmail !== 'string' || !isPlausibleMaskedEmail(data.maskedEmail)) return null
    const usedAt = typeof data.usedAt === 'number' && Number.isFinite(data.usedAt) ? data.usedAt : null
    if (usedAt === null) return null
    if (Date.now() - usedAt > MAX_AGE_MS) return null
    return { method: method as LastLoginMethodKey, maskedEmail: data.maskedEmail.trim(), usedAt }
  } catch {
    return null
  }
}

export function readLastLoginMethod(): LastLoginMethodEntry | null {
  if (storageDisabled()) return null
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (!raw) return null
    const entry = parseEntry(raw)
    if (!entry) {
      localStorage.removeItem(STORAGE_KEY)
      return null
    }
    return entry
  } catch {
    return null
  }
}

export function saveLastLoginMethod(method: LastLoginMethodKey, email: string): void {
  if (storageDisabled()) return
  if (!KNOWN_METHODS.has(method)) return
  const maskedEmail = maskEmailForStorage(email)
  if (!isPlausibleMaskedEmail(maskedEmail)) return
  const entry: LastLoginMethodEntry = { method, maskedEmail, usedAt: Date.now() }
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(entry))
  } catch {
    /* quota / private mode */
  }
}

export function clearLastLoginMethod(): void {
  if (typeof window === 'undefined') return
  try {
    localStorage.removeItem(STORAGE_KEY)
  } catch {
    /* ignore */
  }
}

export function stagePendingLoginMethod(method: LastLoginMethodKey): void {
  if (storageDisabled()) return
  if (!KNOWN_METHODS.has(method)) return
  const payload: PendingLastLoginMethod = { method, stagedAt: Date.now() }
  try {
    sessionStorage.setItem(SESSION_PENDING_KEY, JSON.stringify(payload))
  } catch {
    /* ignore */
  }
}

function readPending(): PendingLastLoginMethod | null {
  if (storageDisabled()) return null
  try {
    const raw = sessionStorage.getItem(SESSION_PENDING_KEY)
    if (!raw) return null
    const data = JSON.parse(raw) as Partial<PendingLastLoginMethod>
    if (typeof data.method !== 'string' || !KNOWN_METHODS.has(data.method as LastLoginMethodKey)) {
      sessionStorage.removeItem(SESSION_PENDING_KEY)
      return null
    }
    const stagedAt =
      typeof data.stagedAt === 'number' && Number.isFinite(data.stagedAt) ? data.stagedAt : null
    if (stagedAt === null || Date.now() - stagedAt > PENDING_MAX_AGE_MS) {
      sessionStorage.removeItem(SESSION_PENDING_KEY)
      return null
    }
    return { method: data.method as LastLoginMethodKey, stagedAt }
  } catch {
    sessionStorage.removeItem(SESSION_PENDING_KEY)
    return null
  }
}

export function discardPendingLoginMethod(): void {
  if (typeof window === 'undefined') return
  try {
    sessionStorage.removeItem(SESSION_PENDING_KEY)
  } catch {
    /* ignore */
  }
}

/** Nach OAuth: Vormerkung übernehmen, sobald eine Sitzung steht und die E-Mail bekannt ist. */
export function commitPendingLoginMethod(profileEmail?: string | null): boolean {
  const pending = readPending()
  if (!pending) return false
  discardPendingLoginMethod()
  const email = (profileEmail || '').trim()
  if (!email) return false
  saveLastLoginMethod(pending.method, email)
  return true
}

export function recordLoginSuccess(method: LastLoginMethodKey, profileEmail?: string | null): void {
  discardPendingLoginMethod()
  const email = (profileEmail || '').trim()
  if (!email) return
  saveLastLoginMethod(method, email)
}

export interface LastLoginAvailabilityContext {
  googleConfigured: boolean | null
  midataConfigured: boolean | null
  passkeysAvailable: boolean
  passkeyLoginReady: boolean
  providerEnabled: (key: ExternalLoginProviderKey) => boolean
}

export function isLastLoginMethodAvailable(
  method: LastLoginMethodKey,
  ctx: LastLoginAvailabilityContext,
): boolean {
  switch (method) {
    case 'password':
      return true
    case 'google':
      return ctx.googleConfigured !== false
    case 'midata':
      return ctx.providerEnabled('midata') && ctx.midataConfigured !== false
    case 'passkey':
      return ctx.passkeysAvailable && ctx.passkeyLoginReady
    case 'cevidb':
    case 'jubladb':
      return ctx.providerEnabled(method)
    default:
      return false
  }
}