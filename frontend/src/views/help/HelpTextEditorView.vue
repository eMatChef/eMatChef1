<template>
  <section class="help-editor">
    <h1 class="help-editor__title">{{ t('help.editor.title') }}</h1>

    <p v-if="!auth.canEditHelp" class="help-editor__notice">{{ t('help.editor.noPermission') }}</p>
    <p v-else-if="!fields.length" class="help-editor__notice">{{ t('help.editor.unknownTopic') }}</p>

    <template v-else>
      <p class="help-editor__intro">{{ t('help.editor.intro') }}</p>

      <div v-for="field in fields" :key="field.file + field.key" class="help-editor__field">
        <ETextarea
          v-model="values[field.file + field.key]"
          :label="field.label"
          :rows="field.file === 'detail' ? 16 : 2"
          auto-grow
          :hint="field.file === 'detail' ? t('help.editor.detailHint') : undefined"
          persistent-hint
        />
        <button type="button" class="help-editor__history-toggle" @click="toggleHistory(field)">
          {{ t('help.editor.history') }}
        </button>
        <ul v-if="history[field.file + field.key]" class="help-editor__history">
          <li v-if="!history[field.file + field.key]?.length">{{ t('help.editor.noHistory') }}</li>
          <li v-for="rev in history[field.file + field.key]" :key="rev.id">
            <span>{{ formatDate(rev.created_at) }} · {{ rev.author ?? '–' }}</span>
            <button type="button" @click="values[field.file + field.key] = rev.value">{{ t('help.editor.restore') }}</button>
            <button type="button" @click="values[field.file + field.key] = rev.base">{{ t('help.editor.restoreBefore') }}</button>
          </li>
        </ul>
      </div>

      <div class="help-editor__actions">
        <EButton :loading="saving" @click="save">{{ t('help.editor.save') }}</EButton>
        <a :href="docsHref" target="_blank" rel="noopener noreferrer">{{ t('help.quick.modal.docs') }}</a>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { EButton, ETextarea } from '@/components/form/base'
import { getHelpTextHistory, saveHelpTextEdits, type HelpTextFile, type HelpTextRevision } from '@/api/helpTexts'
import { applyHelpTextEdits, currentHelpText } from '@/composables/useHelpTextEdits'
import { gaHelpKey, gaHelpTopic } from '@/config/gaHelp'
import { DEPARTMENT_HELP_TOPICS, helpDocsUrl, helpQuickKey } from '@/config/helpPages'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { shippedHelpText } from '@/utils/helpTextOverlay'

defineOptions({ name: 'HelpTextEditorView' })

type Field = { file: HelpTextFile; key: string; label: string }

const { t } = useI18n()
const route = useRoute()
const auth = useAuthStore()
const toast = useToastStore()

const area = computed(() => (route.params.area === 'grossanlass' ? 'grossanlass' : 'department'))
const topic = computed(() => String(route.params.topic ?? ''))

const fields = computed<Field[]>(() => {
  const id = topic.value
  const detail: Field = { file: 'detail', key: `${area.value}.${id}`, label: t('help.editor.detail') }
  if (area.value === 'department') {
    if (!(DEPARTMENT_HELP_TOPICS as readonly string[]).includes(id)) return []
    return [
      { file: 'app', key: helpQuickKey.title(id), label: t('help.editor.fieldTitle') },
      { file: 'app', key: helpQuickKey.summary(id), label: t('help.editor.fieldSummary') },
      ...([1, 2, 3] as const).map((n) => ({ file: 'app' as const, key: helpQuickKey.point(id, n), label: t('help.editor.fieldPoint', { n }) })),
      detail,
    ]
  }
  const gaTopic = gaHelpTopic(id)
  if (!gaTopic) return []
  return [
    { file: 'app', key: gaHelpKey.title(id), label: t('help.editor.fieldTitle') },
    { file: 'app', key: gaHelpKey.summary(id), label: t('help.editor.fieldSummary') },
    ...gaTopic.faq.flatMap((faqId, i) => [
      { file: 'app' as const, key: `grossanlass.help.topics.${id}.faq.${faqId}.q`, label: t('help.editor.fieldQuestion', { n: i + 1 }) },
      { file: 'app' as const, key: `grossanlass.help.topics.${id}.faq.${faqId}.a`, label: t('help.editor.fieldAnswer', { n: i + 1 }) },
    ]),
    detail,
  ]
})

const values = reactive<Record<string, string>>({})
const history = reactive<Record<string, HelpTextRevision[] | undefined>>({})
const saving = ref(false)

function load() {
  for (const field of fields.value) values[field.file + field.key] = currentHelpText(field.file, field.key)
}
watch(fields, load, { immediate: true })

const docsHref = computed(() => helpDocsUrl(area.value, topic.value))

async function toggleHistory(field: Field) {
  const id = field.file + field.key
  if (history[id]) {
    history[id] = undefined
    return
  }
  history[id] = await getHelpTextHistory(field.file, field.key)
}

async function save() {
  const changes = fields.value
    .map((field) => ({ field, value: (values[field.file + field.key] ?? '').trim() }))
    .filter(({ field, value }) => value !== currentHelpText(field.file, field.key))
    .map(({ field, value }) => ({ file: field.file, key: field.key, value, base: shippedHelpText(field.file, field.key) }))
  if (!changes.length) {
    toast.success(t('help.editor.nothingChanged'))
    return
  }
  saving.value = true
  try {
    const result = await saveHelpTextEdits(changes)
    applyHelpTextEdits(result.edits)
    for (const key of Object.keys(history)) history[key] = undefined
    toast.success(t('help.editor.saved'))
  } catch (e: unknown) {
    const message = (e as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(message ?? t('help.editor.saveFailed'))
  } finally {
    saving.value = false
  }
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' })
}
</script>

<style scoped>
.help-editor {
  max-width: 820px;
}
.help-editor__title {
  margin: 0 0 8px;
  font-size: 1.25rem;
}
.help-editor__intro,
.help-editor__notice {
  margin: 0 0 16px;
  opacity: 0.8;
}
.help-editor__field {
  margin-bottom: 16px;
}
.help-editor__history-toggle,
.help-editor__history button {
  background: none;
  border: 0;
  padding: 0;
  margin-right: 12px;
  font-size: 0.8125rem;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
}
.help-editor__history {
  margin: 6px 0 0;
  padding-left: 18px;
  font-size: 0.8125rem;
}
.help-editor__history span {
  margin-right: 12px;
}
.help-editor__actions {
  display: flex;
  align-items: center;
  gap: 16px;
}
</style>
