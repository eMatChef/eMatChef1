<template>
  <template v-if="cart?.products.length">
    <EButton variant="primary" block @click="show">{{ t('batchLabel.order') }}</EButton>
    <EDialog v-model="open" :title="t('batchLabel.orderTitle')" :max-width="480">
      <ELoadingState v-if="!object" variant="inline" :message="t('common.loading')" />
      <div v-else class="order">
        <strong>{{ [object.title, object.line].filter(Boolean).join(' · ') }}</strong>
        <p v-if="order" class="note" role="note">{{ t('batchLabel.openOrder', { order: order.number }) }}</p>
        <p v-if="added" class="note note--ok" role="status">{{ t('namedLabels.added') }}</p>
        <p v-else-if="inCart" class="note" role="note">{{ t('batchLabel.inCart', { count: inCart }) }}</p>
        <LabelPreview v-for="template in templates" :key="template" :template="template" :label="object" />
        <template v-if="!added">
          <LabelChoiceFields v-model="choice" :kind="object.kind" :products="cart.products" />
          <p v-if="positions.length">{{ t('labelShop.price') }}: {{ t('batchLabel.price', { price: formatCents(price), shipping: formatCents(shipping) }) }}</p>
        </template>
      </div>
      <template #actions>
        <EButton variant="secondary" @click="open = false">{{ t('common.close') }}</EButton>
        <EButton v-if="object && !added" variant="primary" :loading="busy" @click="add">{{ t('namedLabels.addToCart') }}</EButton>
        <EButton v-if="added || inCart" :variant="added ? 'primary' : 'secondary'" :href="getShopCartUrl(departmentId)" target="_blank" rel="noopener">{{ t('shopCart.toCart') }}</EButton>
      </template>
    </EDialog>
  </template>
  <p v-if="latest" class="line">
    <a v-if="allowed" :href="getShopOrderUrl(departmentId, latest.id)" target="_blank" rel="noopener">{{ latestText }}</a>
    <template v-else>{{ latestText }}</template>
    <template v-if="sticker!.orders > 1"> {{ t('batchLabel.moreOrders', { count: sticker!.orders - 1 }) }}</template>
  </p>
  <p v-if="inCart" class="line"><a :href="getShopCartUrl(departmentId)" target="_blank" rel="noopener">{{ t('batchLabel.cartLine', inCart) }}</a></p>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { addToLabelCart, formatCents, getLabelCart, getLabelObjects, pieceCents, type LabelCart, type LabelObject } from '@/api/labelShop'
import type { BatchSticker } from '@/api/materials'
import { EButton, EDialog } from '@/components/form/base'
import LabelChoiceFields from '@/components/labels/LabelChoiceFields.vue'
import LabelPreview from '@/components/labels/LabelPreview.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { useToast } from '@/composables/useToast'
import { choiceKind, choicePositions, suggestedLabel, type LabelChoice } from '@/print/labelTemplates'
import { getShopOrderUrl, getShopCartUrl } from '@/utils/shopHost'

/** Knopf im QR-Dialog und eigenes Fenster: beschriftete Etiketten einer Charge in den Warenkorb legen (gleicher Code). */
const props = defineProps<{ departmentId: string; batchId: string; sticker?: BatchSticker | null }>()
const { t } = useI18n()
const toast = useToast()
const { can } = useDepartmentPermissions()

const allowed = computed(() => can(DepartmentPermission.SUPPLIER_SHOP_USE, props.departmentId))
const order = computed(() => props.sticker?.order)
const latest = computed(() => props.sticker?.latest)
const latestText = computed(() => {
  if (!latest.value) return ''
  const { status, created_at, labels } = latest.value
  return [t(status === 'received' ? 'batchLabel.lastOrdered' : 'labelShop.orderedAt', { date: new Date(created_at).toLocaleDateString('de-CH') }), t('batchLabel.labels', labels), t(`labelShop.status.${status}`)].join(' · ')
})
const cart = ref<LabelCart | null>(null)
const object = ref<LabelObject | null>(null)
const choice = ref<LabelChoice>({ product_id: '', copies: 1 })
const [open, added, busy] = [ref(false), ref(false), ref(false)]
const positions = computed(() => choicePositions(choice.value).flatMap(({ product_id, copies }) => {
  const product = cart.value?.products.find((item) => item.id === product_id)
  return product ? [{ product, copies }] : []
}))
const templates = computed(() => positions.value.flatMap(({ product }) => product.template ?? []))
const price = computed(() => positions.value.reduce((sum, { product, copies }) => sum + pieceCents(product, copies), 0))
const shipping = computed(() => Math.max(0, ...positions.value.map(({ product }) => product.shipping_cents)))
const inCart = computed(() => cart.value?.items.filter((item) => item.entity_type === 'batch' && item.entity_id === props.batchId).reduce((sum, item) => sum + item.copies, 0) ?? 0)
const fail = (e: unknown) => toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))

async function show(): Promise<void> {
  added.value = false
  object.value = null
  open.value = true
  try {
    const found = (await getLabelObjects(props.departmentId)).find((item) => item.entity_type === 'batch' && item.entity_id === props.batchId)
    if (!found) throw new Error('Ohne Etikett')
    choice.value = suggestedLabel(choiceKind(found), cart.value?.products ?? [])
    object.value = found
  } catch (e) {
    fail(e)
    open.value = false
  }
}

async function add(): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    cart.value = await addToLabelCart(props.departmentId, choicePositions(choice.value).map((position) => ({ entity_type: 'batch', entity_id: props.batchId, ...position })))
    added.value = true
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  // Ohne Recht oder Angebot gibt es den Knopf nicht; der Dialog funktioniert weiter.
  if (allowed.value) cart.value = await getLabelCart(props.departmentId).catch(() => null)
})
</script>

<style scoped>
.line { margin: -4px 0 0; text-align: center; font-size: 13px; color: #4b5563; }
.line a { color: #047857; text-decoration: underline; }
.order { display: grid; gap: 12px; }
.order p { margin: 0; }
.note { padding: 8px 10px; border-radius: 8px; background: #fef3c7; color: #92400e; font-size: 14px; }
.note--ok { background: #dcfce7; color: #166534; }
</style>
