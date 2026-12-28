<template>
  <VTextField
    ref="activatorRef"
    class="activity-v-time-picker-field activity-time-field e-form-field"
    variant="outlined"
    :density="density"
    hide-details
    :readonly="isTouch"
    inputmode="numeric"
    autocomplete="off"
    prepend-inner-icon="mdi-clock-outline"
    :disabled="isFieldDisabled"
    :model-value="typedValue ?? displayValue"
    :focused="menuOpen"
    :aria-label="ariaLabel"
    @update:model-value="onTyped"
    @blur="commitTyped"
    @keydown.enter.prevent="commitTyped"
    @keydown.esc="typedValue = null"
    @click:control="onFieldClick"
    @click:prepend-inner="onFieldClick"
  >
    <VMenu
      v-model="menuOpen"
      activator="parent"
      attach="body"
      :z-index="ACTIVITY_PICKER_MENU_Z_INDEX"
      location="bottom start"
      :close-on-content-click="false"
      :open-on-click="false"
      min-width="0"
      content-class="activity-time-picker-menu"
      @click:outside="closeOnOutside"
    >
      <VTimePicker
        v-model="pickerModel"
        v-model:view-mode="pickerViewMode"
        format="24hr"
        color="primary"
        :allowed-hours="allowedHours"
        :allowed-minutes="allowedQuarterMinutes"
        @update:hour="onHourPicked"
        @update:minute="onMinutePicked"
      />
    </VMenu>
  </VTextField>
</template>

<script setup lang="ts">
import { useExclusiveOverlay } from '@/composables/useExclusiveOverlay'
import { computed, ref, watch, type ComponentPublicInstance } from 'vue'
import { VMenu, VTextField, VTimePicker } from 'vuetify/components'
import { ACTIVITY_PICKER_MENU_Z_INDEX } from '@/composables/useActivityDateMenuProps'
import { useActivityPickerOutsideClose } from '@/composables/useActivityPickerOutsideClose'
import { snapDateToQuarterHour } from '@/utils/activityPlanningFromDefaults'
import { startOfLocalDay } from '@/utils/activityDateTimeParts'
import {
  isInstantInsideClosedUsage,
  nearestAllowedQuarterOnDayOutsideUsage,
} from '@/utils/activityPlanningUsageConstraint'

const props = withDefaults(
  defineProps<{
    modelValue: Date | null
    density?: 'default' | 'comfortable' | 'compact'
    ariaLabel?: string
    disabled?: boolean
    locked?: boolean
    /** Zeigt die gespeicherte Uhrzeit unverändert an (z. B. 23:59), statt sie auf das 15-Minuten-Raster zu runden. */
    exactDisplay?: boolean
    blockedUsageRange?: { start: Date; end: Date } | null
  }>(),
  { density: 'compact', disabled: false, locked: false, exactDisplay: false },
)

const emit = defineEmits<{
  'update:modelValue': [value: Date | null]
}>()

const menuOpen = ref(false)
useExclusiveOverlay(menuOpen)
const activatorRef = ref<ComponentPublicInstance | null>(null)
const { closeOnOutside } = useActivityPickerOutsideClose({
  open: menuOpen,
  activator: activatorRef,
})
const pickerModel = ref<string | null>(null)
const pickerViewMode = ref<'hour' | 'minute' | 'second'>('hour')
const draftHour = ref<number | null>(null)

/** Auf Touch-Geräten nur die Uhr, sonst öffnet jeder Tipp die Bildschirmtastatur. */
const isTouch = window.matchMedia?.('(pointer: coarse)').matches ?? false
const typedValue = ref<string | null>(null)

const QUARTER_MINUTES = [0, 15, 30, 45] as const

const isFieldDisabled = computed(() => props.disabled || props.locked || !props.modelValue)

function pad2(n: number): string {
  return String(n).padStart(2, '0')
}

function safeSnap(d: Date | null): Date | null {
  if (!d || !Number.isFinite(d.getTime())) return null
  return snapDateToQuarterHour(d)
}

