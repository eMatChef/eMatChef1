<template>
  <section class="help-editor">
    <h1 class="help-editor__title">{{ t('help.editor.title') }}</h1>

    <p v-if="!auth.canEditHelp" class="help-editor__notice">{{ t('help.editor.noPermission') }}</p>
    <p v-else-if="!known" class="help-editor__notice">{{ t('help.editor.unknownTopic') }}</p>

    <template v-else>
      <p class="help-editor__intro">{{ t('help.editor.intro') }}</p>

      <!-- Kurzhilfe: Nachbau des Hilfe-Fensters, Texte direkt an ihrer Stelle bearbeiten. -->
      <h2 class="help-editor__section">{{ t('help.editor.quickTitle') }}</h2>
      <div class="help-editor__popup" :class="{ 'help-editor__popup--ga': isGa }">
        <div class="help-editor__popup-head">
          <HelpInlineText v-model="values[titleKey]" tag="h3" class="help-editor__popup-title" :label="t('help.editor.fieldTitle')" />
          <button type="button" class="help-editor__icon" :title="t('help.editor.history')" @click="openHistory(titleKey, t('help.editor.fieldTitle'))">
            <v-icon icon="mdi-history" size="18" />
          </button>
        </div>
        <div class="help-editor__popup-body">
          <p class="help-editor__eyebrow">{{ t(isGa ? 'grossanlass.help.modal.eyebrow' : 'help.quick.modal.eyebrow') }}</p>
          <div class="help-editor__row">
            <HelpInlineText v-model="values[summaryKey]" tag="p" class="help-editor__summary" :label="t('help.editor.fieldSummary')" />
            <button type="button" class="help-editor__icon" :title="t('help.editor.history')" @click="openHistory(summaryKey, t('help.editor.fieldSummary'))">
              <v-icon icon="mdi-history" size="18" />
            </button>
          </div>

          <h3 class="help-editor__heading">{{ t(isGa ? 'grossanlass.help.modal.faqTitle' : 'help.quick.modal.pointsTitle') }}</h3>

          <ul v-if="!isGa" class="help-editor__points">
            <li v-for="(id, i) in sections" :key="id">
              <div class="help-editor__row">
                <HelpInlineText v-model="values[pointKey(id)]" :label="t('help.editor.fieldPoint', { n: i + 1 })" />
                <span class="help-editor__tools">
                  <button type="button" class="help-editor__icon" :title="t('help.editor.history')" @click="openHistory(pointKey(id), t('help.editor.fieldPoint', { n: i + 1 }))">
                    <v-icon icon="mdi-history" size="18" />
                  </button>
                  <button type="button" class="help-editor__icon help-editor__icon--danger" :title="t('help.editor.removePoint')" @click="remove(id)">
                    <v-icon icon="mdi-close" size="18" />
                  </button>
                </span>
              </div>
            </li>
          </ul>

          <div v-else class="help-editor__faq">
            <div v-for="(id, i) in sections" :key="id" class="help-editor__faq-item">
              <div class="help-editor__row">
                <HelpInlineText v-model="values[faqKey(id, 'q')]" class="help-editor__faq-q" :label="t('help.editor.fieldQuestion', { n: i + 1 })" />
                <span class="help-editor__tools">
                  <button type="button" class="help-editor__icon" :title="t('help.editor.history')" @click="openHistory(faqKey(id, 'q'), t('help.editor.fieldQuestion', { n: i + 1 }))">
                    <v-icon icon="mdi-history" size="18" />
                  </button>
                  <button type="button" class="help-editor__icon help-editor__icon--danger" :title="t('help.editor.removeQuestion')" @click="remove(id)">
                    <v-icon icon="mdi-close" size="18" />
                  </button>
                </span>
              </div>
              <div class="help-editor__row">
                <HelpInlineText v-model="values[faqKey(id, 'a')]" tag="p" class="help-editor__faq-a" :label="t('help.editor.fieldAnswer', { n: i + 1 })" />
                <button type="button" class="help-editor__icon" :title="t('help.editor.history')" @click="openHistory(faqKey(id, 'a'), t('help.editor.fieldAnswer', { n: i + 1 }))">
                  <v-icon icon="mdi-history" size="18" />
                </button>
              </div>
            </div>
          </div>

          <button type="button" class="help-editor__add" @click="add">
            <v-icon icon="mdi-plus" size="18" />
            {{ t(isGa ? 'help.editor.addQuestion' : 'help.editor.addPoint') }}
          </button>
        </div>
      </div>

      <h2 class="help-editor__section">{{ t('help.editor.detail') }}</h2>
      <p class="help-editor__hint">
        {{ t('help.editor.detailHint') }}
        <button type="button" class="help-editor__link" @click="openHistory(detailKey, t('help.editor.detail'), 'detail')">{{ t('help.editor.history') }}</button>
      </p>
      <HelpDetailEditor v-model="detail" :placeholder="t('help.editor.detailPlaceholder')" />

      <div v-if="historyOf" class="help-editor__history">
        <strong>{{ t('help.editor.history') }}: {{ historyOf.label }}</strong>
        <button type="button" class="help-editor__icon" @click="historyOf = null"><v-icon icon="mdi-close" size="18" /></button>
        <ul>
          <li v-if="!historyOf.revisions.length">{{ t('help.editor.noHistory') }}</li>
          <li v-for="rev in historyOf.revisions" :key="rev.id">
            <span>{{ formatDate(rev.created_at) }} · {{ rev.author ?? '–' }} · «{{ preview(rev.value) }}»</span>
            <button type="button" class="help-editor__link" @click="restore(rev.value)">{{ t('help.editor.restore') }}</button>
            <button type="button" class="help-editor__link" @click="restore(rev.base)">{{ t('help.editor.restoreBefore') }}</button>
          </li>
        </ul>
      </div>

      <div class="help-editor__actions">
        <EButton :loading="saving" @click="save">{{ t('help.editor.save') }}</EButton>
        <a :href="docsHref" target="_blank" rel="noopener noreferrer">{{ t('help.quick.modal.docs') }}</a>
        <RouterLink :to="{ name: 'HelpDocsPageEditor', params: { page: 'start-index' } }">{{ t('help.editor.pages.open') }}</RouterLink>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { EButton } from '@/components/form/base'
