<template>
  <section class="docs-editor">
    <h1 class="docs-editor__title">{{ t('help.editor.pages.title') }}</h1>

    <p v-if="!auth.canEditHelp" class="docs-editor__notice">{{ t('help.editor.noPermission') }}</p>

    <template v-else>
      <p class="docs-editor__intro">{{ t('help.editor.pages.intro') }}</p>
      <DocsMenuEditor v-if="auth.userRoles.includes('ROLE_SUPERADMIN')" />

      <div class="docs-editor__layout">
        <!-- Seiten wie in der Sidebar von docs.ematchef.ch -->
        <nav class="docs-editor__nav" :aria-label="t('help.editor.pages.title')">
          <div v-for="g in groups" :key="g.id" class="docs-editor__group">
            <strong>{{ g.label }}</strong>
            <RouterLink
              v-for="p in g.pages"
              :key="p.id"
              :to="{ name: 'HelpDocsPageEditor', params: { page: `${g.id}-${p.id}` } }"
              class="docs-editor__page-link"
              :class="{ 'is-active': g.id === group && p.id === pageId }"
            >
              {{ p.title || p.id }}
            </RouterLink>
            <button type="button" class="docs-editor__link" @click="addPage(g.id)">
              <v-icon icon="mdi-plus" size="16" />
              {{ t('help.editor.pages.add') }}
            </button>
          </div>
        </nav>

        <div v-if="!known" class="docs-editor__notice">{{ t('help.editor.pages.unknown') }}</div>

        <!-- Seite so bearbeiten, wie sie auf docs.ematchef.ch erscheint -->
        <div v-else class="docs-editor__page">
          <div class="docs-editor__row">
            <HelpInlineText v-model="values.title" tag="h2" class="docs-editor__page-title" :label="t('help.editor.pages.fieldTitle')" />
            <button type="button" class="docs-editor__icon" :title="t('help.editor.history')" @click="openHistory('title', t('help.editor.pages.fieldTitle'))">
              <v-icon icon="mdi-history" size="18" />
            </button>
          </div>
          <div class="docs-editor__row">
            <HelpInlineText v-model="values.description" tag="p" class="docs-editor__description" :label="t('help.editor.pages.fieldDescription')" />
            <button type="button" class="docs-editor__icon" :title="t('help.editor.history')" @click="openHistory('description', t('help.editor.pages.fieldDescription'))">
              <v-icon icon="mdi-history" size="18" />
            </button>
          </div>
          <p class="docs-editor__hint">
            {{ t('help.editor.pages.bodyHint') }}
            <button type="button" class="docs-editor__link docs-editor__link--inline" @click="openHistory('body', t('help.editor.pages.fieldBody'))">
              {{ t('help.editor.history') }}
            </button>
          </p>
          <HelpDetailEditor :key="`${group}-${pageId}`" v-model="values.body" :placeholder="t('help.editor.detailPlaceholder')" />

          <div v-if="historyOf" class="docs-editor__history">
            <strong>{{ t('help.editor.history') }}: {{ historyOf.label }}</strong>
            <button type="button" class="docs-editor__icon" @click="historyOf = null"><v-icon icon="mdi-close" size="18" /></button>
            <ul>
              <li v-if="!historyOf.revisions.length">{{ t('help.editor.noHistory') }}</li>
              <li v-for="rev in historyOf.revisions" :key="rev.id">
                <span>{{ formatDate(rev.created_at) }} · {{ rev.author ?? '–' }} · «{{ preview(rev.value) }}»</span>
                <button type="button" class="docs-editor__link docs-editor__link--inline" @click="values[historyOf.field] = rev.value">{{ t('help.editor.restore') }}</button>
                <button type="button" class="docs-editor__link docs-editor__link--inline" @click="values[historyOf.field] = rev.base">{{ t('help.editor.restoreBefore') }}</button>
              </li>
            </ul>
          </div>

          <div class="docs-editor__actions">
            <EButton :loading="saving" @click="save">{{ t('help.editor.save') }}</EButton>
            <a v-if="!isDraft" :href="docsHref" target="_blank" rel="noopener noreferrer">{{ t('help.editor.pages.view') }}</a>
            <button v-if="!(group === 'start' && pageId === 'index')" type="button" class="docs-editor__link docs-editor__link--danger" @click="removePage">
              {{ t('help.editor.pages.remove') }}
            </button>
          </div>
        </div>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { EButton } from '@/components/form/base'
