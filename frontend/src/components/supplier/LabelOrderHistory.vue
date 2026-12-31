<template>
  <ol class="label-history">
    <li v-for="step in steps" :key="step.key">
      <span>{{ step.key === 'assigned' && assignee ? t('labelService.assignedTo', { name: assignee }) : t(`labelShop.steps.${step.key}`) }}</span>
      <time :datetime="step.at">{{ formatTime(step.at) }}</time>
    </li>
  </ol>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { LabelOrder } from '@/api/labelShop'

/** Verlauf einer Etikettenbestellung mit Zeitpunkt je Schritt; für Department und Etikettenservice gleich; den Namen (`assignee`) kennt nur der Etikettenservice. */
const props = defineProps<{ order: LabelOrder; assignee?: string }>()
const { t } = useI18n()

const STEPS = ['created', 'accepted', 'assigned', 'printed', 'shipped', 'received', 'paid', 'cancelled'] as const
const steps = computed(() => STEPS
  .map((key) => ({ key, at: props.order[`${key}_at`] ?? '' }))
  .filter((step) => step.at)
  .sort((a, b) => Date.parse(a.at) - Date.parse(b.at)))
const formatTime = (iso: string) => new Date(iso).toLocaleString('de-CH', { dateStyle: 'medium', timeStyle: 'short' })
</script>

<style scoped>
.label-history { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; font-size: 14px; }
.label-history li { display: flex; justify-content: space-between; gap: 12px; max-width: 320px; }
.label-history time { color: #475569; }
</style>
