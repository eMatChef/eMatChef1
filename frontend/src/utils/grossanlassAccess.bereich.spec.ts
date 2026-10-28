import { describe, expect, it } from 'vitest'
import {
  gaCanApproveEinsatz,
  gaCanSeeMaterial,
  gaDeptRoleSkipsGroupFlags,
  gaCanManagePlanung,
  gaCanReleaseTrip,
  gaDeptStageBadge,
  gaIsBereichsleitung,
  gaIsChefFromGroups,
  gaIsHelperHomeView,
  GA_MATERIALS_ROUTE_ROLES,
} from '@/utils/grossanlassAccess'

describe('ga Bereichsleitung access', () => {
  it('treats membership role bl as Bereichsleitung', () => {
    expect(gaIsBereichsleitung('bl')).toBe(true)
    expect(gaIsBereichsleitung('u')).toBe(false)
    expect(gaIsBereichsleitung('dc')).toBe(false)
  })

  it('treats a group leader as chef, not as system role', () => {
    expect(
      gaIsChefFromGroups('u1', [
        { members: [{ user_id: 'u1', is_leader: true }] },
      ]),
    ).toBe(true)
    expect(
      gaIsChefFromGroups('u1', [
        { members: [{ user_id: 'u1', is_leader: false }] },
      ]),
    ).toBe(false)
  })

  it('keeps helper home for helfer even with a star', () => {
    expect(gaIsHelperHomeView('u', false)).toBe(true)
    expect(gaIsHelperHomeView('u', true)).toBe(true)
    expect(gaIsHelperHomeView('bl', true)).toBe(false)
    expect(gaIsHelperHomeView('dc', true)).toBe(false)
  })

  it('opens material overview for OK and Bereichsleitung', () => {
    expect(gaCanSeeMaterial('dc')).toBe(true)
    expect(gaCanSeeMaterial('bl')).toBe(true)
    expect(gaCanSeeMaterial('u', true)).toBe(false)
    expect(gaCanSeeMaterial('u', false)).toBe(false)
  })

  it('lets OK approve einsätze; BL submits for approval', () => {
    expect(gaCanApproveEinsatz('dc')).toBe(true)
    expect(gaCanApproveEinsatz('bl')).toBe(false)
    expect(gaCanApproveEinsatz('mw')).toBe(true)
  })

  it('opens Stammdaten-Materialien routes for Bereichsleitung', () => {
    expect(GA_MATERIALS_ROUTE_ROLES).toContain('bl')
    expect(GA_MATERIALS_ROUTE_ROLES).not.toContain('u')
  })

  it('skips group flags for top department roles', () => {
    expect(gaDeptRoleSkipsGroupFlags('mw')).toBe(true)
    expect(gaDeptRoleSkipsGroupFlags('cmw')).toBe(true)
    expect(gaDeptRoleSkipsGroupFlags('dc')).toBe(false)
    expect(gaDeptRoleSkipsGroupFlags('bl')).toBe(false)
    expect(gaDeptRoleSkipsGroupFlags('u')).toBe(false)
    expect(gaDeptRoleSkipsGroupFlags('komm')).toBe(false)
    expect(gaDeptRoleSkipsGroupFlags('lw')).toBe(false)
    expect(gaDeptRoleSkipsGroupFlags('clw')).toBe(false)
  })

  it('manages planung incl. OK-Leitung and releases trips by logistics role', () => {
    for (const r of ['mw', 'cmw', 'dc']) expect(gaCanManagePlanung(r)).toBe(true)
    for (const r of ['bl', 'lw', 'u']) expect(gaCanManagePlanung(r)).toBe(false)
    for (const r of ['lw', 'clw']) {
      expect(gaCanReleaseTrip(r, true)).toBe(true)
      expect(gaCanReleaseTrip(r)).toBe(true)
    }
    expect(gaCanReleaseTrip('mw')).toBe(true)
    expect(gaCanReleaseTrip('mw', true)).toBe(false)
    expect(gaCanReleaseTrip('dc')).toBe(false)
  })

  it('maps dept stage badges for grossanlass roles', () => {
    expect(gaDeptStageBadge('mw')).toEqual({ short: 'MW', role: 'mw' })
    expect(gaDeptStageBadge('cmw')).toEqual({ short: 'CMW', role: 'cmw' })
    expect(gaDeptStageBadge('dc')).toEqual({ short: 'OK', role: 'dc' })
    expect(gaDeptStageBadge('bl')).toEqual({ short: 'BL', role: 'bl' })
    expect(gaDeptStageBadge('komm')).toEqual({ short: 'KOM', role: 'komm' })
    expect(gaDeptStageBadge('spon')).toEqual({ short: 'SPON', role: 'spon' })
    expect(gaDeptStageBadge('lw')).toEqual({ short: 'LW', role: 'lw' })
    expect(gaDeptStageBadge('clw')).toEqual({ short: 'CLW', role: 'clw' })
    expect(gaDeptStageBadge('u')).toEqual({ short: 'U', role: 'u' })
    expect(gaDeptStageBadge('h')).toEqual({ short: 'H', role: 'h' })
    expect(gaDeptStageBadge('l1')).toBeNull()
  })
})
