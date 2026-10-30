<template>
  <div class="ga-w" :data-testid="isLive ? 'ga-live-widget' : undefined">
    <ScaledBox class="ga-w__box" :auto-fit="false">
      <h2 v-if="title" class="ga-w__title">{{ title }}</h2>
      <!-- Demo und Live ändern nur die Daten, nie die Darstellung: der Hinweis liegt über dem Inhalt statt ihn zu ersetzen. -->
      <p v-if="liveMissing" class="ga-w__empty ga-w__notice" role="status" data-testid="ga-live-state">{{ live === null ? t('display.studio.live.loading') : t('display.studio.live.unavailable') }}</p>
      <div class="ga-w__body">
        <DisplayMaterial v-if="family === 'material'" :board="materialData" :view="materialView" />
        <DisplayLogistik v-else-if="family === 'logistik'" :board="logistikData" :view="logistikView" />
        <DisplayGesamt v-else-if="family === 'overall'" :data="overallData" :live="isLive" real-map />
        <DisplayProjekt v-else-if="family === 'projekt'" passive :live="isLive" real-map :boards="boards" :trips="tripList" :active-id="activeProject" />
        <DisplayFeed v-else-if="family === 'feed'" :events="feed" />
        <ul v-else-if="family === 'tasks'" class="ga-w__list">
          <li v-for="task in openTasks" :key="task.id">
            <strong>{{ task.title }}</strong>
            <small>{{ task.origin.join(' › ') }}<template v-if="task.deadlineLabel"> · {{ task.deadlineLabel }}</template></small>
          </li>
          <li v-if="!openTasks.length" class="ga-w__empty">{{ t('display.layout.ga.noTasks') }}</li>
        </ul>
        <ul v-else-if="family === 'helpers'" class="ga-w__list">
          <li v-for="(line, i) in helperLines" :key="i"><strong>{{ line }}</strong></li>
          <li v-if="!helperLines.length" class="ga-w__empty">{{ t('display.layout.ga.noHelperInfo') }}</li>
        </ul>
        <ul v-else-if="family === 'helperdesk'" class="ga-w__list" data-testid="ga-helperdesk">
          <li v-for="shift in shifts.slice(0, maxItems)" :key="shift.id" :class="{ 'ga-w__run': shift.running }">
            <strong>{{ shift.label || t('display.layout.widget.ga_helperdesk') }} · {{ hm(shift.starts_at) }}–{{ hm(shift.ends_at) }}</strong>
            <small>{{ shift.assigned }}/{{ shift.required }}<template v-if="shift.open"> · {{ t('display.layout.ga.openPlaces', { count: shift.open }) }}</template><template v-if="shift.names.length"> · {{ shift.names.join(', ') }}</template></small>
          </li>
          <li v-if="!shifts.length" class="ga-w__empty">{{ t('display.layout.ga.noShifts') }}</li>
        </ul>
        <ul v-else-if="family === 'dayplan'" class="ga-w__list" data-testid="ga-day-plan">
          <li v-for="item in dayItems.slice(0, maxItems)" :key="item.kind + item.id" :class="{ 'ga-w__warn ga-w__warn--high': item.overdue }">
            <strong>{{ hm(item.at) }} · {{ item.title }}</strong>
            <small>{{ item.kind === 'trip' ? t('display.layout.ga.kindTrip') : t('display.layout.ga.kindTask') }}<template v-if="item.where"> · {{ item.where }}</template></small>
          </li>
          <li v-if="!dayItems.length" class="ga-w__empty">{{ t('display.layout.ga.noDayPlan') }}</li>
        </ul>
        <ul v-else-if="family === 'warnings'" class="ga-w__list">
          <li v-for="(warning, i) in warnings" :key="i" :class="`ga-w__warn ga-w__warn--${warning.level}`">
            <strong>{{ warning.title }}</strong>
            <small v-if="warning.detail">{{ warning.detail }}</small>
          </li>
          <li v-if="!warnings.length" class="ga-w__empty">{{ t('display.layout.ga.noWarnings') }}</li>
        </ul>
      </div>
      <span v-if="isDemoData" class="ga-w__demo">{{ t('display.layout.demoData') }}</span>
    </ScaledBox>
  </div>
</template>

