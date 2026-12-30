<template>
  <article class="order" :data-testid="`supplier-order-${order.id}`">
    <header class="order__head">
      <div>
        <strong>{{ title }}</strong> · {{ order.number }}
        <span class="order__status" :class="`order__status--${order.status}`">{{ t(`supplierOrders.status.${order.status}`) }}</span>
      </div>
      <span class="muted">{{ t('supplierOrders.sentAt', { date: d(order.created_at) }) }}</span>
    </header>
    <ul class="order__lines">
      <li v-for="line in order.lines" :key="line.catalog_item_id">
        <span class="order__name">{{ line.quantity }} × {{ line.name }}<span v-if="line.sku" class="muted"> · {{ line.sku }}</span></span>
        <span>
          <s v-if="line.price_cents !== line.asked_cents && line.asked_cents !== null" class="muted">{{ t('supplierOrders.asked', { price: formatCents(line.asked_cents) }) }}</s>
          {{ line.price_cents === null ? t('shopCart.priceOpen') : t('shopCart.each', { price: formatCents(line.price_cents) }) }}
        </span>
      </li>
      <li v-if="order.shipping_cents"><span class="order__name">{{ t('supplierOrders.shipping') }}</span><span>{{ formatCents(order.shipping_cents) }}</span></li>
      <li><strong class="order__name">{{ t('supplierOrders.total') }}</strong><strong>{{ formatCents(order.total_cents) }}</strong></li>
    </ul>
    <p v-if="showContact" class="order__text"><strong>{{ t('supplierOrders.contact') }}</strong><br>{{ [order.contact.name, order.contact.email, order.contact.phone, order.contact.address].join('\n') }}</p>
    <p v-if="order.note" class="order__text"><strong>{{ t('supplierOrders.note') }}</strong><br>{{ order.note }}</p>
    <p v-if="order.reply" class="order__text"><strong>{{ t('supplierOrders.reply') }}</strong><br>{{ order.reply }}</p>
    <slot />
  </article>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { formatCents } from '@/api/labelShop'
import type { SupplierOrder } from '@/api/supplierOrders'

/** Eine Bestellanfrage, gleich dargestellt für Department und Firma; Knöpfe kommen im Slot. */
defineProps<{ order: SupplierOrder; title: string; showContact?: boolean }>()
const { t, locale } = useI18n()
const d = (iso: string) => new Date(iso).toLocaleDateString(locale.value)
</script>

<style scoped>
.order { display: grid; gap: 12px; padding: 16px; margin-bottom: 16px; border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; }
.order > * { min-width: 0; margin: 0; }
.order__head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; }
.order__status { margin-left: 8px; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-size: 0.75rem; font-weight: 600; white-space: nowrap; }
.order__status--offered { background: #fef3c7; color: #92400e; }
.order__status--confirmed { background: #dcfce7; color: #166534; }
.order__status--declined, .order__status--cancelled { background: #f1f5f9; color: #475569; }
.order__lines { list-style: none; padding: 0; }
.order__lines li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 6px 0; border-top: 1px solid #f1f5f9; }
.order__name { min-width: 0; overflow-wrap: anywhere; }
.order__text { white-space: pre-line; overflow-wrap: anywhere; }
.muted { color: #64748b; font-size: 0.88rem; }
</style>
