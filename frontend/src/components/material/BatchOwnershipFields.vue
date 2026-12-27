<template>
  <fieldset class="batch-ownership">
    <legend>{{ t('components.batchOwnership.title') }}</legend>
    <div class="batch-ownership-grid">
      <ESelect
        :model-value="form.origin"
        :label="t('components.batchOwnership.origin')"
        :items="originItems"
        :disabled="ownershipLocked"
        hide-details
        data-testid="batch-origin"
        @update:model-value="form = withOrigin(form, $event as BatchOrigin)"
      />
      <ESelect
        :model-value="form.owner_kind"
        :label="t('components.batchOwnership.owner')"
        :items="ownerItems"
        :disabled="ownershipLocked"
        hide-details
        data-testid="batch-owner-kind"
        @update:model-value="patch({ owner_kind: $event as BatchOwnerKind })"
      />
      <EAutocomplete
        v-if="form.owner_kind === 'department'"
        v-model:search="departmentSearch"
        :model-value="form.owner_department_id"
        :label="t('components.batchOwnership.ownerDepartment')"
        :placeholder="t('components.batchOwnership.ownerDepartmentSearch')"
        :items="departmentItems"
        :loading="departmentsLoading"
        :disabled="ownershipLocked"
        hide-details
        @update:model-value="patch({ owner_department_id: ($event as string | null) ?? null })"
      />
      <EAutocomplete
        v-else-if="form.owner_kind === 'external'"
        :model-value="form.owner_address_id"
        :label="t('components.batchOwnership.ownerAddress')"
        :placeholder="t('components.batchOwnership.ownerAddressSearch')"
        :items="addressItems"
        :no-filter="false"
        :disabled="ownershipLocked"
        hide-details
        @update:model-value="patch({ owner_address_id: ($event as string | null) ?? null })"
      />
      <ETextField
        :model-value="form.receipt_ref"
        :label="t('components.batchOwnership.receiptRef')"
        :placeholder="t('common.optional')"
        maxlength="100"
        hide-details
        @update:model-value="patch({ receipt_ref: String($event ?? '') })"
      />
      <ETextField
        v-if="form.owner_kind === 'self'"
        :model-value="form.resale_price"
        :label="t('components.batchOwnership.resalePrice')"
        :placeholder="t('common.optional')"
        inputmode="decimal"
        hide-details
        @update:model-value="patch({ resale_price: String($event ?? '') })"
      />
    </div>
    <p v-if="ownershipLocked" class="batch-ownership-hint">{{ t('components.batchOwnership.lockedHint') }}</p>
    <p v-else-if="form.owner_kind !== 'self'" class="batch-ownership-hint">{{ t('components.batchOwnership.returnHint') }}</p>
  </fieldset>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EAutocomplete, ESelect, ETextField } from '@/components/form/base'
import { getAddresses, type Address } from '@/api/addresses'
import { searchJoinableDepartments } from '@/api/joinRequests'
import type { BatchOrigin, BatchOwnerKind } from '@/api/materials'
import { withOrigin, type BatchOwnershipForm } from '@/utils/batchOwnership'

const props = defineProps<{
  departmentId: string
  /** Name des gespeicherten Eigentümers, bis die Suche ihn liefert */
  ownerName?: string | null
  /** Eigentümer und Herkunft bestehender Chargen ändert nur der Materialchef */
  ownershipLocked?: boolean
}>()

const form = defineModel<BatchOwnershipForm>({ required: true })
const { t } = useI18n()

const originItems = computed(() =>
  (['purchase', 'loan', 'donation', 'own'] as const).map((value) => ({ value, title: t(`components.batchOwnership.origins.${value}`) })),
)
const ownerItems = computed(() =>
  (['self', 'department', 'external'] as const)
    .filter((value) => value !== 'self' || form.value.origin !== 'loan')
    .map((value) => ({ value, title: t(`components.batchOwnership.owners.${value}`) })),
)

type Item = { value: string; title: string }
const addresses = ref<Address[]>([])
const departments = ref<Item[]>([])
const departmentsLoading = ref(false)
const departmentSearch = ref('')
let searchTimer: ReturnType<typeof setTimeout> | undefined

/** Der gespeicherte Eigentümer bleibt wählbar, auch wenn ihn Adressbuch oder Suche nicht (mehr) liefern. */
function withSaved(items: Item[], savedId: string | null): Item[] {
  return savedId && props.ownerName && !items.some((i) => i.value === savedId)
    ? [{ value: savedId, title: props.ownerName }, ...items]
    : items
}
const savedIds = { department: form.value.owner_department_id, address: form.value.owner_address_id }
const departmentItems = computed(() => withSaved(departments.value, savedIds.department))
const addressItems = computed(() =>
  withSaved(addresses.value.map((a) => ({ value: a.id, title: a.name || a.company || a.id })), savedIds.address),
)

function patch(values: Partial<BatchOwnershipForm>) {
  form.value = { ...form.value, ...values }
}

watch(departmentSearch, (value) => {
  clearTimeout(searchTimer)
  const query = value.trim()
  // Nach der Auswahl steht der Titel im Suchfeld; dann nicht neu suchen
  if (query.length < 2 || departmentItems.value.some((d) => d.title === query)) return
  searchTimer = setTimeout(async () => {
    departmentsLoading.value = true
    try {
      departments.value = (await searchJoinableDepartments(query))
        .filter((d) => d.id !== props.departmentId)
        .map((d) => ({ value: d.id, title: `${d.name} (${d.organisation_name})` }))
    } catch {
      departments.value = []
    } finally {
      departmentsLoading.value = false
    }
  }, 250)
})
onUnmounted(() => clearTimeout(searchTimer))

onMounted(async () => {
  try {
    addresses.value = (await getAddresses(props.departmentId)).addresses ?? []
  } catch {
    addresses.value = []
  }
})
</script>

<style scoped>
.batch-ownership {
  margin: 12px 0;
  padding: 12px 14px;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
}

.batch-ownership legend {
  padding: 0 6px;
  font-size: 0.875rem;
  font-weight: 600;
}

.batch-ownership-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 12px;
}

.batch-ownership-hint {
  margin: 8px 0 0;
  font-size: 0.8125rem;
  color: #6b7280;
}
</style>
