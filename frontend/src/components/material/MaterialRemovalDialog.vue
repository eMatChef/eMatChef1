<template>
  <EDialog v-model="open" :max-width="560" :title="t('components.materialRemoval.title')">
    <div class="material-removal">
      <ESelect v-model="kind" :label="t('components.materialMovements.kind')" :items="kindItems" hide-details />

      <p v-if="kind === 'sold' && foreignCount > 0" class="text-medium-emphasis">{{ t('components.materialRemoval.foreignHint') }}</p>
      <p v-if="rows.length === 0" role="alert">{{ t('components.materialRemoval.noStock') }}</p>
      <template v-else>
        <ETextField
          :model-value="total || ''"
          type="number"
          min="0"
          :max="available"
          :label="t('components.materialRemoval.total', { max: available })"
          hide-details
          data-testid="removal-total"
          @update:model-value="distribute(toQty($event))"
        />
        <v-table v-if="rows.length > 1" density="comfortable">
          <thead>
            <tr>
              <th>{{ t('components.materialMovements.batch') }}</th>
              <th class="text-right">{{ t('components.materialRemoval.stock') }}</th>
              <th>{{ t('components.materialMovements.qty') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="batch in rows" :key="batch.id" data-testid="removal-row">
              <td>{{ batchLabel(batch) }}</td>
              <td class="text-right">{{ batch.qty }}</td>
              <td>
                <ETextField
                  :model-value="parts[batch.id] || ''"
                  type="number"
                  min="0"
                  :max="batch.qty"
                  :aria-label="`${t('components.materialMovements.qty')} ${batchLabel(batch)}`"
                  hide-details
                  @update:model-value="parts = { ...parts, [batch.id]: toQty($event) }"
                />
              </td>
            </tr>
          </tbody>
        </v-table>
        <p v-if="tooMuch" role="alert">{{ t('components.materialRemoval.tooMuch') }}</p>

        <template v-if="kind === 'sold'">
          <EAutocomplete
            v-model="buyerId"
            :label="t('components.materialRemoval.buyer')"
            :placeholder="t('components.batchOwnership.ownerAddressSearch')"
            :items="buyers"
            :no-filter="false"
            hide-details
          />
          <ETextField v-model="price" :label="t('components.materialRemoval.price')" inputmode="decimal" hide-details data-testid="removal-price" />
        </template>
        <ETextField v-model="reason" :label="t('components.materialMovements.reason')" :placeholder="t('common.optional')" hide-details />
      </template>
    </div>
    <template #actions>
      <EButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton :disabled="!valid" :loading="isSaving" data-testid="removal-confirm" @click="save">{{ t('components.materialRemoval.book') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EAutocomplete, EButton, EDialog, ESelect, ETextField } from '@/components/form/base'
import { getAddresses } from '@/api/addresses'
import { bookMaterialRemoval, type MaterialBatch, type MaterialRemovalKind } from '@/api/materials'
import { useToast } from '@/composables/useToast'

/** Verkauf, Entsorgung, Verbrauch oder Verlust buchen (knowledge/02_core/07_Material-Bestand-und-Chargen.md). */
const props = defineProps<{ materialId: string; departmentId: string; batches: readonly MaterialBatch[] }>()
const emit = defineEmits<{ booked: [] }>()
const open = defineModel<boolean>({ required: true })

const { t } = useI18n()
const toast = useToast()

const kind = ref<MaterialRemovalKind>('sold')
const parts = ref<Record<string, number>>({})
const buyerId = ref<string | null>(null)
const buyers = ref<{ value: string; title: string }[]>([])
const price = ref('')
const reason = ref('')
const isSaving = ref(false)

const kindItems = computed(() =>
  (['sold', 'disposed', 'consumed', 'lost'] as const).map((value) => ({ value, title: t(`components.materialMovements.kinds.${value}`) })),
)
const inStock = computed(() => props.batches.filter((b) => b.status === 'active' && b.qty > 0))
const isForeign = (b: MaterialBatch) => (b.owner_kind ?? 'self') !== 'self'
const foreignCount = computed(() => inStock.value.filter(isForeign).length)
/** Reihenfolge wie im Backend: früher ablaufende zuerst, sonst älteste. */
const rows = computed(() => {
  const key = (b: MaterialBatch) => `${b.expiry_date?.slice(0, 10) ?? '9999'}|${b.acquired_on.slice(0, 10)}|${b.id}`
  return inStock.value.filter((b) => kind.value !== 'sold' || !isForeign(b)).sort((a, b) => (key(a) < key(b) ? -1 : 1))
})
const available = computed(() => rows.value.reduce((sum, b) => sum + b.qty, 0))
const total = computed(() => rows.value.reduce((sum, b) => sum + (parts.value[b.id] ?? 0), 0))
const tooMuch = computed(() => rows.value.some((b) => (parts.value[b.id] ?? 0) > b.qty))
const priceValue = computed(() => price.value.trim().replace(',', '.'))
const valid = computed(
  () =>
    total.value > 0 &&
    !tooMuch.value &&
    (kind.value !== 'sold' || (buyerId.value !== null && priceValue.value !== '' && Number(priceValue.value) >= 0)),
)

function toQty(value: unknown): number {
  return Math.max(0, Math.trunc(Number(value) || 0))
}

/** Menge auf die Chargen verteilen; was zu viel ist, bleibt bei der letzten und wird dort gemeldet. */
function distribute(qty: number) {
  const next: Record<string, number> = {}
  rows.value.forEach((batch, index) => {
    const part = index === rows.value.length - 1 ? qty : Math.min(qty, batch.qty)
    next[batch.id] = part
    qty -= part
  })
  parts.value = next
}

function batchLabel(batch: MaterialBatch): string {
  return batch.serial_number || batch.label || new Date(batch.acquired_on).toLocaleDateString('de-CH')
}

watch(kind, () => distribute(total.value))
watch(
  open,
  async (isOpen) => {
    if (!isOpen) return
    kind.value = 'sold'
    parts.value = {}
    buyerId.value = null
    reason.value = ''
    price.value = rows.value.find((b) => b.resale_price)?.resale_price ?? ''
    try {
      buyers.value = (await getAddresses(props.departmentId)).addresses.map((a) => ({ value: a.id, title: a.name || a.company || a.id }))
    } catch {
      toast.error(t('components.materialRemoval.errBuyers'))
    }
  },
  { immediate: true },
)

async function save() {
  if (!valid.value || isSaving.value) return
  isSaving.value = true
  try {
    await bookMaterialRemoval(props.materialId, {
      kind: kind.value,
      parts: rows.value.filter((b) => parts.value[b.id] > 0).map((b) => ({ batch_id: b.id, qty: parts.value[b.id] })),
      reason: reason.value.trim() || null,
      ...(kind.value === 'sold' ? { sale_price: priceValue.value, buyer_address_id: buyerId.value } : {}),
    })
    open.value = false
    emit('booked')
  } catch (err) {
    const message = (err as { response?: { data?: { error?: string } } }).response?.data?.error
    toast.error(message || t('components.materialRemoval.errBook'))
  } finally {
    isSaving.value = false
  }
}
</script>

<style scoped>
.material-removal {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
</style>
