// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  clearLastLoginMethod,
  commitPendingLoginMethod,
  discardPendingLoginMethod,
  maskEmailForStorage,
  readLastLoginMethod,
  recordLoginSuccess,
  saveLastLoginMethod,
  stagePendingLoginMethod,
} from '@/utils/lastLoginMethodPreference'

function installMemoryStorage() {
  const local = new Map<string, string>()
  const session = new Map<string, string>()
  Object.defineProperty(globalThis, 'localStorage', {
    value: {
      getItem: (key: string) => local.get(key) ?? null,
      setItem: (key: string, value: string) => local.set(key, String(value)),
      removeItem: (key: string) => local.delete(key),
      clear: () => local.clear(),
    },
    configurable: true,
  })
  Object.defineProperty(globalThis, 'sessionStorage', {
    value: {
      getItem: (key: string) => session.get(key) ?? null,
      setItem: (key: string, value: string) => session.set(key, String(value)),
      removeItem: (key: string) => session.delete(key),
      clear: () => session.clear(),
    },
    configurable: true,
  })
  return { local, session }
}

describe('lastLoginMethodPreference', () => {
  beforeEach(() => {
    installMemoryStorage()
    vi.stubGlobal('location', { hostname: 'app.ematchef.test' })
    clearLastLoginMethod()
    discardPendingLoginMethod()
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    clearLastLoginMethod()
    discardPendingLoginMethod()
  })

  it('masks email for storage', () => {
    expect(maskEmailForStorage('max.muster@gmail.com')).toBe('m•••@gmail.com')
    expect(maskEmailForStorage('')).toBe('•••')
  })

  it('persists masked entry without full email', () => {
    saveLastLoginMethod('password', 'user@example.com')
    const raw = localStorage.getItem('last_login_method')
    expect(raw).toBeTruthy()
    expect(raw).not.toContain('user@example.com')
    const entry = readLastLoginMethod()
    expect(entry?.method).toBe('password')
    expect(entry?.maskedEmail).toBe('u•••@example.com')
  })

  it('commits staged OAuth method after login', () => {
    stagePendingLoginMethod('google')
    expect(commitPendingLoginMethod('oauth.user@gmail.com')).toBe(true)
    const entry = readLastLoginMethod()
    expect(entry?.method).toBe('google')
    expect(sessionStorage.getItem('last_login_method_pending')).toBeNull()
  })

  it('discards invalid or expired entries', () => {
    localStorage.setItem(
      'last_login_method',
      JSON.stringify({ method: 'password', maskedEmail: 'plain@example.com', usedAt: Date.now() }),
    )
    expect(readLastLoginMethod()).toBeNull()
    localStorage.setItem(
      'last_login_method',
      JSON.stringify({ method: 'password', maskedEmail: 'p•••@example.com', usedAt: Date.now() - 91 * 24 * 60 * 60 * 1000 }),
    )
    expect(readLastLoginMethod()).toBeNull()
  })

  it('survives blocked storage', () => {
    const blocked = { get: () => { throw new Error('blocked') }, configurable: true }
    Object.defineProperty(globalThis, 'localStorage', blocked)
    Object.defineProperty(globalThis, 'sessionStorage', blocked)
    expect(() => stagePendingLoginMethod('google')).not.toThrow()
    expect(commitPendingLoginMethod('a@b.ch')).toBe(false)
    expect(() => saveLastLoginMethod('password', 'a@b.ch')).not.toThrow()
    expect(readLastLoginMethod()).toBeNull()
  })

  it('recordLoginSuccess clears pending', () => {
    stagePendingLoginMethod('midata')
    recordLoginSuccess('password', 'a@b.ch')
    expect(readLastLoginMethod()?.method).toBe('password')
    expect(sessionStorage.getItem('last_login_method_pending')).toBeNull()
  })
})
