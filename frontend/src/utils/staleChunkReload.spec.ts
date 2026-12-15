import { describe, expect, it, vi } from 'vitest'
import { isStaleChunkError, reloadForStaleChunk } from './staleChunkReload'

function memoryStorage() {
  const data = new Map<string, string>()
  return {
    getItem: (key: string) => data.get(key) ?? null,
    setItem: (key: string, value: string) => void data.set(key, value),
  }
}

describe('isStaleChunkError', () => {
  it('detects failed dynamic imports of the browsers', () => {
    expect(isStaleChunkError(new TypeError('Failed to fetch dynamically imported module: https://app.ematchef.ch/assets/ProfileSecurityView-CT8C4M5b.js'))).toBe(true)
    expect(isStaleChunkError(new TypeError('error loading dynamically imported module'))).toBe(true)
    expect(isStaleChunkError(new TypeError('Importing a module script failed.'))).toBe(true)
    expect(isStaleChunkError(new Error('Unable to preload CSS for /assets/x.css'))).toBe(true)
  })

  it('ignores other errors', () => {
    expect(isStaleChunkError(new Error('Request failed with status code 403'))).toBe(false)
    expect(isStaleChunkError(undefined)).toBe(false)
  })
})

describe('reloadForStaleChunk', () => {
  it('reloads the target once and not again within the cooldown', () => {
    const storage = memoryStorage()
    const assign = vi.fn()
    let now = 1_000_000
    const deps = { storage, assign, now: () => now }

    expect(reloadForStaleChunk('/admin-dashboard/verwaltung/users', deps)).toBe(true)
    expect(assign).toHaveBeenCalledWith('/admin-dashboard/verwaltung/users')

    now += 5_000
    expect(reloadForStaleChunk('/admin-dashboard/verwaltung/users', deps)).toBe(false)
    expect(assign).toHaveBeenCalledTimes(1)

    now += 60_000
    expect(reloadForStaleChunk('/profile', deps)).toBe(true)
    expect(assign).toHaveBeenLastCalledWith('/profile')
  })
})
