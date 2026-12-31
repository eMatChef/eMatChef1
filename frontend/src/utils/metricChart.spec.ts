import { describe, expect, it } from 'vitest'
import { niceScale, splitAtGaps, valueAt } from './metricChart'

describe('metricChart', () => {
  it('rounds the axis up to readable steps', () => {
    expect(niceScale(87)).toEqual({ max: 100, ticks: [0, 25, 50, 75, 100] })
    expect(niceScale(0)).toEqual({ max: 1, ticks: [0, 1] })
    expect(niceScale(0.35).max).toBeCloseTo(0.4)
  })

  it('does not bridge missing values', () => {
    expect(splitAtGaps([[0, 1], [60, 1], [240, 1]], 60)).toEqual([[[0, 1], [60, 1]], [[240, 1]]])
    expect(valueAt([[0, 1], [240, 2]], 120, 60)).toBeUndefined()
    expect(valueAt([[0, 1], [240, 2]], 230, 60)).toBe(2)
  })
})
