<template>
  <v-menu v-if="clockStore.canTravel" v-model="open" :close-on-content-click="false" location="bottom end">
    <template #activator="{ props: activatorProps }">
      <button
        v-bind="activatorProps"
        type="button"
        class="clock-control"
        data-testid="clock-control"
        :title="t('layout.clock.title')"
        :aria-label="t('layout.clock.title')"
      >
        <v-icon icon="mdi-clock-outline" size="18" aria-hidden="true" />
        <span class="clock-control__time">{{ formatted }}</span>
        <span class="clock-control__mode">{{ modeLabel }}</span>
      </button>
    </template>
    <v-card min-width="320" max-width="360" class="clock-control__card">
      <v-card-text class="d-flex flex-column ga-3">
        <div v-if="clockStore.presets.length" class="clock-control__presets" data-testid="clock-presets">
          <span class="clock-control__presets-title">{{ t('layout.clock.presets.title') }}</span>
          <v-btn
            v-for="preset in clockStore.presets"
            :key="preset.key"
            size="small"
            variant="tonal"
            color="primary"
            :disabled="busy"
            :data-testid="`clock-preset-${preset.key}`"
            :title="presetTitle(preset.at)"
            @click="applyPreset(preset.at)"
          >
            {{ t(`layout.clock.presets.${preset.key}`) }}
          </v-btn>
        </div>
        <div v-if="clockStore.events.length" class="clock-control__presets" data-testid="clock-events">
          <span class="clock-control__presets-title">{{ t('layout.clock.events.title') }}</span>
          <EButton
            v-for="event in clockStore.events"
            :key="event.key"
            size="small"
            variant="secondary"
            :disabled="busy"
            :data-testid="`clock-event-${event.key}`"
            @click="openEvent(event)"
          >
            {{ event.label }}
          </EButton>
          <template v-if="nextPoint">
            <span class="clock-control__presets-title">{{ t('layout.clock.events.next') }}</span>
            <EButton block class="clock-control__next" :loading="busy" :title="presetTitle(nextPoint.at)" data-testid="clock-next" @click="applyPreset(nextPoint.at)">
              <span>{{ nextPoint.label }}<br />{{ t(`layout.clock.events.points.${nextPoint.key}`) }}</span>
            </EButton>
          </template>
        </div>
        <EDateField v-model="dateInput" :label="t('layout.clock.date')" :show-markers="false" />
        <ETimeField v-model="timeInput" :label="t('layout.clock.time')" />
        <v-btn color="primary" :loading="busy" :disabled="!inputValid" @click="applyInput">
          {{ t('layout.clock.apply') }}
        </v-btn>
        <div class="d-flex ga-2">
          <v-btn size="small" variant="tonal" :disabled="busy" @click="shift(-HOUR_MS)">{{ t('layout.clock.minusHour') }}</v-btn>
          <v-btn size="small" variant="tonal" :disabled="busy" @click="shift(HOUR_MS)">{{ t('layout.clock.plusHour') }}</v-btn>
        </div>
        <div class="d-flex ga-2">
          <v-btn size="small" variant="tonal" :disabled="busy" @click="shift(-DAY_MS)">{{ t('layout.clock.minusDay') }}</v-btn>
          <v-btn size="small" variant="tonal" :disabled="busy" @click="shift(DAY_MS)">{{ t('layout.clock.plusDay') }}</v-btn>
        </div>
        <v-btn variant="text" :disabled="busy" @click="reset">{{ t('layout.clock.reset') }}</v-btn>
      </v-card-text>
    </v-card>
  </v-menu>
  <ClockEventDialog v-model="eventOpen" :event="selectedEvent" :now="clockStore.displayNow" :busy="busy" @select="selectPoint" />
  <v-dialog v-model="rewindOpen" max-width="440" data-testid="clock-rewind-dialog">
    <v-card>
      <v-card-title>{{ t('layout.clock.rewind.title') }}</v-card-title>
      <v-card-text>{{ t('layout.clock.rewind.text') }}</v-card-text>
      <v-card-actions>
        <v-spacer />
        <v-btn variant="text" @click="cancelRewind">{{ t('layout.clock.rewind.cancel') }}</v-btn>
        <v-btn color="error" variant="flat" data-testid="clock-rewind-confirm" @click="confirmRewind">{{ t('layout.clock.rewind.confirm') }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useBusinessClockStore } from '@/stores/businessClock'
