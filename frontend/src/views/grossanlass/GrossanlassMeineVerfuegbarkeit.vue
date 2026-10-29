<template>
  <section v-if="helper" class="meine-verfuegbarkeit" data-testid="ga-my-availability">
    <h3>{{ t('grossanlass.meineEinsaetze.availability.title') }}</h3>
    <p class="hint">{{ t('grossanlass.meineEinsaetze.availability.hint') }}</p>
    <ul v-if="windows.length" class="windows">
      <li v-for="row in windows" :key="row.id">
        <span>{{ label(row) }}</span>
        <EButton variant="text" size="small" :data-testid="`ga-my-availability-remove-${row.id}`" @click="remove(row.id)">
          {{ t('common.delete') }}
        </EButton>
      </li>
    </ul>
    <p v-else class="hint">{{ t('grossanlass.meineEinsaetze.availability.empty') }}</p>
    <form class="add" @submit.prevent="add">
      <ETextField v-model="from" type="datetime-local" :label="t('grossanlass.meineEinsaetze.availability.from')" hide-details density="compact" />
      <ETextField v-model="to" type="datetime-local" :label="t('grossanlass.meineEinsaetze.availability.to')" hide-details density="compact" />
      <EButton type="submit" variant="primary" size="small" :disabled="!from || !to || busy" data-testid="ga-my-availability-add">
        {{ t('grossanlass.meineEinsaetze.availability.add') }}
      </EButton>
    </form>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import { useToast } from '@/composables/useToast'
import {
  addGaHelperAvailability,
  deleteGaHelperAvailability,
  getMyGaHelper,
  type GaHelper,
  type GaHelperAvailability,
} from '@/api/grossanlassStaffing'

// Selbsterfassung: nur für Helfer, die mit ihrem Konto im Helferpool verknüpft sind.
const props = defineProps<{ departmentId: string }>()
const { t, locale } = useI18n()
const toast = useToast()

const helper = ref<GaHelper | null>(null)
const windows = ref<GaHelperAvailability[]>([])
const from = ref('')
const to = ref('')
const busy = ref(false)

const sorted = computed(() => [...windows.value].sort((a, b) => a.starts_at.localeCompare(b.starts_at)))

function label(row: GaHelperAvailability): string {
  const fmt = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'short', timeStyle: 'short' })
  return `${fmt(row.starts_at)} – ${fmt(row.ends_at)}`
}

async function load() {
  try {
    const mine = await getMyGaHelper(props.departmentId)
    helper.value = mine
    windows.value = mine?.availability ?? []
  } catch {
    helper.value = null
  }
}

async function add() {
  if (!helper.value || !from.value || !to.value) return
  busy.value = true
  try {
    const row = await addGaHelperAvailability(props.departmentId, helper.value.id, `${from.value}:00`, `${to.value}:00`)
    windows.value = [...windows.value, row]
    from.value = ''
    to.value = ''
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.meineEinsaetze.availability.error'))
  } finally {
    busy.value = false
  }
}

async function remove(id: string) {
  if (!helper.value) return
  try {
    await deleteGaHelperAvailability(props.departmentId, id)
    windows.value = windows.value.filter((row) => row.id !== id)
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.meineEinsaetze.availability.error'))
  }
}

onMounted(load)
defineExpose({ sorted })
</script>

<style scoped>
.meine-verfuegbarkeit { margin-top: 24px; }
.windows { list-style: none; margin: 0 0 12px; padding: 0; display: grid; gap: 6px; }
.windows li { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.add { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px; align-items: end; }
.hint { color: #64748b; font-size: 0.88rem; margin: 0 0 8px; }
</style>
