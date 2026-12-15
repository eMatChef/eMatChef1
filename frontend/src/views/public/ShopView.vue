<template>
  <section class="public-card">
    <h1 class="public-title">{{ shop?.shop_name || t('grossanlass.shop.public.title') }}</h1>
    <p v-if="shop?.open && shop.closes_at" class="muted">{{ t('grossanlass.shop.public.openUntil', { when: formatDate(shop.closes_at) }) }}</p>

    <p v-if="loading" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="shop && !shop.open" class="closed" data-testid="shop-closed">{{ t('grossanlass.shop.public.closed') }}</p>

    <template v-else-if="shop">
      <p v-if="!shop.offers.length" class="muted">{{ t('grossanlass.shop.public.empty') }}</p>
      <ul class="shop__list">
        <li v-for="offer in shop.offers" :key="offer.id" class="card" :data-testid="`shop-offer-${offer.id}`">
          <div>
            <h2><a v-if="offer.path" :href="offer.path" class="title-link" :data-testid="`shop-offer-link-${offer.id}`">{{ offer.title }}</a><template v-else>{{ offer.title }}</template></h2>
            <p v-if="offer.description">{{ offer.description }}</p>
            <p class="muted">{{ t(`grossanlass.shop.condition.${offer.condition}`) }} · {{ offer.pickup_place }}<template v-if="offer.visibility && offer.visibility !== 'public'"> · <span class="internal" :data-testid="`shop-offer-internal-${offer.id}`">{{ t(`grossanlass.shop.visibility.${offer.visibility}`) }}</span></template></p>
          </div>
          <div class="card__side">
            <strong>{{ chf(offer.price_chf) }}</strong>
            <span class="muted">{{ t('grossanlass.shop.public.available', { count: offer.available }) }}</span>
            <EButton variant="primary" size="small" :disabled="offer.available < 1" @click="start(offer.id)">{{ t('grossanlass.shop.public.reserve') }}</EButton>
          </div>
        </li>
      </ul>
    </template>

    <ShopReserveDialog v-model="dialogOpen" :department-id="departmentId" :offer-id="offerId" :member="member" @reserved="reload" />
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { EButton } from '@/components/form/base'
import ShopReserveDialog from './ShopReserveDialog.vue'
import { getPublicShop, type PublicShop } from '@/api/grossanlassShop'
import { useAuthStore } from '@/stores/auth'

defineOptions({ name: 'ShopView' })

// Öffentlicher Weiterverkaufs-Shop eines Anlasses (shop.ematchef.ch/shop/{Anlass}); ohne Anmeldung.
const { t, locale } = useI18n()
const route = useRoute()
const departmentId = String(route.params.departmentId || '')
const shop = ref<PublicShop | null>(null)
const loading = ref(true)
const error = ref('')
const dialogOpen = ref(false)
const offerId = ref('')
// Angemeldet zeigt der Server zusätzlich die internen Angebote, die der Benutzer sehen darf.
const authStore = useAuthStore()
const member = computed(() => authStore.isLoggedIn)

const chf = (value: number) => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'CHF' }).format(value)
const formatDate = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })

function start(id: string) {
  offerId.value = id
  dialogOpen.value = true
}

async function reload() {
  shop.value = await getPublicShop(departmentId, member.value)
}

// Die Sitzung lädt der Rahmen erst nach dem Öffnen: nach der Anmeldung neu laden.
watch(member, () => { void reload().catch(() => undefined) })

onMounted(async () => {
  try {
    await reload()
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
.card h2 { margin: 0 0 4px; font-size: 1.05rem; }
.card__side { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; margin: 0; }
.title-link { color: inherit; text-decoration: underline; }
.internal { color: #0f766e; font-weight: 600; }
.closed { padding: 12px 16px; border-radius: 10px; background: #f1f5f9; }
</style>
