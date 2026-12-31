<template>
  <form class="answer" @submit.prevent="send">
    <ETextField v-for="(line, i) in order.lines" :key="line.catalog_item_id" v-model="prices[i]" type="number" min="0" step="0.05" :label="t('supplierOrders.unitPrice', { name: line.name })" hide-details="auto" />
    <ETextField v-model="shipping" type="number" min="0" step="0.05" :label="t('supplierOrders.shippingInput')" hide-details="auto" />
    <ETextarea v-model="reply" :label="t('supplierOrders.replyInput')" rows="2" maxlength="1000" hide-details="auto" />
    <p v-if="repriced" class="answer__hint">{{ t('supplierOrders.repricedHint') }}</p>
    <div class="answer__actions">
      <EButton type="submit" variant="primary" :disabled="busy || !valid">{{ t(repriced ? 'supplierOrders.offer' : 'supplierOrders.confirm') }}</EButton>
      <EButton variant="danger" :disabled="busy" @click="emit('decline', reply)">{{ t('supplierOrders.decline') }}</EButton>
    </div>
  </form>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { SupplierOrder } from '@/api/supplierOrders'
import { EButton, ETextarea, ETextField } from '@/components/form/base'

/** Antwort der Firma: Preis je Position, Lieferkosten, Bemerkung. Weicht etwas ab, entsteht ein Angebot statt einer Bestätigung. Danach ist der Preis fest. */
const props = defineProps<{ order: SupplierOrder; busy: boolean }>()
const emit = defineEmits<{ confirm: [answer: { prices: number[]; shipping_cents: number; reply: string }]; decline: [reply: string] }>()
const { t } = useI18n()

const francs = (cents: number | null) => (cents === null ? '' : (cents / 100).toFixed(2))
const prices = ref(props.order.lines.map((line) => francs(line.price_cents)))
const shipping = ref(francs(props.order.shipping_cents))
const reply = ref(props.order.reply ?? '')
const cents = (value: string) => (String(value ?? '').trim() === '' ? NaN : Math.round(Number(value) * 100))
const amounts = computed(() => prices.value.map(cents))
const valid = computed(() => [...amounts.value, cents(shipping.value)].every((amount) => amount >= 0))
const repriced = computed(() => cents(shipping.value) > 0 || amounts.value.some((amount, i) => amount !== props.order.lines[i].asked_cents))

function send(): void {
  if (valid.value) emit('confirm', { prices: amounts.value, shipping_cents: cents(shipping.value), reply: reply.value })
}
</script>

<style scoped>
.answer { display: grid; gap: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb; }
.answer__hint { margin: 0; color: #92400e; }
.answer__actions { display: flex; flex-wrap: wrap; gap: 8px; }
</style>
