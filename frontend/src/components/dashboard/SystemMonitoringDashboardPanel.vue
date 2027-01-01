<template>
  <section class="monitoring-panel">
    <header class="monitoring-panel__head">
      <h2><router-link :to="BASE_PATH">{{ t('systemMonitoring.title') }}</router-link></h2>
      <template v-if="hasMetrics">
        <MetricStateBadge :state="overallState" />
        <router-link :to="`${BASE_PATH}/alerts`" class="monitoring-panel__link">
          {{ t('systemMonitoring.openAlerts', { count: openAlerts }, openAlerts) }}
        </router-link>
        <span class="monitoring-panel__muted">{{ labelText('environment', environment) }}</span>
      </template>
    </header>

    <p v-if="error" class="monitoring-panel__error" role="alert">{{ error }}</p>
    <p v-else-if="notice" class="monitoring-panel__muted">{{ notice }}</p>

    <p v-if="servicesDown.length > 0" class="monitoring-panel__error">
      {{ t('systemMonitoring.dashboard.servicesDown', { names: servicesDown.join(', ') }) }}
    </p>

    <div v-if="items.length > 0" class="monitoring-panel__stats">
      <MetricStat v-for="item in items" :key="item.id" :title="item.title" :value="item.value" :state="item.state" />
    </div>

    <router-link :to="BASE_PATH" class="monitoring-panel__link">{{ t('systemMonitoring.dashboard.open') }}</router-link>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  getMonitoringScope,
  getMonitoringTab,
  type MetricState,
  type MonitoringData,
  type MonitoringScope,
  type StatPanel,
  type TablePanel,
} from '@/api/systemMonitoring'
import MetricStat from '@/components/systemMonitoring/MetricStat.vue'
import MetricStateBadge from '@/components/systemMonitoring/MetricStateBadge.vue'
import { useBackgroundPoll } from '@/composables/useBackgroundPoll'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { formatMetric } from '@/utils/metricFormat'
import { worstMetricState } from '@/utils/monitoringState'

const BASE_PATH = '/admin-dashboard/verwaltung/system-monitoring'
const REFRESH_MS = 60_000
/** Kennzahlen, die auf einen Blick zeigen, ob jemand eingreifen muss. Der Rest steht auf der Seite. */
const KEY_STATS = ['error_rate', 'latency_p95', 'memory_max', 'disk_max', 'backup_age', 'jobs_failed']

const { t } = useI18n()
const { labelText, locale } = useMetricLabels()

const scope = ref<MonitoringScope | null>(null)
const environment = ref('')
const data = ref<MonitoringData | null>(null)
const loading = ref(false)
const error = ref('')

const panels = computed(() => data.value?.panels ?? [])
const hasMetrics = computed(() => data.value?.available === true)
const openAlerts = computed(() => data.value?.open_alerts ?? 0)
const overallState = computed(() => worstMetricState(panels.value))

const notice = computed(() => {
  if (!scope.value || hasMetrics.value) return ''
  return t(scope.value.configured ? 'systemMonitoring.unavailable' : 'systemMonitoring.notConfigured')
})

const servicesDown = computed(() => {
  const services = panels.value.find((p): p is TablePanel => p.kind === 'table' && p.id === 'services')
  return (services?.rows ?? [])
    .filter((row) => row.state === 'critical')
    .map((row) => `${labelText('service', row.labels.service)} (${labelText('instance', row.labels.instance)})`)
})

const items = computed<Array<{ id: string; title: string; value: string; state: MetricState | null }>>(() => {
  const stats = panels.value
    .filter((p): p is StatPanel => p.kind === 'stat' && KEY_STATS.includes(p.id))
    .map((p) => ({
      id: p.id,
      title: t(`systemMonitoring.panels.${p.id}`),
      value: p.value === null ? t('systemMonitoring.states.none') : formatMetric(p.value, p.unit, locale.value),
      state: p.state,
    }))
  const usage = data.value?.usage
  if (!usage) return stats
  const count = (id: string, value: number) => ({
    id,
    title: t(`systemMonitoring.usage.${id}`),
    value: value.toLocaleString(locale.value),
    state: null,
  })
  return [...stats, count('activeUsers', usage.active_users), count('users', usage.users)]
})

async function load(): Promise<void> {
  loading.value = true
  try {
    // Solange Prometheus fehlt, bei jedem Laden erneut fragen: Es kann wieder da sein.
    if (!scope.value?.available) {
      const next = await getMonitoringScope()
      scope.value = next
      environment.value = next.environments.includes('prod') ? 'prod' : (next.environments[0] ?? '')
    }
    data.value = await getMonitoringTab('overview', { environment: environment.value, range: '24h', compare: false })
    error.value = ''
  } catch {
    // Alte Zahlen würden einen guten Zustand vortäuschen.
    data.value = null
    error.value = t('systemMonitoring.loadError')
  } finally {
    loading.value = false
  }
}

onMounted(load)
useBackgroundPoll({ intervalMs: REFRESH_MS, enabled: true, isBusy: () => loading.value, poll: load })
</script>

<style scoped>
.monitoring-panel {
  display: grid;
  gap: 12px;
  padding: 20px;
  border: 1px solid var(--color-border);
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
}
.monitoring-panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
.monitoring-panel h2 {
  margin: 0;
  font-size: 1rem;
  font-weight: 600;
}
.monitoring-panel h2 a {
  color: inherit;
  text-decoration: none;
}
.monitoring-panel h2 a:hover,
.monitoring-panel__link:hover {
  text-decoration: underline;
}
.monitoring-panel__link {
  justify-self: start;
  color: var(--color-primary);
  font-size: 0.9rem;
  font-weight: 500;
  text-decoration: none;
}
.monitoring-panel__muted {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 13px;
}
.monitoring-panel__error {
  margin: 0;
  color: #b91c1c;
  font-size: 14px;
  font-weight: 600;
}
.monitoring-panel__stats {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
  gap: 12px;
}
</style>
