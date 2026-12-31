<template>
  <span class="metric-state" :class="`metric-state--${state}`">
    <v-icon :icon="ICONS[state]" size="16" aria-hidden="true" />
    {{ t(`systemMonitoring.states.${state}`) }}
  </span>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { MetricState } from '@/api/systemMonitoring'

defineProps<{ state: MetricState }>()
const { t } = useI18n()

const ICONS: Record<MetricState, string> = {
  ok: 'mdi-check-circle-outline',
  warning: 'mdi-alert-outline',
  critical: 'mdi-alert-octagon-outline',
  none: 'mdi-help-circle-outline',
}
</script>

<style scoped>
.metric-state {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
}
.metric-state--ok { color: #047857; }
.metric-state--warning { color: #92400e; }
.metric-state--critical { color: #b91c1c; }
.metric-state--none { color: var(--color-text-muted); }
</style>
