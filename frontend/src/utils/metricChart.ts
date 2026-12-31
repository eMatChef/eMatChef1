import type { MetricPoint, MetricSeries } from '@/api/systemMonitoring'

/** Validierte Reihenfolge der Datenfarben (hell); die Farbe gehört zum Server oder Wert, nicht zu seinem Rang. */
export const SERIES_COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647']

export function seriesKey(series: MetricSeries): string {
  return [series.query, ...Object.values(series.labels).map((v) => v ?? '')].join('|')
}

/** Runder Höchstwert und Teilstriche ab 0. */
export function niceScale(max: number, ticks = 4): { max: number; ticks: number[] } {
  if (!(max > 0)) return { max: 1, ticks: [0, 1] }
  const raw = max / ticks
  const magnitude = 10 ** Math.floor(Math.log10(raw))
  const step = ([1, 2, 2.5, 5, 10].find((f) => f * magnitude >= raw) ?? 10) * magnitude
  const count = Math.ceil(max / step - 1e-9)
  return { max: count * step, ticks: Array.from({ length: count + 1 }, (_, i) => i * step) }
}

/** Zerlegt eine Reihe an Lücken: Fehlende Messwerte werden nie durch eine Linie überbrückt. */
export function splitAtGaps(points: MetricPoint[], step: number): MetricPoint[][] {
  const parts: MetricPoint[][] = []
  let previous: number | null = null
  for (const point of points) {
    if (previous === null || point[0] - previous > step * 1.5) parts.push([])
    parts[parts.length - 1]!.push(point)
    previous = point[0]
  }
  return parts
}

/** Messwert am nächsten Rasterpunkt, sonst undefined (Lücke). */
export function valueAt(points: MetricPoint[], time: number, step: number): number | undefined {
  return points.find((p) => Math.abs(p[0] - time) <= step / 2)?.[1]
}
