<template>
  <PublicContentPage variant="content">
    <template #hero>
      <h1 class="plt-subpage-title">{{ t('grossanlass.shop.public.homeTitle') }}</h1>
    </template>
    <p v-if="loading" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="!shops.length" class="closed" data-testid="shop-none">{{ t('grossanlass.shop.public.homeNone') }}</p>
    <template v-else>
      <p class="muted">{{ t('grossanlass.shop.public.homeIntro') }}</p>
      <ul class="shop__list">
        <li v-for="shop in shops" :key="shop.id" class="card" :data-testid="`open-shop-${shop.id}`">
          <a :href="`/shop/${shop.id}`" class="title-link"><strong>{{ shop.name }}</strong></a>
          <span class="muted">{{ t('grossanlass.shop.public.homeUntil', { when: formatDate(shop.closes_at) }) }}</span>
        </li>
      </ul>
    </template>
  </PublicContentPage>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PublicContentPage from '@/components/layout/PublicContentPage.vue'
import { getOpenShops, type OpenShop } from '@/api/grossanlassShop'

defineOptions({ name: 'ShopHomeView' })

// Startseite des Shop-Hosts: die gerade offenen Shops, ohne Anmeldung.
const { t, locale } = useI18n()
const shops = ref<OpenShop[]>([])
const loading = ref(true)
const error = ref('')
const formatDate = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })

onMounted(async () => {
  try {
    shops.value = await getOpenShops()
  } catch {
    error.value = t('grossanlass.shop.public.error')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.shop__list { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.card { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
.title-link { color: inherit; text-decoration: underline; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; margin: 0; }
.closed { padding: 12px 16px; border-radius: 10px; background: #f1f5f9; }
</style>
