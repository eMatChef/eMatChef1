<template>
  <div class="companies-page">
    <header class="companies-header">
      <div>
        <h1>{{ t('supplierCompaniesAdmin.title') }}</h1>
        <p class="hint">{{ t('supplierCompaniesAdmin.subtitle') }}</p>
      </div>
      <EButton variant="primary" size="small" @click="openCreate">
        {{ t('supplierCompaniesAdmin.create') }}
      </EButton>
    </header>

    <v-alert v-if="loadError" type="error" variant="tonal" class="mb-3" :text="loadError" />
    <ELoadingState v-else-if="loading" variant="page" :message="t('common.loading')" />
    <EEmptyState
      v-else-if="companies.length === 0"
      variant="generic"
      :title="t('supplierCompaniesAdmin.empty')"
    />
    <table v-else class="data-table">
      <thead>
        <tr>
          <th>{{ t('supplierCompaniesAdmin.columns.name') }}</th>
          <th>{{ t('supplierCompaniesAdmin.columns.city') }}</th>
          <th>{{ t('supplierCompaniesAdmin.columns.organisation') }}</th>
          <th>{{ t('supplierCompaniesAdmin.columns.status') }}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="company in companies" :key="company.id">
          <td>{{ company.name }}</td>
          <td>{{ addressField(company, 'city') || '—' }}</td>
          <td>{{ organisationName(company.created_by_organisation_id) }}</td>
          <td>{{ statusLabel(company.status) }}</td>
          <td class="actions">
            <EButton variant="secondary" size="small" @click="openEdit(company)">
              {{ t('common.edit') }}
            </EButton>
            <EButton
              v-if="company.status !== 'suspended'"
              variant="danger"
              size="small"
              :loading="actingId === company.id"
              @click="suspend(company)"
            >
              {{ t('supplierCompaniesAdmin.suspend') }}
            </EButton>
          </td>
        </tr>
      </tbody>
    </table>

    <EDialog v-model="dialogOpen" :max-width="560" persistent>
      <template #title>
        {{ editing ? t('supplierCompaniesAdmin.editTitle') : t('supplierCompaniesAdmin.createTitle') }}
      </template>
      <form id="supplier-company-form" class="company-form" @submit.prevent="save">
        <ETextField v-model="form.name" :label="t('supplierCompaniesAdmin.fields.name')" hide-details="auto" />
        <ESelect
          v-if="!editing && organisationItems.length > 1"
          v-model="form.organisation_id"
          :items="organisationItems"
          :label="t('supplierCompaniesAdmin.fields.organisation')"
          hide-details="auto"
        />
        <div class="row">
          <ETextField v-model="form.street" :label="t('supplierCompaniesAdmin.fields.street')" hide-details="auto" />
          <ETextField v-model="form.street_number" :label="t('supplierCompaniesAdmin.fields.streetNumber')" hide-details="auto" class="short" />
        </div>
        <div class="row">
          <ETextField v-model="form.postal_code" :label="t('supplierCompaniesAdmin.fields.postalCode')" hide-details="auto" class="short" />
          <ETextField v-model="form.city" :label="t('supplierCompaniesAdmin.fields.city')" hide-details="auto" />
        </div>
        <ETextField v-model="form.email" :label="t('supplierCompaniesAdmin.fields.email')" hide-details="auto" />
        <ETextField v-model="form.phone" :label="t('supplierCompaniesAdmin.fields.phone')" hide-details="auto" />
        <fieldset class="capabilities">
          <legend>{{ t('globalAddressesPage.supplierAdminModal.capabilities') }}</legend>
          <ECheckbox
            v-for="option in capabilityOptions"
            :key="option.value"
            :model-value="form.capabilities.includes(option.value)"
            :label="option.label"
            hide-details
            @update:model-value="toggleCapability(option.value, $event)"
          />
        </fieldset>
        <p v-if="!editing" class="hint">{{ t('supplierCompaniesAdmin.createHint') }}</p>
        <v-alert v-if="formError" type="error" variant="tonal" :text="formError" />
      </form>
      <template #actions>
        <EButton variant="secondary" size="small" @click="dialogOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton
          variant="primary"
          size="small"
          type="submit"
          form="supplier-company-form"
          :loading="saving"
          :disabled="saving || !form.name.trim()"
        >
          {{ t('common.save') }}
        </EButton>
      </template>
    </EDialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  createAdminSupplierCompany,
  listAdminSupplierCompanies,
  patchAdminSupplierCompany,
  type AdminSupplierCompany,
} from '@/api/adminSupplierCompanies'
import { getOrganisations, type Organisation } from '@/api/organisations'
import type { SupplierCompanyStatus } from '@/api/supplier'
import { useAuthStore } from '@/stores/auth'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'
import { EButton, ECheckbox, EDialog, ESelect, ETextField } from '@/components/form/base'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import EEmptyState from '@/components/layout/EEmptyState.vue'

const ADDRESS_FIELDS = ['street', 'street_number', 'postal_code', 'city', 'email', 'phone'] as const

const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const authStore = useAuthStore()

const loading = ref(true)
const loadError = ref('')
const companies = ref<AdminSupplierCompany[]>([])
const organisations = ref<Organisation[]>([])
const actingId = ref('')

