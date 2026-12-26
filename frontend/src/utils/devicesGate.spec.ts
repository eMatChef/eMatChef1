import { describe, expect, it } from 'vitest'
import { devicesGateTarget } from './devicesGate'

const paired = {
  paired: true as const,
  device: { id: 'pwd1', name: 'Handy' },
  department: { id: 'dep1', name: 'Lager' },
  users: [],
}

describe('devicesGateTarget', () => {
  it('schickt ungekoppelte Geräte immer zur Kopplung, auch mit Sitzung', () => {
    expect(devicesGateTarget({ paired: false }, true, '/dep1', 'dep1')).toEqual({ name: 'DevicesPair' })
  })

  it('verlangt auf gekoppeltem Gerät ohne Sitzung das Entsperren und merkt sich das Ziel', () => {
    expect(devicesGateTarget(paired, false, '/dep1/dep/pack/act1', 'dep1')).toEqual({
      name: 'DevicesUnlock',
      query: { redirect: '/dep1/dep/pack/act1' },
    })
    expect(devicesGateTarget(paired, false, '/login', undefined)).toEqual({ name: 'DevicesUnlock' })
  })

  it('hält das Gerät in seinem eigenen Department', () => {
    expect(devicesGateTarget(paired, true, '/', undefined)).toEqual({ path: '/dep1' })
    expect(devicesGateTarget(paired, true, '/dep2', 'dep2')).toEqual({ path: '/dep1' })
    expect(devicesGateTarget(paired, true, '/dep1/dep/pack/a', 'dep1')).toBeNull()
  })
})
