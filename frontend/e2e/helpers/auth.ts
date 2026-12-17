import { createHmac } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { expect, type Page } from '@playwright/test'

/**
 * Login für E2E-Tests, inklusive Zwei-Faktor-Schritt mit Authenticator-Code (TOTP).
 * Demo-Konten kommen aus `backend/data/seeds/dev-demo/demo-accounts.json` (öffentliche Testwerte, nie Prod),
 * eigene Konten aus Umgebungsvariablen (siehe docs/E2E.md).
 */
export type E2eAccount = {
  email: string
  password: string
  /** Base32-Secret des Authenticators; ohne Secret wird kein Zwei-Faktor-Schritt erwartet. */
  totpSecret?: string
}

type DemoAccountsFile = {
  password: string
  accounts: Array<{ key: string; email: string; totpSecret?: string }>
}

const TOTP_PERIOD_SECONDS = 30
const DEMO_ACCOUNTS_URL = new URL('../../../backend/data/seeds/dev-demo/demo-accounts.json', import.meta.url)

/** Demo-Konto nach Schlüssel (z. B. `orgchef` mit TOTP, `matwart` ohne). */
export function demoAccount(key: string): E2eAccount {
  const data = JSON.parse(readFileSync(DEMO_ACCOUNTS_URL, 'utf8')) as DemoAccountsFile
  const account = data.accounts.find((entry) => entry.key === key)
  if (!account) throw new Error(`Demo-Konto «${key}» fehlt in demo-accounts.json`)
  return { email: account.email, password: data.password, totpSecret: account.totpSecret }
}

/** Konto aus `E2E_USER_EMAIL`/`E2E_USER_PASSWORD` (optional `E2E_USER_TOTP_SECRET`), sonst null. */
export function envAccount(): E2eAccount | null {
  const email = process.env.E2E_USER_EMAIL
  const password = process.env.E2E_USER_PASSWORD
  if (!email || !password) return null
  return { email, password, totpSecret: process.env.E2E_USER_TOTP_SECRET || undefined }
}

function base32Decode(input: string): Buffer {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  const clean = input.replace(/[\s=]/g, '').toUpperCase()
  let bits = 0
  let value = 0
  const bytes: number[] = []
  for (const char of clean) {
    const index = alphabet.indexOf(char)
    if (index < 0) throw new Error('TOTP-Secret ist kein gültiges Base32')
    value = (value << 5) | index
    bits += 5
    if (bits >= 8) {
      bytes.push((value >>> (bits - 8)) & 0xff)
      bits -= 8
    }
  }
  return Buffer.from(bytes)
}

/** 6-stelliger TOTP-Code (RFC 6238, SHA1, 30 s) wie im Backend (`TotpService`). */
export function totpCode(secret: string, atMs = Date.now()): string {
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(atMs / 1000 / TOTP_PERIOD_SECONDS)))
  const hmac = createHmac('sha1', base32Decode(secret)).update(counter).digest()
  const offset = hmac[hmac.length - 1] & 0x0f
  const binary = hmac.readUInt32BE(offset) & 0x7fffffff
  return String(binary % 1_000_000).padStart(6, '0')
}

function msUntilNextTotpStep(nowMs = Date.now()): number {
  const periodMs = TOTP_PERIOD_SECONDS * 1000
  return periodMs - (nowMs % periodMs) + 500
}

export const mfaHeading = (page: Page) => page.getByRole('heading', { name: /Zwei-Faktor/i })
export const mfaCodeInput = (page: Page) => page.locator('#mfa-code')

/** E-Mail und Passwort absenden; danach steht entweder die App oder der Zwei-Faktor-Schritt. */
export async function submitPassword(page: Page, account: E2eAccount): Promise<void> {
  // Nicht auf «load» warten: im lokalen Vite-Dev-Server kann das Load-Ereignis sehr lange ausbleiben.
  await page.goto('/login', { waitUntil: 'domcontentloaded' })
  await page.getByRole('textbox', { name: /E-Mail/i }).fill(account.email)
  await page.locator('input[type="password"]').first().fill(account.password)
  await page.getByRole('button', { name: /^Anmelden/i }).click()
}

/** Antwort des Backends auf den Zwei-Faktor-Code (für klare Fehlermeldungen im Test). */
export type MfaVerifyResult = { status: number; body: string }

/** Code im Zwei-Faktor-Schritt eingeben, ohne «Diesem Gerät vertrauen» (der Test bleibt wiederholbar). */
export async function submitMfaCode(page: Page, code: string): Promise<MfaVerifyResult> {
  await mfaCodeInput(page).fill(code)
  const [response] = await Promise.all([
    page.waitForResponse((res) => res.url().includes('/api/auth/mfa/verify') && res.request().method() === 'POST'),
    page.locator('form').filter({ has: mfaCodeInput(page) }).getByRole('button', { name: 'Bestätigen', exact: true }).click(),
  ])
  const body = (await response.text().catch(() => '')).slice(0, 300)
  return { status: response.status(), body }
}

const leftLogin = (url: URL) => !/^\/login\/?$/.test(url.pathname)

/**
 * Vollständiger Login bis in die App. Mit TOTP-Secret wird der aktuelle Code berechnet. Das Backend nimmt jeden Zeitschritt
 * nur einmal an; wurde der aktuelle schon verbraucht (zweiter Login innert 30 s), folgt ein Versuch im nächsten Schritt.
 */
export async function login(page: Page, account: E2eAccount): Promise<void> {
  await submitPassword(page, account)
  if (account.totpSecret) {
    await expect(mfaHeading(page)).toBeVisible()
    let last: MfaVerifyResult | null = null
    for (let attempt = 0; attempt < 2; attempt++) {
      last = await submitMfaCode(page, totpCode(account.totpSecret))
      if (last.status < 400) {
        await page.waitForURL(leftLogin, { timeout: 30_000 })
        return
      }
      if (attempt === 0) await page.waitForTimeout(msUntilNextTotpStep())
    }
    throw new Error(`Zwei-Faktor-Login für ${account.email} abgelehnt: HTTP ${last?.status} ${last?.body}`)
  }
  await page.waitForURL(leftLogin, { timeout: 30_000 })
}
