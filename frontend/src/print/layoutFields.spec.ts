import { describe, expect, it } from 'vitest'
import { defaultLayoutFields, layoutKeysFromContent, qrSizeMm, toggleLayoutField } from './layoutFields'

describe('layoutFields', () => {
  it('adds the new editor fields without dropping QR', () => {
    const fields = toggleLayoutField(defaultLayoutFields(), 'serial', true)
    expect(fields.map((item) => item.id)).toEqual(['qr', 'title', 'code', 'serial'])
    expect(toggleLayoutField(fields, 'serial', false).map((item) => item.id)).toEqual(['qr', 'title', 'code'])
  })

  it('keeps extra content keys as their own layout fields', () => {
    expect(layoutKeysFromContent(['qr', 'title', 'serial', 'location', 'logo'])).toEqual([
      'qr',
      'title',
      'serial',
      'location',
      'logo',
    ])
  })

  it('measures the QR edge in millimetres', () => {
    expect(qrSizeMm({ id: 'qr', type: 'qr', key: 'public_url', x: 0, y: 0, w: 40, h: 50 }, 50, 30)).toBe(15)
  })
})
