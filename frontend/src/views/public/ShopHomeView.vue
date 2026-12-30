<template>
  <div class="shop-home" :class="{ 'shop-home--wide': eligible.length }">
    <h1 class="public-title">{{ t('supplierShop.homeTitle') }}</h1>
    <div class="shop-home__tiles" role="group" :aria-label="t('supplierShop.homeTitle')">
      <button
        v-for="tile in tiles"
        :key="tile.value"
        type="button"
        class="shop-tile"
        :class="{ 'shop-tile--active': tile.value === area }"
        :aria-pressed="tile.value === area"
        :data-testid="`shop-tile-${tile.value}`"
        @click="setQuery({ area: tile.value })"
      >
        <v-icon :icon="tile.icon" size="28" aria-hidden="true" />
        <strong>{{ tile.title }}</strong>
        <span class="shop-tile__hint">{{ tile.hint }}</span>
        <span v-if="tile.count" class="shop-tile__count">{{ tile.count }}</span>
      </button>
    </div>

    <template v-if="area === 'labels' || area === 'suppliers'">
      <ESelect
        v-if="eligible.length > 1"
        :model-value="departmentId || null"
        :items="departmentItems"
        :label="t('supplierShop.department')"
        hide-details
        class="shop-home__department"
        data-testid="shop-department"
        @update:model-value="(id: unknown) => pick(String(id))"
      />
      <p v-if="!departmentId" class="muted">{{ t('supplierShop.departmentHint') }}</p>
      <LabelShopSection v-else-if="area === 'labels'" :department-id="departmentId" />
      <SupplierShopPanel v-else :department-id="departmentId" class="public-card" />
    </template>

    <p v-else-if="area === 'rentals'" class="public-card" data-testid="shop-rentals">{{ t('supplierShop.rentalsSoon') }}</p>

    <section v-else class="public-card">
      <h2 class="public-title">{{ t('grossanlass.shop.public.homeTitle') }}</h2>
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
    </section>
  </div>
</template>

<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { getOpenShops, type OpenShop } from '@/api/grossanlassShop'
import { listDepartmentSupplierDeliveries } from '@/api/supplierDeliveries'
import { getSupplierShopAvailability } from '@/api/supplierShop'
import { ESelect } from '@/components/form/base'
import { useShopCart } from '@/composables/useShopCart'
import { useAuthStore } from '@/stores/auth'
import { getAppLoginTarget } from '@/utils/appLoginUrl'

defineOptions({ name: 'ShopHomeView' })

// Startseite des Shop-Hosts: oben die Kacheln, darunter das gewählte Angebot. Ohne Anmeldung oder Recht nur Weiterverkauf und Vermietungen.
// Etiketten und Lieferanten laden nur Angemeldete mit Recht.
const LabelShopSection = defineAsyncComponent(() => import('@/components/supplier/LabelShopSection.vue'))
const SupplierShopPanel = defineAsyncComponent(() => import('@/components/supplier/SupplierShopPanel.vue'))

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
// Das gewählte Department gilt im ganzen Shop, auch für den Warenkorb; das gemerkte Department der App bleibt, wie es ist.
const { eligible, departmentId, choose } = useShopCart()
const departmentItems = computed(() => eligible.value.map((d) => ({ title: d.department?.name || d.department_id, value: d.department_id })))
watch(() => route.query.department, (id) => { if (id) choose(String(id)) }, { immediate: true })
function pick(department: string): void {
  choose(department)
  setQuery({ department })
}
function setQuery(query: Record<string, string>): void {
  void router.replace({ query: { ...route.query, ...query } })
}

const area = computed(() => {
  const chosen = tiles.value.find((tile) => tile.value === route.query.area) ?? tiles.value[0]
  return chosen.value
})
const openDeliveries = ref(0)
/** Ist der Etikettenservice ausgeschaltet, bleibt die Kachel nur mit bestehenden Bestellungen. */
const labelsShown = ref(true)
const tiles = computed(() => [
  { value: 'labels', icon: 'mdi-qrcode', title: t('supplierShop.tiles.labels'), hint: t('supplierShop.tiles.labelsHint'), count: '' },
  { value: 'suppliers', icon: 'mdi-truck-delivery-outline', title: t('supplierShop.tiles.suppliers'), hint: t('supplierShop.tiles.suppliersHint'), count: openDeliveries.value ? t('supplierShop.tiles.deliveries', openDeliveries.value) : '' },
  { value: 'resale', icon: 'mdi-storefront-outline', title: t('supplierShop.tiles.resale'), hint: t('supplierShop.tiles.resaleHint'), count: shops.value.length ? t('supplierShop.tiles.shops', shops.value.length) : '' },
  { value: 'rentals', icon: 'mdi-calendar-clock-outline', title: t('supplierShop.tiles.rentals'), hint: t('supplierShop.tiles.rentalsHint'), count: t('supplierShop.tiles.soon') },
].filter((tile) => (eligible.value.length && (tile.value !== 'labels' || labelsShown.value)) || ['resale', 'rentals'].includes(tile.value)))

const shops = ref<OpenShop[]>([])
const loading = ref(true)
const error = ref('')
const formatDate = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })

watch([departmentId, area], async ([id]) => {
  const count = id ? await listDepartmentSupplierDeliveries(id, 'submitted').then((r) => r.deliveries.length, () => 0) : 0
  if (id === departmentId.value) openDeliveries.value = count
}, { immediate: true })

watch(departmentId, async (id) => {
  const shown = id ? await getSupplierShopAvailability(id).then((r) => r.labels_enabled || r.has_label_orders, () => true) : true
  if (id === departmentId.value) labelsShown.value = shown
}, { immediate: true })

onMounted(async () => {
  // Direktlink auf Etiketten oder Lieferanten (auch aus der App, mit Department) ohne Sitzung: anmelden und hierher zurück.
  const { area: linked, department } = route.query
  if ((['labels', 'suppliers'].includes(String(linked)) || (department && !['resale', 'rentals'].includes(String(linked)))) && !(await authStore.loadUserSessionFromCookie())) {
    window.location.assign(getAppLoginTarget(route.fullPath))
    return
  }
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
.shop-home { width: min(720px, 100%); min-width: 0; display: grid; gap: 16px; }
.shop-home--wide { width: min(1100px, 100%); }
.shop-home > :deep(*) { min-width: 0; margin: 0; width: 100%; }
.shop-home__department { max-width: 420px; }
.shop-home__tiles { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: 12px; }
.shop-tile { display: flex; flex-direction: column; align-items: flex-start; gap: 4px; padding: 16px; border: 2px solid #e2e8f0; border-radius: 12px; background: #fff; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.shop-tile:hover { border-color: #94a3b8; }
.shop-tile:focus-visible { outline: 3px solid #047857; outline-offset: 2px; }
.shop-tile--active { border-color: #047857; background: #ecfdf5; }
.shop-tile__hint { color: #475569; font-size: 0.88rem; }
.shop-tile__count { padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-size: 0.75rem; font-weight: 600; }
@media (max-width: 600px) {
  .shop-home__tiles { grid-auto-flow: row; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
  .shop-tile { align-items: center; padding: 10px 6px; text-align: center; font-size: 0.85rem; overflow-wrap: anywhere; hyphens: auto; }
  .shop-tile__hint { display: none; }
}
.shop__list { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.card { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
.title-link { color: inherit; text-decoration: underline; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; margin: 0; }
.closed { padding: 12px 16px; border-radius: 10px; background: #f1f5f9; }
</style>
