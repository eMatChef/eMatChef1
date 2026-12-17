/**
 * Erkennt Hand-Scanner (Tastatur-Emulation) an der Tippgeschwindigkeit: Ein Enter nach mindestens
 * `minChars` Zeichen, die im Mittel schneller als `maxAvgIntervalMs` kamen, gilt als Scan.
 * Rein: Zeitstempel kommen von aussen (keydown `event.timeStamp`), damit es testbar bleibt.
 */
export function useScanKeyTiming(options: { minChars?: number; maxAvgIntervalMs?: number } = {}) {
  const minChars = options.minChars ?? 6
  const maxAvg = options.maxAvgIntervalMs ?? 35
  let stamps: number[] = []

  /** Nach jedem input-Event: leeres Feld beginnt eine neue Messung. */
  function onInput(value: string): void {
    if (!value) stamps = []
  }

  /** Bei keydown aufrufen. Gibt bei Enter zurück, ob die Eingabe ein Scan war, und startet neu. */
  function onKeydown(key: string, timeStamp: number): boolean {
    if (key === 'Enter') {
      const n = stamps.length
      const isScan = n >= minChars && (stamps[n - 1]! - stamps[0]!) / (n - 1) < maxAvg
      stamps = []
      return isScan
    }
    if (key.length === 1) stamps.push(timeStamp)
    return false
  }

  function reset(): void {
    stamps = []
  }

  return { onInput, onKeydown, reset }
}
