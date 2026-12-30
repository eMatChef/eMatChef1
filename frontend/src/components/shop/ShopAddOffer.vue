<template>
  <form class="add-offer" @submit.prevent="add">
    <ETextField v-model="quantity" type="number" min="1" :max="offer.available" :label="t('shopCart.quantity')" :disabled="offer.available < 1" hide-details density="compact" class="add-offer__quantity" />
    <EButton type="submit" variant="primary" size="small" :loading="busy" :disabled="!valid" :data-testid="`shop-add-${offer.id}`">
      {{ t(inCart ? 'shopCart.update' : 'shopCart.add') }}
    </EButton>
    <span v-if="inCart" class="add-offer__hint">{{ t('shopCart.inCart', { count: inCart }) }}</span>
  </form>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import type { PublicShopOffer } from '@/api/grossanlassShop'
import { EButton, ETextField } from '@/components/form/base'
import { MAX_BROWSER_ITEMS, useShopCart } from '@/composables/useShopCart'
import { useToast } from '@/composables/useToast'

/** Angebot aus dem Weiterverkauf in den Warenkorb legen; reserviert wird erst im Checkout. */
const props = defineProps<{ shopId: string; shopName: string; offer: PublicShopOffer }>()
const { t } = useI18n()
const toast = useToast()
const { putOffer, quantityOf } = useShopCart()
const quantity = ref('1')
const busy = ref(false)
const inCart = computed(() => quantityOf(props.offer.id))
const valid = computed(() => Number.isInteger(Number(quantity.value)) && Number(quantity.value) >= 1 && Number(quantity.value) <= props.offer.available)

async function add(): Promise<void> {
  if (busy.value || !valid.value) return
  busy.value = true
  try {
    const done = await putOffer({ shop_id: props.shopId, shop_name: props.shopName, offer_id: props.offer.id, title: props.offer.title, quantity: Number(quantity.value) })
    if (done) toast.push(t('shopCart.added'), { type: 'success', link: { href: '/shop/cart', label: t('shopCart.toCart') } })
    else toast.error(t('shopCart.full', { max: MAX_BROWSER_ITEMS }))
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('shopCart.error'))
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.add-offer { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 8px; }
.add-offer__quantity { flex: 0 0 90px; }
.add-offer__hint { flex: 1 0 100%; color: #047857; font-size: 0.85rem; text-align: right; }
</style>
