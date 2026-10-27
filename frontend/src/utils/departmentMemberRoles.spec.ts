import { describe, expect, it } from 'vitest'


describe('Rollen mit Bereichspräfix', () => {
  it('normalizeDeptRole liefert die Kurzform für dep-/ga-Rollen', async () => {
    const { normalizeDeptRole } = await import('./departmentMemberRoles')
    expect(normalizeDeptRole('dep-mw')).toBe('mw')
    expect(normalizeDeptRole('ga-cmw')).toBe('cmw')
    expect(normalizeDeptRole(' GA-B ')).toBe('b')
    expect(normalizeDeptRole('ga-archiveviewer')).toBe('archiveviewer')
    expect(normalizeDeptRole('mw')).toBe('mw')
  })

  it('toRoleCode ergänzt das Präfix nach Department-Typ', async () => {
    const { toRoleCode } = await import('./departmentMemberRoles')
    expect(toRoleCode('mw', false)).toBe('dep-mw')
    expect(toRoleCode('mw', true)).toBe('ga-mw')
    expect(toRoleCode('ga-u', true)).toBe('ga-u')
  })
})