import { useToast } from '@/composables/useToast'
import { EButton, EDateField, ETimeField } from '@/components/form/base'
import { formatWallClock, parseWallClock } from '@/stores/businessClock'
import { isRewindRequired, type DepartmentClockEvent } from '@/api/departmentClock'
import ClockEventDialog from './ClockEventDialog.vue'

const HOUR_MS = 3_600_000
const DAY_MS = 24 * HOUR_MS

const { t } = useI18n()
const authStore = useAuthStore()
const clockStore = useBusinessClockStore()
const toast = useToast()

const open = ref(false)
const busy = ref(false)
const dateInput = ref('')
const timeInput = ref('')

const pad = (n: number) => String(n).padStart(2, '0')

const formatted = computed(() => {
  const d = clockStore.displayNow
  return `${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`
})

const modeLabel = computed(() =>
  clockStore.mode === 'demo' ? t('layout.clock.modeDemo') : t('layout.clock.modeDev'),
)

const inputValid = computed(() => dateInput.value !== '' && timeInput.value !== '')

function syncInputs() {
  const d = clockStore.displayNow
  dateInput.value = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
  timeInput.value = `${pad(d.getHours())}:${pad(d.getMinutes())}`
}

watch(open, (isOpen) => {
  if (isOpen) syncInputs()
})

// Die Department-ID dient nur zum Adressieren; der Server prüft Mitgliedschaft und Zeitreise-Recht.
watch(
  () => authStore.activeDepartmentId,
  (departmentId) => {
    void clockStore.load(departmentId)
  },
  { immediate: true },
)

const rewindOpen = ref(false)
let pendingRewind: ((confirm: boolean) => Promise<void>) | null = null

// Liegt der Sprung vor bereits abgespielten Seed-Schritten, fragt der Server zuerst nach; erst nach der Bestätigung wird zurückgesetzt.
async function run(action: (confirm: boolean) => Promise<void>, confirm = false) {
  busy.value = true
  try {
    await action(confirm)
    syncInputs()
  } catch (error) {
    if (isRewindRequired(error)) {
      pendingRewind = action
      rewindOpen.value = true
    } else {
      toast.error(t('layout.clock.error'))
    }
  } finally {
    busy.value = false
  }
}

function confirmRewind() {
  const action = pendingRewind
  rewindOpen.value = false
  pendingRewind = null
  if (action) void run(action, true)
}

function cancelRewind() {
  rewindOpen.value = false
  pendingRewind = null
}

function presetTitle(at: string): string {
  const d = parseWallClock(at)
  return `${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`
}

function applyPreset(at: string) {
  void run((confirm) => clockStore.travelToWall(at, confirm))
}

const eventOpen = ref(false)
const selectedEvent = ref<DepartmentClockEvent | null>(null)

/** Nächster Zeitpunkt über alle Lager hinweg: so lässt sich die Demo der Reihe nach durchspielen. */
const nextPoint = computed(() => {
  const now = formatWallClock(clockStore.displayNow)
  return clockStore.events
    .flatMap((event) => event.points.map((point) => ({ ...point, label: event.label })))
    .filter((point) => point.at > now)
    .sort((a, b) => a.at.localeCompare(b.at))[0] ?? null
})

function openEvent(event: DepartmentClockEvent) {
  selectedEvent.value = event
  open.value = false
  eventOpen.value = true
}

function selectPoint(at: string) {
  eventOpen.value = false
  applyPreset(at)
}

function applyInput() {
  if (!inputValid.value) return
  // Wandzeit direkt senden: eine Browser-Zeitzone darf Uhrzeiten rund um die Sommerzeitumstellung nicht verschieben.
  void run((confirm) => clockStore.travelToWall(`${dateInput.value}T${timeInput.value}`, confirm))
}

function shift(deltaMs: number) {
  void run((confirm) => clockStore.shift(deltaMs, confirm))
}

function reset() {
  void run((confirm) => clockStore.reset(confirm))
}
</script>

<style scoped>
.clock-control {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border: 1px solid rgba(var(--v-theme-on-surface), 0.2);
  border-radius: 16px;
  background: none;
  color: inherit;
  font-size: 0.8125rem;
  cursor: pointer;
  white-space: nowrap;
}

.clock-control__presets {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.clock-control__presets-title {
  flex-basis: 100%;
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: rgba(var(--v-theme-on-surface), 0.6);
}

.clock-control__next {
  height: auto;
  min-height: 44px;
  padding-block: 6px;
}

.clock-control__mode {
  font-weight: 600;
  font-size: 0.6875rem;
  letter-spacing: 0.04em;
  color: rgb(var(--v-theme-primary));
}
</style>
