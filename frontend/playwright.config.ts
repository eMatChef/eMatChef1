import { defineConfig, devices } from '@playwright/test'

/**
 * Smoke-E2E gegen eine laufende Umgebung (typisch app-dev).
 * Secrets/ENV: siehe docs/E2E.md
 */
const baseURL = process.env.E2E_BASE_URL || 'https://dev.ematchef.ch'
// Lokaler Stack (*.ematchef.test) nutzt ein lokales Zertifikat, dem Playwrights Chromium nicht vertraut.
const isLocalTestHost = /^https:\/\/([^/]+\.)?ematchef\.test(:\d+)?(\/|$)/.test(baseURL)

export default defineConfig({
  testDir: './e2e',
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  workers: 1,
  timeout: 60_000,
  // Auf einem ausgelasteten Rechner mehr Geduld: E2E_EXPECT_TIMEOUT in Millisekunden
  expect: { timeout: Number(process.env.E2E_EXPECT_TIMEOUT) || 15_000 },
  // Lokal knapp: eine Zeile pro Test, Details nur bei Fehlern (spart Ausgabe, auch beim Lesen durch Agents).
  reporter: process.env.CI ? [['github'], ['list']] : 'line',
  use: {
    baseURL,
    ignoreHTTPSErrors: isLocalTestHost,
    // CI wiederholt einmal und zeichnet dann auf; lokal ohne Wiederholung nur bei Fehlern behalten.
    trace: process.env.CI ? 'on-first-retry' : 'retain-on-failure',
    screenshot: 'only-on-failure',
    ...devices['Desktop Chrome'],
    // Isolierte lokale Umgebung: Host-Namen auf 127.0.0.1 abbilden, z. B. «MAP *.ematchef.test 127.0.0.1» (siehe docs/E2E.md)
    launchOptions: { args: process.env.E2E_HOST_RESOLVER ? [`--host-resolver-rules=${process.env.E2E_HOST_RESOLVER}`] : [] },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
})
