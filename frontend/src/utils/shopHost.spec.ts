// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest'

function setLocation(hostname: string, port = '') {
  Object.defineProperty(window, 'location', { value: { hostname, port, protocol: 'https:' }, writable: true, configurable: true })
}

afterEach(() => {
  vi.resetModules()
})

describe('Shop-Host', () => {
  it('only the shop. host counts as shop host', async () => {
    const { isShopHost } = await import('./shopHost')
    for (const [host, expected] of [['shop.ematchef.test', true], ['shop.staging.ematchef.ch', true], ['app.ematchef.test', false], ['display.ematchef.test', false], ['ematchef.ch', false]] as const) {
      setLocation(host)
      expect(isShopHost(), host).toBe(expected)
    }
  })

  it('builds the public shop link on the shop host derived from the current host', async () => {
    const { getShopUrl } = await import('./shopHost')
    setLocation('app.ematchef.test', '5173')
    expect(getShopUrl('dep1234567890')).toBe('https://shop.ematchef.test:5173/shop/dep1234567890')
    setLocation('shop.ematchef.test')
    expect(getShopUrl('dep1234567890')).toBe('https://shop.ematchef.test/shop/dep1234567890')
  })
})
