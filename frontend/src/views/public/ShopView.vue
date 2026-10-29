<template>
  <main class="shop">
    <header class="shop__head">
      <h1>{{ shop?.shop_name || t('grossanlass.shop.public.title') }}</h1>
      <p v-if="shop?.open && shop.closes_at" class="muted">{{ t('grossanlass.shop.public.openUntil', { when: formatDate(shop.closes_at) }) }}</p>
    </header>

    <p v-if="loading" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="shop && !shop.open" class="closed" data-testid="shop-closed">{{ t('grossanlass.shop.public.closed') }}</p>

    <template v-else-if="shop">
      <p v-if="!shop.offers.length" class="muted">{{ t('grossanlass.shop.public.empty') }}</p>
      <ul class="shop__list">
        <li v-for="offer in shop.offers" :key="offer.id" class="card" :data-testid="`shop-offer-${offer.id}`">
          <div>
            <h2>{{ offer.title }}</h2>
            <p v-if="offer.description">{{ offer.description }}</p>
            <p class="muted">{{ t(`grossanlass.shop.condition.${offer.condition}`) }} · {{ offer.pickup_place }}</p>
          </div>
          <div class="card__side">
            <strong>{{ chf(offer.price_chf) }}</strong>
            <span class="muted">{{ t('grossanlass.shop.public.available', { count: offer.available }) }}</span>
            <EButton variant="primary" size="small" :disabled="offer.available < 1" @click="start(offer.id)">{{ t('grossanlass.shop.public.reserve') }}</EButton>
          </div>
        </li>
      </ul>
    </template>

    <EDialog v-model="dialogOpen" :title="t('grossanlass.shop.public.reserve')" :max-width="460">
      <template v-if="done">
        <p data-testid="shop-reserved">{{ t('grossanlass.shop.public.reserved', { days: 7 }) }}</p>
      </template>
      <form v-else class="form" @submit.prevent="submit">
        <ETextField v-model="form.name" :label="t('grossanlass.shop.public.name')" hide-details density="compact" />
        <ETextField v-model="form.email" type="email" :label="t('grossanlass.shop.public.email')" hide-details density="compact" />
        <ETextField v-model="form.phone" :label="t('grossanlass.shop.public.phone')" hide-details density="compact" />
        <ETextField v-model="form.address" :label="t('grossanlass.shop.public.address')" hide-details density="compact" />
        <ETextField v-model="form.quantity" type="number" min="1" :label="t('grossanlass.shop.public.quantity')" hide-details density="compact" />
        <p v-if="formError" class="error" role="alert">{{ formError }}</p>
      </form>
      <template #actions>
        <EButton variant="secondary" @click="dialogOpen = false">{{ done ? t('common.close') : t('common.cancel') }}</EButton>
        <EButton v-if="!done" variant="primary" :loading="busy" data-testid="shop-submit" @click="submit">{{ t('grossanlass.shop.public.send') }}</EButton>
      </template>
    </EDialog>
  </main>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { EButton, EDialog, ETextField } from '@/components/form/base'
import { getPublicShop, reserveInPublicShop, type PublicShop } from '@/api/grossanlassShop'

defineOptions({ name: 'ShopView' })

// Öffentlicher Weiterverkaufs-Shop eines Anlasses (shop.ematchef.ch/shop/{Anlass}); ohne Anmeldung.
const { t, locale } = useI18n()
const route = useRoute()
const departmentId = String(route.params.departmentId || '')
const shop = ref<PublicShop | null>(null)
const loading = ref(true)
const error = ref('')
const dialogOpen = ref(false)
const done = ref(false)
const busy = ref(false)
const formError = ref('')
const offerId = ref('')
const form = reactive({ name: '', email: '', phone: '', address: '', quantity: '1' })

const chf = (value: number) => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'CHF' }).format(value)
const formatDate = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })

function start(id: string) {
  offerId.value = id
  done.value = false
  formError.value = ''
  dialogOpen.value = true
}

async function submit() {
  busy.value = true
  formError.value = ''
  try {
    await reserveInPublicShop(departmentId, offerId.value, { ...form, quantity: Number(form.quantity) })
    done.value = true
    shop.value = await getPublicShop(departmentId)
  } catch (e: unknown) {
    formError.value = (e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.shop.public.error')
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    shop.value = await getPublicShop(departmentId)
  } catch {
    error.value = t('grossanlass.shop.public.error')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.shop { max-width: 720px; margin: 0 auto; padding: 24px 16px; }
.shop__list { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.card { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
.card h2 { margin: 0 0 4px; font-size: 1.05rem; }
.card__side { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.form { display: grid; gap: 10px; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; margin: 0; }
.closed { padding: 12px 16px; border-radius: 10px; background: #f1f5f9; }
</style>
