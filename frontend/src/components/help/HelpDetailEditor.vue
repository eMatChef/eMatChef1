<template>
  <!-- Ausführliche Hilfe so bearbeiten, wie sie auf docs.ematchef.ch erscheint; gespeichert wird Markdown (Weblate, Docs). -->
  <div v-if="editor" class="help-detail">
    <div class="help-detail__toolbar" role="toolbar" :aria-label="t('tiptap.toolbarAria')">
      <button
        v-for="b in buttons"
        :key="b.label"
        type="button"
        :class="{ 'is-active': b.active() }"
        :title="b.title"
        @click="b.run()"
      >
        {{ b.label }}
      </button>
    </div>
    <EditorContent :editor="editor" class="help-detail__page" />
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EditorContent, useEditor } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import { Markdown } from '@tiptap/markdown'
import Placeholder from '@tiptap/extension-placeholder'

defineOptions({ name: 'HelpDetailEditor' })

const props = defineProps<{ modelValue: string; placeholder?: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const { t } = useI18n()

const editor = useEditor({
  content: props.modelValue,
  contentType: 'markdown',
  extensions: [
    // Nur was Markdown abbilden kann (kein Unterstreichen, keine Schriftgrösse, keine Bilder).
    StarterKit.configure({ heading: { levels: [2, 3] }, underline: false, link: { openOnClick: false } }),
    Markdown,
    Placeholder.configure({ placeholder: props.placeholder ?? '' }),
  ],
  onUpdate: ({ editor: ed }) => emit('update:modelValue', ed.getMarkdown()),
})

watch(
  () => props.modelValue,
  (md) => {
    const ed = editor.value
    if (ed && md !== ed.getMarkdown()) ed.commands.setContent(md, { contentType: 'markdown', emitUpdate: false })
  },
)

onBeforeUnmount(() => editor.value?.destroy())

function setLink() {
  const ed = editor.value
  if (!ed) return
  const url = window.prompt(t('tiptap.linkPrompt'), ed.getAttributes('link').href || t('tiptap.linkDefault'))
  if (url === null) return
  if (url === '') ed.chain().focus().extendMarkRange('link').unsetLink().run()
  else ed.chain().focus().extendMarkRange('link').setLink({ href: url }).run()
}

const chain = () => editor.value!.chain().focus()
const is = (name: string, attrs?: Record<string, unknown>) => editor.value?.isActive(name, attrs) ?? false
const buttons = [
  { label: 'H2', title: t('tiptap.heading2'), active: () => is('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
  { label: 'H3', title: t('tiptap.heading3'), active: () => is('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
  { label: 'B', title: t('tiptap.bold'), active: () => is('bold'), run: () => chain().toggleBold().run() },
  { label: 'I', title: t('tiptap.italic'), active: () => is('italic'), run: () => chain().toggleItalic().run() },
  { label: '•', title: t('tiptap.bulletList'), active: () => is('bulletList'), run: () => chain().toggleBulletList().run() },
  { label: '1.', title: t('tiptap.orderedList'), active: () => is('orderedList'), run: () => chain().toggleOrderedList().run() },
  { label: t('tiptap.link'), title: t('tiptap.link'), active: () => is('link'), run: setLink },
  { label: '↶', title: t('tiptap.undo'), active: () => false, run: () => chain().undo().run() },
  { label: '↷', title: t('tiptap.redo'), active: () => false, run: () => chain().redo().run() },
]
</script>

<style scoped>
.help-detail {
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  overflow: hidden;
  background: #fff;
}
.help-detail__toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 8px 10px;
  border-bottom: 1px solid #e2e8f0;
  background: #f8fafc;
}
.help-detail__toolbar button {
  min-width: 1.9rem;
  height: 1.9rem;
  padding: 0 6px;
  border: 1px solid transparent;
  border-radius: 6px;
  font-size: 0.8rem;
  font-weight: 600;
  color: #334155;
}
.help-detail__toolbar button:hover {
  background: #e2e8f0;
}
.help-detail__toolbar button.is-active {
  background: #d1fae5;
  border-color: #6ee7b7;
  color: #065f46;
}
/* Annähernd wie eine Seite auf docs.ematchef.ch (VitePress). */
.help-detail__page :deep(.tiptap) {
  min-height: 14rem;
  padding: 16px 24px;
  outline: none;
  font-size: 16px;
  line-height: 1.75;
  color: #3c3c43;
}
.help-detail__page :deep(.tiptap h2) {
  margin: 32px 0 12px;
  padding-top: 20px;
  border-top: 1px solid #e2e2e3;
  font-size: 22px;
  font-weight: 600;
  color: #213547;
}
.help-detail__page :deep(.tiptap h2:first-child) {
  margin-top: 0;
  padding-top: 0;
  border-top: 0;
}
.help-detail__page :deep(.tiptap h3) {
  margin: 24px 0 8px;
  font-size: 19px;
  font-weight: 600;
  color: #213547;
}
.help-detail__page :deep(.tiptap p),
.help-detail__page :deep(.tiptap ul),
.help-detail__page :deep(.tiptap ol) {
  margin: 0 0 16px;
}
.help-detail__page :deep(.tiptap ul),
.help-detail__page :deep(.tiptap ol) {
  padding-left: 1.25rem;
}
.help-detail__page :deep(.tiptap a) {
  color: #3451b2;
  text-decoration: underline;
}
.help-detail__page :deep(.tiptap p.is-editor-empty:first-child::before) {
  content: attr(data-placeholder);
  float: left;
  height: 0;
  color: #94a3b8;
  pointer-events: none;
}
</style>