import HelpDetailEditor from '@/components/help/HelpDetailEditor.vue'
import HelpInlineText from '@/components/help/HelpInlineText.vue'
import { getHelpTextHistory, saveHelpTextEdits, type HelpTextFile, type HelpTextRevision } from '@/api/helpTexts'
import { applyHelpTextEdits, currentHelpText, gaFaqIds, helpPointIds } from '@/composables/useHelpTextEdits'
import { gaHelpTopic } from '@/config/gaHelp'
import { DEPARTMENT_HELP_TOPICS, helpDocsUrl } from '@/config/helpPages'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { shippedHelpText } from '@/utils/helpTextOverlay'

defineOptions({ name: 'HelpTextEditorView' })

const { t } = useI18n()
const route = useRoute()
const auth = useAuthStore()
const toast = useToastStore()

const isGa = computed(() => route.params.area === 'grossanlass')
const area = computed(() => (isGa.value ? 'grossanlass' : 'department'))
const topic = computed(() => String(route.params.topic ?? ''))
const known = computed(() => (isGa.value ? !!gaHelpTopic(topic.value) : (DEPARTMENT_HELP_TOPICS as readonly string[]).includes(topic.value)))

const parent = computed(() => (isGa.value ? `grossanlass.help.topics.${topic.value}` : `help.quick.topics.${topic.value}`))
const titleKey = computed(() => `${parent.value}.title`)
const summaryKey = computed(() => `${parent.value}.summary`)
const detailKey = computed(() => `${area.value}.${topic.value}`)
const pointKey = (id: string) => `${parent.value}.${id}`
const faqKey = (id: string, part: 'q' | 'a') => `${parent.value}.faq.${id}.${part}`
const sectionKeys = (id: string) => (isGa.value ? [faqKey(id, 'q'), faqKey(id, 'a')] : [pointKey(id)])

/** Texte der Kurzhilfe (Schlüssel → Text) und Abschnitte in Reihenfolge; `loaded` = Stand beim Laden (für Entfernen). */
const values = reactive<Record<string, string>>({})
const sections = ref<string[]>([])
let loaded: string[] = []
const detail = ref('')
const saving = ref(false)
const historyOf = ref<{ file: HelpTextFile; key: string; label: string; revisions: HelpTextRevision[] } | null>(null)

function load() {
  if (!known.value) return
  sections.value = isGa.value ? gaFaqIds(topic.value) : helpPointIds(topic.value)
  loaded = [...sections.value]
  for (const key of [titleKey.value, summaryKey.value, ...sections.value.flatMap(sectionKeys)]) values[key] = currentHelpText('app', key)
  detail.value = currentHelpText('detail', detailKey.value)
  historyOf.value = null
}
watch([area, topic], load, { immediate: true })

function add() {
  // Punkte heissen p1, p2, …; Fragen bekommen eine eindeutige Id (Weblate-Schlüssel).
  const used = [...loaded, ...sections.value].map((id) => Number(id.slice(1)) || 0)
  const id = isGa.value ? `f${Date.now().toString(36)}` : `p${Math.max(0, ...used) + 1}`
  for (const key of sectionKeys(id)) values[key] = ''
  sections.value.push(id)
}

