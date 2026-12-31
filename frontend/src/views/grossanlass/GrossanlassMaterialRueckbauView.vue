<template>
  <div class="rueckbau" data-testid="ga-teardown">
    <p class="rueckbau__intro">{{ t('grossanlass.rueckbau.intro') }}</p>

    <div class="rueckbau__filters" role="group" :aria-label="t('grossanlass.rueckbau.filter.label')">
      <EButton
        v-for="option in FILTERS"
        :key="option"
        size="small"
        :variant="filter === option ? 'primary' : 'secondary'"
        :aria-pressed="filter === option"
        :data-testid="`ga-teardown-filter-${option}`"
        @click="filter = option"
      >
        {{ t(`grossanlass.rueckbau.filter.${option}`) }} ({{ rowsFor(option).length }})
      </EButton>
    </div>

    <p v-if="error" class="rueckbau__error" role="alert">{{ error }}</p>
    <v-progress-linear v-else-if="loading && !items.length" indeterminate color="primary" />
    <EEmptyState
      v-else-if="!rows.length"
      variant="generic"
      icon="mdi-check-all"
      :title="t('grossanlass.rueckbau.emptyTitle')"
      :description="t('grossanlass.rueckbau.emptyText')"
    />

    <ul v-else class="rows">
      <li v-for="row in rows" :key="rowKey(row)" class="row" :data-testid="`ga-teardown-row-${rowKey(row)}`">
        <div class="row__main">
          <strong>{{ row.name }}</strong>
          <span v-if="row.source === 'einsatz'">
            {{ [row.group_name, row.holder !== row.group_name ? row.holder : null].filter(Boolean).join(' · ') }}
            <template v-if="row.back_at"> · {{ t('grossanlass.rueckbau.backAt', { when: dateTime(row.back_at) }) }}</template>
          </span>
          <span v-else>{{ t(`grossanlass.rueckbau.source.${row.source}`) }}</span>
          <span v-if="row.owner" class="row__chips">
            <v-chip size="x-small" variant="tonal" :color="row.due_state === 'overdue' ? 'error' : row.due_state === 'soon' ? 'warning' : undefined">
              {{ row.due ? t('grossanlass.rueckbau.due', { owner: row.owner, date: date(row.due) }) : t('grossanlass.rueckbau.dueOpen', { owner: row.owner }) }}
            </v-chip>
            <strong v-if="row.due_state === 'overdue'" class="row__overdue">{{ t('grossanlass.rueckbau.overdue') }}</strong>
          </span>
          <v-chip v-if="row.resale" size="x-small" variant="tonal" color="info">{{ t('grossanlass.rueckbau.resale') }}</v-chip>
        </div>
        <span class="row__qty">{{ t('grossanlass.rueckbau.openQty', { n: row.open, total: row.quantity }) }}</span>
        <div class="row__actions">
          <EButton v-if="row.ways.length" variant="primary" size="small" @click="selected = row">
            {{ t(row.source === 'einsatz' ? 'grossanlass.rueckbau.takeBack' : 'grossanlass.rueckbau.choose') }}
          </EButton>
          <EButton
            v-if="row.resale && row.source === 'store' && row.ways.length"
            variant="secondary"
            size="small"
            :to="{ name: 'GrossanlassMaterialShop', params: { departmentId }, query: { commitment: row.commitment_id, quantity: row.open } }"
          >
            {{ t('grossanlass.rueckbau.offer') }}
          </EButton>
        </div>
      </li>
    </ul>

    <GrossanlassRueckbauDialog :item="selected" :places="places" :busy="busy" @close="selected = null" @save="book" />
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { EButton } from '@/components/form/base'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import { useToast } from '@/composables/useToast'
import { bookGaTeardown, listGaTeardown, type GaTeardownItem, type GaTeardownPart } from '@/api/grossanlassTeardown'
import { useGrossanlassUebersicht } from '@/views/grossanlass/gaUebersicht'
import { matplaetzeFromPlaces } from '@/views/grossanlass/wareneingang/gaStoragePlaces'
import GrossanlassRueckbauDialog from '@/views/grossanlass/rueckbau/GrossanlassRueckbauDialog.vue'

const FILTERS = ['einsatz', 'store', 'workshop', 'owner'] as const
type Filter = (typeof FILTERS)[number]

const { t, locale } = useI18n()
const route = useRoute()
const toast = useToast()
const uebersicht = useGrossanlassUebersicht()
const departmentId = computed(() => String(route.params.departmentId || ''))
const items = ref<GaTeardownItem[]>([])
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const filter = ref<Filter>('einsatz')
const selected = ref<GaTeardownItem | null>(null)
const places = computed(() => matplaetzeFromPlaces(uebersicht.data.value?.places ?? []))

/** «Zurück an Eigentümer» ist die Fälligkeitsliste über alle Quellen, das Dringendste zuerst. */
function rowsFor(option: Filter): GaTeardownItem[] {
  if (option !== 'owner') return items.value.filter((row) => row.source === option)
  return items.value.filter((row) => row.owner !== null).sort((a, b) => (a.due ?? '9999').localeCompare(b.due ?? '9999'))
}
const rows = computed(() => rowsFor(filter.value))
const rowKey = (row: GaTeardownItem) => row.einsatz_id ?? `${row.commitment_id}-${row.source}`
const date = (day: string) => new Date(`${day}T00:00:00`).toLocaleDateString(locale.value)
const dateTime = (iso: string) => new Date(iso).toLocaleString(locale.value, { dateStyle: 'short', timeStyle: 'short' })

function message(e: unknown): string {
  return (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('grossanlass.rueckbau.error')
}

async function load() {
  if (!departmentId.value) return
  loading.value = true
  error.value = ''
  try {
    items.value = await listGaTeardown(departmentId.value)
  } catch (e) {
    error.value = message(e)
  } finally {
    loading.value = false
  }
}

async function book(parts: GaTeardownPart[]) {
  if (!selected.value) return
  busy.value = true
  try {
    items.value = await bookGaTeardown(departmentId.value, selected.value, parts)
    selected.value = null
    toast.success(t('grossanlass.rueckbau.decide.saved'))
    void uebersicht.load({ silent: true })
  } catch (e) {
    toast.error(message(e))
  } finally {
    busy.value = false
  }
}

watch(departmentId, load, { immediate: true })
</script>

<style scoped>
.rueckbau { display: grid; gap: 16px; padding: 4px 0 28px; }
.rueckbau__intro { margin: 0; color: #64748b; font-size: 0.9rem; }
.rueckbau__filters { display: flex; flex-wrap: wrap; gap: 8px; }
.rueckbau__error { margin: 0; color: #b91c1c; }
.rows { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; gap: 12px; align-items: center; padding: 12px 14px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; }
.row__main { display: grid; gap: 3px; justify-items: start; min-width: 0; font-size: 0.86rem; color: #64748b; }
.row__main > strong { color: #0f172a; font-size: 0.95rem; }
.row__chips, .row__actions { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.row__overdue { color: #b91c1c; font-size: 0.78rem; }
.row__qty { font-size: 0.86rem; white-space: nowrap; }
@media (max-width: 700px) {
  .row { grid-template-columns: minmax(0, 1fr); }
}
</style>
