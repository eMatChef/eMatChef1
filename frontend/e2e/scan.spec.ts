import { test, expect, type Page } from '@playwright/test'
import { demoAccount, envAccount, login, type E2eAccount } from './helpers/auth'

/**
 * Scannen in der Pack-Journey einer Aktivität (Eingabe wie ein Hand-Scanner: Code tippen + Enter).
 * - `E2E_SCAN_PATH`: Pfad der Pack-Seite, z. B. `/<departmentId>/dep/activities/<activityId>/pack-journey`
 *   (Aktivität im Browser öffnen, «Packen» wählen, Pfad aus der Adresszeile kopieren).
 * - optional `E2E_SCAN_CODE`: QR-/Barcode eines Materials dieser Packliste; dann muss eine Treffer-Karte erscheinen.
 * - Konto: mit `E2E_DEMO_ACCOUNTS=1` das Demo-Konto `E2E_SCAN_ACCOUNT` (Standard `matwart`), sonst `E2E_USER_*`.
 * Der Test bucht nichts: Er klickt keine Aktion auf der Treffer-Karte an.
 */
function scanAccount(): E2eAccount | null {
  if (process.env.E2E_DEMO_ACCOUNTS === '1') return demoAccount(process.env.E2E_SCAN_ACCOUNT || 'matwart')
  return envAccount()
}

const scanPath = process.env.E2E_SCAN_PATH

test.describe('Scannen', () => {
  const account = scanAccount()
  test.skip(!account || !scanPath, 'E2E_SCAN_PATH und ein Konto (E2E_DEMO_ACCOUNTS=1 oder E2E_USER_*) setzen (docs/E2E.md)')

  test.beforeEach(async ({ page }) => {
    await login(page, account!)
    await page.goto(scanPath!, { waitUntil: 'domcontentloaded' })
  })

  const scanInput = (page: Page) => page.locator('#material-journey-scan-input')
  const resultCard = (page: Page) => page.locator('.material-scan-result-card')

  test('unbekannter Code zeigt eine Fehler-Karte', async ({ page }) => {
    await expect(scanInput(page)).toBeEnabled()
    const code = `E2E-UNBEKANNT-${Date.now()}`
    await scanInput(page).fill(code)
    await scanInput(page).press('Enter')

    await expect(resultCard(page)).toBeVisible()
    await expect(resultCard(page)).toHaveClass(/material-scan-result-card--error/)
    await expect(resultCard(page)).toContainText(code)
  })

  test('bekannter Code zeigt das Material', async ({ page }) => {
    const code = process.env.E2E_SCAN_CODE
    test.skip(!code, 'E2E_SCAN_CODE nicht gesetzt')
    await expect(scanInput(page)).toBeEnabled()
    await scanInput(page).fill(code!)
    await scanInput(page).press('Enter')

    await expect(resultCard(page)).toBeVisible()
    await expect(resultCard(page)).not.toHaveClass(/material-scan-result-card--error/)
  })
})
