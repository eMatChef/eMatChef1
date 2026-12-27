import { describe, expect, it } from 'vitest'
import {
  filterOnboardingTours,
  isTourVisible,
  getOnboardingTour,
  getMissingTourPrerequisites,
  isActivityReadyForIssueTour,
  isAcceptPackTourListCandidate,
  isHandoffTourListCandidate,
  acceptPackTourTypeRank,
  ONBOARDING_TOUR_CATEGORY_ORDER,
  type OnboardingTourViewer,
} from '@/config/onboardingTours'
import { DepartmentPermission } from '@/composables/useDepartmentPermissions'

/** Rechte je Rolle wie in `DepartmentPermissionMatrix` (nur die für Touren massgebenden Schlüssel). */
function viewer(role: string): OnboardingTourViewer {
  const adminRole = role === 'organisationschef' || role === 'suborgchef' ? role : null
  const manager = ['mw', 'dc'].includes(role)
  const permissions = new Set<string>()
  if (manager) permissions.add(DepartmentPermission.INVENTORY_MANAGE)
  if (manager || ['l1', 'l2', 'l3'].includes(role)) permissions.add(DepartmentPermission.ACTIVITIES_CREATE_CAMP_EVENT)
  return { permissions, isMember: !adminRole, isDepartmentChief: role === 'dc', adminRole }
}

