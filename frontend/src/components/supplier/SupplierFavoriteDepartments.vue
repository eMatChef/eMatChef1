<template>
  <section class="form-section supplier-favorites">
    <h2 class="form-section-title">{{ t('supplierProfile.favorites.title') }}</h2>
    <p class="form-hint section-intro">{{ t('supplierProfile.favorites.intro') }}</p>

    <ESwitch
      :model-value="onlyFavorites"
      :label="t('supplierProfile.favorites.onlyFavoriteOrders')"
      :hint="t('supplierProfile.favorites.onlyFavoriteOrdersHint')"
      persistent-hint
      :disabled="!canEdit || saving"
      data-testid="only-favorite-orders"
      @update:model-value="onOnlyFavoritesChange"
    />

    <EAutocomplete
      v-if="canEdit"
      v-model:search="search"
      :model-value="null"
      :items="searchResults"
      item-title="label"
      item-value="id"
      :label="t('supplierProfile.favorites.addLabel')"
      :placeholder="t('supplierProfile.favorites.addPlaceholder')"
      :loading="searching"
      no-filter
      hide-details="auto"
      class="favorite-search"
      @update:model-value="onPick"
    />

    <p v-if="!departments.length" class="form-hint">{{ t('supplierProfile.favorites.empty') }}</p>
    <ul v-else class="favorite-list">
      <li v-for="d in departments" :key="d.id" class="favorite-row">
        <span class="favorite-name">
          <v-icon icon="mdi-star" size="16" color="amber-darken-2" aria-hidden="true" />
          {{ d.name }} <span class="favorite-org">({{ d.organisation_name }})</span>
        </span>
        <ETextField
          :model-value="d.discount_percent ?? ''"
          type="number"
          min="0"
          max="100"
          step="0.01"
          :label="t('supplierProfile.favorites.discountPercent')"
          :disabled="!canEdit || saving"
          hide-details
          class="favorite-condition"
          @change="saveCondition(d, 'discount_percent', $event)"
        />
        <ETextField
          :model-value="d.default_cost_cap ?? ''"
          type="number"
          min="0"
          step="0.01"
          :label="t('supplierProfile.favorites.defaultCostCap')"
          :disabled="!canEdit || saving"
          hide-details
          class="favorite-condition"
          @change="saveCondition(d, 'default_cost_cap', $event)"
        />
        <EButton
          v-if="canEdit"
          variant="text"
          size="small"
          :disabled="saving"
          :aria-label="t('supplierProfile.favorites.remove', { name: d.name })"
          @click="setFavorite(d.id, false)"
        >
          {{ t('supplierProfile.favorites.removeShort') }}
        </EButton>
      </li>
    </ul>
    <p v-if="error" class="form-error">{{ error }}</p>
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  listSupplierFavoriteDepartments,
  patchSupplierCompany,
  setSupplierFavoriteDepartment,
  type SupplierFavoriteConditions,
  type SupplierFavoriteDepartment,
} from '@/api/supplierCompanies'
import { searchPublicDepartmentsGlobal } from '@/api/publicDepartments'
import { EAutocomplete, EButton, ESwitch, ETextField } from '@/components/form/base'

const props = defineProps<{
  companyId: string
  canEdit: boolean
  onlyFavoriteOrders: boolean
}>()

const { t } = useI18n()
const departments = ref<SupplierFavoriteDepartment[]>([])
const onlyFavorites = ref(props.onlyFavoriteOrders)
const saving = ref(false)
const error = ref('')
const search = ref<string | null>('')
const searching = ref(false)
const searchResults = ref<Array<{ id: string; label: string }>>([])
let searchSeq = 0

watch(() => props.onlyFavoriteOrders, (v) => { onlyFavorites.value = v })

watch(search, async (q) => {
  const query = (q ?? '').trim()
  const seq = ++searchSeq
  if (query.length < 2) {
    searchResults.value = []
    return
  }
  searching.value = true
  try {
    const res = await searchPublicDepartmentsGlobal(query, '')
    if (seq !== searchSeq) return
    searchResults.value = [...res.in_organisation, ...res.other_organisations]
      .filter((d) => !departments.value.some((f) => f.id === d.id))
      .map((d) => ({ id: d.id, label: `${d.name} (${d.organisation_name})` }))
  } catch {
    searchResults.value = []
  } finally {
    if (seq === searchSeq) searching.value = false
  }
})

async function run(action: () => Promise<void>) {
  saving.value = true
  error.value = ''
  try {
    await action()
  } catch {
    error.value = t('supplierProfile.favorites.saveFailed')
  } finally {
    saving.value = false
  }
}

function setFavorite(departmentId: string, favorite: boolean, conditions: SupplierFavoriteConditions = {}) {
  return run(async () => {
    departments.value = await setSupplierFavoriteDepartment(props.companyId, departmentId, favorite, conditions)
  })
}

function saveCondition(d: SupplierFavoriteDepartment, field: keyof SupplierFavoriteConditions, event: Event) {
  const value = (event.target as HTMLInputElement).value.trim()
  void setFavorite(d.id, true, { [field]: value === '' ? null : value })
}

function onPick(value: unknown) {
  if (typeof value !== 'string' || !value) return
  search.value = ''
  searchResults.value = []
  void setFavorite(value, true)
}

function onOnlyFavoritesChange(value: boolean | null) {
  const next = value === true
  void run(async () => {
    const { supplier_company } = await patchSupplierCompany(props.companyId, { only_favorite_orders: next })
    onlyFavorites.value = supplier_company.only_favorite_orders
  })
}

onMounted(async () => {
  try {
    departments.value = await listSupplierFavoriteDepartments(props.companyId)
  } catch {
    error.value = t('supplierProfile.favorites.loadFailed')
  }
})
</script>

<style scoped>
.supplier-favorites {
  margin-top: 32px;
}

.form-section-title {
  margin: 0 0 16px;
  font-size: 1.125rem;
  font-weight: 600;
  color: #374151;
}

.section-intro {
  margin: 0 0 16px;
}

.form-error {
  margin: 8px 0 0;
  color: #b91c1c;
  font-size: 0.875rem;
}

.favorite-search {
  margin-top: 16px;
}

.favorite-list {
  list-style: none;
  margin: 12px 0 0;
  padding: 0;
}

.favorite-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
  padding: 8px 0;
  border-bottom: 1px solid #e5e7eb;
}

.favorite-name {
  flex: 1 1 200px;
}

.favorite-condition {
  flex: 0 1 170px;
}

.favorite-org {
  color: #6b7280;
  font-size: 13px;
}
</style>
