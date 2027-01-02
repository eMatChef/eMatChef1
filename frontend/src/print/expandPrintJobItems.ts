import type { PrintJobItem } from '@/print/printJob'

/** Vervielfacht Zeilen gemäss `print_quantity` oder `quantity` für den Etikettendruck. */
export function expandPrintJobItems(
  items: PrintJobItem[],
  quantities: number[],
): PrintJobItem[] {
  const out: PrintJobItem[] = []
  items.forEach((item, index) => {
    const qty = Math.max(1, Math.min(999, quantities[index] ?? 1))
    for (let i = 0; i < qty; i += 1) {
      out.push({ ...item })
    }
  })
  return out
}