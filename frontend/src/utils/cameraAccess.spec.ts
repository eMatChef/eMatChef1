import { describe, expect, it } from 'vitest'
import { pickRearCamera } from './cameraAccess'

const cam = (deviceId: string, label: string) => ({ deviceId, label })

describe('pickRearCamera', () => {
  it('prefers a camera labelled as rear', () => {
    expect(pickRearCamera([cam('f', 'Microsoft Camera Front'), cam('r', 'Microsoft Camera Rear')])).toBe('r')
    expect(pickRearCamera([cam('a', 'camera2 1, facing front'), cam('b', 'camera2 0, facing back')])).toBe('b')
    expect(pickRearCamera([cam('a', 'Integrated Webcam'), cam('b', 'Rückkamera')])).toBe('b')
  })

  it('takes the other one of two cameras when one is clearly the front camera', () => {
    expect(pickRearCamera([cam('f', 'Front Camera'), cam('x', 'OV5693')])).toBe('x')
  })

  it('returns null without labels or without a recognisable camera', () => {
    expect(pickRearCamera([cam('a', ''), cam('b', '')])).toBeNull()
    expect(pickRearCamera([cam('a', 'Integrated Webcam')])).toBeNull()
    expect(pickRearCamera([])).toBeNull()
  })
})