<script setup lang="ts">
import { displayNow } from '@/utils/displayClock'
import { computed, inject, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import DisplayGesamt from '@/views/grossanlass/displays/DisplayGesamt.vue'
import DisplayFeed from '@/views/grossanlass/displays/DisplayFeed.vue'
import DisplayLogistik from '@/views/grossanlass/displays/DisplayLogistik.vue'
import DisplayMaterial from '@/views/grossanlass/displays/DisplayMaterial.vue'
import DisplayProjekt from '@/views/grossanlass/displays/DisplayProjekt.vue'
import { useGaAufgabenMock } from '@/views/grossanlass/aufgaben/gaAufgabenMock'
import { recentEvents, useGaLive, type GaLiveArea, type GaLiveEvent } from '@/views/grossanlass/live/gaLiveEvents'
import {
  logistikBoard,
  materialBoard,
  matchesTaskFilter,
  overall,
  projectBoards,
  trips as tripsOf,
} from '@/views/grossanlass/live/gaLiveModel'
import ScaledBox from './ScaledBox.vue'
import { LAYOUT_DATA_MODE_KEY, LAYOUT_LIVE_DATA_KEY } from '../layoutContext'
import {
  liveFeed,
  liveLogistikBoard,
  liveMaterialBoard,
  liveOverall,
  liveProjectBoards,
  liveTasks,
  liveWarnings,
} from '@/views/grossanlass/live/gaLiveAdapter'
import type { GaLiveDayItem, GaLiveFeedEvent, GaLiveShift } from '@/api/displayLayout'

/**
 * Renderer für alle GA-Fachwidgets. Datenquelle: die bestehenden GA-Demo-/Seed-Daten (`ga_demo`) – keine erfundenen
 * Live-Daten und keine eigene Geschäftslogik. Die Widgets sind rein passiv (keine Bedienelemente).
 */
const props = defineProps<{ widget: string; config: Record<string, unknown> }>()

// Datenmodus: dieselbe Darstellung in beiden Modi, nur die Datenquelle wechselt (Demo-Mocks oder echte GA-Daten).
const dataMode = inject(LAYOUT_DATA_MODE_KEY, () => 'demo' as const)
const liveSource = inject(LAYOUT_LIVE_DATA_KEY, () => null)
const isLive = computed(() => dataMode() === 'live' && props.widget !== 'ga_helpers')
const live = computed(() => liveSource())
/** Rechengrundlage der Live-Sichten: ohne geladene Daten eine leere Sicht (die Anzeige zeigt dann den Hinweis). */
const liveRows = computed(() => (live.value?.state === 'ready' ? live.value : { state: 'ready' as const }))
/** Live ohne Daten: «wird geladen» bzw. «nicht verfügbar» statt Demo- oder Leerwerte. */
const liveMissing = computed(() => isLive.value && live.value?.state !== 'ready')

const { t } = useI18n()
const { events } = useGaLive()
const { tasks } = useGaAufgabenMock()


const FAMILY: Record<string, string> = {
  ga_material_overview: 'material',
  ga_pack_progress: 'material',
  ga_missing_material: 'material',
  ga_goods_receipt: 'material',
  ga_transport_overview: 'logistik',
  ga_dispatch_tours: 'logistik',
  ga_overview: 'overall',
  ga_projects: 'projekt',
  ga_tasks: 'tasks',
  ga_helpers: 'helpers',
  ga_helperdesk: 'helperdesk',
  ga_day_plan: 'dayplan',
  ga_activity_feed: 'feed',
  ga_warnings: 'warnings',
}
const family = computed(() => (props.widget === 'ga_transport_overview' && props.config.view === 'material' ? 'material' : FAMILY[props.widget] ?? ''))
const isDemoData = computed(() => !isLive.value && props.widget !== 'ga_helpers')

const title = computed(() => String(props.config.title ?? ''))
const filter = computed(() => ({
  ressort: String(props.config.filter_ressort ?? ''),
  bereich: String(props.config.filter_bereich ?? ''),
  project: String(props.config.filter_project ?? ''),
}))
const helperLines = computed(() => (Array.isArray(props.config.lines) ? props.config.lines.map(String) : []))
const maxItems = computed(() => Number(props.config.max_items) || 8)

// Helferdesk und Tagesplan: Live aus den GA-Diensten; im Demomodus Beispielzeilen ohne Personennamen.
const hm = (iso: string) => String(iso).slice(11, 16)
const DEMO_SHIFTS: GaLiveShift[] = [
  { id: 'd1', label: 'Helferdesk', starts_at: '2027-06-05T08:00:00', ends_at: '2027-06-05T12:00:00', required: 3, assigned: 2, open: 1, running: true, names: [] },
  { id: 'd2', label: 'Helferdesk', starts_at: '2027-06-05T12:00:00', ends_at: '2027-06-05T16:00:00', required: 3, assigned: 1, open: 2, running: false, names: [] },
]
const DEMO_DAY: GaLiveDayItem[] = [
  { kind: 'task', id: 'a', title: 'Zelte kontrollieren', at: '2027-06-05T08:30:00', where: 'Infrastruktur', status: 'open', overdue: false },
  { kind: 'trip', id: 'b', title: 'Nachschub Bar-Tresen', at: '2027-06-05T10:00:00', where: 'Lager → Bar-Tresen West', status: 'planned', overdue: false },
]
const shifts = computed<GaLiveShift[]>(() => (isLive.value ? live.value?.helperdesk?.shifts ?? [] : DEMO_SHIFTS))
const dayItems = computed<GaLiveDayItem[]>(() => (isLive.value ? live.value?.day_plan ?? [] : DEMO_DAY))

const MATERIAL_VIEW: Record<string, string> = {
  ga_material_overview: 'overview',
  ga_pack_progress: 'pack',
  ga_missing_material: 'missing',
  ga_goods_receipt: 'incoming',
}
// Das Transport-Widget zeigt je nach Auswahl die Material-Transportsicht oder die Disposition.
const materialView = computed(() => (props.widget === 'ga_transport_overview' ? 'transport' : MATERIAL_VIEW[props.widget] ?? 'overview'))
const logistikView = computed(() => String(props.config.view ?? 'overview'))

// Zeit nur für die ETA-Simulation der Demo-Daten.
const now = ref(displayNow())
let timer: ReturnType<typeof setInterval> | undefined
onMounted(() => {
  timer = setInterval(() => {
    now.value = displayNow()
  }, 1000)
})
onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
  if (rotateTimer) clearInterval(rotateTimer)
})

