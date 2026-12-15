<template>
  <!-- Text direkt an seiner Stelle bearbeiten (WYSIWYG): nur Klartext, eine Zeile wie in der Kurzhilfe. -->
  <component
    :is="tag"
    ref="el"
    class="help-inline"
    contenteditable="plaintext-only"
    role="textbox"
    :aria-label="label"
    :data-placeholder="label"
    @input="emit('update:modelValue', el?.textContent ?? '')"
    @keydown.enter.prevent
  />
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'

defineOptions({ name: 'HelpInlineText' })

const props = withDefaults(defineProps<{ modelValue: string; label: string; tag?: string }>(), { tag: 'span' })
const emit = defineEmits<{ 'update:modelValue': [value: string] }>()
const el = ref<HTMLElement | null>(null)

// Nur von aussen gesetzte Werte schreiben (z. B. Verlauf übernehmen), sonst springt der Cursor.
function sync(value: string) {
  if (el.value && el.value.textContent !== value) el.value.textContent = value
}
onMounted(() => sync(props.modelValue))
watch(() => props.modelValue, sync)
</script>

<style scoped>
.help-inline {
  border-radius: 4px;
  outline: 1px dashed transparent;
  outline-offset: 2px;
  cursor: text;
}
.help-inline:hover {
  outline-color: rgba(var(--v-theme-primary), 0.5);
}
.help-inline:focus {
  outline: 2px solid rgb(var(--v-theme-primary));
}
.help-inline:empty::before {
  content: attr(data-placeholder);
  opacity: 0.45;
}
</style>
