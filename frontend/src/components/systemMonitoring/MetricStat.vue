<template>
  <article class="metric-stat">
    <h2>{{ title }}</h2>
    <p class="metric-stat__value">{{ value }}</p>
    <MetricStateBadge v-if="state && state !== 'none'" :state="state" />
    <p v-if="note" class="metric-stat__note">{{ note }}</p>
  </article>
</template>

<script setup lang="ts">
import type { MetricState } from '@/api/systemMonitoring'
import MetricStateBadge from './MetricStateBadge.vue'

defineProps<{ title: string; value: string; state?: MetricState | null; note?: string }>()
</script>

<style scoped>
.metric-stat {
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: 10px;
  background: #fff;
}
.metric-stat h2 {
  margin: 0 0 4px;
  color: var(--color-text-muted);
  font-size: 13px;
  font-weight: 500;
}
.metric-stat__value {
  margin: 0;
  color: var(--color-text);
  font-size: 24px;
  font-weight: 600;
}
.metric-stat__note {
  margin: 4px 0 0;
  color: var(--color-text-muted);
  font-size: 12px;
}
</style>
