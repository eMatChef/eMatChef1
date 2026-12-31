<template>
  <div class="system-monitoring">
    <header>
      <h1>{{ t('systemMonitoring.title') }}</h1>
      <p class="muted">{{ t('systemMonitoring.subtitle') }}</p>
    </header>

    <ESubTabs :model-value="tab" :items="tabItems" :aria-label="t('systemMonitoring.title')" @update:model-value="openTab" />

    <div class="filters">
      <ESelect
        v-if="tab !== 'usage' && environmentItems.length > 0"
        v-model="environment"
        :label="t('systemMonitoring.filters.environment')"
        :items="environmentItems"
        hide-details
        class="filter"
      />
      <ESelect v-if="tab !== 'backups'" v-model="range" :label="t('systemMonitoring.filters.range')" :items="rangeItems" hide-details class="filter" />
      <template v-if="range === 'custom' && tab !== 'backups'">
        <EDateField v-model="from" :label="t('systemMonitoring.filters.from')" allow-past class="filter" />
        <EDateField v-model="to" :label="t('systemMonitoring.filters.to')" allow-past class="filter" />
      </template>
      <ESwitch v-if="canCompare" v-model="compare" :label="t('systemMonitoring.filters.compare')" hide-details />
      <EButton variant="secondary" :loading="loading" @click="load">{{ t('common.refresh') }}</EButton>
    </div>

    <v-alert v-if="error" type="error" variant="tonal" :text="error" />
    <v-alert v-else-if="missingMetrics" type="warning" variant="tonal" :title="t('systemMonitoring.states.none')" :text="missingMetrics" />

    <p v-if="data?.generated_at" class="muted">
      {{ t('systemMonitoring.asOf', { time: formatTimestamp(data.generated_at, locale) }) }}
    </p>

    <template v-if="data">
      <div v-if="tab === 'overview' && data.available" class="overall">
        <MetricStateBadge :state="overallState" />
        <router-link :to="tabPath('alerts')">{{ t('systemMonitoring.openAlerts', { count: data.open_alerts ?? 0 }, data.open_alerts ?? 0) }}</router-link>
      </div>

      <div v-if="stats.length > 0" class="stats">
        <MetricStat
          v-for="panel in stats"
          :key="panel.id"
          :title="t(`systemMonitoring.panels.${panel.id}`)"
          :value="panel.value === null ? t('systemMonitoring.states.none') : formatMetric(panel.value, panel.unit, locale)"
          :state="panel.state"
        />
      </div>

      <UsagePanels v-if="data.usage" :usage="data.usage" />
      <MailPanel v-if="data.mail" :mail="data.mail" />

      <MetricTable v-for="panel in leadTables" :key="panel.id" :panel="panel" :range-seconds="rangeSeconds" />
      <div v-if="charts.length > 0 && data.range" class="charts">
        <MetricChart v-for="panel in charts" :key="panel.id" :panel="panel" :range="data.range" />
      </div>
      <MetricTable v-for="panel in detailTables" :key="panel.id" :panel="panel" :range-seconds="rangeSeconds" />
      <AlertList
        v-if="tab === 'alerts' && data.alerts"
        :alerts="data.alerts"
        :precision="data.precision ?? 0"
        :generated-at="data.generated_at ?? 0"
      />
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import {
  MONITORING_RANGES,
  MONITORING_TABS,
  getMonitoringScope,
  getMonitoringTab,
  type MetricState,
  type MonitoringData,
  type MonitoringRange,
  type MonitoringScope,
  type MonitoringTab,
  type SeriesPanel,
  type StatPanel,
  type TablePanel,
} from '@/api/systemMonitoring'
import { EButton, EDateField, ESelect, ESubTabs, ESwitch } from '@/components/form/base'
import AlertList from '@/components/systemMonitoring/AlertList.vue'
import MailPanel from '@/components/systemMonitoring/MailPanel.vue'
import MetricChart from '@/components/systemMonitoring/MetricChart.vue'
import MetricStat from '@/components/systemMonitoring/MetricStat.vue'
import MetricStateBadge from '@/components/systemMonitoring/MetricStateBadge.vue'
import MetricTable from '@/components/systemMonitoring/MetricTable.vue'
import UsagePanels from '@/components/systemMonitoring/UsagePanels.vue'
import { useBackgroundPoll } from '@/composables/useBackgroundPoll'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { formatMetric, formatTimestamp } from '@/utils/metricFormat'

const REFRESH_MS = 30_000
const BASE_PATH = '/admin-dashboard/verwaltung/system-monitoring'
/** Reihenfolge der Reiter mit Verläufen, in denen sich zwei Wochen vergleichen lassen. */
const COMPARABLE_TABS: MonitoringTab[] = ['overview', 'server', 'api', 'database']

const { t } = useI18n()
const { labelText, locale } = useMetricLabels()
const route = useRoute()
const router = useRouter()

