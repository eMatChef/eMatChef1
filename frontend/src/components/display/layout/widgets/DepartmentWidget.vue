<template>
  <div class="dep-w" :data-testid="`dep-widget-${widget}`">
    <ScaledBox class="dep-w__box" :auto-fit="false">
      <h2 class="dep-w__title">{{ t(`display.layout.widget.${widget}`) }}</h2>
      <p v-if="data === null" class="dep-w__empty" role="status">{{ t('display.studio.live.loading') }}</p>
      <ul v-else-if="widget === 'dep_activities'" class="dep-w__list">
        <li v-for="item in data.activities.slice(0, maxItems)" :key="item.id">
          <strong>{{ item.name }}</strong>
          <small>{{ item.venue_label || '' }}</small>
        </li>
        <li v-if="!data.activities.length" class="dep-w__empty">{{ t('display.noActivities') }}</li>
      </ul>
      <ul v-else-if="widget === 'dep_workshop'" class="dep-w__list">
        <li v-for="item in data.workshop.slice(0, maxItems)" :key="item.id">
          <strong>{{ item.title }}</strong>
          <small>{{ [item.priority_label, item.phase_label].filter(Boolean).join(' · ') }}</small>
        </li>
        <li v-if="!data.workshop.length" class="dep-w__empty">{{ t('display.noWorkshop') }}</li>
      </ul>
      <div v-else-if="widget === 'dep_statistics'" class="dep-w__stats">
        <div v-for="(count, key) in { ...(data.statistics?.activities_by_status ?? {}), ...(data.statistics?.workshop_by_phase ?? {}) }" :key="key" class="dep-w__stat">
          <span class="dep-w__value">{{ count }}</span>
          <span class="dep-w__label">{{ key }}</span>
        </div>
        <p v-if="!data.statistics" class="dep-w__empty">{{ t('display.noPanelsEnabled') }}</p>
      </div>
    </ScaledBox>
  </div>
</template>

<script setup lang="ts">
import { computed, inject } from 'vue'
import { useI18n } from 'vue-i18n'
import ScaledBox from './ScaledBox.vue'
import { LAYOUT_DEPARTMENT_DATA_KEY } from '../layoutContext'

/** Department-Bausteine: Aktivitäten, Werkstatt und Statistik des Departments, passiv und ohne Personennamen. */
const props = defineProps<{ widget: string; config: Record<string, unknown> }>()
const { t } = useI18n()
const source = inject(LAYOUT_DEPARTMENT_DATA_KEY, () => null)
const data = computed(() => source())
const maxItems = computed(() => Number(props.config.max_items) || 8)
</script>

<style scoped>
.dep-w { width: 100%; height: 100%; }
.dep-w__title { margin: 0 0 6px; font-size: 1.1em; }
.dep-w__list { list-style: none; margin: 0; padding: 6px 14px; display: grid; border: 1px solid rgba(148, 163, 184, 0.25); border-radius: 14px; background: rgba(15, 23, 42, 0.04); }
.dep-w__list li { display: grid; gap: 2px; padding: 8px 0; border-bottom: 1px solid rgba(148, 163, 184, 0.2); }
.dep-w__list li:last-child { border-bottom: 0; }
.dep-w__list small { opacity: 0.7; }
.dep-w__empty { opacity: 0.7; }
.dep-w__stats { display: flex; flex-wrap: wrap; gap: 12px; }
.dep-w__stat { display: grid; text-align: center; }
.dep-w__value { font-size: 1.6em; font-weight: 700; }
.dep-w__label { font-size: 0.8em; opacity: 0.7; }
</style>
