import { test, expect } from '@playwright/test'
import { demoAccount, envAccount, login, mfaCodeInput, mfaHeading, submitMfaCode, submitPassword, totpCode, type E2eAccount } from './helpers/auth'

/**
 * Login mit Zwei-Faktor-Code (TOTP).
 * - `E2E_DEMO_ACCOUNTS=1`: Demo-Konto mit TOTP aus demo-accounts.json (Standard `orgchef`, anders mit `E2E_MFA_ACCOUNT`).
 * - sonst: `E2E_USER_EMAIL`, `E2E_USER_PASSWORD` und `E2E_USER_TOTP_SECRET`.
 * Schreibt nichts ausser Login-Protokoll und einem Fehlversuch-Zähler, der mit dem richtigen Code zurückgesetzt wird.
 */
function mfaAccount(): E2eAccount | null {
  if (process.env.E2E_DEMO_ACCOUNTS === '1') return demoAccount(process.env.E2E_MFA_ACCOUNT || 'orgchef')
  const account = envAccount()
  return account?.totpSecret ? account : null
}

test('TOTP-Code wird wie im Backend berechnet (RFC-6238-Testvektor)', () => {
  // SHA1, Secret «12345678901234567890», T = 59 s → 94287082, davon die letzten 6 Stellen.
  expect(totpCode('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59_000)).toBe('287082')
})

test.describe('Login mit 2FA', () => {
  const account = mfaAccount()
  test.skip(!account, 'Kein Konto mit TOTP: E2E_DEMO_ACCOUNTS=1 oder E2E_USER_TOTP_SECRET setzen (docs/E2E.md)')

  test('falscher Code bleibt im 2FA-Schritt, richtiger Code führt in die App', async ({ page }) => {
    await submitPassword(page, account!)
    await expect(mfaHeading(page)).toBeVisible()

    const valid = totpCode(account!.totpSecret!)
    const wrong = valid === '000000' ? '111111' : '000000'
    const rejected = await submitMfaCode(page, wrong)
    expect(rejected.status, rejected.body).toBeGreaterThanOrEqual(400)
    await expect(mfaHeading(page)).toBeVisible()
    await expect(mfaCodeInput(page)).toHaveValue('')
    await expect(page).toHaveURL(/\/login/)

    const accepted = await submitMfaCode(page, totpCode(account!.totpSecret!))
    expect(accepted.status, `Backend lehnt den berechneten Code ab: ${accepted.body}`).toBeLessThan(400)
    await expect(page).not.toHaveURL(/\/login\/?$/)
    await expect(page.locator('body')).not.toContainText(/Netzwerkfehler|Internal Server Error/i)
  })

  test('Login-Helfer meldet sich mit 2FA an (auch zweimal innert 30 s)', async ({ page }) => {
    await login(page, account!)
    await expect(page).not.toHaveURL(/\/login\/?$/)
  })
})