const scope = ref<MonitoringScope | null>(null)
const environment = ref('')
const range = ref<MonitoringRange>('24h')
const from = ref('')
const to = ref('')
const compare = ref(false)
const data = ref<MonitoringData | null>(null)
const loading = ref(false)
const error = ref('')
let request = 0

const tab = computed<MonitoringTab>(() => MONITORING_TABS.find((id) => id === route.params.tab) ?? 'overview')
const tabItems = computed(() => MONITORING_TABS.map((id) => ({ value: id, label: t(`systemMonitoring.tabs.${id}`) })))
const environmentItems = computed(() =>
  (scope.value?.environments ?? []).map((value) => ({ value, title: labelText('environment', value) })),
)
const rangeItems = computed(() => MONITORING_RANGES.map((value) => ({ value, title: t(`systemMonitoring.ranges.${value}`) })))
const customRange = computed(() => {
  if (!from.value || !to.value || from.value > to.value) return null
  const end = new Date(`${to.value}T00:00:00`)
  end.setDate(end.getDate() + 1)
  return { from: new Date(`${from.value}T00:00:00`), to: end }
})
const canCompare = computed(() => {
  if (!COMPARABLE_TABS.includes(tab.value)) return false
  if (range.value !== 'custom') return ['1h', '24h', '7d'].includes(range.value)
  return customRange.value !== null && customRange.value.to.getTime() - customRange.value.from.getTime() <= 7 * 86_400_000
})

const panels = computed(() => data.value?.panels ?? [])
const stats = computed(() => panels.value.filter((p): p is StatPanel => p.kind === 'stat'))
const charts = computed(() => panels.value.filter((p): p is SeriesPanel => p.kind === 'series'))
const tables = computed(() => panels.value.filter((p): p is TablePanel => p.kind === 'table'))
/** Tabellen, die im Katalog vor den Verläufen stehen, geben den Überblick und bleiben oben. */
const leadTables = computed(() => tables.value.filter((p) => panels.value.indexOf(p) < panels.value.findIndex((s) => s.kind === 'series')))
const detailTables = computed(() => tables.value.filter((p) => !leadTables.value.includes(p)))
const rangeSeconds = computed(() => (data.value?.range ? data.value.range.end - data.value.range.start : 0))

/** Schlechtester Zustand aller Kennzahlen und Dienste; ohne einen einzigen Wert «Keine Messwerte». */
const overallState = computed<MetricState>(() => {
  const states = [...stats.value.map((p) => p.state), ...tables.value.flatMap((p) => p.rows.map((r) => r.state))]
  return (['critical', 'warning', 'ok'] as const).find((state) => states.includes(state)) ?? 'none'
})

const missingMetrics = computed(() => {
  if (tab.value === 'usage' || !scope.value) return ''
  if (!scope.value.configured) return t('systemMonitoring.notConfigured')
  if (!scope.value.available || data.value?.available === false) return t('systemMonitoring.unavailable')
  return ''
})

function tabPath(id: string): string {
  return id === 'overview' ? BASE_PATH : `${BASE_PATH}/${id}`
}
function openTab(id: string): void {
  void router.push(tabPath(id))
}

async function load(): Promise<void> {
  if (range.value === 'custom' && !customRange.value && tab.value !== 'backups') return
  const current = ++request
  loading.value = true
  error.value = ''
  try {
    // Solange keine Umgebung bekannt ist, bei jedem Laden erneut fragen: Prometheus kann wieder da sein.
    if (!scope.value?.available) {
      const next = await getMonitoringScope()
      if (current !== request) return
      scope.value = next
      if (!next.environments.includes(environment.value)) {
        environment.value = next.environments.includes('prod') ? 'prod' : (next.environments[0] ?? '')
      }
    }
    const result = await getMonitoringTab(tab.value, {
      environment: environment.value,
      range: tab.value === 'backups' && range.value === 'custom' ? '30d' : range.value,
      from: customRange.value?.from.toISOString(),
      to: customRange.value?.to.toISOString(),
      compare: compare.value && canCompare.value,
    })
    if (current === request) data.value = result
  } catch (e: unknown) {
    if (current !== request) return
    data.value = null
    error.value = (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('systemMonitoring.loadError')
  } finally {
    if (current === request) loading.value = false
  }
}

onMounted(load)
watch(tab, () => {
  data.value = null
  void load()
})
watch([environment, range, customRange, compare], (_next, [previousEnvironment]) => {
  // Das erste Setzen der Umgebung gehört zum laufenden Laden.
  if (previousEnvironment === '' && loading.value) return
  void load()
})

useBackgroundPoll({
  intervalMs: REFRESH_MS,
  enabled: () => range.value !== 'custom',
  isBusy: () => loading.value,
  poll: load,
})
</script>

<style scoped>
.system-monitoring {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}
.system-monitoring header h1 {
  margin: 0;
}
.muted {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 13px;
}
.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.filter {
  flex: 0 1 200px;
  min-width: 160px;
}
.overall {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
}
.overall a {
  color: var(--color-primary);
  text-decoration: underline;
}
.stats {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 12px;
}
.charts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: 16px;
}
</style>
