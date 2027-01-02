<template>
  <div class="label-choice">
    <ESelect
      :model-value="modelValue.product_id"
      :items="productItems"
      :label="t('namedLabels.template')"
      hide-details
      class="label-choice__template"
      @update:model-value="(id: unknown) => setProduct(String(id))"
    />
    <ESelect
      :model-value="modelValue.copies"
      :items="copyItems"
      :label="t('namedLabels.copies')"
      hide-details
      class="label-choice__copies"
      @update:model-value="(copies: unknown) => emit('update:modelValue', { ...modelValue, copies: Number(copies) })"
    />
    <template v-if="secondSuggestion || modelValue.second">
      <ECheckbox
        :model-value="!!modelValue.second"
        :label="t('namedLabels.crateBarcode')"
        hide-details
        class="label-choice__second"
        @update:model-value="emit('update:modelValue', { ...modelValue, second: $event === true ? secondSuggestion : null })"
      />
      <template v-if="modelValue.second">
        <ESelect
          :model-value="modelValue.second.product_id"
          :items="productItems.filter((item) => item.value !== modelValue.product_id)"
          :label="t('namedLabels.template')"
          hide-details
          class="label-choice__template"
          @update:model-value="(id: unknown) => setSecond({ product_id: String(id) })"
        />
        <ESelect
          :model-value="modelValue.second.copies"
          :items="plainCopyItems"
          :label="t('namedLabels.copies')"
          hide-details
          class="label-choice__copies"
          @update:model-value="(copies: unknown) => setSecond({ copies: Number(copies) })"
        />
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { MAX_NAMED_COPIES, type LabelKind, type LabelProduct } from '@/api/labelShop'
import { ECheckbox, ESelect } from '@/components/form/base'
import { CRATE_COPIES, crateBarcode, type LabelChoice, type LabelPosition } from '@/print/labelTemplates'

/** Vorlage und Anzahl; bei Kisten sagt die Anzahl, welche Seiten beklebt werden. */
const props = defineProps<{ modelValue: LabelChoice; kind: LabelKind; products: LabelProduct[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: LabelChoice] }>()
const { t } = useI18n()

const productItems = computed(() => props.products.map((product) => ({ value: product.id, title: `${product.name}, ${product.size.replace('x', ' × ')} mm` })))
const plainCopyItems = Array.from({ length: MAX_NAMED_COPIES }, (_, i) => ({ value: i + 1, title: String(i + 1) }))
/** Kisten: zusätzlich Barcode-Etiketten für die Seiten, mit demselben Code. */
const secondSuggestion = computed(() => (props.kind === 'crate' ? crateBarcode(props.products, props.modelValue.product_id) : undefined))

function setProduct(product_id: string): void {
  const second = props.modelValue.second
  // Zweimal dieselbe Vorlage wäre im Warenkorb nur eine Position.
  emit('update:modelValue', { ...props.modelValue, product_id, ...(second?.product_id === product_id && { second: null }) })
}
function setSecond(change: Partial<LabelPosition>): void {
  if (props.modelValue.second) emit('update:modelValue', { ...props.modelValue, second: { ...props.modelValue.second, ...change } })
}
const copyItems = computed(() => Array.from({ length: MAX_NAMED_COPIES }, (_, i) => i + 1).map((value) => {
  const side = props.kind === 'crate' ? CRATE_COPIES.find((item) => item.copies === value) : undefined
  return { value, title: side ? `${value}, ${t(`namedLabels.crate.${side.key}`)}` : String(value) }
}))
</script>

<style scoped>
.label-choice { display: flex; flex-wrap: wrap; gap: 8px; }
.label-choice__template { flex: 2 1 200px; }
.label-choice__copies { flex: 1 1 140px; }
.label-choice__second { flex: 1 0 100%; }
</style>
