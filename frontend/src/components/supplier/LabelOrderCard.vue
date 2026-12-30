<template>
  <article class="label-order" :data-testid="`label-order-${order.id}`">
    <header>
      <div><strong>{{ order.product_name }}</strong> · {{ order.number }} <span class="status">{{ t(`labelShop.status.${order.status}`) }}</span></div>
      <span class="muted">{{ t('labelShop.orderedAt', { date: new Date(order.created_at).toLocaleDateString(locale) }) }}</span>
    </header>
    <p>
      {{ amountText }} · <strong>{{ formatCents(order.price_cents + order.shipping_cents) }}</strong>
      <span v-if="order.status !== 'cancelled'" class="muted"> · {{ t(order.paid_at ? 'labelShop.paid' : 'labelShop.unpaid') }}</span>
    </p>
    <LabelOrderCodes :order="order" :department-id="departmentId" />
    <details>
      <summary>{{ t('labelShop.history') }}</summary>
      <LabelOrderHistory :order="order" />
    </details>
    <slot />
  </article>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatCents, type LabelOrder } from '@/api/labelShop'
import LabelOrderCodes from '@/components/supplier/LabelOrderCodes.vue'
import LabelOrderHistory from '@/components/supplier/LabelOrderHistory.vue'

/** Eine Etikettenbestellung des Departments; Knöpfe kommen im Slot. */
const props = defineProps<{ order: LabelOrder; departmentId: string }>()
const { t, locale } = useI18n()
const amountText = computed(() => t(props.order.named ? 'namedLabels.sum' : props.order.copies > 1 ? 'labelShop.amountCopies' : 'labelShop.amount', { labels: props.order.quantity, copies: props.order.copies, codes: props.order.codes }))
</script>

<style scoped>
.label-order { display: grid; gap: 12px; padding: 16px; margin-bottom: 16px; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; }
.label-order > * { min-width: 0; margin: 0; }
.label-order header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; }
.label-order summary { cursor: pointer; }
.status { margin-left: 8px; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-size: 0.75rem; font-weight: 600; white-space: nowrap; }
.muted { color: #64748b; font-size: 0.88rem; }
</style>
