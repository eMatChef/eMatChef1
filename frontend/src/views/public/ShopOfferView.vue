<template>
  <section class="public-card">
    <h1 class="public-title">{{ result?.shop_name || t('grossanlass.shop.public.title') }}</h1>

    <p v-if="loading" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="!result?.offer" class="closed" data-testid="shop-offer-closed">{{ t('grossanlass.shop.public.closed') }}</p>
    <article v-else class="card" data-testid="shop-offer">
      <div>
        <h2>{{ result.offer.title }}</h2>
        <p v-if="result.offer.description">{{ result.offer.description }}</p>
        <p class="muted">{{ t(`grossanlass.shop.condition.${result.offer.condition}`) }} · {{ result.offer.pickup_place }}</p>
      </div>
      <div class="card__side">
        <strong>{{ chf(result.offer.price_chf) }}</strong>
        <span class="muted">{{ t('grossanlass.shop.public.available', { count: result.offer.available }) }}</span>
        <ShopAddOffer v-if="result.department_id" :shop-id="result.department_id" :shop-name="result.shop_name || ''" :offer="result.offer" />
      </div>
    </article>
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { getPublicShopOffer, type PublicShopOfferResult } from '@/api/grossanlassShop'
import ShopAddOffer from '@/components/shop/ShopAddOffer.vue'

defineOptions({ name: 'ShopOfferView' })

// Angebotsseite des Shops: der Public Code am Ende der Adresse ist massgebend; stimmen die Namen davor nicht, geht es auf die richtige Adresse.
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const result = ref<PublicShopOfferResult | null>(null)
const loading = ref(true)
const error = ref('')

const chf = (value: number) => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'CHF' }).format(value)


async function load() {
  try {
    result.value = await getPublicShopOffer(String(route.params.offerSlug || '').slice(-18))
    if (result.value.path && result.value.path !== route.path) {
      await router.replace(result.value.path)
    }
  } catch {
    error.value = t('grossanlass.shop.public.error')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.card { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
.card h2 { margin: 0 0 4px; font-size: 1.05rem; }
.card__side { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; margin: 0; }
.closed { padding: 12px 16px; border-radius: 10px; background: #f1f5f9; }
</style>