import DocsMenuEditor from '@/components/help/DocsMenuEditor.vue'
import HelpDetailEditor from '@/components/help/HelpDetailEditor.vue'
import HelpInlineText from '@/components/help/HelpInlineText.vue'
import { getHelpTextHistory, saveHelpTextEdits, type HelpTextRevision } from '@/api/helpTexts'
import { DOCS_PAGE_GROUPS, applyHelpTextEdits, currentHelpText, docsPageIds, type DocsPageGroup } from '@/composables/useHelpTextEdits'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import { shippedHelpText } from '@/utils/helpTextOverlay'

defineOptions({ name: 'HelpDocsPageEditorView' })

type Field = 'title' | 'description' | 'body'
const FIELDS: Field[] = ['title', 'description', 'body']

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toast = useToastStore()

/** Neu angelegte, noch nicht gespeicherte Seiten. */
const drafts = ref<{ group: DocsPageGroup; id: string }[]>([])
const revision = ref(0) // nach dem Speichern Liste neu berechnen (Überlagerung ist nicht reaktiv auf Schlüsselebene)

const groups = computed(() => {
  void revision.value
  return DOCS_PAGE_GROUPS.map((id) => {
    const ids = [...docsPageIds(id), ...drafts.value.filter((d) => d.group === id && !docsPageIds(id).includes(d.id)).map((d) => d.id)]
    return {
      id,
      label: currentHelpText('detail', `groups.${id}`) || id,
      pages: ids.map((p) => ({ id: p, title: p === pageId.value && id === group.value ? values.title : currentHelpText('detail', `pages.${id}.${p}.title`) })),
    }
  })
})

const param = computed(() => String(route.params.page ?? ''))
const group = computed(() => param.value.split('-')[0] as DocsPageGroup)
const pageId = computed(() => param.value.split('-').slice(1).join('-'))
const isDraft = computed(() => drafts.value.some((d) => d.group === group.value && d.id === pageId.value))
const known = computed(() => {
  void revision.value
  return (DOCS_PAGE_GROUPS as readonly string[]).includes(group.value) && (isDraft.value || docsPageIds(group.value).includes(pageId.value))
})
const key = (field: Field) => `pages.${group.value}.${pageId.value}.${field}`

const values = reactive<Record<Field, string>>({ title: '', description: '', body: '' })
const saving = ref(false)
const historyOf = ref<{ field: Field; label: string; revisions: HelpTextRevision[] } | null>(null)

function load() {
  for (const f of FIELDS) values[f] = known.value ? currentHelpText('detail', key(f)) : ''
  historyOf.value = null
}
watch(param, load, { immediate: true })

// Ohne Seite in der URL: Startseite öffnen.
watch(
  param,
  (p) => {
    if (!p) void router.replace({ name: 'HelpDocsPageEditor', params: { ...route.params, page: 'start-index' } })
  },
  { immediate: true },
)

/** Seiten-Id aus dem Titel (camelCase, ohne Umlaute), wird zum Weblate-Schlüssel und zur Adresse auf docs.ematchef.ch. */
function idFromTitle(title: string, taken: string[]): string {
  const words = title
    .toLowerCase()
    .replace(/ä/g, 'ae')
    .replace(/ö/g, 'oe')
    .replace(/ü/g, 'ue')
    .replace(/ß/g, 'ss')
    .normalize('NFD')
    .replace(/[^a-z0-9]+/g, ' ')
    .trim()
    .split(' ')
    .filter(Boolean)
  const base = (words.map((w, i) => (i ? w[0]!.toUpperCase() + w.slice(1) : w)).join('') || 'seite').slice(0, 36)
  let id = base
  for (let n = 2; taken.includes(id); n++) id = `${base}${n}`
  return id
}

async function addPage(g: DocsPageGroup) {
  const title = window.prompt(t('help.editor.pages.addPrompt'))?.trim()
  if (!title) return
  const taken = [...(groups.value.find((x) => x.id === g)?.pages.map((p) => p.id) ?? []), ...drafts.value.map((d) => d.id)]
  const id = idFromTitle(title, taken)
  drafts.value.push({ group: g, id })
  await router.push({ name: 'HelpDocsPageEditor', params: { ...route.params, page: `${g}-${id}` } })
  values.title = title
}

async function openHistory(field: Field, label: string) {
  historyOf.value = { field, label, revisions: await getHelpTextHistory('detail', key(field)) }
}