function dayAnchorForBlocked(): Date | null {
  const d = safeSnap(props.modelValue)
  if (!d) return null
  return startOfLocalDay(d)
}

function instantOnDay(day: Date, hour: number, minute: number): Date {
  const x = new Date(day.getFullYear(), day.getMonth(), day.getDate(), hour, minute, 0, 0)
  return snapDateToQuarterHour(x)
}

function isBlockedInstant(hour: number, minute: number): boolean {
  const r = props.blockedUsageRange
  if (!r || props.locked || !props.modelValue) return false
  const day = dayAnchorForBlocked()
  if (!day) return false
  return isInstantInsideClosedUsage(instantOnDay(day, hour, minute), r.start, r.end)
}

const displayValue = computed(() => {
  if (props.exactDisplay && props.modelValue && Number.isFinite(props.modelValue.getTime())) {
    return `${pad2(props.modelValue.getHours())}:${pad2(props.modelValue.getMinutes())}`
  }
  const d = safeSnap(props.modelValue)
  if (!d) return ''
  return `${pad2(d.getHours())}:${pad2(d.getMinutes())}`
})

function allowedHours(hour: number): boolean {
  if (isFieldDisabled.value) return false
  return QUARTER_MINUTES.some((m) => !isBlockedInstant(hour, m))
}

function allowedQuarterMinutes(minute: number): boolean {
  if (!QUARTER_MINUTES.includes(minute as (typeof QUARTER_MINUTES)[number])) return false
  if (isFieldDisabled.value) return false
  const hour = draftHour.value ?? props.modelValue?.getHours() ?? 0
  return !isBlockedInstant(hour, minute)
}

watch(menuOpen, (open, wasOpen) => {
  if (open) {
    draftHour.value = null
    pickerModel.value = displayValue.value || null
    pickerViewMode.value = 'hour'
    return
  }
  if (wasOpen) commitDraftHour()
})

function commitDraftHour() {
  if (draftHour.value == null || !props.modelValue) return
  const hour = draftHour.value
  draftHour.value = null
  applyHourMinute(hour, props.modelValue.getMinutes())
}

function onFieldClick(e: MouseEvent) {
  if (isFieldDisabled.value) return
  e.preventDefault()
  e.stopPropagation()
  menuOpen.value = true
}

function applyHourMinute(hour: number, minute: number) {
  const base = props.exactDisplay && props.modelValue && Number.isFinite(props.modelValue.getTime()) ? props.modelValue : safeSnap(props.modelValue)
  if (!base) return
  let out = new Date(base.getFullYear(), base.getMonth(), base.getDate(), hour, minute, 0, 0)
  out = snapDateToQuarterHour(out)
  const br = props.blockedUsageRange
  if (br && isInstantInsideClosedUsage(out, br.start, br.end)) {
    const fixed = nearestAllowedQuarterOnDayOutsideUsage(out, br.start, br.end)
    if (!fixed) return
    out = fixed
  }
  emit('update:modelValue', out)
}

function onTyped(value: string) {
  typedValue.value = value
  menuOpen.value = false
}

/** Eingetippte Zeit übernehmen («9», «930», «9.30», «09:30»); Unlesbares fällt auf die bisherige Zeit zurück. */
function commitTyped() {
  const match = /^(\d{1,2})(?:[:.]?(\d{2}))?$/.exec(typedValue.value?.trim() ?? '')
  typedValue.value = null
  if (!match || isFieldDisabled.value) return
  const hour = Number(match[1])
  const minute = Number(match[2] ?? 0)
  if (hour > 23 || minute > 59) return
  applyHourMinute(hour, Math.min(45, Math.round(minute / 15) * 15))
}

function onHourPicked(hour: number) {
  draftHour.value = hour
}

function onMinutePicked(minute: number) {
  if (!props.modelValue) return
  if (!allowedQuarterMinutes(minute)) return
  const hour = draftHour.value ?? props.modelValue.getHours()
  draftHour.value = null
  applyHourMinute(hour, minute)
  menuOpen.value = false
}
</script>

<style scoped>
.activity-v-time-picker-field {
  width: 100%;
}
</style>
