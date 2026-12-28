<template>
  <EDialog v-model="open" :max-width="960" scrollable :title="t('repairOrders.title')">
    <ELoadingState v-if="loading" variant="inline" :message="t('common.loading')" />

    <template v-else-if="!form">
      <p class="hint">{{ t('repairOrders.hint') }}</p>
      <EEmptyState v-if="orders.length === 0" :title="t('repairOrders.empty')" />
      <table v-else class="data-table">
        <thead>
          <tr>
            <th>{{ t('repairOrders.columns.company') }}</th>
            <th>{{ t('repairOrders.columns.status') }}</th>
            <th>{{ t('repairOrders.columns.tickets') }}</th>
            <th>{{ t('repairOrders.columns.amounts') }}</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="order in orders" :key="order.id">
            <td>{{ order.supplier_company?.name || '—' }}</td>
            <td>
              <span :class="['status-chip', order.status]">{{ t(`repairOrders.status.${order.status}`) }}</span>
            </td>
            <td>
              <div v-for="ticket in order.tickets" :key="ticket.id" class="ticket-line">
                {{ ticket.material_item.name }}<span v-if="ticket.serial_number" class="muted"> · {{ ticket.serial_number }}</span>
                <span v-if="ticket.combo_parts?.length" class="muted"> · {{ t('workshop.comboParts.only', { parts: comboPartsText(ticket.combo_parts) }) }}</span>
              </div>
            </td>
            <td class="amounts">
              <div v-if="order.cost_cap">{{ t('repairOrders.costCap') }}: CHF {{ order.cost_cap }}</div>
              <div v-if="order.estimated_total">{{ t('repairOrders.estimatedTotal') }}: CHF {{ order.estimated_total }}</div>
              <div v-if="order.final_amount">{{ t('repairOrders.finalAmount') }}: CHF {{ order.final_amount }}</div>
              <a v-if="order.invoice?.url" :href="resolveMediaPreviewUrl(order.invoice.url)" target="_blank" rel="noopener">
                {{ t('repairOrders.invoice') }}
              </a>
            </td>
            <td class="actions">
              <EButton v-if="order.status === 'draft'" variant="secondary" size="small" @click="edit(order)">
                {{ t('common.edit') }}
              </EButton>
              <EButton
                v-for="next in order.allowed_transitions"
                :key="next"
                :variant="next === 'cancelled' ? 'danger' : 'primary'"
                size="small"
                :disabled="busy"
                @click="transition(order, next)"
              >
                {{ t(`repairOrders.departmentAction.${next}`) }}
              </EButton>
            </td>
          </tr>
        </tbody>
      </table>
    </template>

    <form v-else id="repair-order-form" class="order-form" @submit.prevent="save(false)">
      <ESelect
        :model-value="form.supplier_company_id"
        :items="companyItems"
        :label="t('repairOrders.columns.company')"
        hide-details="auto"
        @update:model-value="selectCompany"
      />
      <fieldset class="tickets-fieldset">
        <legend>{{ t('repairOrders.columns.tickets') }}</legend>
        <p v-if="eligibleTickets.length === 0" class="hint">{{ t('repairOrders.noEligibleTickets') }}</p>
        <div v-for="ticket in eligibleTickets" :key="ticket.id">
          <ECheckbox
            :model-value="form.ticket_ids.includes(ticket.id)"
            :label="`${ticket.material_item.name} · ${ticket.title}`"
            hide-details
            @update:model-value="toggleTicket(ticket.id, $event)"
          />
          <WorkshopComboParts
            v-if="form.ticket_ids.includes(ticket.id)"
            class="ticket-parts"
            :ticket="ticket"
            @updated="onPartsUpdated"
          />
        </div>
      </fieldset>
      <ESelect
        v-model="form.delivery_method"
        :items="deliveryItems"
        :label="t('repairOrders.deliveryMethod')"
        clearable
        hide-details="auto"
      />
      <ETextarea v-model="form.return_address" :label="t('repairOrders.returnAddress')" rows="2" hide-details="auto" />
      <ETextField
        v-model="form.cost_cap"
        type="number"
        :label="t('repairOrders.costCap')"
        :hint="t('repairOrders.costCapHint')"
        persistent-hint
      />
      <ETextarea v-model="form.note" :label="t('repairOrders.note')" rows="2" hide-details="auto" />
    </form>

    <v-alert v-if="error" type="error" variant="tonal" :text="error" class="mt-3" />

    <template #actions>
      <template v-if="form">
        <EButton variant="secondary" size="small" @click="form = null">{{ t('common.back') }}</EButton>
        <EButton variant="secondary" size="small" :disabled="busy" @click="save(false)">
          {{ t('repairOrders.saveDraft') }}
        </EButton>
        <EButton variant="primary" size="small" :disabled="busy || !canSubmit" @click="save(true)">
          {{ t('repairOrders.saveAndSubmit') }}
        </EButton>
      </template>
      <template v-else>
        <EButton variant="secondary" size="small" @click="open = false">{{ t('common.close') }}</EButton>
        <EButton variant="primary" size="small" @click="edit(null)">{{ t('repairOrders.new') }}</EButton>
      </template>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  createDepartmentRepairOrder,
  listDepartmentRepairOrders,
  transitionDepartmentRepairOrder,
  updateDepartmentRepairOrder,
  type RepairOrder,
  type RepairOrderDeliveryMethod,
  type RepairOrderStatus,
} from '@/api/repairOrders'
import { listSupplierRepairCompanies, type SupplierRepairCompany } from '@/api/supplierShop'
import { getWorkshopTickets, type WorkshopTicket } from '@/api/workshop'
import { resolveMediaPreviewUrl } from '@/api/media'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'
import { EButton, ECheckbox, EDialog, ESelect, ETextarea, ETextField } from '@/components/form/base'
import WorkshopComboParts from '@/components/workshop/WorkshopComboParts.vue'
import { comboPartsText } from '@/utils/workshopComboParts'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'