async function persist(next: Record<Field, string>): Promise<boolean> {
  const changes = FIELDS.map((f) => ({ file: 'detail' as const, key: key(f), value: next[f].trim() }))
    .filter((c) => c.value !== currentHelpText('detail', c.key))
    .map((c) => ({ ...c, base: shippedHelpText('detail', c.key) }))
  if (!changes.length) {
    toast.success(t('help.editor.nothingChanged'))
    return false
  }
  saving.value = true
  try {
    applyHelpTextEdits((await saveHelpTextEdits(changes)).edits)
    revision.value++
    return true
  } catch (e: unknown) {
    const message = (e as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(message ?? t('help.editor.saveFailed'))
    return false
  } finally {
    saving.value = false
  }
}

async function save() {
  if (!values.title.trim()) {
    toast.error(t('help.editor.pages.titleRequired'))
    return
  }
  if (await persist(values)) {
    drafts.value = drafts.value.filter((d) => !(d.group === group.value && d.id === pageId.value))
    load()
    toast.success(t('help.editor.saved'))
  }
}

async function removePage() {
  if (!window.confirm(t('help.editor.pages.removeConfirm', { title: values.title || pageId.value }))) return
  const wasDraft = isDraft.value
  drafts.value = drafts.value.filter((d) => !(d.group === group.value && d.id === pageId.value))
  if (wasDraft || (await persist({ title: '', description: '', body: '' }))) {
    toast.success(t('help.editor.pages.removed'))
    await router.push({ name: 'HelpDocsPageEditor', params: { ...route.params, page: 'start-index' } })
  }
}

const kebab = (id: string) => id.replace(/[A-Z]/g, (c) => `-${c.toLowerCase()}`)
// Gleiche Adressen wie scripts/gen-help-docs.mjs (pagePath).
const docsHref = computed(() =>
  pageId.value === 'index' ? 'https://docs.ematchef.ch/de/' : `https://docs.ematchef.ch/de/${{ dev: 'entwicklung', project: 'projekt' }[group.value as string] ?? 'hilfe'}/${kebab(pageId.value)}`,
)

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' })
}

function preview(text: string): string {
  return text.length > 60 ? `${text.slice(0, 60)}…` : text || '–'
}
</script>

<style scoped>
.docs-editor__title {
  margin: 0 0 8px;
  font-size: 1.25rem;
}
.docs-editor__intro,
.docs-editor__notice,
.docs-editor__hint {
  margin: 0 0 16px;
  opacity: 0.8;
}
.docs-editor__layout {
  display: grid;
  grid-template-columns: 240px minmax(0, 1fr);
  gap: 24px;
  align-items: start;
}
@media (max-width: 900px) {
  .docs-editor__layout {
    grid-template-columns: 1fr;
  }
}
.docs-editor__nav {
  display: flex;
  flex-direction: column;
  gap: 16px;
  font-size: 0.9rem;
}
.docs-editor__group {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.docs-editor__page-link {
  color: inherit;
  text-decoration: none;
  opacity: 0.75;
}
.docs-editor__page-link.is-active {
  color: rgb(var(--v-theme-primary));
  opacity: 1;
  font-weight: 500;
}
.docs-editor__page {
  max-width: 820px;
}
.docs-editor__row {
  display: flex;
  align-items: flex-start;
  gap: 6px;
}
.docs-editor__row > :first-child {
  flex: 1;
}
.docs-editor__page-title {
  margin: 0 0 8px;
  font-size: 1.75rem;
  font-weight: 600;
}
.docs-editor__description {
  margin: 0 0 16px;
  opacity: 0.8;
}
.docs-editor__icon {
  flex: none;
  padding: 2px;
  border: 0;
  border-radius: 4px;
  background: none;
  opacity: 0.55;
  cursor: pointer;
}
.docs-editor__icon:hover {
  opacity: 1;
}
.docs-editor__link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0;
  border: 0;
  background: none;
  font-size: 0.85rem;
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
}
.docs-editor__link--inline {
  margin-left: 10px;
}
.docs-editor__link--danger {
  color: rgb(var(--v-theme-error));
}
.docs-editor__history {
  margin-top: 16px;
  padding: 12px 16px;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  font-size: 0.875rem;
}
.docs-editor__history ul {
  margin: 8px 0 0;
  padding-left: 18px;
}
.docs-editor__actions {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-top: 20px;
}
</style>
