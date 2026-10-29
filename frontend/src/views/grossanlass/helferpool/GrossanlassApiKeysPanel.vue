<template>
  <section class="keys" data-testid="ga-api-keys">
    <h4>{{ t('grossanlass.helferpool.apiKeys.title') }}</h4>
    <p class="muted">{{ t('grossanlass.helferpool.apiKeys.hint') }}</p>
    <ul v-if="keys.length" class="keys__list">
      <li v-for="row in keys" :key="row.id">
        <span>
          <strong>{{ row.name }}</strong>
          <small>{{ row.active ? t('grossanlass.helferpool.apiKeys.active') : t('grossanlass.helferpool.apiKeys.revoked') }}</small>
        </span>
        <EButton v-if="row.active" variant="text" size="small" @click="revoke(row.id)">{{ t('grossanlass.helferpool.apiKeys.revoke') }}</EButton>
      </li>
    </ul>
    <form class="keys__add" @submit.prevent="create">
      <ETextField v-model="name" :label="t('grossanlass.helferpool.apiKeys.name')" hide-details density="compact" />
      <EButton type="submit" variant="secondary" size="small" :disabled="!name.trim() || busy" data-testid="ga-api-key-create">{{ t('grossanlass.helferpool.apiKeys.create') }}</EButton>
    </form>
    <v-alert v-if="created" type="success" variant="tonal" class="mt-2" data-testid="ga-api-key-once">
      {{ t('grossanlass.helferpool.apiKeys.once') }} <code>{{ created }}</code>
    </v-alert>
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import { createGaApiKey, listGaApiKeys, revokeGaApiKey, type GaApiKey } from '@/api/grossanlassStaffing'

// Zugriffsschlüssel für Fremdtools: nur Verfügbarkeit der Helfer dieses Anlasses; Klartext erscheint einmal.
const props = defineProps<{ departmentId: string }>()
const { t } = useI18n()
const keys = ref<GaApiKey[]>([])
const name = ref('')
const created = ref('')
const busy = ref(false)

async function load() {
  try {
    keys.value = await listGaApiKeys(props.departmentId)
  } catch {
    keys.value = []
  }
}

async function create() {
  busy.value = true
  try {
    const made = await createGaApiKey(props.departmentId, name.value.trim())
    created.value = made.key
    name.value = ''
    await load()
  } finally {
    busy.value = false
  }
}

async function revoke(id: string) {
  await revokeGaApiKey(props.departmentId, id)
  await load()
}

onMounted(load)
</script>

<style scoped>
.keys { display: flex; flex-direction: column; gap: 0.5rem; margin-top: 1.5rem; }
.keys__list { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.keys__list li { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.keys__list small { margin-left: 8px; color: #64748b; }
.keys__add { display: flex; gap: 8px; align-items: end; flex-wrap: wrap; }
.muted { color: #64748b; font-size: 0.88rem; margin: 0; }
code { overflow-wrap: anywhere; }
</style>