const props = defineProps<{ departmentId: string }>()
const emit = defineEmits<{ close: []; changed: [] }>()

const { t } = useI18n()
const toast = useToast()
const { confirm } = useConfirm()

interface DraftForm {
  id: string | null
  supplier_company_id: string | null
  ticket_ids: string[]
  delivery_method: RepairOrderDeliveryMethod | null
  return_address: string
  cost_cap: string
  note: string
}

const open = ref(true)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const orders = ref<RepairOrder[]>([])
const companies = ref<SupplierRepairCompany[]>([])
const tickets = ref<WorkshopTicket[]>([])
const form = ref<DraftForm | null>(null)

watch(open, (value) => {
  if (!value) emit('close')
})

const companyItems = computed(() =>
  companies.value.map((c) => ({ title: c.is_favorite ? `★ ${c.name}` : c.name, value: c.id })),
)

const deliveryItems = computed(() => [
  { title: t('repairOrders.delivery.shipping'), value: 'shipping' as const },
  { title: t('repairOrders.delivery.dropoff'), value: 'dropoff' as const },
])

/** Externe, noch nicht gesendete Tickets ohne anderen Auftrag (gleiche Regel wie im Backend). */
const eligibleTickets = computed(() =>
  tickets.value.filter(
    (ticket) =>
      ['external_repair', 'external_cleaning'].includes(ticket.strategy) &&
      [null, 'planning', 'ready'].includes(ticket.phase) &&
      !['completed', 'cancelled'].includes(ticket.status) &&
      (!ticket.repair_order_id || ticket.repair_order_id === form.value?.id),
  ),
)

const canSubmit = computed(() => !!form.value?.supplier_company_id && (form.value?.ticket_ids.length ?? 0) > 0)

function apiError(err: unknown, fallback: string): string {
  const data = (err as { response?: { data?: { error?: string } } })?.response?.data
  return data?.error || fallback
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const [o, c, tk] = await Promise.all([
      listDepartmentRepairOrders(props.departmentId),
      listSupplierRepairCompanies(props.departmentId),
      getWorkshopTickets(props.departmentId),
    ])
    orders.value = o
    companies.value = c
    tickets.value = tk
  } catch (err) {
    error.value = apiError(err, t('repairOrders.errorLoad'))
  } finally {
    loading.value = false
  }
}

