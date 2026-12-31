<template>
  <p class="metric-panel__note">{{ t('systemMonitoring.usage.thisInstallation') }}</p>
  <div class="usage-stats">
    <MetricStat v-for="item in stats" :key="item.id" :title="t(`systemMonitoring.usage.${item.id}`)" :value="count(item.value)" :note="item.note" />
  </div>
  <section v-if="details" class="metric-panel">
    <h2>{{ t('systemMonitoring.usage.byDepartment') }}</h2>
    <p class="metric-panel__note">{{ t('systemMonitoring.usage.byDepartmentHint', { limit: details.by_department.limit }) }}</p>
    <div class="metric-table__scroll">
      <table class="metric-table">
        <thead>
          <tr>
            <th scope="col">{{ t('systemMonitoring.usage.department') }}</th>
            <th v-for="column in COLUMNS" :key="column" scope="col" class="metric-table__number">{{ t(`systemMonitoring.usage.${column}`) }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, index) in details.by_department.rows" :key="index">
            <td>{{ row.name }}</td>
            <td v-for="column in COLUMNS" :key="column" class="metric-table__number">{{ count(row[column]) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { UsageDetails, UsageOverview } from '@/api/systemMonitoring'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { formatTimestamp } from '@/utils/metricFormat'
import MetricStat from './MetricStat.vue'
import './metric-panel.css'

const props = defineProps<{ usage: UsageOverview | UsageDetails }>()
const { t } = useI18n()
const { locale } = useMetricLabels()

const COLUMNS = ['members', 'materials', 'batches', 'codes'] as const

const details = computed(() => ('by_department' in props.usage ? props.usage : null))
const stats = computed(() => {
  const usage = props.usage
  const asOf = (time: number) => t('systemMonitoring.asOf', { time: formatTimestamp(time, locale.value) })
  const now = asOf(usage.generated_at)
  const items = [
    { id: 'activeUsers', value: usage.active_users, note: t('systemMonitoring.usage.activeUsersHint') },
    { id: 'users', value: usage.users, note: now },
    { id: 'departments', value: usage.departments, note: now },
  ]
  if (!details.value) return items
  const { period, inventory } = details.value
  const range = t('systemMonitoring.usage.inRange')
  const counted = asOf(inventory.generated_at)
  return [
    ...items,
    { id: 'logins', value: period.logins, note: range },
    { id: 'usersInRange', value: period.users, note: range },
    { id: 'departmentsInRange', value: period.departments, note: range },
    { id: 'materials', value: inventory.materials, note: counted },
    { id: 'batches', value: inventory.batches, note: counted },
    { id: 'codes', value: inventory.codes, note: counted },
  ]
})

function count(value: number): string {
  return value.toLocaleString(locale.value)
}
</script>

<style scoped>
.usage-stats {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 12px;
}
</style>
