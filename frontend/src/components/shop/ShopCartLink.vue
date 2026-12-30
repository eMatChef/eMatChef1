<template>
  <RouterLink to="/shop/cart" class="shop-cart-link" :aria-label="t('shopCart.link', count)" data-testid="shop-cart-link">
    <v-icon icon="mdi-cart-outline" size="26" aria-hidden="true" />
    <span v-if="count" class="shop-cart-link__count" aria-hidden="true">{{ count }}</span>
  </RouterLink>
</template>

<script setup lang="ts">
import { onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useShopCart } from '@/composables/useShopCart'
import { useAuthStore } from '@/stores/auth'

/** Warenkorb-Symbol im Kopf des Shops, mit der Anzahl Positionen. */
const { t } = useI18n()
const authStore = useAuthStore()
const { count, departmentId, load } = useShopCart()

onMounted(async () => {
  await authStore.loadUserSessionFromCookie()
  // Ohne Department zählt der Browser selbst; die Anzahl braucht dann keine Anfrage. Ein Fehler zeigt sich erst auf der Seite.
  watch(departmentId, (id) => { if (id) void load().catch(() => undefined) }, { immediate: true })
})
</script>

<style scoped>
.shop-cart-link { position: relative; display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; border-radius: 999px; color: inherit; }
.shop-cart-link:hover { background: #f1f5f9; }
.shop-cart-link:focus-visible { outline: 3px solid #047857; outline-offset: 2px; }
.shop-cart-link__count { position: absolute; top: 2px; right: 0; min-width: 20px; padding: 0 5px; border-radius: 999px; background: #047857; color: #fff; font-size: 0.75rem; font-weight: 700; line-height: 20px; text-align: center; }
</style>
