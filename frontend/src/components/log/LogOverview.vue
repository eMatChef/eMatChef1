<template>
  <div class="log-overview">
    <div class="log-overview-filters">
      <ESelect v-model="area" :items="areaItems" :label="t('components.logOverview.area')" hide-details />
      <ESelect v-model="action" :items="actionItems" :label="t('components.logOverview.action')" hide-details />
      <ESelect v-if="departmentId" v-model="actor" :items="actorItems" :label="t('components.logOverview.person')" hide-details />
      <EDateField v-model="from" :label="t('components.logOverview.from')" :department-id="departmentId" :show-markers="false" />
      <EDateField v-model="to" :label="t('components.logOverview.to')" :department-id="departmentId" :show-markers="false" />
      <EButton v-if="departmentId" variant="secondary" :loading="exporting" data-testid="log-overview-export" @click="exportCsv">
        {{ t('components.logOverview.export') }}
      </EButton>
    </div>
    <p v-if="exportMessage" class="log-overview-message" role="status">{{ exportMessage }}</p>
    <LogHistoryPanel :source="source" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getDepartmentMembers } from '@/api/departments'
import { getDepartmentLog, getMyLog, LOG_AREAS, type LogArea, type LogFilter, type LogPage } from '@/api/log'
import { EButton, EDateField, ESelect } from '@/components/form/base'
import LogHistoryPanel from './LogHistoryPanel.vue'
import { logToCsv } from './logCsv'
import { useLogEntryFormat } from './useLogEntryFormat'

/** Protokoll über alle Bereiche mit Filtern: eines Departments (mit CSV-Export) oder ohne `departmentId` «Meine Aktivitäten». */
const props = defineProps<{ departmentId?: string }>()

/** shortcut: höchstens so viele Einträge je CSV-Datei; bei grösseren Auswertungen Export im Backend streamen */
const EXPORT_MAX = 5000
const EXPORT_PAGE = 200

const { t, tm } = useI18n()
const format = useLogEntryFormat()

const area = ref<LogArea | ''>('')
const action = ref('')
const actor = ref('')
const from = ref('')
const to = ref('')
const members = ref<{ title: string; value: string }[]>([])
const exporting = ref(false)
const exportMessage = ref('')

const filter = computed<LogFilter>(() => ({
  area: area.value || undefined,
  action: action.value || undefined,
  actor: actor.value || undefined,
  from: from.value || undefined,
  to: to.value || undefined,
}))

const source = computed(() => {
  const current = filter.value
  const departmentId = props.departmentId
  return (cursor: string | null): Promise<LogPage> => (departmentId ? getDepartmentLog(departmentId, current, cursor) : getMyLog(current, cursor))
})

const withAll = (items: { title: string; value: string }[]) => [{ title: t('components.logOverview.all'), value: '' }, ...items]
const areaLabel = (value: string) => t(`components.logOverview.areas.${value}`)

// Anmeldungen der Mitglieder stehen nicht im Protokoll des Departments
const areaItems = computed(() =>
  withAll(LOG_AREAS.filter((a) => !props.departmentId || a !== 'security').map((value) => ({ title: areaLabel(value), value }))),
)
const actorItems = computed(() => withAll(members.value))

const AREA_OF_PREFIX: Record<string, LogArea> = { material: 'material', batch: 'material', movement: 'material', activity: 'activity', workshop: 'workshop', mail: 'mail' }

/** Aktionen des gewählten Bereichs, aus den Übersetzungen der Verlaufsanzeige. */
const actionItems = computed(() => {
  if (!area.value) return withAll([])
  const keys =
    area.value === 'security'
      ? Object.keys(tm('layout.profileModal.activity.events')).filter((key) => !key.startsWith('membership_'))
      : Object.entries(tm('components.logHistoryPanel.actions') as Record<string, Record<string, unknown>>)
          .filter(([prefix]) => (AREA_OF_PREFIX[prefix] ?? 'member') === area.value)
          .flatMap(([prefix, actions]) => Object.keys(actions).map((name) => `${prefix}.${name}`))
  return withAll(keys.map((value) => ({ title: format.actionLabel(value), value })).sort((a, b) => a.title.localeCompare(b.title)))
})

watch(area, () => {
  action.value = ''
})

onMounted(async () => {
  if (!props.departmentId) return
  try {
    members.value = (await getDepartmentMembers(props.departmentId)).map((m) => ({ title: m.name, value: m.user_id }))
  } catch {
    members.value = [] // Ohne Personenliste bleibt der Filter leer, das Protokoll geht trotzdem
  }
})

async function exportCsv() {
  const departmentId = props.departmentId
  if (!departmentId) return
  const current = filter.value
  exporting.value = true
  exportMessage.value = ''
  try {
    const all: LogPage = { items: [], names: {}, next_cursor: null }
    do {
      const page = await getDepartmentLog(departmentId, current, all.next_cursor, EXPORT_PAGE)
      all.items.push(...page.items)
      Object.assign(all.names, page.names)
      all.next_cursor = page.next_cursor
    } while (all.next_cursor && all.items.length < EXPORT_MAX)
    const url = URL.createObjectURL(new Blob([logToCsv(all, t, format, areaLabel)], { type: 'text/csv;charset=utf-8' }))
    const link = document.createElement('a')
    link.href = url
    link.download = `protokoll-${new Date().toISOString().slice(0, 10)}.csv`
    link.click()
    URL.revokeObjectURL(url)
    if (all.next_cursor) exportMessage.value = t('components.logOverview.exportLimited', { count: all.items.length })
  } catch {
    exportMessage.value = t('components.logOverview.exportFailed')
  } finally {
    exporting.value = false
  }
}
</script>

<style scoped>
.log-overview-filters {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 12px;
  align-items: end;
  margin-bottom: 16px;
}

.log-overview-message {
  margin: 0 0 12px;
  font-size: 0.875rem;
}
</style>
