<template>
  <div class="supplier-page">
    <header class="supplier-page-header">
      <h1>{{ t('supplierOrders.title') }}</h1>
      <p class="supplier-page-hint">{{ t('supplierOrders.subtitle') }}</p>
    </header>
    <v-alert v-if="error" type="error" variant="tonal" class="mb-3" :text="error" />
    <ELoadingState v-else-if="!orders" variant="inline" :message="t('common.loading')" />
    <EEmptyState v-else-if="!orders.length" variant="create" :title="t('supplierOrders.empty')" />
    <SupplierOrderCard v-for="order in orders ?? []" :key="order.id" :order="order" :title="order.department_name ?? ''" show-contact>
      <p v-if="order.status === 'offered'">{{ t('supplierOrders.offeredHint') }}</p>
      <p v-if="order.status === 'confirmed' && hasDeliveries">{{ t('supplierOrders.confirmedHint') }}</p>
      <SupplierOrderAnswer
        v-if="order.status === 'requested' || order.status === 'offered'"
        :key="`${order.status}-${order.total_cents}`"
        :order="order"
        :busy="busy"
        @confirm="(answer) => run(() => confirmOrder(companyId, order.id, answer))"
        @decline="(reply) => decline(order, reply)"
      />
    </SupplierOrderCard>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { confirmOrder, declineOrder, getCompanyOrders, type SupplierOrder } from '@/api/supplierOrders'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import SupplierOrderAnswer from '@/components/supplier/SupplierOrderAnswer.vue'
import SupplierOrderCard from '@/components/supplier/SupplierOrderCard.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useAuthStore } from '@/stores/auth'

/** Bestellanfragen der Departments an die eigene Firma. */
const { t } = useI18n()
const route = useRoute()
const confirm = useConfirm()
const authStore = useAuthStore()
const companyId = computed(() => String(route.params.companyId))
const hasDeliveries = computed(() => authStore.activeSupplierCompanies.find((c) => c.id === companyId.value)?.capabilities?.includes('delivery'))
const orders = ref<SupplierOrder[] | null>(null)
const error = ref('')
const busy = ref(false)

async function run(action: () => Promise<SupplierOrder[]>): Promise<void> {
  const id = companyId.value
  busy.value = true
  error.value = ''
  try {
    const next = await action()
    if (id === companyId.value) orders.value = next
  } catch (e) {
    const message = (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('supplierOrders.error')
    // Nach einer Absage den heutigen Stand zeigen.
    if (orders.value) orders.value = await getCompanyOrders(id).catch(() => orders.value)
    error.value = message
  } finally {
    busy.value = false
  }
}

async function decline(order: SupplierOrder, reply: string): Promise<void> {
  if (await confirm.confirm({ title: t('supplierOrders.declineTitle'), message: t('supplierOrders.declineMessage'), confirmText: t('supplierOrders.decline'), cancelText: t('common.back') })) {
    await run(() => declineOrder(companyId.value, order.id, reply))
  }
}

watch(companyId, (id) => {
  orders.value = null
  void run(() => getCompanyOrders(id))
}, { immediate: true })
</script>

<style scoped>
.supplier-page { max-width: 900px; padding: 24px; }
.supplier-page-header h1 { margin: 0; font-size: 1.5rem; }
.supplier-page-hint { margin: 8px 0 20px; color: #6b7280; }
@media (max-width: 600px) { .supplier-page { padding: 16px; } }
</style>
