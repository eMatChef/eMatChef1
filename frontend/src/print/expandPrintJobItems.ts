import type { PrintJobItem } from '@/print/printJob'

export function copiesOf(item: PrintJobItem): number {
  return Math.max(1, Math.min(999, Math.round(Number(item.copies) || 1)))
}

export function labelCount(items: PrintJobItem[]): number {
  return items.reduce((sum, item) => sum + copiesOf(item), 0)
}

/** Eine Zeile je Kopie, erst unmittelbar vor dem Druck. */
export function expandPrintJobItems(items: PrintJobItem[]): PrintJobItem[] {
  return items.flatMap((item) => Array.from({ length: copiesOf(item) }, () => item))
}
