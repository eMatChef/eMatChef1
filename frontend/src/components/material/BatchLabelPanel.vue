<template>
  <div class="batch-label">
    <p data-testid="batch-label-state">
      <strong>{{ t('namedLabels.origin') }}:</strong>
      <template v-if="origin === 'ordered' && order"> {{ orderText }}</template>
      <template v-else> {{ stuckText(origin) }}</template>
    </p>
    <p v-if="origin === 'ordered' && sticker?.stuck" class="muted">{{ t('batchLabel.until', { label: stuckText(sticker.stuck) }) }}</p>
    <template v-if="allowed">
      <ESelect :model-value="null" :items="settable" :label="t('namedLabels.setOrigin')" :disabled="busy" hide-details @update:model-value="(value: unknown) => setOrigin(value as LabelOrigin)" />
      <template v-if="cart?.products.length">
        <p v-if="order" class="note" role="note">{{ t('batchLabel.openOrder', { order: orderText }) }}</p>
        <p v-if="inCart" class="note" role="note">
          {{ t('batchLabel.inCart', { count: inCart }) }}
          <a :href="getShopCartUrl(departmentId)" target="_blank" rel="noopener">{{ t('shopCart.toCart') }}</a>
        </p>
        <LabelChoiceFields v-model="choice" :kind="kind" :products="cart.products" />
        <EButton variant="secondary" :loading="busy" @click="addOrder">{{ t('batchLabel.order') }}</EButton>
      </template>
    </template>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { addToLabelCart, getLabelCart, setLabelOrigin, type LabelCart, type LabelKind, type LabelOrigin } from '@/api/labelShop'
import type { BatchSticker } from '@/api/materials'
import { EButton, ESelect } from '@/components/form/base'
import LabelChoiceFields from '@/components/labels/LabelChoiceFields.vue'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { useToast } from '@/composables/useToast'
import { suggestedLabel } from '@/print/labelTemplates'
import { getShopCartUrl } from '@/utils/shopHost'

/** Etikett einer Charge im QR-Dialog: was klebt, Angabe ändern, beschriftet bestellen (gleicher Code). */
const props = defineProps<{ departmentId: string; batchId: string; kind: LabelKind; sticker?: BatchSticker | null }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const toast = useToast()
const { can } = useDepartmentPermissions()

const allowed = computed(() => can(DepartmentPermission.SUPPLIER_SHOP_USE, props.departmentId))
const cart = ref<LabelCart | null>(null)
const choice = ref({ product_id: '', copies: 1 })
const busy = ref(false)

const origin = computed(() => props.sticker?.origin ?? 'none')
const order = computed(() => props.sticker?.order ?? null)
const inCart = computed(() => cart.value?.items.filter((item) => item.entity_type === 'batch' && item.entity_id === props.batchId).reduce((sum, item) => sum + item.copies, 0) ?? 0)
const settable = computed(() => (['none', 'self', 'delivered'] as const).map((value) => ({ value, title: label(value) })))

const formatDate = (iso: string) => new Date(iso).toLocaleDateString('de-CH')
const label = (value: LabelOrigin) => (value === 'self' || value === 'delivered' ? t(`labelBadge.${value}`) : t(`namedLabels.origins.${value}`))
const stuckText = (value: LabelOrigin) => [label(value), value === props.sticker?.stuck && props.sticker.since ? formatDate(props.sticker.since) : ''].filter(Boolean).join(', ')
const orderText = computed(() => (order.value ? `${order.value.number}, ${t(`labelShop.status.${order.value.status}`)}, ${formatDate(order.value.created_at)}` : ''))

async function run(action: () => Promise<void>): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    await action()
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
  } finally {
    busy.value = false
  }
}

const entity = () => ({ entity_type: 'batch', entity_id: props.batchId })
const setOrigin = (value: LabelOrigin) => run(async () => {
  await setLabelOrigin(props.departmentId, [entity()], value)
  toast.success(t('namedLabels.originSaved'))
  emit('changed')
})
const addOrder = () => run(async () => {
  cart.value = await addToLabelCart(props.departmentId, [{ ...entity(), ...choice.value }])
  toast.success(t('namedLabels.added'))
})

onMounted(async () => {
  if (!allowed.value) return
  // Ohne Angebot bleibt nur die Anzeige; der Dialog funktioniert weiter.
  cart.value = await getLabelCart(props.departmentId).catch(() => null)
  choice.value = suggestedLabel(props.kind, cart.value?.products ?? [])
})
</script>

<style scoped>
.batch-label { display: grid; gap: 10px; width: 100%; text-align: left; }
.batch-label p { margin: 0; }
.muted { color: #6b7280; font-size: 14px; }
.note { padding: 8px 10px; border-radius: 8px; background: #fef3c7; color: #92400e; font-size: 14px; }
.note a { color: inherit; font-weight: 600; text-decoration: underline; }
</style>
