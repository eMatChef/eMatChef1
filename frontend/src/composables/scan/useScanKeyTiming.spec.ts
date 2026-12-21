import { describe, expect, it } from 'vitest'
import { useScanKeyTiming } from './useScanKeyTiming'

function type(timing: ReturnType<typeof useScanKeyTiming>, text: string, start: number, step: number): number {
  let t = start
  for (const ch of text) {
    timing.onKeydown(ch, t)
    t += step
  }
  return t
}

describe('useScanKeyTiming', () => {
  it('detects fast typing as a scan', () => {
    const timing = useScanKeyTiming()
    const end = type(timing, '7612345678901', 1000, 10)
    expect(timing.onKeydown('Enter', end)).toBe(true)
  })

  it('treats human typing as text', () => {
    const timing = useScanKeyTiming()
    const end = type(timing, 'Zeltplane', 1000, 120)
    expect(timing.onKeydown('Enter', end)).toBe(false)
  })

  it('needs the minimum number of characters', () => {
    const timing = useScanKeyTiming()
    const end = type(timing, '12345', 1000, 5)
    expect(timing.onKeydown('Enter', end)).toBe(false)
  })

  it('honours the threshold parameter and ignores modifier keys', () => {
    const timing = useScanKeyTiming({ maxAvgIntervalMs: 60 })
    timing.onKeydown('Shift', 990)
    const end = type(timing, 'ABCDEFG', 1000, 50)
    expect(timing.onKeydown('Enter', end)).toBe(true)
  })

  it('restarts after Enter and after the field was cleared', () => {
    const timing = useScanKeyTiming()
    type(timing, 'slowly', 0, 200)
    timing.onInput('')
    const end = type(timing, 'ABCDEFGH', 5000, 8)
    expect(timing.onKeydown('Enter', end)).toBe(true)
    expect(timing.onKeydown('Enter', end + 10)).toBe(false)
  })
})
