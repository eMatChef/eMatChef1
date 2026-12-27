<template>
  <section class="supplier-api-keys" data-testid="supplier-api-keys">
    <h2 class="form-section-title">{{ t('supplierProfile.apiKeys.title') }}</h2>
    <p class="form-hint">{{ t('supplierProfile.apiKeys.intro') }}</p>

    <ul v-if="keys.length" class="key-list">
      <li v-for="row in keys" :key="row.id" class="key-row">
        <span>
          {{ row.name }}
          <small class="key-meta">
            {{ row.active ? t('supplierProfile.apiKeys.active') : t('supplierProfile.apiKeys.revoked') }} ·
            {{
              row.last_used_at
                ? t('supplierProfile.apiKeys.lastUsed', { date: new Date(row.last_used_at).toLocaleString('de-CH') })
                : t('supplierProfile.apiKeys.neverUsed')
            }}
          </small>
        </span>
        <EButton v-if="row.active" variant="text" size="small" :disabled="busy" @click="revoke(row)">
          {{ t('supplierProfile.apiKeys.revoke') }}
        </EButton>
      </li>
    </ul>

    <form class="key-add" @submit.prevent="create">
      <ETextField v-model="name" :label="t('supplierProfile.apiKeys.name')" hide-details />
      <EButton type="submit" variant="secondary" size="small" :disabled="!name.trim() || busy">
        {{ t('supplierProfile.apiKeys.create') }}
      </EButton>
    </form>
    <v-alert v-if="created" type="success" variant="tonal">
      {{ t('supplierProfile.apiKeys.once') }} <code>{{ created }}</code>
    </v-alert>
    <p v-if="error" class="form-error">{{ error }}</p>
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  createSupplierApiKey,
  listSupplierApiKeys,
  revokeSupplierApiKey,
  type SupplierApiKey,
} from '@/api/supplierApiKeys'
import { EButton, ETextField } from '@/components/form/base'
import { useConfirm } from '@/composables/useConfirm'

const props = defineProps<{ companyId: string }>()

const { t } = useI18n()
const { confirm } = useConfirm()
const keys = ref<SupplierApiKey[]>([])
const name = ref('')
const created = ref('')
const error = ref('')
const busy = ref(false)

async function run(action: () => Promise<void>) {
  busy.value = true
  error.value = ''
  try {
    await action()
  } catch {
    error.value = t('supplierProfile.apiKeys.failed')
  } finally {
    busy.value = false
  }
}

function create() {
  return run(async () => {
    created.value = (await createSupplierApiKey(props.companyId, name.value.trim())).key
    name.value = ''
    keys.value = await listSupplierApiKeys(props.companyId)
  })
}

async function revoke(row: SupplierApiKey) {
  const ok = await confirm({
    title: t('supplierProfile.apiKeys.revokeTitle'),
    message: t('supplierProfile.apiKeys.revokeMessage', { name: row.name }),
    confirmText: t('supplierProfile.apiKeys.revoke'),
    cancelText: t('common.cancel'),
    variant: 'danger',
  })
  if (!ok) return
  await run(async () => {
    keys.value = await revokeSupplierApiKey(props.companyId, row.id)
  })
}

onMounted(() =>
  run(async () => {
    keys.value = await listSupplierApiKeys(props.companyId)
  }),
)
</script>

<style scoped>
.supplier-api-keys {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 32px;
}

.form-section-title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 600;
  color: #374151;
}

.key-list {
  list-style: none;
  margin: 0;
  padding: 0;
}

.key-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 4px 0;
  border-bottom: 1px solid #e5e7eb;
}

.key-meta {
  margin-left: 8px;
  color: #6b7280;
}

.key-add {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 8px;
}

.form-error {
  margin: 0;
  color: #b91c1c;
  font-size: 0.875rem;
}

code {
  overflow-wrap: anywhere;
}
</style>
