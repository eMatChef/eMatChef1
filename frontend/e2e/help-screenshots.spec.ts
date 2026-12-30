import { test, type Page } from '@playwright/test'
import { mkdirSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'

/**
 * Screenshots für die Docs-Seiten (docs.ematchef.ch, Repository `documentation`, nur lokal): einfach, ohne Markierungen.
 * Läuft erst am Schluss, wenn alle Seiten und die Seeds stehen (Entscheid PO 2026-10-28), gegen eine Demo-Umgebung mit
 * fester Uhr. Aktiv mit HELP_SCREENSHOTS=1, E2E_USER_EMAIL / E2E_USER_PASSWORD, E2E_DEPARTMENT_ID
 * (und E2E_GA_DEPARTMENT_ID für den Grossanlass); Ziel: HELP_SCREENSHOT_DIR (Standard ../../documentation/public/hilfe).
 */
const email = process.env.E2E_USER_EMAIL
const password = process.env.E2E_USER_PASSWORD
const DEPT = process.env.E2E_DEPARTMENT_ID || ''
const GA_DEPT = process.env.E2E_GA_DEPARTMENT_ID || ''
const OUT = resolve(process.env.HELP_SCREENSHOT_DIR || join(process.cwd(), '../../documentation/public/hilfe'))

/** Thema der Schnellhilfe → Pfad der Seite (nach dem Department-Präfix). */
const DEPARTMENT_PAGES: Record<string, string> = {
  dashboard: 'dep/dashboard',
  activities: 'dep/activities',
  materials: 'dep/materials',
  accounting: 'dep/accounting',
  contacts: 'dep/contacts',
  tasks: 'dep/tasks',
  print: 'dep/tasks/druck',
  notifications: 'dep/notifications',
  search: 'dep/search',
  workshop: 'dep/workshop',
  statistics: 'dep/statistics',
  mail: 'dep/mail',
}

/** GA-Themen → Pfad nach `/<id>/ga/`; wird mit dem Ausbau der GA-Hilfe (A17) ergänzt. */
const GA_PAGES: Record<string, string> = {
  helferpool: 'helper-pool',
  wareneingang: 'goods-receipt',
}

test.describe('Hilfe-Screenshots', () => {
  test.skip(process.env.HELP_SCREENSHOTS !== '1' || !email || !password, 'HELP_SCREENSHOTS=1 sowie E2E_USER_EMAIL / E2E_USER_PASSWORD nötig')
  test.setTimeout(300_000)
  test.use({ ignoreHTTPSErrors: true, viewport: { width: 1280, height: 800 } })

  async function login(page: Page) {
    await page.goto('/login')
    await page.getByRole('textbox', { name: /E-Mail/i }).fill(email!)
    await page.locator('input[type="password"]').first().fill(password!)
    await page.getByRole('button', { name: /^Anmelden/i }).click()
    await page.waitForURL((url) => !/\/login(?:\?|$)/.test(url.pathname), { timeout: 60_000 })
    await page.waitForLoadState('networkidle')
  }

  async function shoot(page: Page, area: 'department' | 'grossanlass', topic: string, path: string) {
    await page.goto(path)
    await page.waitForLoadState('networkidle')
    const file = join(OUT, area, `${topic}.png`)
    mkdirSync(dirname(file), { recursive: true })
    await page.screenshot({ path: file })
  }

  test('Department-Seiten', async ({ page }) => {
    test.skip(!DEPT, 'E2E_DEPARTMENT_ID nötig')
    await login(page)
    for (const [topic, path] of Object.entries(DEPARTMENT_PAGES)) await shoot(page, 'department', topic, `/${DEPT}/${path}`)
  })

  test('Grossanlass-Seiten', async ({ page }) => {
    test.skip(!GA_DEPT, 'E2E_GA_DEPARTMENT_ID nötig')
    await login(page)
    for (const [topic, path] of Object.entries(GA_PAGES)) await shoot(page, 'grossanlass', topic, `/${GA_DEPT}/ga/${path}`)
  })
})
