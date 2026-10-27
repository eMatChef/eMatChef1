import { describe, expect, it } from 'vitest'
import { isValidEntityId } from './entityId'

const RANDOM_17 = '0123456789abcdefg'

describe('isValidEntityId', () => {
  it('accepts prefix + 17 characters, also with year', () => {
    expect(isValidEntityId('odp' + RANDOM_17)).toBe(true)
    expect(isValidEntityId('mba2027' + 'k3m9q1w8x7z2t')).toBe(true) // Präfix + Jahr + 13 Zeichen
  })

  it('rejects wrong lengths, old 12-character ids, wrong alphabet and empty values', () => {
    expect(isValidEntityId('odp' + RANDOM_17 + 'x')).toBe(false)
    expect(isValidEntityId('odp' + RANDOM_17.slice(1))).toBe(false)
    expect(isValidEntityId('7aa39b221bab')).toBe(false)
    expect(isValidEntityId('odp' + RANDOM_17.slice(0, 16) + 'i')).toBe(false) // i nicht im Alphabet
    expect(isValidEntityId('')).toBe(false)
    expect(isValidEntityId(null)).toBe(false)
    expect(isValidEntityId(undefined)).toBe(false)
  })
})
