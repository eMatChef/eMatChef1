import type { MetricPanel, MetricState } from '@/api/systemMonitoring'

/** Schlechtester Zustand aller Kennzahlen und Tabellenzeilen; ohne einen einzigen Wert «Keine Messwerte». */
export function worstMetricState(panels: MetricPanel[]): MetricState {
  const states = panels.flatMap((p) => {
    if (p.kind === 'stat') return [p.state]
    return p.kind === 'table' ? p.rows.map((r) => r.state) : []
  })
  return (['critical', 'warning', 'ok'] as const).find((state) => states.includes(state)) ?? 'none'
}
