<template>
  <section class="public-card shop-orders">
    <h1 class="public-title">{{ t('shopOrders.title') }}</h1>
    <ESelect
      v-if="eligible.length > 1"
      :model-value="departmentId || null"
      :items="departmentItems"
      :label="t('shopOrders.department')"
      hide-details
      data-testid="shop-orders-department"
      @update:model-value="(id: unknown) => choose(String(id))"
    />
    <p v-else-if="departmentId" class="muted">{{ t('shopCart.for', { name: departmentItems[0].title }) }}</p>

    <p v-if="ready && !eligible.length">{{ t('shopOrders.noRight') }}</p>
    <p v-else-if="ready && !departmentId" class="muted">{{ t('supplierShop.departmentHint') }}</p>
    <template v-else>
      <div class="filters">
        <ESelect v-model="state" :items="stateItems" :label="t('shopOrders.state')" hide-details />
        <ESelect v-model="kind" :items="kindItems" :label="t('shopOrders.kind')" hide-details />
        <ESearchField v-model="search" :label="t('shopOrders.search')" />
      </div>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="!orders && !error" role="status">{{ t('common.loading') }}</p>
      <p v-else-if="orders && !shown.length" class="muted" data-testid="shop-orders-empty">
        {{ t(orders.length ? 'shopOrders.noMatch' : 'shopOrders.empty') }} <RouterLink v-if="!orders.length" to="/shop">{{ t('shopCart.toShop') }}</RouterLink>
      </p>
      <div v-for="order in shown" :id="`order-${order.id}`" :key="order.id" class="row" :class="{ 'row--linked': order.id === linked }" :data-testid="`shop-order-${order.id}`">
        <span class="kind">{{ t(`shopOrders.kinds.${order.kind}`) }}</span>
        <LabelOrderCard v-if="order.kind === 'labels'" :order="order.label" :department-id="departmentId">
          <div v-if="['shipped', 'submitted'].includes(order.label.status)" class="actions">
            <EButton v-if="order.label.status === 'shipped'" variant="primary" size="small" :disabled="busy" @click="run((id) => updateLabelOrder(id, order.id, 'received'))">{{ t('labelShop.received') }}</EButton>
            <EButton v-else variant="secondary" size="small" :disabled="busy" @click="run((id) => updateLabelOrder(id, order.id, 'cancel'))">{{ t('labelShop.cancel') }}</EButton>
          </div>
        </LabelOrderCard>
        <SupplierOrderCard v-else :order="order.supplier" :title="order.supplier.company_name ?? ''">
          <p v-if="order.open" class="muted">{{ t(`supplierOrders.statusHint.${order.supplier.status}`) }}</p>
          <div v-if="order.open && (order.action || order.supplier.status !== 'confirmed')" class="actions">
            <EButton v-if="order.supplier.status === 'offered'" variant="primary" size="small" :disabled="busy" @click="accept(order.supplier)">{{ t('supplierOrders.accept') }}</EButton>
            <EButton v-if="order.supplier.status !== 'confirmed'" variant="secondary" size="small" :disabled="busy" @click="cancel(order.supplier)">{{ t('supplierOrders.cancel') }}</EButton>
            <RouterLink v-else :to="{ path: '/shop', query: { area: 'suppliers', tab: 'deliveries' } }">{{ t('shopOrders.toDelivery') }}</RouterLink>
          </div>
        </SupplierOrderCard>
      </div>
      <p class="muted">{{ t('shopOrders.resaleNote') }}</p>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { formatCents, updateLabelOrder } from '@/api/labelShop'
import { acceptOrder, cancelOrder, type SupplierOrder } from '@/api/supplierOrders'
import { EButton, ESearchField, ESelect } from '@/components/form/base'
import LabelOrderCard from '@/components/supplier/LabelOrderCard.vue'
import SupplierOrderCard from '@/components/supplier/SupplierOrderCard.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useShopCart } from '@/composables/useShopCart'
import { useShopOrders } from '@/composables/useShopOrders'
import { useAuthStore } from '@/stores/auth'
import { getAppLoginTarget } from '@/utils/appLoginUrl'

