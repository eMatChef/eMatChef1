<template>
  <div class="label-choice">
    <ESelect
      :model-value="modelValue.product_id"
      :items="productItems"
      :label="t('namedLabels.template')"
      hide-details
      class="label-choice__template"
      @update:model-value="(id: unknown) => emit('update:modelValue', { ...modelValue, product_id: String(id) })"
    />
    <ESelect
      :model-value="modelValue.copies"
      :items="copyItems"
      :label="t('namedLabels.copies')"
      hide-details
      class="label-choice__copies"
      @update:model-value="(copies: unknown) => emit('update:modelValue', { ...modelValue, copies: Number(copies) })"
    />
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { MAX_NAMED_COPIES, type LabelKind, type LabelProduct } from '@/api/labelShop'
import { ESelect } from '@/components/form/base'
import { CRATE_COPIES, type LabelChoice } from '@/print/labelTemplates'

/** Vorlage und Anzahl; bei Kisten sagt die Anzahl, welche Seiten beklebt werden. */
const props = defineProps<{ modelValue: LabelChoice; kind: LabelKind; products: LabelProduct[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: LabelChoice] }>()
const { t } = useI18n()

const productItems = computed(() => props.products.map((product) => ({ value: product.id, title: `${product.name}, ${product.size.replace('x', ' × ')} mm` })))
const copyItems = computed(() => Array.from({ length: MAX_NAMED_COPIES }, (_, i) => i + 1).map((value) => {
  const side = props.kind === 'crate' ? CRATE_COPIES.find((item) => item.copies === value) : undefined
  return { value, title: side ? `${value}, ${t(`namedLabels.crate.${side.key}`)}` : String(value) }
}))
</script>

<style scoped>
.label-choice { display: flex; flex-wrap: wrap; gap: 8px; }
.label-choice__template { flex: 2 1 200px; }
.label-choice__copies { flex: 1 1 140px; }
</style>