function edit(order: RepairOrder | null) {
  error.value = ''
  form.value = {
    id: order?.id ?? null,
    supplier_company_id: order?.supplier_company?.id ?? null,
    ticket_ids: order?.tickets.map((ticket) => ticket.id) ?? [],
    delivery_method: order?.delivery_method ?? null,
    return_address: order?.return_address ?? '',
    cost_cap: order?.cost_cap ?? '',
    note: order?.note ?? '',
  }
}

/** Übernimmt das Standard-Kostendach der Firma, solange der Verein kein eigenes eingegeben hat. */
function selectCompany(value: unknown) {
  if (!form.value) return
  const capOf = (id: string | null) => companies.value.find((c) => c.id === id)?.default_cost_cap ?? ''
  const next = typeof value === 'string' ? value : null
  if (form.value.cost_cap === '' || form.value.cost_cap === capOf(form.value.supplier_company_id)) {
    form.value.cost_cap = capOf(next)
  }
  form.value.supplier_company_id = next
}

function toggleTicket(id: string, checked: boolean | null) {
  if (!form.value) return
  form.value.ticket_ids = checked
    ? [...new Set([...form.value.ticket_ids, id])]
    : form.value.ticket_ids.filter((ticketId) => ticketId !== id)
}

function onPartsUpdated(updated: WorkshopTicket) {
  tickets.value = tickets.value.map((ticket) => (ticket.id === updated.id ? updated : ticket))
  emit('changed')
}

async function save(submit: boolean) {
  if (!form.value) return
  busy.value = true
  error.value = ''
  const { id, ...fields } = form.value
  const payload = { ...fields, cost_cap: fields.cost_cap === '' ? null : fields.cost_cap }
  try {
    let order = id
      ? await updateDepartmentRepairOrder(props.departmentId, id, payload)
      : await createDepartmentRepairOrder(props.departmentId, payload)
    // Der Entwurf existiert jetzt; scheitert das Erteilen, ändert ein neuer Versuch ihn statt ihn doppelt anzulegen.
    form.value.id = order.id
    if (submit) {
      order = await transitionDepartmentRepairOrder(props.departmentId, order.id, 'submitted')
      toast.success(t('repairOrders.submitted'))
    }
    form.value = null
    emit('changed')
    await load()
  } catch (err) {
    error.value = apiError(err, t('repairOrders.errorSave'))
  } finally {
    busy.value = false
  }
}

async function transition(order: RepairOrder, status: RepairOrderStatus) {
  if (status === 'cancelled') {
    const ok = await confirm({
      title: t('repairOrders.cancelTitle'),
      message: t('repairOrders.cancelMessage'),
      confirmText: t('repairOrders.departmentAction.cancelled'),
      cancelText: t('common.cancel'),
      variant: 'danger',
    })
    if (!ok) return
  }
  busy.value = true
  error.value = ''
  try {
    await transitionDepartmentRepairOrder(props.departmentId, order.id, status)
    emit('changed')
    await load()
  } catch (err) {
    error.value = apiError(err, t('repairOrders.errorSave'))
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.hint,
.muted {
  color: #6b7280;
  font-size: 14px;
}

.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}

.data-table th,
.data-table td {
  border-bottom: 1px solid #e5e7eb;
  padding: 8px;
  text-align: left;
  vertical-align: top;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  justify-content: flex-end;
}

.status-chip {
  border-radius: 999px;
  background: #f3f4f6;
  padding: 2px 8px;
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.status-chip.quote_needed {
  background: #fef3c7;
  color: #92400e;
}

.status-chip.completed {
  background: #dcfce7;
  color: #166534;
}

.order-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.tickets-fieldset {
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  padding: 12px;
}

.ticket-parts {
  margin: 0 0 12px 32px;
}

.tickets-fieldset legend {
  padding: 0 4px;
  font-size: 14px;
}
</style>
