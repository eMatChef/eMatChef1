<template>
  <div
    class="search-field"
    :class="{
      'is-focused': isFocused,
      'has-value': hasValue,
      'has-clear': clearable,
      'has-scan': !!scan,
    }"
  >
    <div class="search-field__frame">
      <label v-if="label" class="search-field__label" :for="inputId">{{ label }}</label>
      <span class="search-field__icon" aria-hidden="true">
        <v-icon icon="mdi-magnify" size="18" />
      </span>
      <input
        :id="inputId"
        ref="inputRef"
        :value="modelValue"
        type="search"
        class="search-field__input"
        autocomplete="off"
        :aria-label="label || undefined"
        @input="onInput"
        @focus="onFocus"
        @blur="onBlur"
        @keydown="onKeydown"
      />
      <ScanButton
        v-if="scan"
        class="search-field__scan"
        :mode="scan"
        @detected="onCameraScan"
      />
      <button
        v-if="clearable && hasValue"
        type="button"
        class="search-field__clear"
        :aria-label="clearAriaLabel"
        @mousedown.prevent
        @click="clear"
      >
        <v-icon icon="mdi-close" size="18" />
      </button>
    </div>
    <slot />
  </div>
</template>

<script setup lang="ts">
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import ScanButton from '@/components/common/scan/ScanButton.vue'
import { useScanKeyTiming } from '@/composables/scan/useScanKeyTiming'
import { isScanLikeInput } from '@/utils/scanParser'

export type SearchFieldScanEvent = { text: string; source: 'camera' | 'hid' }
const props = withDefaults(
  defineProps<{
    modelValue?: string
    /** Hilfetext – innen wenn leer, auf dem Rahmen bei Fokus/Wert */
    label?: string
    inputId?: string
    clearable?: boolean
    clearAriaLabel?: string
    /** Scan-Knopf (Kamera) einbinden und Hand-Scanner erkennen; das Feld meldet nur `scan`, die Wirkung macht der Bildschirm. */
    scan?: false | 'qr' | '1d' | 'all'
  }>(),
  {
    modelValue: '',
    label: '',
    clearable: true,
    scan: false,
  },
)

const emit = defineEmits<{
  (e: 'update:modelValue', value: string): void
  (e: 'focus', event: FocusEvent): void
  (e: 'blur', event: FocusEvent): void
  (e: 'input', event: Event): void
  (e: 'keydown', event: KeyboardEvent): void
  (e: 'clear'): void
  (e: 'scan', payload: SearchFieldScanEvent): void
}>()

const { t } = useI18n()

const inputRef = ref<HTMLInputElement | null>(null)
const isFocused = ref(false)
const scanTiming = useScanKeyTiming()
const fallbackInputId = useId()

const inputId = computed(() => props.inputId ?? fallbackInputId)
const hasValue = computed(() => String(props.modelValue ?? '').length > 0)
const clearAriaLabel = computed(
  () => props.clearAriaLabel ?? t('common.searchClear'),
)

function onInput(e: Event) {
  const target = e.target as HTMLInputElement
  scanTiming.onInput(target.value)
  emit('update:modelValue', target.value)
  emit('input', e)
}

function onKeydown(e: KeyboardEvent) {
  if (props.scan) {
    const timedScan = scanTiming.onKeydown(e.key, e.timeStamp)
    const text = String(props.modelValue ?? '').trim()
    if (e.key === 'Enter' && text && (timedScan || isScanLikeInput(text))) {
      // Scan-Enter nicht weitergeben: sonst startet der Bildschirm zusätzlich die normale Suche.
      e.preventDefault()
      emit('scan', { text, source: 'hid' })
      return
    }
  }
  emit('keydown', e)
}

function onCameraScan(text: string) {
  emit('update:modelValue', text)
  emit('scan', { text, source: 'camera' })
}

function onFocus(e: FocusEvent) {
  isFocused.value = true
  emit('focus', e)
}

function onBlur(e: FocusEvent) {
  isFocused.value = false
  emit('blur', e)
}

function clear() {
  scanTiming.reset()
  emit('update:modelValue', '')
  emit('clear')
  inputRef.value?.focus()
}

defineExpose({
  focus: () => inputRef.value?.focus(),
  blur: () => inputRef.value?.blur(),
  inputRef,
})
</script>
