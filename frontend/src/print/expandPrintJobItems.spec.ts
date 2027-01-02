import { describe, expect, it } from 'vitest'
import { expandPrintJobItems } from '@/print/expandPrintJobItems'
import type { PrintJobItem } from '@/print/printJob'

describe('expandPrintJobItems', () => {
  it('vervielfacht Zeilen nach Menge', () => {
    const items: PrintJobItem[] = [
      { label: 'A', public_url: 'https://x.test/a' },
      { label: 'B', public_url: 'https://x.test/b' },
    ]
    expect(expandPrintJobItems(items, [2, 1])).toHaveLength(3)
    expect(expandPrintJobItems(items, [2, 1])[0].label).toBe('A')
  })

  it('begrenzt Mengen auf 1 bis 999', () => {
    const items: PrintJobItem[] = [{ label: 'A', public_url: 'https://x.test/a' }]
    expect(expandPrintJobItems(items, [0])).toHaveLength(1)
    expect(expandPrintJobItems(items, [1200])).toHaveLength(999)
  })
})