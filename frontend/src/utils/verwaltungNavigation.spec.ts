// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import router from '@/router'
import { resolveVerwaltungLandingPath } from './verwaltungNavigation'

const CAPABILITIES = [
  'global_addresses.manage',
  'organisations.view',
  'departments.view',
  'users.global_manage',
  'system_jobs.view',
  'support_requests.assign',
  'integrations.manage',
  'security_monitoring.view',
  'mail.settings',
]

function fakeStore(role: string, capability: string | null) {
  return {
    userRoles: ['ROLE_USER', role],
    canAdmin: (c: string) => c === capability,
    hasGlobalAdminAccess: () => true,
  } as unknown as Parameters<typeof resolveVerwaltungLandingPath>[0]
}

// Der Rollen-Guard schickt gesperrte Verwaltungsrouten nach /login, /login zurück nach /admin-dashboard/verwaltung:
// eine gesperrte Landing-Seite ergibt eine Endlosschleife.
describe('Verwaltung landing path', () => {
  it.each([
    ['ROLE_ORGANISATIONSCHEF', 'organisationschef'],
    ['ROLE_SUBORGCHEF', 'suborgchef'],
  ])('is never a route that %s may not open', (symfonyRole, requiredRole) => {
    for (const capability of [null, ...CAPABILITIES]) {
      const path = resolveVerwaltungLandingPath(fakeStore(symfonyRole, capability), { isAdminDashboard: true })
      const route = router.resolve(path)
      const roles = (route.meta.requiredRoles as string[] | undefined) ?? [] // wie der Guard: to.meta, Kind überschreibt Eltern
      expect(route.name, `${capability} → ${path}`).toBeTruthy()
      if (roles.length) expect(roles, `${capability} → ${path}`).toContain(requiredRole)
    }
  })
})
