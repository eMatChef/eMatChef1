import { afterEach, describe, expect, it, vi } from 'vitest'
import { getPasskeyAssertion } from './passkey'

const bytes = (...b: number[]) => new Uint8Array(b).buffer

describe('passkey', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('decodes base64url options and encodes the assertion as base64url JSON', async () => {
    const get = vi.fn().mockResolvedValue({
      type: 'public-key',
      rawId: bytes(0xfb, 0xff),
      response: {
        clientDataJSON: bytes(1, 2, 3),
        authenticatorData: bytes(4),
        signature: bytes(0xff, 0xfe),
        userHandle: null,
      },
    })
    vi.stubGlobal('navigator', { credentials: { get } })

    const result = await getPasskeyAssertion({ challenge: '-_8', rpId: 'app.test', allowCredentials: [{ id: '-_8', type: 'public-key' }] })

    const publicKey = get.mock.calls[0][0].publicKey
    expect([...new Uint8Array(publicKey.challenge)]).toEqual([0xfb, 0xff])
    expect([...new Uint8Array(publicKey.allowCredentials[0].id)]).toEqual([0xfb, 0xff])
    expect(publicKey.rpId).toBe('app.test')
    expect(result).toMatchObject({
      id: '-_8',
      rawId: '-_8',
      response: { clientDataJSON: 'AQID', authenticatorData: 'BA', signature: '__4', userHandle: undefined },
    })
  })

  it('rejects when the browser returns no credential', async () => {
    vi.stubGlobal('navigator', { credentials: { get: vi.fn().mockResolvedValue(null) } })
    await expect(getPasskeyAssertion({ challenge: 'AA' })).rejects.toThrow('passkey_cancelled')
  })
})
