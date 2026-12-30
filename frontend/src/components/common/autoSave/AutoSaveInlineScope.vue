<template>
  <div class="autosave-inline-scope">
    <button
      v-if="!disabled"
      type="button"
      class="autosave-inline-toggle"
      :aria-pressed="showEmpty"
      @click="showEmpty = !showEmpty"
    >
      <v-icon :icon="showEmpty ? 'mdi-eye-off-outline' : 'mdi-plus'" size="16" aria-hidden="true" />
      {{ showEmpty ? t('common.autoSaveField.hideEmpty') : t('common.autoSaveField.showEmpty') }}
    </button>
    <slot />
  </div>
</template>

<script setup lang="ts">
import { provide, ref, toRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { autoSaveInlineScopeKey } from '@/components/common/autoSave/inlineEdit'

const props = defineProps<{
  /** Ohne Bearbeitungsrecht: nur Anzeige, kein Bleistift. */
  disabled?: boolean
}>()

const { t } = useI18n()
const showEmpty = ref(false)

provide(autoSaveInlineScopeKey, { showEmpty, disabled: toRef(props, 'disabled') })
</script>
