<template>
  <RouterLink v-if="departmentId" to="/shop/orders" class="shop-orders-link" :aria-label="t('shopOrders.link', actions)" :title="t('shopOrders.title')" data-testid="shop-orders-link">
    <v-icon icon="mdi-clipboard-list-outline" size="26" aria-hidden="true" />
    <span v-if="actions" class="shop-orders-link__count" aria-hidden="true">{{ actions }}</span>
  </RouterLink>
</template>

<script setup lang="ts">
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useShopCart } from '@/composables/useShopCart'
import { useShopOrders } from '@/composables/useShopOrders'

/** Bestellungen im Kopf des Shops, nur für Angemeldete mit Bestellrecht; die Zahl zählt, was eine Aktion braucht. */
const { t } = useI18n()
const { departmentId } = useShopCart()
const { actions, load } = useShopOrders()
// Ein Fehler zeigt sich auf der Seite.
watch(departmentId, (id) => { void load(id).catch(() => undefined) }, { immediate: true })
</script>

<style scoped>
.shop-orders-link { position: relative; display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; border-radius: 999px; color: inherit; }
.shop-orders-link:hover { background: #f1f5f9; }
.shop-orders-link:focus-visible { outline: 3px solid #047857; outline-offset: 2px; }
.shop-orders-link__count { position: absolute; top: 2px; right: 0; min-width: 20px; padding: 0 5px; border-radius: 999px; background: #b45309; color: #fff; font-size: 0.75rem; font-weight: 700; line-height: 20px; text-align: center; }
</style>
