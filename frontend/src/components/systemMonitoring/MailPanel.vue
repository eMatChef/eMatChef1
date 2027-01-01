<template>
  <section class="metric-panel">
    <h2>{{ t('systemMonitoring.mail.title') }}</h2>
    <p class="metric-panel__note">{{ t('systemMonitoring.usage.thisInstallation') }}</p>
    <p v-if="mail.rows.length === 0" class="metric-panel__empty">{{ t('systemMonitoring.mail.empty') }}</p>
    <div v-else class="metric-table__scroll">
      <table class="metric-table">
        <thead>
          <tr>
            <th scope="col">{{ t('systemMonitoring.mail.kind') }}</th>
            <th scope="col" class="metric-table__number">{{ t('systemMonitoring.mail.sent') }}</th>
            <th scope="col" class="metric-table__number">{{ t('systemMonitoring.mail.failed') }}</th>
            <th scope="col">{{ t('systemMonitoring.mail.lastFailed') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in mail.rows" :key="row.kind">
            <td>{{ row.kind }}</td>
            <td class="metric-table__number">{{ row.sent.toLocaleString(locale) }}</td>
            <td class="metric-table__number">{{ row.failed.toLocaleString(locale) }}</td>
            <td>{{ row.last_failed_at === null ? '–' : formatTimestamp(row.last_failed_at, locale) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { MailStatistics } from '@/api/systemMonitoring'
import { useMetricLabels } from '@/composables/useMetricLabels'
import { formatTimestamp } from '@/utils/metricFormat'
import './metric-panel.css'

defineProps<{ mail: MailStatistics }>()
const { t } = useI18n()
const { locale } = useMetricLabels()
</script>
