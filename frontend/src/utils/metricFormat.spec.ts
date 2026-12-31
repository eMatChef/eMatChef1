import { describe, expect, it } from 'vitest'
import { formatBytes, formatDuration, formatMetric } from './metricFormat'

const L = 'de-CH'

describe('metricFormat', () => {
  it('uses the largest sensible unit for durations', () => {
    expect(formatDuration(3 * 86400 + 100, L)).toBe('3 Tage')
    expect(formatDuration(26 * 3600, L)).toMatch(/^26\sStd\.?$/)
    expect(formatDuration(600, L)).toMatch(/^10\sMin\.?$/)
    expect(formatDuration(-5, L)).toMatch(/^0\s/)
  })

  it('formats bytes, also negative growth', () => {
    expect(formatBytes(1_234_567, L)).toBe('1.2 MB')
    expect(formatBytes(-2000, L)).toBe('-2 kB')
    expect(formatBytes(12, L)).toBe('12 B')
  })

  it('switches short response times to milliseconds', () => {
    expect(formatMetric(0.351, 'seconds', L)).toBe('351 ms')
    expect(formatMetric(2.5, 'seconds', L)).toBe('2.5 s')
    expect(formatMetric(42.04, 'percent', L)).toBe('42 %')
  })
})
