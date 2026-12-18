import { describe, expect, it } from 'vitest'
import { canAccessDevicesWarehouse } from './devicesHost'

describe('canAccessDevicesWarehouse', () => {
  it('akzeptiert Rollen mit Bereichspräfix aus dem Neuaufbau', () => {
    expect(canAccessDevicesWarehouse('dep-mw')).toBe(true)
    expect(canAccessDevicesWarehouse('ga-dc')).toBe(true)
    expect(canAccessDevicesWarehouse('matwart')).toBe(true)
    expect(canAccessDevicesWarehouse('ga-clw')).toBe(true)
    expect(canAccessDevicesWarehouse('sa')).toBe(false)
    expect(canAccessDevicesWarehouse('dep-u')).toBe(false)
    expect(canAccessDevicesWarehouse(null)).toBe(false)
  })
})
