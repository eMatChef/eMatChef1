<template>
  <div class="label-cart">
    <ul class="items">
      <li v-for="item in cart.items.slice(0, shown)" :key="item.id" class="item">
        <button type="button" class="item__text" :aria-expanded="openId === item.id" @click="openId = openId === item.id ? '' : item.id">
          <strong>{{ item.title }}</strong>
          <span class="muted">{{ [item.detail, productOf(item)?.name, t('namedLabels.preview')].filter(Boolean).join(' · ') }}</span>
        </button>
        <ESelect :model-value="item.copies" :items="copyItems" :label="t('namedLabels.copies')" :disabled="busy || !cart.enabled" hide-details class="item__copies" @update:model-value="(copies: unknown) => change(item, Number(copies))" />
        <EButton variant="secondary" size="small" :disabled="busy" :aria-label="t('namedLabels.remove', { name: item.title })" @click="remove([item.id])">
          <v-icon icon="mdi-close" size="18" />
        </EButton>
        <LabelPreview v-if="openId === item.id && productOf(item)?.template" :template="productOf(item)!.template!" :label="item" class="item__preview" />
      </li>
      <li v-for="blank in cart.blanks" :key="blank.id" class="item">
        <div class="item__text">
          <strong>{{ blank.name || t('shopCart.unknown') }}</strong>
          <span v-if="blank.price_cents !== null" class="muted">{{ [t('namedLabels.tabs.blank'), t('labelShop.quantityOption', { quantity: blank.quantity, price: formatCents(blank.price_cents) }), blank.copies > 1 ? t('labelShop.copiesMany', { copies: blank.copies }) : ''].filter(Boolean).join(' · ') }}</span>
          <span v-else class="warning">{{ t('shopCart.problem.gone') }}</span>
        </div>
        <ESelect v-if="blank.price_cents !== null" :model-value="blank.quantity" :items="quantityItems(blank)" :label="t('labelShop.quantity')" :disabled="busy || !cart.enabled" hide-details class="item__copies" @update:model-value="(quantity: unknown) => changeBlank(blank, Number(quantity))" />
        <EButton variant="secondary" size="small" :disabled="busy" :aria-label="t('namedLabels.remove', { name: blank.name || t('shopCart.unknown') })" @click="run(() => removeFromShopCart(departmentId, [blank.id]))">
          <v-icon icon="mdi-close" size="18" />
        </EButton>
      </li>
    </ul>
    <div v-if="cart.items.length" class="actions">
      <EButton v-if="cart.items.length > shown" variant="secondary" size="small" @click="shown += PAGE">{{ t('namedLabels.more', { count: cart.items.length - shown }) }}</EButton>
      <EButton variant="secondary" size="small" :disabled="busy" @click="clear">{{ t('namedLabels.clear') }}</EButton>
    </div>
    <p v-if="cart.items.length"><strong>{{ t('namedLabels.sum', { labels: cart.labels, codes: cart.codes }) }}</strong> <span class="muted">{{ t('namedLabels.frozen') }}</span></p>
    <p v-if="cart.labels > MAX_NAMED_LABELS" class="warning" role="alert">{{ t('namedLabels.tooMany', { max: MAX_NAMED_LABELS }) }}</p>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  addToLabelCart,
  formatCents,
  MAX_NAMED_COPIES,
  MAX_NAMED_LABELS,
  removeFromLabelCart,
  type LabelCart,
  type LabelCartBlank,
  type LabelCartItem,
} from '@/api/labelShop'
import { putShopCart, removeFromShopCart } from '@/api/shopCart'
import { EButton, ESelect } from '@/components/form/base'
import LabelPreview from '@/components/labels/LabelPreview.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'

/** Etiketten im Warenkorb des Departments, mit Namen (Vorschau, Anzahl) und vorgedruckt; Preis und Absenden stehen im Checkout. */
const props = defineProps<{ departmentId: string; cart: LabelCart }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const toast = useToast()
const { confirm } = useConfirm()

const PAGE = 50
const shown = ref(PAGE)
const openId = ref('')
const busy = ref(false)
const copyItems = Array.from({ length: MAX_NAMED_COPIES }, (_, i) => ({ value: i + 1, title: String(i + 1) }))
const productOf = (item: LabelCartItem) => props.cart.products.find((product) => product.id === item.product_id)

const quantityItems = (blank: LabelCartBlank) => blank.prices.filter((price) => price.quantity % blank.copies === 0).map((price) => ({ value: price.quantity, title: String(price.quantity) }))

/** Danach lädt die Seite den ganzen Warenkorb neu, auch nach einem Fehler: Preis oder Inhalt haben sich vielleicht geändert. */
async function run(action: () => Promise<unknown>): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    await action()
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
  } finally {
    busy.value = false
    emit('changed')
  }
}

const change = (item: LabelCartItem, copies: number) => run(() => addToLabelCart(props.departmentId, [{ entity_type: item.entity_type, entity_id: item.entity_id, product_id: item.product_id, copies }]))
const changeBlank = (blank: LabelCartBlank, quantity: number) => run(() => putShopCart(props.departmentId, [{ kind: 'label', ref_id: blank.product_id, quantity, copies: blank.copies }]))
const remove = (ids?: string[]) => run(() => removeFromLabelCart(props.departmentId, ids))

async function clear(): Promise<void> {
  if (await confirm({ title: t('namedLabels.clear'), message: t('namedLabels.clearText'), confirmText: t('namedLabels.clear'), variant: 'warning' })) await remove()
}
</script>

<style scoped>
.label-cart { display: grid; gap: 12px; }
.label-cart p { margin: 0; }
.muted { margin: 0; color: #6b7280; }
.warning { color: #92400e; font-weight: 600; }
.items { list-style: none; margin: 0; padding: 0; }
.item { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 8px 0; border-top: 1px solid #e5e7eb; }
.item__text { flex: 1 1 200px; display: flex; flex-direction: column; min-width: 0; padding: 4px; border: 0; background: none; color: inherit; font: inherit; text-align: left; overflow-wrap: anywhere; }
button.item__text { cursor: pointer; }
.item__text .muted { font-size: 13px; }
.item__copies { flex: 0 0 110px; }
.item__preview { flex: 1 0 100%; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
