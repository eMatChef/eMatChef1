<template>
  <PublicContentPage variant="content">
    <template #hero>
      <h1 class="plt-subpage-title">{{ result?.shop_name || t('grossanlass.shop.public.title') }}</h1>
    </template>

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
        <EButton variant="primary" size="small" :disabled="result.offer.available < 1" data-testid="shop-offer-reserve" @click="dialogOpen = true">{{ t('grossanlass.shop.public.reserve') }}</EButton>
      </div>
    </article>

    <ShopReserveDialog v-if="result?.offer && result.department_id" v-model="dialogOpen" :department-id="result.department_id" :offer-id="result.offer.id" @reserved="load" />
  </PublicContentPage>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import PublicContentPage from '@/components/layout/PublicContentPage.vue'
import { EButton } from '@/components/form/base'
import ShopReserveDialog from './ShopReserveDialog.vue'
import { getPublicShopOffer, type PublicShopOfferResult } from '@/api/grossanlassShop'

defineOptions({ name: 'ShopOfferView' })

// Angebotsseite des Shops: der Public Code am Ende der Adresse ist massgebend; stimmen die Namen davor nicht, geht es auf die richtige Adresse.
const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const result = ref<PublicShopOfferResult | null>(null)
const loading = ref(true)
const error = ref('')
const dialogOpen = ref(false)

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
