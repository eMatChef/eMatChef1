<template>
  <EDialog v-model="open" :title="event?.label" :max-width="440" data-testid="clock-event-dialog">
    <template v-if="event">
      <p class="clock-event__period">{{ t('layout.clock.events.period', { start: formatDay(event.start), end: formatDay(event.end) }) }}</p>
      <v-list density="comfortable" class="pa-0">
        <v-list-item
          v-for="point in event.points"
          :key="point.key"
          :disabled="busy"
          :active="point.key === currentKey"
          color="primary"
          rounded="lg"
          :title="t(`layout.clock.events.points.${point.key}`)"
          :subtitle="formatMoment(point.at)"
          :prepend-icon="POINT_ICON[point.key]"
          :data-testid="`clock-point-${point.key}`"
          @click="emit('select', point.at)"
        >
          <template v-if="point.key === currentKey" #append>
            <v-chip size="small" color="primary" variant="tonal">{{ t('layout.clock.events.current') }}</v-chip>
          </template>
        </v-list-item>
      </v-list>
    </template>
    <template #actions>
      <EButton variant="text" @click="open = false">{{ t('layout.clock.rewind.cancel') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, EDialog } from '@/components/form/base'
import { formatWallClock, parseWallClock } from '@/stores/businessClock'
import type { DepartmentClockEvent, DepartmentClockPointKey } from '@/api/departmentClock'

const POINT_ICON: Record<DepartmentClockPointKey, string> = {
  created: 'mdi-file-document-edit-outline',
  approved: 'mdi-check-decagram-outline',
  week_before: 'mdi-calendar-clock-outline',
  packing: 'mdi-package-variant',
  during: 'mdi-campfire',
  returned: 'mdi-keyboard-return',
  completed: 'mdi-archive-check-outline',
}

const props = defineProps<{ event: DepartmentClockEvent | null; now: Date; busy?: boolean }>()
const emit = defineEmits<{ select: [at: string] }>()
const open = defineModel<boolean>({ default: false })
const { t, locale } = useI18n()

/** Letzter erreichter Zeitpunkt des Lagers (Wandzeit-Strings sind vergleichbar). */
const currentKey = computed(() => {
  const now = formatWallClock(props.now)
  return props.event?.points.filter((p) => p.at <= now).pop()?.key ?? null
})

function formatDay(at: string): string {
  return parseWallClock(at).toLocaleDateString(locale.value, { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function formatMoment(at: string): string {
  return parseWallClock(at).toLocaleString(locale.value, { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}
</script>

<style scoped>
.clock-event__period {
  margin-bottom: 8px;
  color: rgba(var(--v-theme-on-surface), 0.6);
}
</style>
