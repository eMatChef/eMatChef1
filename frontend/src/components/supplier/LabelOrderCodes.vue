<template>
  <!-- Eine stornierte Bestellung auf Vorrat hatte nie Codes. -->
  <details v-if="order.named || order.status !== 'cancelled'" class="codes" @toggle="onToggle">
    <summary>{{ t('labelCodes.title', order.codes) }}</summary>
    <p v-if="!order.named && order.status === 'submitted'" class="muted">{{ t('labelCodes.later') }}</p>
    <template v-else-if="open">
      <p v-if="result"><strong>{{ t('labelCodes.counts', result.counts) }}</strong></p>
      <ESearchField v-if="order.codes >= SEARCH_FROM" v-model="search" :label="t(departmentId || order.named ? 'labelCodes.search' : 'labelCodes.searchCode')" class="codes__search" />
      <p v-if="failed" class="error" role="alert">{{ t('labelShop.error') }}</p>
      <p v-else-if="total === null" class="muted">{{ t('common.loading') }}</p>
      <p v-else-if="!codes.length" class="muted">{{ t('labelCodes.nothing') }}</p>
      <ul v-else>
        <li v-for="entry in codes" :key="entry.code">
          <code>{{ entry.code }}</code>
          <span class="state" :class="`state--${entry.status}`">{{ t(`labelCodes.${entry.status}`) }}</span>
          <a v-if="entry.material_id" :href="`${materialsUrl}/${entry.material_id}`" target="_blank" rel="noopener">{{ entry.title }}</a>
          <span v-else-if="entry.title">{{ entry.title }}</span>
          <span v-if="detailsOf(entry)" class="muted">{{ detailsOf(entry) }}</span>
          <template v-if="departmentId && entry.status === 'free'">
            <span class="muted">{{ t('labelCodes.unassigned') }}</span>
            <template v-if="canAssign">
              <a :href="`${materialsUrl}?new=1&label=${plain(entry.code)}`" target="_blank" rel="noopener">{{ t('labelCodes.create') }}</a>
              <a :href="`${materialsUrl}?new=1&label=${plain(entry.code)}&assign=1`" target="_blank" rel="noopener">{{ t('labelCodes.assign') }}</a>
            </template>
          </template>
          <span v-if="entry.replaced_by" class="muted">{{ t('labelCodes.replaced') }} <code>{{ entry.replaced_by }}</code></span>
        </li>
      </ul>
      <EButton v-if="total !== null && codes.length < total" variant="secondary" size="small" :loading="loading" @click="load(true)">{{ t('namedLabels.more', { count: total - codes.length }) }}</EButton>
    </template>
  </details>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getLabelOrderCodes, type LabelOrder, type LabelOrderCode, type LabelOrderCodes } from '@/api/labelShop'
import { EButton, ESearchField } from '@/components/form/base'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { getAppEntryTarget } from '@/utils/appLoginUrl'
import { formatStockQty } from '@/utils/materialStockUnit'

/** Codes einer Etikettenbestellung, geladen beim Aufklappen. Ohne `departmentId` die Sicht des Etikettenservice. */
const props = defineProps<{ order: LabelOrder; departmentId?: string }>()
const { t } = useI18n()
const { can } = useDepartmentPermissions()

const SEARCH_FROM = 20
const open = ref(false)
const search = ref('')
const codes = ref<LabelOrderCode[]>([])
/** Letzte Antwort: Treffer, Anzahl je Stand, zuordenbar */
const result = ref<LabelOrderCodes | null>(null)
const total = computed(() => result.value?.total ?? null)
const loading = ref(false)
const failed = ref(false)
let request = 0

const materialsUrl = computed(() => `${getAppEntryTarget()}${props.departmentId}/dep/materials`)
const canAssign = computed(() => !!result.value?.assignable && !!props.departmentId && can(DepartmentPermission.MATERIAL_MANAGE, props.departmentId))
const plain = (code: string) => code.replace('-', '')
const detailsOf = (entry: LabelOrderCode) => [
  entry.detail,
  entry.qty === null ? '' : formatStockQty(entry.qty, entry.pack_unit),
  entry.place,
  entry.copies > 1 ? t('labelCodes.copies', { count: entry.copies }) : '',
].filter(Boolean).join(' · ')

async function load(more = false): Promise<void> {
  if (!props.order.named && props.order.status === 'submitted') return
  const current = ++request
  loading.value = true
  try {
    const page = await getLabelOrderCodes(props.order.id, props.departmentId, search.value, more ? codes.value.length : 0)
    if (current !== request) return
    codes.value = more ? [...codes.value, ...page.codes] : page.codes
    result.value = page
    failed.value = false
  } catch {
    if (current === request) failed.value = true
  } finally {
    if (current === request) loading.value = false
  }
}

function onToggle(event: Event): void {
  open.value = (event.target as HTMLDetailsElement).open
  if (open.value) void load()
}

// Neuer Stand der Bestellung (angenommen, Fehldruck ersetzt): offene Liste nachführen.
watch(() => props.order, () => { if (open.value) void load() })
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => void load(), 300)
})
onBeforeUnmount(() => clearTimeout(timer))
</script>

<style scoped>
.codes { margin-top: 6px; font-size: 14px; }
.codes summary { cursor: pointer; }
.codes__search { max-width: 360px; margin-top: 8px; }
.codes ul { list-style: none; margin: 6px 0; padding: 0; max-height: 50vh; overflow-y: auto; }
.codes li { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; padding: 6px 0; border-top: 1px solid #e5e7eb; overflow-wrap: anywhere; }
.codes a { color: #047857; text-decoration: underline; }
.muted { margin: 4px 0; color: #6b7280; }
.error { margin: 4px 0; color: #b91c1c; }
.state { padding: 1px 8px; border-radius: 999px; background: #dcfce7; color: #15803d; font-size: 12px; font-weight: 600; }
.state--assigned { background: #dbeafe; color: #1d4ed8; }
.state--blocked { background: #f1f5f9; color: #475569; }
</style>
