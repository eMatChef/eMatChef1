<template>
  <fieldset class="label-wish">
    <legend>{{ t('labelWish.title') }}</legend>
    <label v-for="option in options" :key="option" class="label-wish__option">
      <input type="radio" :name="name" :value="option" :checked="wish.kind === option" @change="set({ kind: option })" />
      <span>{{ t(`labelWish.${option}`) }}</span>
    </label>
    <LabelChoiceFields
      v-if="wish.kind === 'order' || wish.kind === 'both'"
      :model-value="wish"
      :kind="objectKind"
      :products="products"
      @update:model-value="set($event)"
    />
  </fieldset>
</template>

<script lang="ts">
import type { LabelKind, LabelProduct } from '@/api/labelShop'
import type { LabelChoice } from '@/print/labelTemplates'

/** `scan` = vorgedrucktes Etikett, `self` = Druckkorb, `order` = Etiketten-Warenkorb, `both` = Druckkorb und Warenkorb, gleicher Code */
export type LabelWishKind = 'scan' | 'self' | 'order' | 'both' | 'none'
export interface LabelWish extends LabelChoice {
  kind: LabelWishKind
  /** Von Hand gewählt: Vorschläge überschreiben das nicht mehr. */
  touched: boolean
}

export const emptyLabelWish = (): LabelWish => ({ kind: 'none', touched: false, product_id: '', copies: 1 })
const storageKey = (kind: LabelKind) => `ematchef.labelWish.${kind}`

/** Beim Speichern gemerkt und beim nächsten Material derselben Art vorgewählt. */
export function rememberLabelWish(objectKind: LabelKind, { kind, product_id, copies, second }: LabelWish): void {
  localStorage.setItem(storageKey(objectKind), JSON.stringify({ kind, product_id, copies, second: second ?? null }))
}

function remembered(objectKind: LabelKind): Partial<LabelWish> {
  try {
    return JSON.parse(localStorage.getItem(storageKey(objectKind)) || '{}') ?? {}
  } catch {
    return {}
  }
}
</script>

<script setup lang="ts">
import { computed, onMounted, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getLabelCart, MAX_NAMED_COPIES } from '@/api/labelShop'
import LabelChoiceFields from '@/components/labels/LabelChoiceFields.vue'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { suggestedLabel } from '@/print/labelTemplates'

/** «Welches Etikett?» beim Erfassen von Material. */
const props = defineProps<{
  departmentId: string
  objectKind: LabelKind
  /** Vorgedruckte Etiketten sind da oder eines ist gescannt */
  canScan: boolean
  scanned?: boolean
  food?: boolean
}>()
const wish = defineModel<LabelWish>({ required: true })
const { t } = useI18n()
const { can } = useDepartmentPermissions()
const name = useId()
const products = ref<LabelProduct[]>([])

const options = computed(() => (['scan', 'self', 'order', 'both', 'none'] as const).filter((option) => (
  (option !== 'scan' || (props.canScan && !props.food)) && (!['order', 'both'].includes(option) || products.value.length > 0)
)))

const set = (value: Partial<LabelWish>) => { wish.value = { ...wish.value, ...value, touched: true } }

function suggest(): void {
  if (wish.value.touched && options.value.includes(wish.value.kind)) return
  const last = remembered(props.objectKind)
  const base = suggestedLabel(props.objectKind, products.value)
  const known = products.value.some((product) => product.id === last.product_id)
  const validCopies = (value: unknown) => Number.isInteger(value) && (value as number) >= 1 && (value as number) <= MAX_NAMED_COPIES
  // Gemerktes von vor den Barcode-Etiketten kennt keine zweite Position: dann gilt der Vorschlag.
  const second = last.second === undefined
    ? base.second
    : last.second && validCopies(last.second.copies) && products.value.some((product) => product.id === last.second?.product_id) ? last.second : null
  const kind = props.food
    ? 'none'
    : props.scanned
      ? 'scan'
      : options.value.find((option) => option === last.kind) ?? (options.value.includes('scan') ? 'scan' : 'none')
  wish.value = {
    kind,
    touched: false,
    product_id: known ? String(last.product_id) : base.product_id,
    copies: known && validCopies(last.copies) ? last.copies! : base.copies,
    second: props.objectKind !== 'crate' ? null : known ? second : base.second,
  }
}

watch([options, () => props.objectKind, () => props.food, () => props.scanned], suggest, { immediate: true })
onMounted(async () => {
  if (can(DepartmentPermission.SUPPLIER_SHOP_USE, props.departmentId)) products.value = await getLabelCart(props.departmentId).then((cart) => cart.products, () => [])
})
</script>

<style scoped>
.label-wish { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 0 0 16px; padding: 10px 14px; border: 1px solid #e5e7eb; border-radius: 8px; }
.label-wish legend { padding: 0 4px; font-weight: 600; font-size: 14px; }
.label-wish__option { display: inline-flex; align-items: center; gap: 6px; min-height: 32px; cursor: pointer; }
.label-wish > :deep(.label-choice) { flex: 1 0 100%; }
</style>
