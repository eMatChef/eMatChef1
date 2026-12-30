<template>
  <p v-if="!cart.items.length" class="muted">{{ t('namedLabels.cartEmpty') }}</p>
  <div v-else class="label-cart">
    <ul class="items">
      <li v-for="item in cart.items.slice(0, shown)" :key="item.id" class="item">
        <button type="button" class="item__text" :aria-expanded="openId === item.id" @click="openId = openId === item.id ? '' : item.id">
          <strong>{{ item.title }}</strong>
          <span class="muted">{{ [item.detail, productOf(item)?.name, t('namedLabels.preview')].filter(Boolean).join(' · ') }}</span>
        </button>
        <ESelect :model-value="item.copies" :items="copyItems" :label="t('namedLabels.copies')" :disabled="busy" hide-details class="item__copies" @update:model-value="(copies: unknown) => change(item, Number(copies))" />
        <EButton variant="secondary" size="small" :disabled="busy" :aria-label="t('namedLabels.remove', { name: item.title })" @click="remove([item.id])">
          <v-icon icon="mdi-close" size="18" />
        </EButton>
        <LabelPreview v-if="openId === item.id && productOf(item)?.template" :template="productOf(item)!.template!" :label="item" class="item__preview" />
      </li>
    </ul>
    <div class="actions">
      <EButton v-if="cart.items.length > shown" variant="secondary" size="small" @click="shown += PAGE">{{ t('namedLabels.more', { count: cart.items.length - shown }) }}</EButton>
      <EButton variant="secondary" size="small" :disabled="busy" @click="clear">{{ t('namedLabels.clear') }}</EButton>
    </div>
    <ETextarea v-model="address" :label="t('labelShop.address')" rows="4" maxlength="500" hide-details />
    <p><strong>{{ t('namedLabels.sum', { labels: cart.labels, codes: cart.codes }) }}</strong></p>
    <dl class="total">
      <dt>{{ t('labelShop.price') }}</dt><dd>{{ formatCents(cart.price_cents) }}</dd>
      <dt>{{ t('labelShop.shipping') }}</dt><dd>{{ formatCents(cart.shipping_cents) }}</dd>
      <dt><strong>{{ t('labelShop.total') }}</strong></dt><dd><strong>{{ formatCents(total) }}</strong></dd>
    </dl>
    <p class="muted">{{ t('labelShop.paymentNote') }} {{ t('namedLabels.frozen') }}</p>
    <p v-if="cart.labels > MAX_NAMED_LABELS" class="warning" role="alert">{{ t('namedLabels.tooMany', { max: MAX_NAMED_LABELS }) }}</p>
    <EButton variant="primary" :loading="busy" :disabled="!address.trim() || cart.labels > MAX_NAMED_LABELS" @click="order">{{ t('labelShop.orderSubmit') }}</EButton>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  addToLabelCart,
  formatCents,
  getLabelCart,
  MAX_NAMED_COPIES,
  MAX_NAMED_LABELS,
  orderLabelCart,
  removeFromLabelCart,
  type LabelCart,
  type LabelCartItem,
} from '@/api/labelShop'
import { EButton, ESelect, ETextarea } from '@/components/form/base'
import LabelPreview from '@/components/labels/LabelPreview.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'

/** Etiketten-Warenkorb des Departments: Vorschau, Anzahl, Preis und Bestellung. */
const props = defineProps<{ departmentId: string }>()
const emit = defineEmits<{ ordered: [] }>()
const cart = defineModel<LabelCart>('cart', { required: true })
const { t } = useI18n()
const toast = useToast()
const { confirm } = useConfirm()

const PAGE = 50
const shown = ref(PAGE)
const openId = ref('')
const busy = ref(false)
const address = ref(cart.value.address)
const total = computed(() => cart.value.price_cents + cart.value.shipping_cents)
const copyItems = Array.from({ length: MAX_NAMED_COPIES }, (_, i) => ({ value: i + 1, title: String(i + 1) }))
const productOf = (item: LabelCartItem) => cart.value.products.find((product) => product.id === item.product_id)

async function run(action: () => Promise<void>): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    await action()
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
    // Preis oder Inhalt haben sich vielleicht geändert: den aktuellen Stand zeigen.
    cart.value = await getLabelCart(props.departmentId).catch(() => cart.value)
  } finally {
    busy.value = false
  }
}

const change = (item: LabelCartItem, copies: number) => run(async () => {
  cart.value = await addToLabelCart(props.departmentId, [{ entity_type: item.entity_type, entity_id: item.entity_id, product_id: item.product_id, copies }])
})
const remove = (ids?: string[]) => run(async () => { cart.value = await removeFromLabelCart(props.departmentId, ids) })

async function clear(): Promise<void> {
  if (await confirm({ title: t('namedLabels.clear'), message: t('namedLabels.clearText'), confirmText: t('namedLabels.clear'), variant: 'warning' })) await remove()
}

const order = () => run(async () => {
  await orderLabelCart(props.departmentId, { address: address.value, total_cents: total.value })
  toast.success(t('labelShop.orderDone'))
  emit('ordered')
})
</script>

<style scoped>
.label-cart { display: grid; gap: 12px; }
.label-cart p { margin: 0; }
.muted { margin: 0; color: #6b7280; }
.warning { color: #92400e; font-weight: 600; }
.items { list-style: none; margin: 0; padding: 0; }
.item { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 8px 0; border-top: 1px solid #e5e7eb; }
.item__text { flex: 1 1 200px; display: flex; flex-direction: column; min-width: 0; padding: 4px; border: 0; background: none; color: inherit; font: inherit; text-align: left; overflow-wrap: anywhere; cursor: pointer; }
.item__text .muted { font-size: 13px; }
.item__copies { flex: 0 0 110px; }
.item__preview { flex: 1 0 100%; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; }
.total { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; margin: 0; max-width: 360px; }
.total dd { margin: 0; text-align: right; }
</style>