defineOptions({ name: 'ShopOrdersView' })

// Alle Bestellungen eines Departments an einem Ort, mit der nächsten nötigen Aktion. `?department=&order=` zeigt eine bestimmte (Mails, Nachrichten, QR-Dialog).
const { t } = useI18n()
const route = useRoute()
const authStore = useAuthStore()
const confirm = useConfirm()
const { eligible, departmentId, choose } = useShopCart()
const { orders, load } = useShopOrders()

const ready = ref(false)
const error = ref('')
const busy = ref(false)
const state = ref<'all' | 'open' | 'done'>('all')
const kind = ref<'all' | 'labels' | 'suppliers'>('all')
const search = ref('')
const linked = computed(() => String(route.query.order ?? ''))

const departmentItems = computed(() => eligible.value.map((d) => ({ title: d.department?.name || d.department_id, value: d.department_id })))
const stateItems = computed(() => (['all', 'open', 'done'] as const).map((value) => ({ value, title: t(`shopOrders.states.${value}`) })))
const kindItems = computed(() => (['all', 'labels', 'suppliers'] as const).map((value) => ({ value, title: t(`shopOrders.kinds.${value}`) })))
const shown = computed(() => {
  const needle = (search.value ?? '').trim().toLowerCase()
  return (orders.value ?? []).filter((order) => (state.value === 'all' || order.open === (state.value === 'open'))
    && (kind.value === 'all' || order.kind === kind.value)
    && order.number.toLowerCase().includes(needle))
})

const messageOf = (e: unknown) => (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('shopCart.error')

async function run(action?: (departmentId: string) => Promise<unknown>): Promise<void> {
  if (busy.value) return
  const id = departmentId.value
  busy.value = true
  error.value = ''
  try {
    await action?.(id)
  } catch (e) {
    error.value = messageOf(e)
  }
  // Auch nach einer Absage den heutigen Stand zeigen.
  await reload()
  busy.value = false
}

async function reload(): Promise<void> {
  try {
    await load(departmentId.value)
  } catch (e) {
    error.value = messageOf(e)
  }
}

async function accept(order: SupplierOrder): Promise<void> {
  if (await confirm.confirm({ title: t('supplierOrders.acceptTitle'), message: t('supplierOrders.acceptMessage', { company: order.company_name, price: formatCents(order.total_cents) }), confirmText: t('supplierOrders.accept'), cancelText: t('common.cancel') })) {
    await run((id) => acceptOrder(id, order.id, order.total_cents))
  }
}

async function cancel(order: SupplierOrder): Promise<void> {
  if (await confirm.confirm({ title: t('supplierOrders.cancelTitle'), message: t('supplierOrders.cancelMessage'), confirmText: t('supplierOrders.cancel'), cancelText: t('common.back') })) {
    await run((id) => cancelOrder(id, order.id))
  }
}

onMounted(async () => {
  if (route.query.department) choose(String(route.query.department))
  if (!(await authStore.loadUserSessionFromCookie())) {
    window.location.assign(getAppLoginTarget(route.fullPath))
    return
  }
  ready.value = true
  watch(departmentId, async () => {
    error.value = ''
    await reload()
    if (linked.value) {
      await nextTick()
      document.getElementById(`order-${linked.value}`)?.scrollIntoView({ block: 'center' })
    }
  }, { immediate: true })
})
</script>

<style scoped>
.shop-orders { width: min(860px, 100%); display: grid; gap: 16px; }
.shop-orders > * { min-width: 0; }
.shop-orders p { margin: 0; }
.filters { display: grid; align-items: start; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
.row { min-width: 0; border-radius: 8px; }
.row--linked { outline: 3px solid #047857; outline-offset: 4px; }
.row :deep(article) { margin-bottom: 0; }
.kind { display: block; margin-bottom: 4px; color: #475569; font-size: 0.8rem; font-weight: 600; }
.actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.muted { color: #64748b; font-size: 0.88rem; }
.error { color: #b3261e; }
</style>