function remove(id: string) {
  sections.value = sections.value.filter((s) => s !== id)
}

async function openHistory(key: string, label: string, file: HelpTextFile = 'app') {
  historyOf.value = { file, key, label, revisions: await getHelpTextHistory(file, key) }
}

function restore(value: string) {
  const h = historyOf.value
  if (!h) return
  if (h.file === 'detail') detail.value = value
  else values[h.key] = value
}

async function save() {
  // Entfernte (und leer gelassene) Abschnitte werden mit leerem Text gespeichert.
  const removed = loaded.filter((id) => !sections.value.includes(id)).flatMap(sectionKeys)
  const wanted: { file: HelpTextFile; key: string; value: string }[] = [
    ...[titleKey.value, summaryKey.value, ...sections.value.flatMap(sectionKeys)].map((key) => ({ file: 'app' as const, key, value: (values[key] ?? '').trim() })),
    ...removed.map((key) => ({ file: 'app' as const, key, value: '' })),
    { file: 'detail', key: detailKey.value, value: detail.value.trim() },
  ]
  const changes = wanted
    .filter(({ file, key, value }) => value !== currentHelpText(file, key))
    .map((change) => ({ ...change, base: shippedHelpText(change.file, change.key) }))
  if (!changes.length) {
    toast.success(t('help.editor.nothingChanged'))
    return
  }
  saving.value = true
  try {
    const result = await saveHelpTextEdits(changes)
    applyHelpTextEdits(result.edits)
    load()
    toast.success(t('help.editor.saved'))
  } catch (e: unknown) {
    const message = (e as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(message ?? t('help.editor.saveFailed'))
  } finally {
    saving.value = false
  }
}

const docsHref = computed(() => helpDocsUrl(area.value, topic.value))

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' })
}

function preview(text: string): string {
  return text.length > 60 ? `${text.slice(0, 60)}…` : text || '–'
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
.help-editor__notice,
.help-editor__hint {
  margin: 0 0 16px;
  opacity: 0.8;
}
.help-editor__section {
  margin: 24px 0 8px;
  font-size: 1rem;
}
/* Nachbau des Hilfe-Fensters (EDialog), Breite wie dort. */
.help-editor__popup {
  max-width: 560px;
  border-radius: 12px;
  background: rgb(var(--v-theme-surface));
  box-shadow: 0 11px 15px -7px rgba(0, 0, 0, 0.2), 0 24px 38px 3px rgba(0, 0, 0, 0.14), 0 9px 46px 8px rgba(0, 0, 0, 0.12);
}
.help-editor__popup--ga {
  max-width: 640px;
}
.help-editor__popup-head {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 16px 24px 8px;
}
.help-editor__popup-title {
  flex: 1;
  margin: 0;
  font-size: 1.25rem;
  font-weight: 500;
}
.help-editor__popup-body {
  padding: 0 24px 20px;
}
.help-editor__eyebrow {
  margin: 0 0 4px;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  opacity: 0.7;
}
.help-editor__popup--ga .help-editor__eyebrow {
  font-weight: 600;
  color: #0284c7;
  opacity: 1;
}
.help-editor__summary {
  flex: 1;
  margin: 0 0 12px;
}
.help-editor__heading {
  margin: 0 0 6px;
  font-size: 0.95rem;
}
.help-editor__points {
  margin: 0;
  padding-left: 20px;
}
.help-editor__row {
  display: flex;
  align-items: flex-start;
  gap: 6px;
}
.help-editor__row > :first-child {
  flex: 1;
}
.help-editor__tools {
  display: inline-flex;
  flex: none;
}
.help-editor__faq-item {
  margin-bottom: 8px;
  padding: 10px 14px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
}
.help-editor__faq-q {
  font-weight: 500;
}
.help-editor__faq-a {
  margin: 6px 0 0;
  font-size: 14px;
  color: #475569;
  line-height: 1.5;
}
.help-editor__icon {
  flex: none;
  padding: 2px;
  border: 0;
  border-radius: 4px;
  background: none;
  opacity: 0.55;
  cursor: pointer;
}
.help-editor__icon:hover {
  opacity: 1;
}
.help-editor__icon--danger:hover {
  color: rgb(var(--v-theme-error));
}
.help-editor__add,
.help-editor__link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-top: 10px;
  padding: 0;
  border: 0;
  background: none;
  font-size: 0.875rem;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
}
.help-editor__link {
  margin: 0 0 0 10px;
}
.help-editor__history {
  margin-top: 16px;
  padding: 12px 16px;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  font-size: 0.875rem;
}
.help-editor__history ul {
  margin: 8px 0 0;
  padding-left: 18px;
}
.help-editor__actions {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-top: 20px;
}
</style>
