#!/usr/bin/env node
// Screenshots der Seitenhilfe Department aus der lokal laufenden App (Demo-Szenario «materialverwaltung», nur Demo-Konten).
//   node scripts/help-screenshots.mjs [Pfad zum Repository documentation] [Thema ...]
// Voraussetzungen: Stack läuft (https://app.ematchef.test), `php bin/console app:demo:sync --scenario=materialverwaltung` ist gelaufen,
// Playwright aus frontend/node_modules. Schreibt public/hilfe/department/<thema>.png; danach `node scripts/gen-help-docs.mjs`
// bindet die Bilder in die Seiten ein. Basis-URL über HELP_SHOTS_URL änderbar.
import { execFileSync, execSync } from 'node:child_process'
import { createRequire } from 'node:module'
import { mkdirSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const { chromium } = createRequire(join(root, 'frontend/package.json'))('playwright')
const docs = resolve(process.argv[2] || join(root, '..', 'documentation'))
const only = process.argv.slice(3)
const base = process.env.HELP_SHOTS_URL || 'https://app.ematchef.test'
const password = 'test!ematchef' // Demo-Passwort aus backend/data/seeds/dev-demo/demo-accounts.json
// Department-ID des Szenarios: HELP_SHOTS_DEPT oder aus `app:demo:status` im laufenden Backend-Container
const id = process.env.HELP_SHOTS_DEPT
  || /materialverwaltung\s+Demo Materialverwaltung \((\w+)\)/.exec(execSync('docker exec ematchef-backend-1 php bin/console app:demo:status', { encoding: 'utf8' }))?.[1]
if (!id) throw new Error('Demo Materialverwaltung nicht gefunden: zuerst app:demo:sync --scenario=materialverwaltung')
// ID einer Beispiel-Aktivität (Name aus dem Seed) über die lokale Datenbank (HELP_SHOTS_DB, Standard mvdb_neu)
const dbUser = execFileSync('docker', ['exec', 'ematchef-db-1', 'printenv', 'POSTGRES_USER'], { encoding: 'utf8' }).trim()
const activityId = (name) => execFileSync('docker', ['exec', '-i', 'ematchef-db-1', 'psql', '-U', dbUser, '-d', process.env.HELP_SHOTS_DB || 'mvdb_neu', '-At', '-v', `dept=${id}`, '-v', `name=${name}`],
  { encoding: 'utf8', input: "SELECT id FROM activity WHERE department_id = :'dept' AND name = :'name';" }).trim()

// Thema → Seite (relativ zum Demo-Department) und Konto (Standard matwart).
const shots = {
  dashboard: { path: 'dep/dashboard' },
  activities: { path: 'dep/activities' },
  materials: { path: 'dep/materials/alle' },
  accounting: { path: 'dep/accounting/buchungen' },
  contacts: { path: 'dep/contacts' },
  tasks: { path: 'dep/tasks/inventory' },
  print: { path: 'dep/tasks/druck' },
  notifications: { path: 'dep/notifications' },
  search: { path: 'dep/search?q=Zelt' },
  workshop: { path: 'dep/workshop' },
  statistics: { path: 'dep/statistics' },
  verwaltung: { path: 'dep/settings/my-department', account: 'depchef' },
  profile: { path: '/profile' },
  // zuletzt: die geöffnete Aktivität erscheint danach als Reiter in der Kopfzeile
  activityPack: { activity: 'Beispiel Lager: Genehmigt', click: 'Material' },
}

const browser = await chromium.launch()
const out = join(docs, 'public/hilfe/department')
mkdirSync(out, { recursive: true })
const pages = {}
async function pageFor(account) {
  if (pages[account]) return pages[account]
  const ctx = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2, baseURL: base, locale: 'de-CH' })
  const page = await ctx.newPage()
  await page.goto('/login')
  await page.getByRole('textbox', { name: /E-Mail/i }).fill(`${account}@demo.ematchef.ch`)
  await page.locator('input[type="password"]').first().fill(password)
  await page.getByRole('button', { name: /Anmelden/i }).click()
  await page.waitForURL((u) => !/\/login/.test(u.pathname), { timeout: 60_000 })
  // Zuerst ins Demo-Department wechseln (das Konto kann mehreren Departments angehören)
  await page.goto(`/${id}/dep/dashboard`)
  await page.waitForLoadState('networkidle')
  return (pages[account] = page)
}

for (const [topic, s] of Object.entries(shots)) {
  if (only.length && !only.includes(topic)) continue
  const page = await pageFor(s.account || 'matwart')
  const path = s.activity ? `dep/activities/${activityId(s.activity)}` : s.path
  // Innerhalb der App navigieren: ein harter Seitenaufruf prüft die Rolle, bevor sie geladen ist, und leitet um
  const target = path.startsWith('/') ? path : `/${id}/${path}`
  for (let attempt = 0; attempt < 3; attempt++) {
    await page.evaluate((to) => document.querySelector('#app').__vue_app__.config.globalProperties.$router.push(to), target)
    await page.waitForLoadState('networkidle')
    await page.waitForTimeout(1500) // Seiten leiten nach dem Laden der Rechte ggf. noch um
    if (new URL(page.url()).pathname === target.split('?')[0]) break
  }
  if (s.click) {
    await page.getByRole('tab', { name: s.click, exact: true }).or(page.getByText(s.click, { exact: true })).first().click()
    await page.waitForLoadState('networkidle')
  }
  await page.getByText(/^Laden/).first().waitFor({ state: 'hidden', timeout: 20_000 }).catch(() => {})
  await page.waitForTimeout(1200) // Animationen und nachgeladene Zähler
  await page.screenshot({ path: join(out, `${topic}.png`) })
  console.log(`${topic}: ${page.url().replace(base, '')}`)
}
await browser.close()
