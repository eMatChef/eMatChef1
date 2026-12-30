<template>
  <div class="shop-home" :class="{ 'shop-home--wide': eligible.length }">
    <template v-if="eligible.length">
      <h1 class="public-title">{{ t('supplierShop.homeTitle') }}</h1>
      <ESelect
        v-if="eligible.length > 1"
        :model-value="departmentId || null"
        :items="departmentItems"
        :label="t('supplierShop.department')"
        hide-details
        class="shop-home__department"
        data-testid="shop-department"
        @update:model-value="selectDepartment"
      />
      <p v-if="!departmentId" class="muted">{{ t('supplierShop.departmentHint') }}</p>
      <template v-else>
        <LabelShopSection :department-id="departmentId" />
        <SupplierShopPanel :department-id="departmentId" class="public-card" />
      </template>
    </template>

    <section class="public-card">
      <component :is="eligible.length ? 'h2' : 'h1'" class="public-title">{{ t('grossanlass.shop.public.homeTitle') }}</component>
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

    <p v-if="!authStore.isLoggedIn" class="muted" data-testid="shop-login-hint">{{ t('supplierShop.loginHint') }}</p>
  </div>
</template>

<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { getOpenShops, type OpenShop } from '@/api/grossanlassShop'
import { ESelect } from '@/components/form/base'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { useAuthStore } from '@/stores/auth'
import { getAppLoginTarget } from '@/utils/appLoginUrl'

defineOptions({ name: 'ShopHomeView' })

// Startseite des Shop-Hosts: offene Weiterverkäufe für alle, für mw/dc zuerst Etiketten und Lieferanten.
// Nur Angemeldete mit Recht laden diese beiden Bereiche.
const LabelShopSection = defineAsyncComponent(() => import('@/components/supplier/LabelShopSection.vue'))
const SupplierShopPanel = defineAsyncComponent(() => import('@/components/supplier/SupplierShopPanel.vue'))

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const { can } = useDepartmentPermissions()

const eligible = computed(() => authStore.departments.filter(
  (d) => !d.department?.is_grossanlass && can(DepartmentPermission.SUPPLIER_SHOP_USE, d.department_id),
))
const departmentItems = computed(() => eligible.value.map((d) => ({ title: d.department?.name || d.department_id, value: d.department_id })))
/** Steht nur in der Adresse: Das gemerkte Department der App bleibt, wie es ist. */
const departmentId = computed(() => {
  if (eligible.value.length === 1) return eligible.value[0].department_id
  return eligible.value.find((d) => d.department_id === route.query.department)?.department_id ?? ''
})
function selectDepartment(id: unknown): void {
  void router.replace({ query: { ...route.query, department: String(id) } })
}

const shops = ref<OpenShop[]>([])
const loading = ref(true)
const error = ref('')
const formatDate = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })

onMounted(async () => {
  // Link aus der App (mit Department) ohne Sitzung: anmelden und hierher zurück.
  if (route.query.department && !(await authStore.loadUserSessionFromCookie())) {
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
.shop__list { list-style: none; margin: 0; padding: 0; display: grid; gap: 12px; }
.card { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
.title-link { color: inherit; text-decoration: underline; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; margin: 0; }
.closed { padding: 12px 16px; border-radius: 10px; background: #f1f5f9; }
</style>
