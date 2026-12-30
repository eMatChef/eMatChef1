<template>
  <div ref="rootRef" class="autosave-inline-scope" :class="{ 'is-editing': isEditing }">
    <div class="autosave-inline-header">
      <slot name="header" />
      <button
        v-if="!disabled"
        type="button"
        class="autosave-inline-action"
        :class="`is-${action}`"
        :title="actionLabel"
        :aria-label="`${actionLabel}: ${label}`"
        :disabled="isSaving"
        @mousedown="onMouseDown"
        @click="onAction"
      >
        <v-icon :icon="ICONS[action]" size="18" />
      </button>
    </div>
    <slot :editing="isEditing" />
    <p v-if="emptyHint && isEmpty" class="autosave-inline-empty">{{ t('common.autoSaveField.noValues') }}</p>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, provide, ref, shallowReactive } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  autoSaveInlineScopeKey,
  type AutoSaveInlineAction,
  type AutoSaveInlineField,
} from '@/components/common/autoSave/inlineEdit'

const ICONS: Record<AutoSaveInlineAction, string> = {
  edit: 'mdi-pencil',
  save: 'mdi-content-save',
  close: 'mdi-close',
}

const props = defineProps<{
  /** Name der Karte für Screenreader. */
  label: string
  /** Ohne Bearbeitungsrecht: nur Anzeige, kein Bleistift. */
  disabled?: boolean
  /** «Keine Angaben» zeigen, wenn kein Feld der Karte einen Wert hat. */
  emptyHint?: boolean
}>()

const { t } = useI18n()
const rootRef = ref<HTMLElement | null>(null)
const isEditing = ref(false)
const savedSinceOpen = ref(false)
const fields = shallowReactive(new Set<AutoSaveInlineField>())

const isSaving = computed(() => [...fields].some((f) => f.isSaving.value))
const isDirty = computed(() => [...fields].some((f) => f.isDirty.value))
const isEmpty = computed(() => !isEditing.value && fields.size > 0 && ![...fields].some((f) => f.hasValue.value))

const action = computed<AutoSaveInlineAction>(() => {
  if (!isEditing.value) return 'edit'
  return savedSinceOpen.value && !isDirty.value ? 'close' : 'save'
})

const actionLabel = computed(() => {
  if (action.value === 'edit') return t('common.edit')
  return action.value === 'close' ? t('common.close') : t('common.save')
})

provide(autoSaveInlineScopeKey, {
  isEditing,
  register(field) {
    fields.add(field)
    // Nach einem Tab-Wechsel mit nicht gespeicherter Eingabe wieder offen.
    if (field.isDirty.value && !props.disabled) isEditing.value = true
    return () => fields.delete(field)
  },
  markSaved: () => (savedSinceOpen.value = true),
})

/** Fokus im Eingabefeld lassen, sonst speichert der Blur zusätzlich zum Klick. */
function onMouseDown(event: MouseEvent) {
  if (isEditing.value) event.preventDefault()
}

async function onAction() {
  if (!isEditing.value) {
    savedSinceOpen.value = false
    isEditing.value = true
    await nextTick()
    rootRef.value?.querySelector<HTMLElement>('.autosave-field input, .autosave-field textarea')?.focus()
    return
  }
  // Nacheinander: Name, Einheit und Länge ändern sich beim Speichern gegenseitig.
  let allSaved = true
  for (const field of [...fields]) allSaved = (await field.flush()) && allSaved
  if (allSaved) isEditing.value = false
}
</script>
