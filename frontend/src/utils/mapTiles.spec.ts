// @vitest-environment jsdom
import { describe, expect, it } from 'vitest'
import { createBaseTileLayer, swisstopoWmtsUrl } from './mapTiles'

describe('mapTiles', () => {
  it('baut die swisstopo-Adresse je Kachelgitter', () => {
    expect(swisstopoWmtsUrl('x')).toBe('https://wmts.geo.admin.ch/1.0.0/x/default/current/3857/{z}/{x}/{y}.jpeg')
    expect(swisstopoWmtsUrl('x', 'png', '2056')).toBe('https://wmts.geo.admin.ch/1.0.0/x/default/current/2056/{z}/{x}/{y}.png')
  })

  it('übernimmt eigene Optionen, ohne die gemeinsamen zu verändern', () => {
    expect(createBaseTileLayer('swisstopo', { maxZoom: 22 }).options).toMatchObject({ maxZoom: 22, maxNativeZoom: 18, minZoom: 7 })
    expect(createBaseTileLayer('swisstopo').options.maxZoom).toBe(20)
  })
})
