<template>
  <!-- Menü (Sidebar) von docs.ematchef.ch: Reihenfolge der Gruppen und Seiten, eingeklappte Gruppen. Nur Superadmin. -->
  <details class="docs-menu">
    <summary>{{ t('help.editor.menu.title') }}</summary>
    <p class="docs-menu__hint">{{ t('help.editor.menu.hint') }}</p>
    <ol class="docs-menu__groups">
      <li v-for="(g, gi) in order" :key="g" class="docs-menu__group">
        <div class="docs-menu__row">
          <strong>{{ groupLabel(g) }}</strong>
          <label class="docs-menu__collapsed">
            <input v-model="collapsed" type="checkbox" :value="g" />
            {{ t('help.editor.menu.collapsed') }}
          </label>
          <button type="button" :disabled="gi === 0" :aria-label="t('help.editor.menu.up')" @click="move(order, gi, -1)">↑</button>
          <button type="button" :disabled="gi === order.length - 1" :aria-label="t('help.editor.menu.down')" @click="move(order, gi, 1)">↓</button>
        </div>
        <ol class="docs-menu__pages">
          <li v-for="(p, pi) in pages[g]" :key="p" class="docs-menu__row">
            <span>{{ pageLabel(g, p) }}</span>
            <button type="button" :disabled="pi === 0" :aria-label="t('help.editor.menu.up')" @click="move(pages[g]!, pi, -1)">↑</button>
            <button type="button" :disabled="pi === pages[g]!.length - 1" :aria-label="t('help.editor.menu.down')" @click="move(pages[g]!, pi, 1)">↓</button>
          </li>
        </ol>
      </li>
    </ol>
    <EButton :loading="saving" @click="save">{{ t('help.editor.menu.save') }}</EButton>
  </details>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton } from '@/components/form/base'
import { saveHelpTextEdits } from '@/api/helpTexts'
import { DOCS_PAGE_GROUPS, applyHelpTextEdits, currentHelpText, docsPageIds, type DocsPageGroup } from '@/composables/useHelpTextEdits'
import { GA_HELP_TOPICS } from '@/config/gaHelp'
import { DEPARTMENT_HELP_TOPICS } from '@/config/helpPages'
import { useToastStore } from '@/stores/toast'
import { shippedHelpText } from '@/utils/helpTextOverlay'

defineOptions({ name: 'DocsMenuEditor' })

type MenuGroup = DocsPageGroup | 'department' | 'grossanlass'

const { t } = useI18n()
const toast = useToastStore()
const saving = ref(false)

const list = (key: string) => currentHelpText('menu', key).split(',').filter(Boolean)
/** Gespeicherte Reihenfolge zuerst, nicht genannte Ids danach (wie scripts/gen-help-docs.mjs). */
const ordered = <T extends string>(ids: readonly T[], key: string): T[] => {
  const want = list(key).filter((id): id is T => ids.includes(id as T))
  return [...want, ...ids.filter((id) => !want.includes(id))]
}
const pageIds = (g: MenuGroup): string[] =>
  g === 'department' ? [...DEPARTMENT_HELP_TOPICS] : g === 'grossanlass' ? GA_HELP_TOPICS.map((x) => x.id) : docsPageIds(g)

const ALL: MenuGroup[] = ['department', 'grossanlass', ...DOCS_PAGE_GROUPS]
const order = ref<MenuGroup[]>(ordered(ALL, 'groups'))
const collapsed = ref<string[]>(list('collapsed'))
const pages = reactive<Record<string, string[]>>(Object.fromEntries(ALL.map((g) => [g, ordered(pageIds(g), `pages.${g}`)])))

function groupLabel(g: MenuGroup): string {
  if (g === 'department') return currentHelpText('detail', 'ui.deptTitle')
  if (g === 'grossanlass') return currentHelpText('detail', 'ui.gaTitle')
  return currentHelpText('detail', `groups.${g}`) || g
}

function pageLabel(g: MenuGroup, id: string): string {
  if (g === 'department') return t(`help.quick.topics.${id}.title`)
  if (g === 'grossanlass') return t(`grossanlass.help.topics.${id}.title`)
  return currentHelpText('detail', `pages.${g}.${id}.title`) || id
}

function move<T>(items: T[], i: number, dir: -1 | 1) {
  const [item] = items.splice(i, 1)
  items.splice(i + dir, 0, item!)
}

async function save() {
  const wanted: Record<string, string> = {
    groups: order.value.join(','),
    collapsed: order.value.filter((g) => collapsed.value.includes(g)).join(','),
    ...Object.fromEntries(ALL.map((g) => [`pages.${g}`, pages[g]!.join(',')])),
  }
  const changes = Object.entries(wanted)
    .filter(([key, value]) => value !== currentHelpText('menu', key))
    .map(([key, value]) => ({ file: 'menu' as const, key, value, base: shippedHelpText('menu', key) }))
  if (!changes.length) {
    toast.success(t('help.editor.nothingChanged'))
    return
  }
  saving.value = true
  try {
    applyHelpTextEdits((await saveHelpTextEdits(changes)).edits)
    toast.success(t('help.editor.menu.saved'))
  } catch (e: unknown) {
    const message = (e as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(message ?? t('help.editor.saveFailed'))
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.docs-menu {
  margin: 0 0 20px;
  padding: 10px 16px;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
}
.docs-menu summary {
  font-weight: 600;
  cursor: pointer;
}
.docs-menu__hint {
  margin: 8px 0;
  opacity: 0.8;
  font-size: 0.875rem;
}
.docs-menu__groups,
.docs-menu__pages {
  margin: 0 0 12px;
  padding-left: 20px;
}
.docs-menu__pages {
  font-size: 0.875rem;
}
.docs-menu__row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.docs-menu__row > :first-child {
  flex: 1;
}
.docs-menu__row button {
  min-width: 1.6rem;
  border-radius: 4px;
}
.docs-menu__row button:hover:not(:disabled) {
  background: #e2e8f0;
}
.docs-menu__row button:disabled {
  opacity: 0.3;
}
.docs-menu__collapsed {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 0.85rem;
}
</style>
