<template>
  <EDialog
    v-if="topicId"
    :model-value="modalOpen"
    :max-width="560"
    :title="t(helpQuickKey.title(topicId))"
    @update:model-value="onUpdate"
  >
    <p class="quick-help__eyebrow">{{ t('help.quick.modal.eyebrow') }}</p>
    <p class="quick-help__summary">{{ t(helpQuickKey.summary(topicId)) }}</p>
    <h3 class="quick-help__heading">{{ t('help.quick.modal.pointsTitle') }}</h3>
    <ul class="quick-help__points">
      <li v-for="id in pointIds" :key="id">{{ t(helpQuickKey.point(topicId, id)) }}</li>
    </ul>

    <template #actions>
      <!-- Stufe 2 und 3: interne Hilfe (Touren) bzw. Docs immer in neuem Tab, ungespeicherte Eingaben bleiben unberührt. -->
      <a class="quick-help__link" :href="internalHref" target="_blank" rel="noopener noreferrer">
        {{ t('help.quick.modal.internal') }}
        <v-icon icon="mdi-open-in-new" size="16" aria-hidden="true" />
      </a>
      <a class="quick-help__link" :href="docsHref" target="_blank" rel="noopener noreferrer">
        {{ t('help.quick.modal.docs') }}
        <v-icon icon="mdi-open-in-new" size="16" aria-hidden="true" />
      </a>
      <a v-if="auth.canEditHelp" class="quick-help__link" :href="`/hilfe-bearbeiten/department/${topicId}`" target="_blank" rel="noopener noreferrer">
        <v-icon icon="mdi-pencil" size="16" aria-hidden="true" />
        {{ t('help.editor.edit') }}
      </a>
      <v-spacer />
      <EButton variant="secondary" @click="close">{{ t('help.quick.modal.close') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { EButton, EDialog } from '@/components/form/base'
import { useDepartmentQuickHelp } from '@/composables/useDepartmentQuickHelp'
import { useHelpShortcut } from '@/composables/useHelpShortcut'
import { helpPointIds } from '@/composables/useHelpTextEdits'
import { helpDocsUrl, helpQuickKey } from '@/config/helpPages'
import { useAuthStore } from '@/stores/auth'

defineOptions({ name: 'DepartmentQuickHelpModal' })

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const { topicId, modalOpen, close } = useDepartmentQuickHelp()
const { helpPath } = useHelpShortcut()
const auth = useAuthStore()

const pointIds = computed(() => helpPointIds(topicId.value ?? ''))
const internalHref = computed(() => router.resolve(helpPath.value).href)
const docsHref = computed(() => helpDocsUrl('department', topicId.value))

function onUpdate(value: boolean) {
  if (!value) close()
}

// Seitenwechsel schliesst die Hilfe; sie gehört zur Seite davor.
watch(() => route.fullPath, close)
</script>

<style scoped>
.quick-help__eyebrow {
  margin: 0 0 4px;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  opacity: 0.7;
}
.quick-help__summary {
  margin: 0 0 12px;
}
.quick-help__heading {
  margin: 0 0 6px;
  font-size: 0.95rem;
}
.quick-help__points {
  margin: 0;
  padding-left: 20px;
}
.quick-help__link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-right: 12px;
  font-size: 0.875rem;
}
</style>
