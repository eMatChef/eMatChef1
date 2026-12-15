import { expect, test, type Page } from '@playwright/test'

/**
 * Infoscreen-Layouts im normalen Department (Entscheid PO 2026-10-30): derselbe Editor, nur Department-Bausteine, Vorlage «Klassische
 * Ansicht»; ohne veröffentlichte Revision bleibt die klassische Ansicht.
 *
 * Läuft NUR gegen eine isolierte, frisch migrierte Umgebung und nur mit E2E_DISPLAY_DEPARTMENT=1. Voraussetzungen: Department
 * E2E_NORMAL_DEPT (kein Grossanlass), ein Konto mit Rolle dep-mw/dep-dc darin (E2E_DEP_EMAIL / E2E_DEP_PASSWORD, zum Beispiel matwart),
 * App-Host E2E_BASE_URL und ein Grossanlass E2E_GA_DEPT ohne Mitgliedschaft dieses Kontos (Isolation).
 */
const normalDept = process.env.E2E_NORMAL_DEPT || ''
const gaDept = process.env.E2E_GA_DEPT || ''

test.describe.configure({ mode: 'serial' })
test.skip(process.env.E2E_DISPLAY_DEPARTMENT !== '1' || !normalDept, 'E2E_DISPLAY_DEPARTMENT=1 und E2E_NORMAL_DEPT erforderlich')

async function login(page: Page) {
  await page.goto('/login')
  await page.getByRole('textbox', { name: /E-Mail/i }).fill(process.env.E2E_DEP_EMAIL!)
  await page.locator('input[type="password"]').first().fill(process.env.E2E_DEP_PASSWORD!)
  await page.getByRole('button', { name: /^Anmelden/i }).click()
  await page.waitForURL((url) => !/\/login(?:\?|$)/.test(url.pathname + url.search), { timeout: 30_000 })
}

let screenId = ''
const screenName = `E2E Department ${Date.now()}`

test('Department: Katalog enthält nur Department-Bausteine und die Vorlage «Klassische Ansicht»', async ({ page }) => {
  await login(page)
  const catalog = await (await page.request.get(`/api/departments/${normalDept}/display-layout/catalog`)).json()
  expect(catalog.enabled).toBe(true)
  expect(catalog.context).toBe('department')
  const types = catalog.widgets.map((w: { type: string }) => w.type)
  expect(types).toEqual(expect.arrayContaining(['dep_activities', 'dep_workshop', 'dep_statistics', 'text']))
  expect(types.some((t: string) => t.startsWith('ga_'))).toBe(false)
  expect(catalog.templates.map((t: { id: string }) => t.id)).toEqual(['blank', 'dep_classic', 'dep_activities', 'dep_workshop'])
})

test('Department: Infoscreen mit «Klassische Ansicht» anlegen und im Editor bearbeiten', async ({ page }) => {
  await login(page)
  await page.goto(`/${normalDept}/dep/settings/my-department/display-screens`)
  await page.getByRole('button', { name: 'Infoscreen erstellen' }).first().click()
  await page.getByLabel('Name', { exact: false }).first().fill(screenName)
  await expect(page.getByText('Starten mit')).toBeVisible()
  // Vorgewählt: die klassische Ansicht (Aktivitäten und Werkstatt nach den Schaltern des Bildschirms)
  await expect(page.getByRole('radio', { name: /Klassische Ansicht/ })).toHaveAttribute('aria-checked', 'true')

  const created = page.waitForResponse((r) => /display-screens$/.test(r.url()) && r.request().method() === 'POST')
  await page.getByRole('button', { name: 'Infoscreen erstellen' }).last().click()
  screenId = (await (await created).json()).id
  // Im Department bleibt die Verwaltung stehen (klassische Ansicht); der Editor öffnet über «Layout bearbeiten».
  await page.getByText(screenName).first().click()
  const studioPromise = page.context().waitForEvent('page')
  await page.getByRole('button', { name: 'Layout bearbeiten' }).first().click()
  const editor = await studioPromise
  await editor.waitForURL(/\/dep\/settings\/my-department\/display-screens\/[^/]+\/layout/)
  await expect(editor.getByTestId('layout-canvas')).toBeVisible()
  await expect(editor.getByTestId('layout-item-i-dep_activities')).toBeVisible()
  await expect(editor.getByTestId('layout-item-i-dep_workshop')).toBeVisible()

  // Bibliothek: Department-Bausteine ja, Grossanlass-Bausteine nein
  await editor.getByTestId('library-search').fill('Aktivitäten')
  await expect(editor.getByTestId('palette-dep_activities')).toBeVisible()
  await editor.getByTestId('library-search').fill('Projekte')
  await expect(editor.getByTestId('palette-ga_projects')).toHaveCount(0)
})

test('Department: ohne veröffentlichtes Layout bleibt die klassische Ansicht', async ({ page }) => {
  test.skip(!screenId, 'kein Screen aus dem vorigen Test')
  await login(page)
  // Entwurf besteht, nichts veröffentlicht: die Vorschau-Daten tragen kein Layout
  const data = await (await page.request.get(`/api/departments/${normalDept}/display-screens/${screenId}/preview-data?source=published`)).json()
  expect(data.layout).toBeNull()
})

test('Department-Isolation: Grossanlass-Katalog und -Screens sind für das Department-Konto nicht erreichbar', async ({ page }) => {
  test.skip(!gaDept, 'E2E_GA_DEPT nicht gesetzt')
  await login(page)
  expect((await page.request.get(`/api/departments/${gaDept}/display-layout/catalog`)).status()).toBe(403)
  expect((await page.request.get(`/api/departments/${gaDept}/display-screens/${screenId || 'zzzzzzzzzzzz'}/layout`)).status()).toBe(403)
})
