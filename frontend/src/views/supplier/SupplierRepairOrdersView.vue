<template>
  <div class="supplier-page">
    <header class="supplier-page-header">
      <h1>{{ t('repairOrders.title') }}</h1>
      <p class="supplier-page-hint">{{ t('repairOrders.supplierHint') }}</p>
    </header>

    <ELoadingState v-if="loading" variant="inline" :message="t('common.loading')" />
    <v-alert v-else-if="loadError" type="error" variant="tonal" :text="loadError" />
    <EEmptyState v-else-if="orders.length === 0" :title="t('repairOrders.empty')" />

    <article v-for="order in orders" v-else :key="order.id" class="order-card">
      <header class="order-head">
        <strong>{{ order.department.name }}</strong>
        <span :class="['status-chip', order.status]">{{ t(`repairOrders.status.${order.status}`) }}</span>
      </header>

      <dl class="order-facts">
        <template v-if="order.contact">
          <dt>{{ t('repairOrders.contact') }}</dt>
          <dd>{{ order.contact.name }}<span v-if="order.contact.email"> · {{ order.contact.email }}</span></dd>
        </template>
        <template v-if="order.delivery_method">
          <dt>{{ t('repairOrders.deliveryMethod') }}</dt>
          <dd>{{ t(`repairOrders.delivery.${order.delivery_method}`) }}</dd>
        </template>
        <template v-if="order.return_address">
          <dt>{{ t('repairOrders.returnAddress') }}</dt>
          <dd class="pre">{{ order.return_address }}</dd>
        </template>
        <template v-if="order.cost_cap">
          <dt>{{ t('repairOrders.costCap') }}</dt>
          <dd>CHF {{ order.cost_cap }}</dd>
        </template>
        <template v-if="order.note">
          <dt>{{ t('repairOrders.note') }}</dt>
          <dd class="pre">{{ order.note }}</dd>
        </template>
      </dl>

      <ul class="ticket-list">
        <li v-for="ticket in order.tickets" :key="ticket.id">
          {{ ticket.material_item.name }}<span v-if="ticket.serial_number"> · {{ ticket.serial_number }}</span>
          — {{ ticket.title }}
          <span v-if="ticket.combo_parts?.length"> · {{ t('workshop.comboParts.only', { parts: comboPartsText(ticket.combo_parts) }) }}</span>
          <span class="muted">({{ t(`workshop.phase.${ticket.phase || 'triage'}`) }})</span>
        </li>
      </ul>
      <p class="muted">{{ t('repairOrders.ticketsHint') }}</p>

      <div v-if="isOpen(order)" class="order-edit">
        <ETextField
          v-model="drafts[order.id].estimated_total"
          type="number"
          :label="t('repairOrders.estimatedTotal')"
          :hint="t('repairOrders.estimateHint')"
          persistent-hint
          :disabled="!canEstimate(order)"
        />
        <ETextField v-model="drafts[order.id].final_amount" type="number" :label="t('repairOrders.finalAmount')" hide-details="auto" />
        <EButton variant="secondary" size="small" :disabled="busy" @click="saveAmounts(order)">
          {{ t('common.save') }}
        </EButton>
      </div>

      <div class="order-actions">
        <a v-if="order.invoice?.url" :href="resolveMediaPreviewUrl(order.invoice.url)" target="_blank" rel="noopener">
          {{ t('repairOrders.invoice') }}
        </a>
        <label v-if="canUploadInvoice(order)" class="invoice-upload">
          <input type="file" accept="application/pdf" hidden :disabled="busy" @change="uploadInvoice(order, $event)" />
          <span class="link">{{ order.invoice ? t('repairOrders.replaceInvoice') : t('repairOrders.uploadInvoice') }}</span>
        </label>
        <EButton
          v-for="next in order.allowed_transitions"
          :key="next"
          variant="primary"
          size="small"
          :disabled="busy"
          @click="transition(order, next)"
        >
          {{ t(`repairOrders.supplierAction.${next}`) }}
        </EButton>
      </div>
    </article>

    <v-alert v-if="actionError" type="error" variant="tonal" :text="actionError" class="mt-3" />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { comboPartsText } from '@/utils/workshopComboParts'
