<template>
  <section class="metric-panel">
    <h2>{{ t(`systemMonitoring.panels.${panel.id}`) }}</h2>
    <p v-if="otherRange" class="metric-panel__note">
      {{ t('systemMonitoring.otherRange', { duration: formatDuration(panel.range_seconds, locale) }) }}
    </p>
    <p v-if="panel.rows.length === 0" class="metric-panel__empty">{{ t('systemMonitoring.states.none') }}</p>
    <div v-else class="metric-table__scroll">
      <table class="metric-table">
        <thead>
          <tr>
            <th v-for="label in panel.labels" :key="label" scope="col">{{ t(`systemMonitoring.labels.${label}`) }}</th>
            <th v-for="column in panel.columns" :key="column.id" scope="col" :class="{ 'metric-table__number': column.unit !== 'ok' }">
              {{ t(`systemMonitoring.columns.${column.id}`) }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in panel.rows" :key="index">
            <td v-for="label in panel.labels" :key="label">{{ labelText(label, row.labels[label]) }}</td>
            <td v-for="column in panel.columns" :key="column.id" :class="{ 'metric-table__number': column.unit !== 'ok' }">
              <MetricStateBadge v-if="column.unit === 'ok'" :state="row.cells[column.id]?.state ?? 'none'" />
              <template v-else-if="row.cells[column.id]">
                <span>{{ formatMetric(row.cells[column.id]!.value, column.unit, locale) }}</span>
                <MetricStateBadge v-if="isProblem(row.cells[column.id]!.state)" :state="row.cells[column.id]!.state!" class="metric-table__state" />
              </template>
              <template v-else>–</template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MetricState, TablePanel } from '@/api/systemMonitoring'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { formatDuration, formatMetric } from '@/utils/metricFormat'
import MetricStateBadge from './MetricStateBadge.vue'
import './metric-panel.css'

const props = defineProps<{ panel: TablePanel; rangeSeconds: number }>()
const { t } = useI18n()
const { labelText, locale } = useMetricLabels()

/** Manche Tabellen rechnen mit einem anderen Zeitraum als gewählt (teure oder stündlich verdichtete Werte). */
const otherRange = computed(() => props.panel.range_seconds !== props.rangeSeconds)

function isProblem(state: MetricState | null): boolean {
  return state === 'warning' || state === 'critical'
}
</script>
