<template>
  <div class="material-movements">
    <EButton v-if="canBook" class="material-movements__book" size="small" data-testid="movement-book" @click="removalOpen = true">
      {{ t('components.materialRemoval.open') }}
    </EButton>
    <p v-if="sales" data-testid="movement-sales">
      {{ t('components.materialMovements.sales', { qty: sales.qty, revenue: sales.revenue }) }}
      <template v-if="sales.cost !== null">{{ t('components.materialMovements.salesCost', { cost: sales.cost, difference: sales.difference }) }}</template>
      <template v-else>{{ t('components.materialMovements.salesNoCost') }}</template>
    </p>
    <ESelect
      v-if="batches.length > 1"
      v-model="batchId"
      class="material-movements__filter"
      :label="t('components.materialMovements.batch')"
      :items="batchItems"
      hide-details
    />

    <p v-if="failed" role="alert">{{ t('components.materialMovements.errLoad') }}</p>
    <p v-else-if="!isLoading && items.length === 0">{{ t('components.materialMovements.empty') }}</p>
    <v-table v-else density="comfortable">
      <thead>
        <tr>
          <th>{{ t('components.materialMovements.date') }}</th>
          <th>{{ t('components.materialMovements.kind') }}</th>
          <th class="text-right">{{ t('components.materialMovements.qty') }}</th>
          <th class="text-right">{{ t('components.materialMovements.balance') }}</th>
          <th>{{ t('components.materialMovements.batch') }}</th>
          <th>{{ t('components.materialMovements.reason') }}</th>
          <th>{{ t('components.materialMovements.person') }}</th>
          <th v-if="canManage"></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in items" :key="item.id" data-testid="movement-row">
          <td>{{ formatDate(item.occurred_at) }}</td>
          <td>
            {{ t(`components.materialMovements.kinds.${item.kind}`) }}
            <span v-if="item.reversed" class="text-medium-emphasis">({{ t('components.materialMovements.reversed') }})</span>
          </td>
          <td class="text-right">{{ item.qty > 0 ? `+${item.qty}` : item.qty }}</td>
          <td class="text-right">{{ item.balance }}</td>
          <td>{{ batchLabel(item.batch) }}</td>
          <td>
            {{ item.reason }}
            <div v-if="item.sale_price !== null">
              {{ t('components.materialMovements.saleInfo', { buyer: item.buyer_name || '–', price: item.sale_price }) }}
            </div>
          </td>
          <td>{{ item.user_name || t('components.logHistoryPanel.userSystem') }}</td>
          <td v-if="canManage" class="text-right">
            <EButton v-if="item.reversible" variant="secondary" size="small" data-testid="movement-reverse" @click="openReverse(item)">
              {{ t('components.materialMovements.reverse') }}
            </EButton>
          </td>
        </tr>
      </tbody>
    </v-table>
    <EButton v-if="nextOffset !== null" variant="secondary" size="small" :loading="isLoading" @click="load(true)">
      {{ t('components.logHistoryPanel.loadMore') }}
    </EButton>

    <EDialog v-model="dialogOpen" :max-width="480" :title="t('components.materialMovements.reverseTitle')">
      <p>{{ t('components.materialMovements.reverseHint') }}</p>
      <ETextField v-model="reason" :label="t('components.materialMovements.reasonRequired')" data-testid="movement-reason" />
      <template #actions>
        <EButton variant="secondary" @click="dialogOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton :disabled="!reason.trim()" :loading="isSaving" data-testid="movement-confirm" @click="confirmReverse">
          {{ t('components.materialMovements.reverse') }}
        </EButton>
      </template>
    </EDialog>

    <MaterialRemovalDialog
      v-if="canBook"
      v-model="removalOpen"
      :material-id="materialId"
      :department-id="departmentId"
      :batches="batches"
      @booked="onBooked"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, EDialog, ESelect, ETextField } from '@/components/form/base'
import { getMaterialMovements, reverseMaterialMovement, type MaterialBatch, type MaterialMovement, type MaterialSales } from '@/api/materials'
import MaterialRemovalDialog from '@/components/material/MaterialRemovalDialog.vue'
import { useToast } from '@/composables/useToast'

/** Bewegungsbuch eines Artikels (knowledge/02_core/07_Material-Bestand-und-Chargen.md). */
type BatchRef = { id: string; label?: string | null; serial_number?: string | null; acquired_on?: string | null }
const props = defineProps<{
  materialId: string
  departmentId: string
  batches: readonly MaterialBatch[]
  canManage: boolean
  /** Verkauf, Entsorgung, Verbrauch und Verlust bucht nur der Materialchef */
  canBook: boolean
}>()
const emit = defineEmits<{ changed: [] }>()

const { t } = useI18n()
const toast = useToast()

const items = ref<MaterialMovement[]>([])
const sales = ref<MaterialSales | null>(null)
const removalOpen = ref(false)
const nextOffset = ref<number | null>(null)
const batchId = ref('')
const isLoading = ref(false)
const failed = ref(false)
const isSaving = ref(false)
const dialogOpen = ref(false)
const selected = ref<MaterialMovement | null>(null)
const reason = ref('')

const batchItems = computed(() => [
  { title: t('components.materialMovements.allBatches'), value: '' },
  ...props.batches.map((b) => ({ title: batchLabel(b), value: b.id })),
])

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString('de-CH')
}

function batchLabel(batch: BatchRef): string {
  return batch.serial_number || batch.label || (batch.acquired_on ? formatDate(batch.acquired_on) : batch.id)
}

let request = 0
async function load(more = false) {
  const current = ++request
  isLoading.value = true
  failed.value = false
  try {
    const page = await getMaterialMovements(props.materialId, { batchId: batchId.value, offset: more ? (nextOffset.value ?? 0) : 0 })
    if (current !== request) return
    items.value = more ? [...items.value, ...page.items] : page.items
    nextOffset.value = page.next_offset
    sales.value = page.sales
  } catch {
    if (current === request) failed.value = true
  } finally {
    if (current === request) isLoading.value = false
  }
}

watch([() => props.materialId, batchId], () => load(), { immediate: true })

function onBooked() {
  emit('changed')
  void load()
}

function openReverse(item: MaterialMovement) {
  selected.value = item
  reason.value = ''
  dialogOpen.value = true
}

async function confirmReverse() {
  if (!selected.value || !reason.value.trim() || isSaving.value) return
  isSaving.value = true
  try {
    await reverseMaterialMovement(props.materialId, selected.value.id, reason.value.trim())
    dialogOpen.value = false
    emit('changed')
    await load()
  } catch (err) {
    const message = (err as { response?: { data?: { error?: string } } }).response?.data?.error
    toast.error(message || t('components.materialMovements.errReverse'))
  } finally {
    isSaving.value = false
  }
}
</script>

<style scoped>
.material-movements__book {
  margin-bottom: 12px;
}
.material-movements__filter {
  max-width: 320px;
  margin-bottom: 12px;
}
</style>
