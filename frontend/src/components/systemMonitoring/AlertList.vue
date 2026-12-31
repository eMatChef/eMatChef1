<template>
  <section v-for="group in groups" :key="group.id" class="metric-panel">
    <h2>{{ t(`systemMonitoring.alerts.${group.id}`) }}</h2>
    <p v-if="group.alerts.length === 0" class="metric-panel__empty">{{ t(`systemMonitoring.alerts.${group.id}Empty`) }}</p>
    <div v-else class="metric-table__scroll">
      <table class="metric-table">
        <thead>
          <tr>
            <th v-for="column in ['severity', 'alert', 'service', 'instance', 'start', 'end', 'duration']" :key="column" scope="col">
              {{ t(`systemMonitoring.alerts.columns.${column}`) }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(alert, index) in group.alerts" :key="index">
            <td><MetricStateBadge :state="alert.severity" /></td>
            <td>{{ labelText('alertname', alert.name) }}</td>
            <td>{{ alert.service ? labelText('service', alert.service) : '–' }}</td>
            <td>{{ alert.instance ? labelText('instance', alert.instance) : '–' }}</td>
            <td>
              {{ alert.started_before ? t('systemMonitoring.alerts.before', { time: time(alert.started_at) }) : time(alert.started_at) }}
            </td>
            <td>{{ alert.ended_at === null ? t('systemMonitoring.alerts.ongoing') : time(alert.ended_at) }}</td>
            <td>{{ duration(alert) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
  <p class="metric-panel__note">{{ t('systemMonitoring.alerts.precision', { duration: formatDuration(precision, locale) }) }}</p>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MonitoringAlert } from '@/api/systemMonitoring'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { formatDuration, formatTimestamp } from '@/utils/metricFormat'
import MetricStateBadge from './MetricStateBadge.vue'
import './metric-panel.css'

const props = defineProps<{ alerts: MonitoringAlert[]; precision: number; generatedAt: number }>()
const { t } = useI18n()
const { labelText, locale } = useMetricLabels()

const groups = computed(() => [
  { id: 'open', alerts: props.alerts.filter((a) => a.open) },
  { id: 'past', alerts: props.alerts.filter((a) => !a.open) },
])

function time(seconds: number): string {
  return formatTimestamp(seconds, locale.value)
}
function duration(alert: MonitoringAlert): string {
  const text = formatDuration((alert.ended_at ?? props.generatedAt) - alert.started_at, locale.value)
  return alert.started_before ? t('systemMonitoring.alerts.longerThan', { duration: text }) : text
}
</script>
