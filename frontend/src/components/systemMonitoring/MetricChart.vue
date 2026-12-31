<template>
  <section class="metric-panel">
    <div class="metric-chart__head">
      <h2>{{ t(`systemMonitoring.panels.${panel.id}`) }}</h2>
      <EButton v-if="hasData" variant="text" size="small" :aria-pressed="asTable" @click="asTable = !asTable">
        {{ t(asTable ? 'systemMonitoring.showChart' : 'systemMonitoring.showTable') }}
      </EButton>
    </div>
    <p v-if="!hasData" class="metric-panel__empty">{{ t('systemMonitoring.states.none') }}</p>

    <div v-else-if="asTable" class="metric-table__scroll">
      <table class="metric-table">
        <thead>
          <tr>
            <th scope="col">{{ t('systemMonitoring.seriesName') }}</th>
            <th v-for="column in ['latest', 'min', 'max']" :key="column" scope="col" class="metric-table__number">
              {{ t(`systemMonitoring.columns.${column}`) }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="line in allLines" :key="line.id">
            <td>{{ line.name }}</td>
            <td class="metric-table__number">{{ format(line.latest) }}</td>
            <td class="metric-table__number">{{ format(Math.min(...line.values)) }}</td>
            <td class="metric-table__number">{{ format(Math.max(...line.values)) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <template v-else>
      <ul v-if="lines.length > 1 || lines[0]?.labeled" class="metric-chart__legend">
        <li v-for="line in lines" :key="line.id">
          <svg width="18" height="4" aria-hidden="true">
            <line x1="0" x2="18" y1="2" y2="2" :stroke="line.color" stroke-width="2" :stroke-dasharray="line.previous ? '4 3' : undefined" />
          </svg>
          {{ line.name }}
        </li>
      </ul>
      <p v-if="hiddenCount > 0" class="metric-panel__note">{{ t('systemMonitoring.moreSeries', { count: hiddenCount }) }}</p>

      <div ref="plot" class="metric-chart__plot">
        <svg
          :viewBox="`0 0 ${width} ${HEIGHT}`"
          :width="width"
          :height="HEIGHT"
          role="img"
          tabindex="0"
          :aria-label="summary"
          @pointermove="onPointer"
          @pointerleave="active = null"
          @keydown="onKeydown"
          @blur="active = null"
        >
          <g v-for="tick in scale.ticks" :key="tick">
            <line :x1="LEFT" :x2="width - RIGHT" :y1="y(tick)" :y2="y(tick)" class="metric-chart__grid" />
            <text :x="LEFT - 8" :y="y(tick) + 4" text-anchor="end">{{ format(tick) }}</text>
          </g>
          <text v-for="tick in timeTicks" :key="`t${tick}`" :x="x(tick)" :y="HEIGHT - 6" text-anchor="middle">{{ timeLabel(tick) }}</text>
          <line
            v-for="limit in limits"
            :key="limit.state"
            :x1="LEFT"
            :x2="width - RIGHT"
            :y1="y(limit.value)"
            :y2="y(limit.value)"
            :class="`metric-chart__limit metric-chart__limit--${limit.state}`"
          />
          <template v-for="line in lines" :key="line.id">
            <template v-for="(part, index) in line.parts" :key="index">
              <circle v-if="part.length === 1" :cx="x(part[0]![0])" :cy="y(part[0]![1])" r="2" :fill="line.color" />
              <polyline
                v-else
                :points="part.map((p) => `${x(p[0]).toFixed(1)},${y(p[1]).toFixed(1)}`).join(' ')"
                fill="none"
                :stroke="line.color"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
                :stroke-dasharray="line.previous ? '4 4' : undefined"
                :opacity="line.previous ? 0.7 : 1"
              />
            </template>
          </template>
          <text v-for="limit in limits" :key="`l${limit.state}`" :x="width - RIGHT" :y="y(limit.value) - 5" text-anchor="end">
            {{ t(`systemMonitoring.states.${limit.state}`) }}
          </text>
          <g v-if="active !== null">
            <line :x1="x(active)" :x2="x(active)" :y1="TOP" :y2="HEIGHT - BOTTOM" class="metric-chart__crosshair" />
            <template v-for="entry in readout" :key="entry.id">
              <circle v-if="entry.value !== undefined" :cx="x(active)" :cy="y(entry.value)" r="4" :fill="entry.color" stroke="#fff" stroke-width="2" />
            </template>
          </g>
        </svg>
        <div v-if="active !== null" class="metric-chart__tooltip" :style="tooltipStyle" aria-live="polite">
          <div class="metric-chart__tooltip-time">{{ formatTimestamp(active, locale) }}</div>
          <div v-for="entry in readout" :key="entry.id" class="metric-chart__tooltip-row">
            <span class="metric-chart__key" :style="{ background: entry.color }" />
            <strong>{{ entry.value === undefined ? t('systemMonitoring.states.none') : format(entry.value) }}</strong>
            <span v-if="lines.length > 1">{{ entry.name }}</span>
          </div>
        </div>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MetricSeries, SeriesPanel } from '@/api/systemMonitoring'
import { EButton } from '@/components/form/base'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { SERIES_COLORS, niceScale, seriesKey, splitAtGaps, valueAt } from '@/utils/metricChart'
import { formatMetric, formatTimestamp } from '@/utils/metricFormat'
import './metric-panel.css'

const props = defineProps<{ panel: SeriesPanel; range: { start: number; end: number; step: number } }>()
const { t } = useI18n()
const { labelText, locale } = useMetricLabels()

const HEIGHT = 220
const TOP = 16
const BOTTOM = 26
const LEFT = 72
const RIGHT = 12

const asTable = ref(false)
const active = ref<number | null>(null)
const plot = ref<HTMLElement | null>(null)
const width = ref(600)
let observer: ResizeObserver | null = null

watch(plot, (element) => {
  observer?.disconnect()
  if (!element || typeof ResizeObserver === 'undefined') return
  observer = new ResizeObserver(([entry]) => {
    width.value = Math.max(280, Math.round(entry!.contentRect.width))
  })
  observer.observe(element)
})
onBeforeUnmount(() => observer?.disconnect())

function seriesName(series: MetricSeries): string {
  const labels = Object.entries(series.labels).map(([label, value]) => labelText(label, value))
  const name = labels.length > 0 ? labels.join(' · ') : t(`systemMonitoring.columns.${series.query}`)
  return series.previous_week ? t('systemMonitoring.previousWeek', { name }) : name
}

const allLines = computed(() => {
  const keys = [...new Set(props.panel.series.map(seriesKey))]
  // Mehrere Abfragen (p50, p95, p99) behalten ihre Reihenfolge, Server stehen alphabetisch.
  if (props.panel.series.some((s) => Object.keys(s.labels).length > 0)) keys.sort()
  return props.panel.series
    .map((series, index) => ({
      id: index,
      slot: keys.indexOf(seriesKey(series)),
      name: seriesName(series),
      /** Auch eine einzelne Reihe nennt ihren Server. */
      labeled: Object.keys(series.labels).length > 0,
      previous: series.previous_week,
      color: SERIES_COLORS[keys.indexOf(seriesKey(series))] ?? '',
      points: series.points,
      values: series.points.map((p) => p[1]),
      latest: series.points[series.points.length - 1]![1],
      parts: splitAtGaps(series.points, props.range.step),
    }))
    .sort((a, b) => a.slot - b.slot || Number(a.previous) - Number(b.previous))
})
const lines = computed(() => allLines.value.filter((line) => line.slot < SERIES_COLORS.length))
const hiddenCount = computed(() => allLines.value.length - lines.value.length)
const hasData = computed(() => allLines.value.length > 0)

const highest = computed(() => Math.max(0, ...lines.value.flatMap((line) => line.values)))
/** Grenzwerte nur zeichnen, wenn die Werte in ihre Nähe kommen; sonst drückt die Linie den Verlauf flach. */
const limits = computed(() =>
  (['warning', 'critical'] as const).flatMap((state) => {
    const value = props.panel[state]
    return value !== null && (props.panel.unit === 'percent' || highest.value >= value * 0.7) ? [{ state, value }] : []
  }),
)
const scale = computed(() =>
  props.panel.unit === 'percent' && highest.value <= 100
    ? { max: 100, ticks: [0, 25, 50, 75, 100] }
    : niceScale(Math.max(highest.value, ...limits.value.map((l) => l.value))),
)

function x(time: number): number {
  const { start, end } = props.range
  return LEFT + ((time - start) / Math.max(1, end - start)) * (width.value - LEFT - RIGHT)
}
function y(value: number): number {
  return TOP + (1 - value / scale.value.max) * (HEIGHT - TOP - BOTTOM)
}
function format(value: number): string {
  return formatMetric(value, props.panel.unit, locale.value)
}

const timeTicks = computed(() => {
  const count = width.value < 480 ? 3 : 5
  const { start, end } = props.range
  // Nicht bis an den Rand, damit die Beschriftung nicht abgeschnitten wird.
  return Array.from({ length: count }, (_, i) => start + ((i + 0.5) / count) * (end - start))
})
function timeLabel(time: number): string {
  const seconds = props.range.end - props.range.start
  const date = new Date(time * 1000)
  if (seconds <= 86400) return date.toLocaleTimeString(locale.value, { timeStyle: 'short' })
  if (seconds <= 7 * 86400) return date.toLocaleString(locale.value, { weekday: 'short', hour: '2-digit', minute: '2-digit' })
  return date.toLocaleDateString(locale.value, seconds > 200 * 86400 ? { month: 'short', year: 'numeric' } : { day: 'numeric', month: 'short' })
}

function snap(time: number): number {
  const { start, end, step } = props.range
  return Math.min(end, Math.max(start, start + Math.round((time - start) / step) * step))
}
function onPointer(event: PointerEvent): void {
  const box = (event.currentTarget as SVGElement).getBoundingClientRect()
  const share = (((event.clientX - box.left) / box.width) * width.value - LEFT) / (width.value - LEFT - RIGHT)
  active.value = snap(props.range.start + share * (props.range.end - props.range.start))
}
function onKeydown(event: KeyboardEvent): void {
  if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return
  event.preventDefault()
  const direction = event.key === 'ArrowRight' ? 1 : -1
  active.value = snap((active.value ?? props.range.end) + direction * props.range.step)
}

const readout = computed(() =>
  active.value === null
    ? []
    : lines.value.map((line) => ({ id: line.id, name: line.name, color: line.color, value: valueAt(line.points, active.value!, props.range.step) })),
)
const tooltipStyle = computed(() => {
  if (active.value === null) return {}
  const position = x(active.value)
  return position > width.value / 2 ? { right: `${width.value - position + 12}px` } : { left: `${position + 12}px` }
})
const summary = computed(() => {
  const latest = lines.value.filter((l) => !l.previous).map((l) => `${l.name}: ${format(l.latest)}`)
  return `${t(`systemMonitoring.panels.${props.panel.id}`)}. ${latest.join(', ')}`
})
</script>

<style scoped>
.metric-chart__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 4px;
}
.metric-chart__head h2 {
  margin: 0;
}
.metric-chart__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  margin: 0 0 8px;
  padding: 0;
  list-style: none;
  color: var(--color-text);
  font-size: 13px;
}
.metric-chart__legend li {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.metric-chart__plot {
  position: relative;
}
.metric-chart__plot svg {
  display: block;
  width: 100%;
  touch-action: pan-y;
}
.metric-chart__plot svg:focus-visible {
  outline: 2px solid var(--color-primary);
  outline-offset: 2px;
}
.metric-chart__plot text {
  fill: var(--color-text-muted);
  font-size: 12px;
  paint-order: stroke;
  stroke: #fff;
  stroke-width: 4px;
}
.metric-chart__grid {
  stroke: #e5e7eb;
}
.metric-chart__crosshair {
  stroke: #9ca3af;
}
.metric-chart__limit {
  stroke-dasharray: 2 4;
}
.metric-chart__limit--warning {
  stroke: #b45309;
}
.metric-chart__limit--critical {
  stroke: #b91c1c;
}
.metric-chart__tooltip {
  position: absolute;
  top: 8px;
  z-index: 2;
  max-width: 260px;
  padding: 8px 10px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: #fff;
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
  font-size: 13px;
  pointer-events: none;
}
.metric-chart__tooltip-time {
  margin-bottom: 4px;
  color: var(--color-text-muted);
}
.metric-chart__tooltip-row {
  display: flex;
  align-items: center;
  gap: 6px;
}
.metric-chart__key {
  flex: none;
  width: 12px;
  height: 2px;
}
</style>
