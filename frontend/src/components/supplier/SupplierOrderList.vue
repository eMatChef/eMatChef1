<template>
  <section>
    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="!orders" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="!orders.length">{{ t('supplierOrders.emptyDepartment') }}</p>
    <SupplierOrderCard v-for="order in orders ?? []" :key="order.id" :order="order" :title="order.company_name ?? ''">
      <p v-if="['requested', 'offered', 'confirmed'].includes(order.status)" class="hint">{{ t(`supplierOrders.statusHint.${order.status}`) }}</p>
      <div v-if="order.status === 'requested' || order.status === 'offered'" class="actions">
        <EButton v-if="order.status === 'offered'" variant="primary" size="small" :disabled="busy" @click="accept(order)">{{ t('supplierOrders.accept') }}</EButton>
        <EButton variant="secondary" size="small" :disabled="busy" @click="cancel(order)">{{ t('supplierOrders.cancel') }}</EButton>
      </div>
    </SupplierOrderCard>
  </section>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatCents } from '@/api/labelShop'
import { acceptOrder, cancelOrder, getDepartmentOrders, type SupplierOrder } from '@/api/supplierOrders'
import { EButton } from '@/components/form/base'
import SupplierOrderCard from '@/components/supplier/SupplierOrderCard.vue'
import { useConfirm } from '@/composables/useConfirm'

/** Bestellanfragen eines Departments: Stand sehen, Angebot der Firma annehmen, stornieren solange nichts bestätigt ist. */
const props = defineProps<{ departmentId: string }>()
const { t } = useI18n()
const confirm = useConfirm()
const orders = ref<SupplierOrder[] | null>(null)
const error = ref('')
const busy = ref(false)

async function run(action: () => Promise<SupplierOrder[]>): Promise<void> {
  const id = props.departmentId
  busy.value = true
  error.value = ''
  try {
    const next = await action()
    if (id === props.departmentId) orders.value = next
  } catch (e) {
    const message = (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('supplierOrders.error')
    // Nach einer Absage den heutigen Stand zeigen.
    if (orders.value) orders.value = await getDepartmentOrders(id).catch(() => orders.value)
    error.value = message
  } finally {
    busy.value = false
  }
}

async function accept(order: SupplierOrder): Promise<void> {
  if (await confirm.confirm({ title: t('supplierOrders.acceptTitle'), message: t('supplierOrders.acceptMessage', { company: order.company_name, price: formatCents(order.total_cents) }), confirmText: t('supplierOrders.accept'), cancelText: t('common.cancel') })) {
    await run(() => acceptOrder(props.departmentId, order.id, order.total_cents))
  }
}

async function cancel(order: SupplierOrder): Promise<void> {
  if (await confirm.confirm({ title: t('supplierOrders.cancelTitle'), message: t('supplierOrders.cancelMessage'), confirmText: t('supplierOrders.cancel'), cancelText: t('common.back') })) {
    await run(() => cancelOrder(props.departmentId, order.id))
  }
}

watch(() => props.departmentId, (id) => {
  orders.value = null
  void run(() => getDepartmentOrders(id))
}, { immediate: true })
</script>

<style scoped>
.actions { display: flex; flex-wrap: wrap; gap: 8px; }
.hint { color: #475569; }
.error { color: #b3261e; }
</style>
