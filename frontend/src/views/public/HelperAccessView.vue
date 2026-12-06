<template>
  <main class="helper-access">
    <h1>{{ t('grossanlass.helperAccess.title') }}</h1>
    <p v-if="loading" role="status">{{ t('common.loading') }}</p>
    <v-alert v-else-if="error" type="error" variant="tonal" :text="error" data-testid="helper-access-error" />
    <template v-else-if="data">
      <p class="lead">{{ t('grossanlass.helperAccess.lead', { name: data.helper_name, event: data.department_name }) }}</p>

      <section>
        <h2>{{ t('grossanlass.helperAccess.assignments') }}</h2>
        <p v-if="!data.assignments.length" class="muted">{{ t('grossanlass.helperAccess.noAssignments') }}</p>
        <ul class="list">
          <li v-for="row in data.assignments" :key="row.id">
            <strong>{{ row.task_title || t('grossanlass.helperAccess.task') }}</strong>
            <small v-if="row.group_name">{{ row.group_name }}</small>
            <small>{{ label(row.starts_at, row.ends_at) }}</small>
          </li>
        </ul>
      </section>

      <section>
        <h2>{{ t('grossanlass.meineEinsaetze.availability.title') }}</h2>
        <p class="muted">{{ t('grossanlass.meineEinsaetze.availability.hint') }}</p>
        <ul class="list">
          <li v-for="row in data.availability" :key="row.id">
            <span>{{ label(row.starts_at, row.ends_at) }}</span>
            <EButton variant="text" size="small" @click="remove(row.id)">{{ t('common.delete') }}</EButton>
          </li>
        </ul>
        <form class="add" @submit.prevent="add">
          <ETextField v-model="from" type="datetime-local" :label="t('grossanlass.meineEinsaetze.availability.from')" hide-details density="compact" />
          <ETextField v-model="to" type="datetime-local" :label="t('grossanlass.meineEinsaetze.availability.to')" hide-details density="compact" />
          <EButton type="submit" variant="primary" size="small" :disabled="!from || !to || busy">{{ t('grossanlass.meineEinsaetze.availability.add') }}</EButton>
        </form>
        <p class="muted">{{ t('grossanlass.helperAccess.validUntil', { when: new Date(data.expires_at).toLocaleString(locale) }) }}</p>
      </section>
    </template>
  </main>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import {
  addHelperAccessAvailability,
  getHelperAccess,
  removeHelperAccessAvailability,
  type HelperAccessOverview,
} from '@/api/publicHelperAccess'

// Einmalzugang für Helfer ohne Login: der Link ist der Ausweis, es gibt keine Sitzung und keine Navigation.
const { t, locale } = useI18n()
const route = useRoute()
const token = String(route.params.token || '')
const data = ref<HelperAccessOverview | null>(null)
const loading = ref(true)
const error = ref('')
const from = ref('')
const to = ref('')
const busy = ref(false)

function label(a: string, b: string): string {
  const fmt = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'short', timeStyle: 'short' })
  return `${fmt(a)} – ${fmt(b)}`
}

async function load() {
  try {
    data.value = await getHelperAccess(token)
  } catch {
    error.value = t('grossanlass.helperAccess.invalid')
  } finally {
    loading.value = false
  }
}

async function add() {
  if (!data.value) return
  busy.value = true
  try {
    const row = await addHelperAccessAvailability(token, `${from.value}:00`, `${to.value}:00`)
    data.value.availability = [...data.value.availability, row]
    from.value = ''
    to.value = ''
    error.value = ''
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.meineEinsaetze.availability.error')
  } finally {
    busy.value = false
  }
}

async function remove(id: string) {
  if (!data.value) return
  try {
    await removeHelperAccessAvailability(token, id)
    data.value.availability = data.value.availability.filter((row) => row.id !== id)
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.meineEinsaetze.availability.error')
  }
}

onMounted(load)
</script>

<style scoped>
.helper-access { max-width: 640px; margin: 0 auto; padding: 24px 16px; }
.list { list-style: none; margin: 0 0 12px; padding: 0; display: grid; gap: 8px; }
.list li { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 4px 12px; }
.list small { color: #64748b; }
.add { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px; align-items: end; margin-bottom: 12px; }
.muted { color: #64748b; font-size: 0.88rem; }
</style>