const dialogOpen = ref(false)
const editing = ref<AdminSupplierCompany | null>(null)
const saving = ref(false)
const formError = ref('')
const form = reactive({
  name: '',
  organisation_id: null as string | null,
  street: '',
  street_number: '',
  postal_code: '',
  city: '',
  email: '',
  phone: '',
  capabilities: ['repairs'] as string[],
})

// Org-/Suborg-Admins setzen keine Department-Verknüpfung (operator); das bleibt beim Superadmin.
const capabilityOptions = computed(() => [
  { value: 'repairs', label: t('globalAddressesPage.supplierAdminModal.capabilityRepairs') },
  { value: 'catalog', label: t('globalAddressesPage.supplierAdminModal.capabilityCatalog') },
  { value: 'delivery', label: t('globalAddressesPage.supplierAdminModal.capabilityDelivery') },
  { value: 'templates', label: t('globalAddressesPage.supplierAdminModal.capabilityTemplates') },
])

const organisationItems = computed(() =>
  organisations.value
    .filter((o) => authStore.canAccessOrganisation(o.id))
    .map((o) => ({ title: o.name, value: o.id })),
)

function toggleCapability(value: string, checked: boolean | null) {
  form.capabilities = checked
    ? [...new Set([...form.capabilities, value])]
    : form.capabilities.filter((c) => c !== value)
}

function addressField(company: AdminSupplierCompany, key: string): string {
  const value = company.address?.[key]
  return typeof value === 'string' ? value : ''
}

function organisationName(id: string | null | undefined): string {
  if (!id) return '—'
  return organisations.value.find((o) => o.id === id)?.name ?? id
}

function statusLabel(status: SupplierCompanyStatus): string {
  if (status === 'active') return t('globalAddressesPage.supplierAdminModal.statusActive')
  if (status === 'suspended') return t('globalAddressesPage.supplierAdminModal.statusSuspended')
  return t('globalAddressesPage.supplierAdminModal.statusPending')
}

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    const [result, orgs] = await Promise.all([listAdminSupplierCompanies(), getOrganisations()])
    companies.value = result.supplier_companies
    organisations.value = orgs
  } catch (err: any) {
    loadError.value = err?.response?.data?.error || t('supplierCompaniesAdmin.errorLoad')
  } finally {
    loading.value = false
  }
}

function openCreate() {
  editing.value = null
  Object.assign(form, { name: '', capabilities: ['repairs'] })
  ADDRESS_FIELDS.forEach((key) => (form[key] = ''))
  form.organisation_id = organisationItems.value.length === 1 ? organisationItems.value[0].value : null
  formError.value = ''
  dialogOpen.value = true
}

function openEdit(company: AdminSupplierCompany) {
  editing.value = company
  form.name = company.name
  form.capabilities = company.capabilities.filter((c) => c !== 'operator')
  ADDRESS_FIELDS.forEach((key) => (form[key] = addressField(company, key)))
  formError.value = ''
  dialogOpen.value = true
}

async function save() {
  saving.value = true
  formError.value = ''
  const address = Object.fromEntries(ADDRESS_FIELDS.map((key) => [key, form[key]]))
  try {
    if (editing.value) {
      await patchAdminSupplierCompany(editing.value.id, {
        name: form.name,
        capabilities: form.capabilities,
        address,
      })
    } else {
      await createAdminSupplierCompany({
        name: form.name,
        capabilities: form.capabilities,
        address,
        organisation_id: form.organisation_id,
      })
    }
    toast.success(t('supplierCompaniesAdmin.saved'))
    dialogOpen.value = false
    await load()
  } catch (err: any) {
    formError.value = err?.response?.data?.error || t('supplierCompaniesAdmin.errorSave')
  } finally {
    saving.value = false
  }
}

async function suspend(company: AdminSupplierCompany) {
  const ok = await confirm.confirm({
    title: t('supplierCompaniesAdmin.suspendTitle'),
    message: t('supplierCompaniesAdmin.suspendMessage', { name: company.name }),
    confirmText: t('supplierCompaniesAdmin.suspend'),
    cancelText: t('common.cancel'),
  })
  if (!ok) return

  actingId.value = company.id
  try {
    await patchAdminSupplierCompany(company.id, { status: 'suspended' })
    toast.success(t('supplierCompaniesAdmin.suspended'))
    await load()
  } catch (err: any) {
    toast.error(err?.response?.data?.error || t('supplierCompaniesAdmin.errorSave'))
  } finally {
    actingId.value = ''
  }
}

onMounted(() => load())
</script>

<style scoped>
.companies-page {
  max-width: 1100px;
}

.companies-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 16px;
}

.companies-header h1 {
  margin: 0;
}

.hint {
  color: #6b7280;
  margin: 8px 0 0;
}

.data-table {
  width: 100%;
  border-collapse: collapse;
}

.data-table th,
.data-table td {
  padding: 10px 12px;
  border-bottom: 1px solid #e5e7eb;
  text-align: left;
}

.data-table th {
  background: #f9fafb;
  font-weight: 600;
}

.actions {
  white-space: nowrap;
  display: flex;
  gap: 6px;
}

.company-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.row {
  display: flex;
  gap: 12px;
}

.row > * {
  flex: 1;
}

.row > .short {
  flex: 0 0 140px;
}

.capabilities {
  border: none;
  padding: 0;
  margin: 0;
}
</style>