import { useI18n } from 'vue-i18n'
import {
  listSupplierRepairOrders,
  transitionSupplierRepairOrder,
  updateSupplierRepairOrder,
  uploadSupplierRepairOrderInvoice,
  type RepairOrder,
  type RepairOrderStatus,
} from '@/api/repairOrders'
import { resolveMediaPreviewUrl } from '@/api/media'
import { useToast } from '@/composables/useToast'
import { EButton, ETextField } from '@/components/form/base'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'

const route = useRoute()
const { t } = useI18n()
const toast = useToast()

const companyId = computed(() => route.params.companyId as string)
const loading = ref(true)
const busy = ref(false)
const loadError = ref('')
const actionError = ref('')
const orders = ref<RepairOrder[]>([])
const drafts = reactive<Record<string, { estimated_total: string; final_amount: string }>>({})

const isOpen = (order: RepairOrder) => !['completed', 'cancelled'].includes(order.status)
const canEstimate = (order: RepairOrder) => ['received', 'in_progress', 'quote_needed'].includes(order.status)
const canUploadInvoice = (order: RepairOrder) => !['submitted', 'cancelled'].includes(order.status)

function apiError(err: unknown, fallback: string): string {
  return (err as { response?: { data?: { error?: string } } })?.response?.data?.error || fallback
}

function remember(list: RepairOrder[]) {
  orders.value = list
  for (const order of list) {
    drafts[order.id] = { estimated_total: order.estimated_total ?? '', final_amount: order.final_amount ?? '' }
  }
}

function replace(updated: RepairOrder) {
  remember(orders.value.map((order) => (order.id === updated.id ? updated : order)))
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    remember(await listSupplierRepairOrders(companyId.value))
  } catch (err) {
    loadError.value = apiError(err, t('repairOrders.errorLoad'))
  } finally {
    loading.value = false
  }
}

async function run(action: () => Promise<RepairOrder>) {
  busy.value = true
  actionError.value = ''
  try {
    replace(await action())
    toast.success(t('repairOrders.saved'))
  } catch (err) {
    actionError.value = apiError(err, t('repairOrders.errorSave'))
  } finally {
    busy.value = false
  }
}

function saveAmounts(order: RepairOrder) {
  const draft = drafts[order.id]
  const payload: { estimated_total?: string | null; final_amount: string | null } = {
    final_amount: draft.final_amount === '' ? null : draft.final_amount,
  }
  if (canEstimate(order)) payload.estimated_total = draft.estimated_total === '' ? null : draft.estimated_total
  return run(() => updateSupplierRepairOrder(companyId.value, order.id, payload))
}

function transition(order: RepairOrder, status: RepairOrderStatus) {
  const finalAmount = status === 'shipped' && drafts[order.id].final_amount !== '' ? drafts[order.id].final_amount : undefined
  return run(() => transitionSupplierRepairOrder(companyId.value, order.id, status, finalAmount))
}

function uploadInvoice(order: RepairOrder, event: Event) {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  input.value = ''
  if (file) return run(() => uploadSupplierRepairOrderInvoice(companyId.value, order.id, file))
}

onMounted(load)
</script>

<style scoped>
.order-card {
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  padding: 16px;
  margin-bottom: 16px;
}

.order-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 8px;
}

.order-facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 12px;
  font-size: 14px;
  margin: 0 0 8px;
}

.order-facts dt {
  color: #6b7280;
}

.order-facts dd {
  margin: 0;
}

.pre {
  white-space: pre-line;
}

.ticket-list {
  margin: 8px 0;
  padding-left: 20px;
  font-size: 14px;
}

.muted {
  color: #6b7280;
  font-size: 13px;
}

.order-edit,
.order-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  margin-top: 12px;
}

.order-edit > * {
  flex: 1 1 200px;
}

.order-edit > button {
  flex: 0 0 auto;
}

.invoice-upload .link {
  color: #1d4ed8;
  cursor: pointer;
  text-decoration: underline;
}

.status-chip {
  border-radius: 999px;
  background: #f3f4f6;
  padding: 2px 8px;
  font-size: 12px;
  font-weight: 600;
}

.status-chip.quote_needed {
  background: #fef3c7;
  color: #92400e;
}
</style>