const materialData = computed(() => {
  if (isLive.value) return liveMaterialBoard(liveRows.value, filter.value)
  void now.value
  void events.value.length
  return materialBoard(filter.value)
})
const logistikData = computed(() => {
  if (isLive.value) return liveLogistikBoard(liveRows.value, filter.value)
  void now.value
  void tasks.value
  return logistikBoard(filter.value)
})
const overallData = computed(() => {
  if (isLive.value) return liveOverall(liveRows.value, filter.value)
  void now.value
  void tasks.value
  return overall(filter.value)
})
const boards = computed(() => {
  if (isLive.value) return liveProjectBoards(liveRows.value, filter.value)
  void now.value
  void tasks.value
  return projectBoards(filter.value)
})
const tripList = computed(() => {
  if (isLive.value) return liveLogistikBoard(liveRows.value, filter.value).trips
  void now.value
  return tripsOf(filter.value).filter((trip) => matchesTaskFilter(trip.task, filter.value))
})

// Projektrotation (rein automatisch)
const activeProject = ref('')
let rotateTimer: ReturnType<typeof setInterval> | undefined
function restartRotation() {
  if (rotateTimer) clearInterval(rotateTimer)
  rotateTimer = undefined
  if (family.value !== 'projekt' || props.config.rotate === false) return
  const seconds = Math.max(5, Number(props.config.rotate_sec) || 15)
  rotateTimer = setInterval(() => {
    const list = boards.value
    const index = list.findIndex((board) => board.order.id === activeProject.value)
    activeProject.value = list[(index + 1) % Math.max(1, list.length)]?.order.id ?? ''
  }, seconds * 1000)
}
watch(boards, (list) => {
  if (!list.some((board) => board.order.id === activeProject.value)) activeProject.value = list[0]?.order.id ?? ''
}, { immediate: true })
watch(() => [props.config.rotate, props.config.rotate_sec, family.value], restartRotation, { immediate: true })

