import { describe, expect, it } from 'vitest'
import { copiesOf, expandPrintJobItems, labelCount } from '@/print/expandPrintJobItems'
import type { PrintJobItem } from '@/print/printJob'

const item = (label: string, copies?: number): PrintJobItem => ({ label, public_url: `https://x.test/${label}`, copies })

describe('expandPrintJobItems', () => {
  it('vervielfacht Zeilen nach Anzahl und behält die Reihenfolge', () => {
    const items = [item('A', 2), item('B')]
    expect(expandPrintJobItems(items).map((row) => row.label)).toEqual(['A', 'A', 'B'])
    expect(labelCount(items)).toBe(3)
  })

  it('begrenzt die Anzahl auf 1 bis 999', () => {
    expect(copiesOf(item('A', 0))).toBe(1)
    expect(copiesOf(item('A', Number.NaN))).toBe(1)
    expect(copiesOf(item('A', 1200))).toBe(999)
  })
})
