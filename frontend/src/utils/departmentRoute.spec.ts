// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { pathAfterDepartmentSwitch } from './departmentRoute'

const OLD = 'odpaaaaaaaaaaaaaaaaa'
const NEW = 'odpbbbbbbbbbbbbbbbbb'

const known = (path: string) => {
  const staticPaths = [`/${NEW}/dep/settings`, `/${NEW}/ga/planning/transports`]
  if (staticPaths.includes(path)) return { matched: [{}], name: 'x', params: { departmentId: NEW } }
  if (path.startsWith(`/${NEW}/dep/activities/`)) {
    return { matched: [{}], name: 'ActivityDetail', params: { departmentId: NEW, activityId: 'a1' } }
  }
  return { matched: [], name: undefined, params: {} }
}
const same = { oldIsGrossanlass: false, newIsGrossanlass: false, resolve: known }

describe('pathAfterDepartmentSwitch', () => {
  it('keeps a valid sub path within the same department type and carries only tab', () => {
    expect(pathAfterDepartmentSwitch(`/${OLD}/dep/settings`, { tab: 'x', ticket: '9' }, OLD, NEW, same)).toBe(
      `/${NEW}/dep/settings?tab=x`,
    )
    expect(
      pathAfterDepartmentSwitch(`/${OLD}/ga/planning/transports`, {}, OLD, NEW, { ...same, oldIsGrossanlass: true, newIsGrossanlass: true }),
    ).toBe(`/${NEW}/ga/planning/transports`)
  })

  it('opens the dashboard when the type changes', () => {
    expect(pathAfterDepartmentSwitch(`/${OLD}/ga/planning/transports`, {}, OLD, NEW, { ...same, oldIsGrossanlass: true })).toBe(
      `/${NEW}/dep/dashboard`,
    )
    expect(pathAfterDepartmentSwitch(`/${OLD}/dep/settings`, {}, OLD, NEW, { ...same, newIsGrossanlass: true })).toBe(
      `/${NEW}/ga/dashboard`,
    )
  })

  it('opens the dashboard for unknown routes and routes that carry object ids', () => {
    expect(pathAfterDepartmentSwitch(`/${OLD}/dep/unknown`, {}, OLD, NEW, same)).toBe(`/${NEW}/dep/dashboard`)
    expect(pathAfterDepartmentSwitch(`/${OLD}/dep/activities/a1`, {}, OLD, NEW, same)).toBe(`/${NEW}/dep/dashboard`)
  })

  it('rejects invalid or malicious ids', () => {
    expect(pathAfterDepartmentSwitch(`/${OLD}/dep/settings`, {}, OLD, 'javascript:alert(1)', same)).toBeNull()
    expect(pathAfterDepartmentSwitch(`/${OLD}/dep/settings`, {}, '../../../evil', NEW, same)).toBeNull()
    expect(pathAfterDepartmentSwitch('/other/dep/settings', {}, OLD, NEW, same)).toBeNull()
  })
})