describe('onboarding tour audience filter', () => {
  it('shows start + activity for l1 without camp; approve only with camp', () => {
    const tours = filterOnboardingTours(viewer('l1'), { canCreateCamp: false })
    expect(tours.map((t) => t.id)).toEqual(['profile-overview', 'activity-create'])
    expect(
      isTourVisible(getOnboardingTour('activity-approve')!, viewer('l1'), { canCreateCamp: true })
    ).toBe(true)
  })

  it('includes camp + approve when camp create is allowed for group leader user', () => {
    const tours = filterOnboardingTours(viewer('user'), {
      canCreateCamp: true,
      isGroupLeader: true,
    })
    expect(tours.map((t) => t.id).sort()).toEqual([
      'activity-approve',
      'activity-camp-create',
      'activity-create',
      'profile-overview',
    ])
    expect(getOnboardingTour('activity-approve')!.requiresCompletedTours).toContain(
      'activity-camp-create'
    )
  })

  it('hides approve from plain user without group leader', () => {
    expect(
      isTourVisible(getOnboardingTour('activity-approve')!, viewer('u'), {
        isGroupLeader: false,
        canCreateCamp: true,
      })
    ).toBe(false)
    expect(
      isTourVisible(getOnboardingTour('activity-approve')!, viewer('u'), {
        isGroupLeader: true,
        canCreateCamp: true,
      })
    ).toBe(true)
  })

  it('shows mw pack chain and leader approve; not dc-close for mw', () => {
    const tours = filterOnboardingTours(viewer('mw'), { canCreateCamp: true })
    const ids = tours.map((t) => t.id)
    expect(ids).toContain('profile-overview')
    expect(ids).toContain('material-create')
    expect(ids).toContain('activity-approve')
    expect(ids).toContain('issue-return')
    expect(ids).toContain('issue-handoff')
    expect(ids).toContain('activity-store')
    expect(ids).toContain('workshop-overview')
    expect(ids).toContain('activity-create')
    expect(ids).toContain('categories')
    expect(ids).not.toContain('activity-close')
  })

  it('dc sees lower-role tours plus activity-close', () => {
    expect(isTourVisible(getOnboardingTour('activity-close')!, viewer('mw'))).toBe(false)
    expect(isTourVisible(getOnboardingTour('activity-close')!, viewer('dc'))).toBe(true)
    expect(isTourVisible(getOnboardingTour('activity-approve')!, viewer('dc'))).toBe(true)
    expect(isTourVisible(getOnboardingTour('issue-return')!, viewer('dc'))).toBe(true)
    expect(isTourVisible(getOnboardingTour('activity-store')!, viewer('dc'))).toBe(true)
    const ids = filterOnboardingTours(viewer('dc')).map((t) => t.id)
    expect(ids).toContain('activity-close')
    expect(ids).toContain('activity-store')
    expect(ids).toContain('activity-approve')
    expect(ids).toContain('issue-handoff')
  })

  it('hides mw-only tours from basic members', () => {
    expect(isTourVisible(getOnboardingTour('issue-return')!, viewer('l2'))).toBe(false)
    expect(isTourVisible(getOnboardingTour('material-create')!, viewer('u'))).toBe(false)
  })

  it('activity tours have expected wizard targets', () => {
    const activity = getOnboardingTour('activity-create')!
    expect(activity.version).toBeGreaterThanOrEqual(7)
    expect(activity.steps.some((s) => s.target?.includes('activity-create-zeitraum'))).toBe(true)
    expect(activity.steps.some((s) => s.target?.includes('activity-create-material'))).toBe(true)
    expect(activity.steps.some((s) => s.target?.includes('activity-wizard-submit'))).toBe(true)
    expect(activity.steps.length).toBeGreaterThanOrEqual(8)

    const camp = getOnboardingTour('activity-camp-create')!
    expect(camp.steps.some((s) => s.target?.includes('nav-activities'))).toBe(true)
    expect(camp.steps.some((s) => s.target?.includes('activity-camp-js-material'))).toBe(true)
    expect(camp.steps.some((s) => s.target?.includes('activity-detail-submit'))).toBe(true)
    expect(camp.steps.some((s) => s.target?.includes('activity-detail-approve'))).toBe(true)
    expect(camp.browseComplete).toBe(true)
    expect(camp.requiresCampCreate).toBe(true)
    expect(camp.requiresCompletedTours).toEqual(
      expect.arrayContaining(['material-create', 'material-consumable'])
    )
  })

  it('issue-return is pack-only for mw with approved data gate', () => {
    const tour = getOnboardingTour('issue-return')!
    expect(tour.audience).toBe('mw')
    expect(tour.version).toBeGreaterThanOrEqual(8)
    expect(tour.steps.length).toBeGreaterThanOrEqual(9)
    expect(tour.browseComplete).toBe(true)
    expect(tour.requiresApprovedActivityOrCamp).toBe(true)
    expect(tour.requiresAnyCompletedTours).toEqual(
      expect.arrayContaining(['activity-create', 'activity-camp-create'])
    )
    expect(tour.steps.some((s) => s.target?.includes('activities-packing-row'))).toBe(true)
    expect(tour.steps.some((s) => s.target?.includes('activity-detail-accept-pack'))).toBe(true)
    expect(tour.steps.some((s) => s.target?.includes('activity-pack-scan'))).toBe(true)
    expect(tour.steps.some((s) => s.target?.includes('activity-pack-list'))).toBe(true)
  })

  it('activity-approve is optional (sandbox auto-approves demo camp)', () => {
    const tour = getOnboardingTour('activity-approve')!
    expect(tour.optional).toBe(true)
    expect(tour.requiresCompletedTours).toContain('activity-camp-create')
  })

  it('chains handoff → store (mw/dc) → close (dc) / workshop (mw)', () => {
    const handoff = getOnboardingTour('issue-handoff')!
    expect(handoff.requiresCompletedTours).toContain('issue-return')
    expect(handoff.version).toBeGreaterThanOrEqual(6)
    expect(handoff.browseComplete).toBe(true)
    expect(handoff.steps.length).toBeGreaterThanOrEqual(5)
    expect(handoff.steps.some((s) => s.target?.includes('activities-packing-filter'))).toBe(true)
    expect(handoff.steps.some((s) => s.target?.includes('activities-packing-row'))).toBe(true)
    expect(handoff.steps.some((s) => s.mode === 'click' && s.target?.includes('activity-pack-step-issue'))).toBe(
      true,
    )
    expect(handoff.steps.some((s) => s.target?.includes('activity-pack-issue-actions'))).toBe(true)
    expect(handoff.steps.some((s) => s.mode === 'click' && s.target?.includes('activity-pack-step-return'))).toBe(
      true,
    )
    expect(getOnboardingTour('activity-store')!.requiresCompletedTours).toContain('issue-handoff')
    expect(getOnboardingTour('activity-store')!.audience).toBe('mw')
    expect(getOnboardingTour('activity-close')!.requiresCompletedTours).toContain('activity-store')
    expect(getOnboardingTour('workshop-overview')!.requiresCompletedTours).toContain('issue-handoff')
    expect(isActivityReadyForIssueTour('activity', 'approved')).toBe(true)
    expect(isActivityReadyForIssueTour('activity', 'submitted')).toBe(true)
    expect(isActivityReadyForIssueTour('camp', 'packing')).toBe(true)
    expect(isActivityReadyForIssueTour('camp', 'submitted')).toBe(false)
    expect(isActivityReadyForIssueTour('activity', 'draft')).toBe(false)
    expect(isActivityReadyForIssueTour('external', 'approved')).toBe(false)
  })

  it('accept-pack tour list prefers camp/event approved and allows submitted activity', () => {
    expect(isAcceptPackTourListCandidate('camp', 'approved')).toBe(true)
    expect(isAcceptPackTourListCandidate('event', 'approved')).toBe(true)
    expect(isAcceptPackTourListCandidate('camp', 'submitted')).toBe(false)
    expect(isAcceptPackTourListCandidate('activity', 'submitted')).toBe(true)
    expect(isAcceptPackTourListCandidate('activity', 'approved')).toBe(true)
    expect(acceptPackTourTypeRank('camp')).toBeLessThan(acceptPackTourTypeRank('activity'))
  })

  it('handoff tour list shows packed / at_event candidates', () => {
    expect(isHandoffTourListCandidate('camp', 'packed')).toBe(true)
    expect(isHandoffTourListCandidate('activity', 'at_event')).toBe(true)
    expect(isHandoffTourListCandidate('camp', 'approved')).toBe(false)
    expect(isHandoffTourListCandidate('external', 'packed')).toBe(false)
  })

  it('profile-overview uses user avatar and start category', () => {
    const tour = getOnboardingTour('profile-overview')!
    expect(tour.category).toBe('start')
    expect(tour.audience).toBe('all')
    expect(tour.useUserAvatar).toBe(true)
    expect(tour.version).toBeGreaterThanOrEqual(3)
    expect(tour.steps.length).toBe(18)
    expect(tour.steps[0]?.target).toContain('sidebar-nav')
    expect(tour.steps.some((s) => s.target?.includes('profile-save'))).toBe(true)
  })

  it('locks activity tour behind material + consumable for mw, not for members', () => {
    const activity = getOnboardingTour('activity-create')!
    expect(activity.requiresCompletedTours).toEqual(
      expect.arrayContaining(['material-create', 'material-consumable'])
    )
    expect(
      getMissingTourPrerequisites(activity, viewer('mw'), new Set(), { canCreateCamp: false })
    ).toEqual(expect.arrayContaining(['material-create', 'material-consumable']))
    expect(
      getMissingTourPrerequisites(activity, viewer('mw'), new Set(['material-create']), {
        canCreateCamp: false,
      })
    ).toEqual(['material-consumable'])
    expect(
      getMissingTourPrerequisites(
        activity,
        viewer('mw'),
        new Set(['material-create', 'material-consumable']),
        { canCreateCamp: false }
      )
    ).toEqual([])
    expect(
      getMissingTourPrerequisites(activity, viewer('l1'), new Set(), { canCreateCamp: false })
    ).toEqual([])
  })

  it('locks consumable tour behind material create; step1 is click', () => {
    const tour = getOnboardingTour('material-consumable')!
    expect(tour.audience).toBe('mw')
    expect(tour.requiresCompletedTours).toContain('material-create')
    expect(tour.requiresAnyCompletedTours).toBeUndefined()
    expect(tour.steps[0]?.mode).toBe('click')
    expect(tour.steps[0]?.target).toContain('nav-materials')
    expect(tour.steps[1]?.target).toContain('material-new')
    expect(tour.steps.length).toBe(11)
    expect(
      getMissingTourPrerequisites(tour, viewer('mw'), new Set(), { canCreateCamp: true })
    ).toEqual(['material-create'])
    expect(
      getMissingTourPrerequisites(tour, viewer('mw'), new Set(['material-create']), {
        canCreateCamp: true,
      })
    ).toEqual([])
  })

  it('orders categories start → settings → material and locks material behind categories', () => {
    expect(ONBOARDING_TOUR_CATEGORY_ORDER.slice(0, 3)).toEqual([
      'start',
      'settings',
      'material',
    ])
    const material = getOnboardingTour('material-create')!
    expect(material.requiresCompletedTours).toContain('categories')
    expect(
      getMissingTourPrerequisites(material, viewer('mw'), new Set(), { canCreateCamp: true })
    ).toEqual(['categories'])
    expect(
      getMissingTourPrerequisites(material, viewer('mw'), new Set(['categories']), {
        canCreateCamp: true,
      })
    ).toEqual([])
  })

  it('shows org/suborg admin tours', () => {
    expect(isTourVisible(getOnboardingTour('org-overview')!, viewer('organisationschef'))).toBe(true)
    expect(isTourVisible(getOnboardingTour('suborg-overview')!, viewer('suborgchef'))).toBe(true)
    expect(isTourVisible(getOnboardingTour('org-overview')!, viewer('mw'))).toBe(false)
  })
})