const FEED_AREAS: Record<string, GaLiveArea[]> = {
  material: ['material', 'problem'],
  logistics: ['logistics', 'problem'],
  task: ['task'],
  sale: ['sale'],
  problem: ['problem'],
}
const LIVE_FEED_AREAS: Record<string, string[]> = { material: ['task'], logistics: ['logistics'], task: ['task'], sale: [], problem: [] }
function liveEventText(e: GaLiveFeedEvent): string {
  const key = `display.studio.live.event.${e.kind}`
  const base = t(key) === key ? t('display.studio.live.event.generic') : t(key)
  return e.subject ? `${base}: ${e.subject}` : base
}
const feed = computed<GaLiveEvent[]>(() => {
  if (isLive.value) {
    const area = String(props.config.area ?? 'all')
    return liveFeed(liveRows.value, { ressort: '', bereich: '', project: '' }, liveEventText, area in LIVE_FEED_AREAS ? LIVE_FEED_AREAS[area] : undefined).slice(0, maxItems.value)
  }
  const areas = FEED_AREAS[String(props.config.area ?? 'all')]
  return recentEvents(maxItems.value, areas ? (event: GaLiveEvent) => areas.includes(event.area) : undefined)
})

const openTasks = computed(() => {
  if (isLive.value) return liveTasks(liveRows.value, filter.value).filter((task) => task.status !== 'done').slice(0, maxItems.value)
  void now.value
  return tasks.value.filter((task) => task.status !== 'done' && matchesTaskFilter(task, filter.value)).slice(0, maxItems.value)
})

type Warning = { level: 'warning' | 'critical'; title: string; detail: string }
const warnings = computed<Warning[]>(() => {
  if (isLive.value) {
    return liveWarnings(liveRows.value, filter.value).slice(0, maxItems.value).map((w) => {
      const key = `display.studio.live.warning.${w.kind}`
      const label = t(key) === key ? '' : t(key, { n: w.detail })
      return { level: w.level, title: label ? `${label}: ${w.title}` : w.title, detail: w.kind === 'material_missing' ? '' : w.detail }
    })
  }
  const rows: Warning[] = []
  for (const board of boards.value) {
    if (board.health === 'ok') continue
    for (const blocker of board.blockers) {
      rows.push({ level: board.health === 'critical' ? 'critical' : 'warning', title: board.order.title, detail: blocker.kind === 'deadline' ? t(`grossanlass.auftraege.times.issue.${blocker.text}`) : blocker.text })
    }
  }
  for (const event of events.value) {
    if (event.severity === 'warning' || event.severity === 'error') {
      rows.push({ level: event.severity === 'error' ? 'critical' : 'warning', title: event.text, detail: event.detail })
    }
  }
  return rows.slice(0, maxItems.value)
})
</script>

<style scoped>
.ga-w {
  position: relative;
  width: 100%;
  height: 100%;
  overflow: hidden;
  border-radius: 0.6em;
}
.ga-w__box :deep(.sb__inner) {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.ga-w__body :deep(.feed) {
  height: 100%;
  box-sizing: border-box;
}
.ga-w__title {
  margin: 0;
  font-size: 22px;
}
.ga-w__body {
  flex: 1 0 auto;
}
.ga-w__demo {
  position: absolute;
  right: 8px;
  bottom: 6px;
  padding: 2px 8px;
  border-radius: 999px;
  background: rgba(180, 83, 9, 0.85);
  color: #fff;
  font-size: 12px;
}
.ga-w__list {
  display: flex;
  flex-direction: column;
  gap: 0;
  margin: 0;
  padding: 6px 16px;
  list-style: none;
  border: 1px solid #1f2d4a;
  border-radius: 14px;
  background: linear-gradient(180deg, #14213d 0%, #101a30 100%);
  font-size: 20px;
}
.ga-w__list li {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 10px 0;
  border-bottom: 1px solid #1f2d4a;
}
.ga-w__list li:last-child {
  border-bottom: 0;
}
.ga-w__list strong {
  font-weight: 650;
  letter-spacing: 0.01em;
}
.ga-w__run strong {
  color: #34d399;
}
.ga-w__list small {
  color: #94a3b8;
  font-size: 15px;
}
.ga-w__empty {
  color: #94a3b8;
}
.ga-w__notice {
  position: absolute;
  top: 6px;
  right: 8px;
  margin: 0;
  padding: 2px 8px;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.8);
  font-size: 12px;
  z-index: 2;
}
.ga-w__warn--warning strong {
  color: #fbbf24;
}
.ga-w__warn--critical strong {
  color: #f87171;
}
</style>
