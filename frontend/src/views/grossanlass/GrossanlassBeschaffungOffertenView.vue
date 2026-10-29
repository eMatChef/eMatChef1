<template>
  <div class="beschaffung-offerten">
    <p class="tab-intro">
      {{ canManageProcurement ? t('grossanlass.beschaffung.offerten.intro') : t('grossanlass.beschaffung.offerten.introDelegate') }}
    </p>

    <GrossanlassDirectProcurePanel
      v-if="!canManageProcurement"
      :department-id="departmentId()"
      @created="load"
    />

    <ELoadingState v-if="isLoading" variant="list" :message="t('common.loading')" />

    <EEmptyState
      v-else-if="lines.length === 0"
      variant="default"
      icon="mdi-file-document-outline"
      :title="t('grossanlass.beschaffung.offerten.emptyTitle')"
      :description="canManageProcurement ? t('grossanlass.beschaffung.offerten.emptyDescription') : t('grossanlass.beschaffung.offerten.emptyDescriptionDelegate')"
    />

    <div v-else class="lines-list">
      <article
        v-for="line in visibleLines"
        :id="`offerte-line-${line.id}`"
        :key="line.id"
        class="line-card"
        :class="{ 'is-focus': focusLineId === line.id }"
      >
        <GrossanlassProcurementLineSummary :line="line" />
        <GrossanlassCompanySuggestions v-if="canManageProcurement && !line.quotes.length" :department-id="departmentId()" :line-id="line.id" />

        <div class="quotes-block">
          <h4>{{ t('grossanlass.beschaffung.offerten.quotesTitle') }}</h4>
          <ul v-if="line.quotes.length" class="quotes-list">
            <li v-for="quote in line.quotes" :key="quote.id" class="quote-row" :class="{ 'is-selected': quote.selected }">
              <div>
                <strong>{{ quote.supplier }}</strong>
                <span v-if="quoteSource(quote)" class="quote-source">{{ quoteSource(quote) }}</span>
                <span v-if="quote.supplier_address?.city_line" class="quote-supplier-meta">
                  · {{ quote.supplier_address.city_line }}
                </span>
                <span class="quote-amount">{{ formatChf(quote.amount_chf) }}</span>
                <span v-if="quoteSchedule(quote)" class="quote-schedule" :class="{ 'is-late': quoteIsLate(line, quote) }">
                  · {{ quoteSchedule(quote) }}
                  <span v-if="quoteIsLate(line, quote)" class="quote-late">{{ t('grossanlass.beschaffung.offerten.deliveryLate') }}</span>
                </span>
                <p v-if="quoteNoteText(quote)" class="quote-notes">{{ quoteNoteText(quote) }}</p>
                <a
                  v-if="quote.pdf_url"
                  :href="resolvePdfUrl(quote.pdf_url)"
                  target="_blank"
                  rel="noopener"
                  class="quote-pdf-link"
                >
                  {{ t('grossanlass.beschaffung.offerten.viewPdf') }}
                </a>
              </div>
              <div class="quote-actions">
                <EButton
                  v-if="!quote.selected && canSelectQuote(line)"
                  variant="primary"
                  size="small"
                  :loading="selectingId === quote.id"
                  @click="selectQuote(line, quote.id)"
                >
                  {{ t('grossanlass.beschaffung.offerten.selectQuote') }}
                </EButton>
                <span v-if="quote.selected" class="selected-badge">{{ t('grossanlass.beschaffung.offerten.selected') }}</span>
                <EButton
                  variant="text"
                  size="small"
                  @click="viewQuote(quote)"
                >
                  {{ quote.pdf_url
                    ? t('grossanlass.beschaffung.offerten.viewPdf')
                    : t('grossanlass.beschaffung.zusagen.viewQuote') }}
                </EButton>
                <EButton
                  v-if="quote.selected && canManageProcurement"
                  variant="secondary"
                  size="small"
                  @click="goToOrder(line)"
                >
                  {{ t('grossanlass.beschaffung.offerten.toOrder') }}
                </EButton>
                <button
                  v-if="canEditQuotes(line)"
                  type="button"
                  class="icon-btn"
                  :title="t('common.edit')"
                  @click="openEditQuote(line, quote)"
                >
                  <v-icon icon="mdi-pencil-outline" size="16" />
                </button>
                <button
                  v-if="!quote.selected && canEditQuotes(line)"
                  type="button"
                  class="icon-btn icon-btn--danger"
                  :title="t('common.delete')"
                  @click="deleteQuote(line, quote.id)"
                >
                  <v-icon icon="mdi-delete-outline" size="16" />
                </button>
              </div>
            </li>
          </ul>
          <p v-else class="muted">{{ t('grossanlass.beschaffung.offerten.noQuotes') }}</p>

          <EButton
            v-if="canEditQuotes(line)"
            variant="secondary"
            size="small"
            @click="openAddQuote(line)"
          >
            {{ line.quotes.some((quote) => quote.selected)
              ? t('grossanlass.beschaffung.offerten.addAfterSelected')
              : t('grossanlass.beschaffung.offerten.addQuote') }}
          </EButton>
        </div>
      </article>
    </div>

    <GrossanlassProcurementQuoteDialog
      v-if="quoteDialogLine"
      v-model="quoteDialogOpen"
      :department-id="departmentId()"
      :line="quoteDialogLine"
      :quote="quoteDialogQuote"
      @saved="onQuoteSaved"
    />
  </div>
</template>

<script setup lang="ts">
import GrossanlassCompanySuggestions from '@/components/grossanlass/GrossanlassCompanySuggestions.vue'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import { useConfirm } from '@/composables/useConfirm'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import GrossanlassProcurementLineSummary from '@/components/grossanlass/GrossanlassProcurementLineSummary.vue'
import GrossanlassProcurementQuoteDialog from '@/components/grossanlass/GrossanlassProcurementQuoteDialog.vue'
import GrossanlassDirectProcurePanel from '@/components/grossanlass/GrossanlassDirectProcurePanel.vue'
import { EButton } from '@/components/form/base'
import { resolveMediaPreviewUrl } from '@/api/media'
import { getGrossanlassGroups } from '@/api/grossanlassGroups'
import { useGrossanlassProcurementScope } from '@/composables/useGrossanlassProcurementScope'
import { formatGaDateLabel } from '@/views/grossanlass/grossanlassZusagePreviewData'
import {
  deleteGrossanlassProcurementQuote,
  formatChf,
  listGrossanlassProcurementLines,
  selectGrossanlassProcurementQuote,
  type GrossanlassProcurementLine,
  type GrossanlassProcurementQuote,
} from '@/api/grossanlassProcurement'

const route = useRoute()
const router = useRouter()
const { t, locale } = useI18n()
const toast = useToast()
const confirm = useConfirm()

const departmentId = () => String(route.params.departmentId || '')
const lines = ref<GrossanlassProcurementLine[]>([])
const isLoading = ref(true)
const selectingId = ref<string | null>(null)

const quoteDialogOpen = ref(false)
const quoteDialogLine = ref<GrossanlassProcurementLine | null>(null)
const quoteDialogQuote = ref<GrossanlassProcurementQuote | null>(null)

const groups = ref<Awaited<ReturnType<typeof getGrossanlassGroups>>>([])
const groupsRef = computed(() => groups.value)
const { canManageProcurement, canEditQuotesForLine, canSelectQuoteForLine } =
  useGrossanlassProcurementScope(groupsRef)

function quoteSource(quote: GrossanlassProcurementQuote): string {
  const notes = quote.notes || ''
  if (notes.startsWith('Vom Telefon')) return t('grossanlass.beschaffung.offerten.fromPhone')
  if (notes.startsWith('Von der Mail')) return t('grossanlass.beschaffung.offerten.fromMail')
  return ''
}

function quoteNoteText(quote: GrossanlassProcurementQuote): string {
  return (quote.notes || '')
    .split('\n')
    .filter((line) => line !== 'Vom Telefon' && line !== 'Von der Mail' && !line.startsWith('anfrage:'))
    .join('\n')
    .trim()
}

function quoteSchedule(quote: GrossanlassProcurementQuote): string {
  const parts: string[] = []
  if (quote.delivery_at) {
    parts.push(t('grossanlass.beschaffung.offerten.onSite', {
      date: formatGaDateLabel(quote.delivery_at, locale.value),
    }))
  }
  if (quote.lead_days != null) {
    parts.push(t('grossanlass.beschaffung.offerten.leadDaysShort', { count: quote.lead_days }))
  }
  if (quote.inbound_mode === 'pickup') {
    parts.push(t('grossanlass.materials.zusage.inboundPickup'))
  } else if (quote.inbound_mode === 'delivery') {
    parts.push(t('grossanlass.materials.zusage.inboundDelivery'))
  }
  if (quote.return_needed) {
    parts.push(quote.return_at
      ? `${t('grossanlass.beschaffung.offerten.returnNeeded')} ${formatGaDateLabel(quote.return_at, locale.value)}`
      : t('grossanlass.beschaffung.offerten.returnNeeded'))
  }
  return parts.join(' · ')
}

function quoteIsLate(line: GrossanlassProcurementLine, quote: GrossanlassProcurementQuote): boolean {
  if (!quote.delivery_at || !line.need_from) return false
  return quote.delivery_at.slice(0, 10) > line.need_from.slice(0, 10)
}

function canEditQuotes(line: GrossanlassProcurementLine): boolean {
  if (line.status === 'erhalten') return false
  return canEditQuotesForLine(line)
}

function canSelectQuote(line: GrossanlassProcurementLine): boolean {
  return canSelectQuoteForLine(line)
}

function resolvePdfUrl(url: string): string {
  return resolveMediaPreviewUrl(url)
}

const supplierFilter = computed(() => String(route.query.supplier || '').trim().toLowerCase())
const focusLineId = computed(() => String(route.query.line || '').trim())

const visibleLines = computed(() => {
  const needle = supplierFilter.value
  if (!needle) return lines.value
  return lines.value.filter((line) =>
    line.quotes.some((quote) => quote.supplier.toLowerCase() === needle),
  )
})

function viewQuote(quote: GrossanlassProcurementQuote) {
  if (quote.pdf_url) {
    window.open(resolvePdfUrl(quote.pdf_url), '_blank', 'noopener')
    return
  }
  const line = lines.value.find((item) => item.id === quote.procurement_line_id)
  if (line) openEditQuote(line, quote)
}

async function load() {
  if (!departmentId()) return
  isLoading.value = true
  try {
    groups.value = await getGrossanlassGroups(departmentId())
    const all = await listGrossanlassProcurementLines(
      departmentId(),
      canManageProcurement.value ? undefined : { scope: 'direct' },
    )
    lines.value = all.filter((l) => l.status !== 'erhalten')
    await nextTick()
    if (focusLineId.value) {
      document.getElementById(`offerte-line-${focusLineId.value}`)?.scrollIntoView({ block: 'center' })
    }
  } catch (e: any) {
    toast.error(e.response?.data?.error || t('grossanlass.beschaffung.offerten.errorLoad'))
  } finally {
    isLoading.value = false
  }
}

function openAddQuote(line: GrossanlassProcurementLine) {
  quoteDialogLine.value = line
  quoteDialogQuote.value = null
  quoteDialogOpen.value = true
}

function openEditQuote(line: GrossanlassProcurementLine, quote: GrossanlassProcurementQuote) {
  quoteDialogLine.value = line
  quoteDialogQuote.value = quote
  quoteDialogOpen.value = true
}

async function onQuoteSaved() {
  toast.success(t('grossanlass.beschaffung.offerten.addSuccess'))
  await load()
}

async function selectQuote(line: GrossanlassProcurementLine, quoteId: string) {
  selectingId.value = quoteId
  try {
    await selectGrossanlassProcurementQuote(departmentId(), line.id, quoteId)
    toast.success(t('grossanlass.beschaffung.offerten.selectSuccess'))
    await load()
  } catch (e: any) {
    toast.error(e.response?.data?.error || t('grossanlass.beschaffung.offerten.errorSave'))
  } finally {
    selectingId.value = null
  }
}

async function deleteQuote(line: GrossanlassProcurementLine, quoteId: string) {
  const ok = await confirm.confirm({
    title: t('common.delete'),
    message: t('grossanlass.beschaffung.offerten.deleteQuoteConfirm'),
  })
  if (!ok) return
  try {
    await deleteGrossanlassProcurementQuote(departmentId(), line.id, quoteId)
    toast.success(t('grossanlass.beschaffung.offerten.deleteSuccess'))
    await load()
  } catch (e: any) {
    toast.error(e.response?.data?.error || t('grossanlass.beschaffung.offerten.errorSave'))
  }
}

function goToOrder(line: GrossanlassProcurementLine) {
  const id = departmentId()
  if (!id) return
  void router.push({
    path: `/${id}/ga/procurement/orders`,
    query: { line: line.id },
  })
}

watch(focusLineId, async (id) => {
  if (!id) return
  await nextTick()
  document.getElementById(`offerte-line-${id}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' })
})

onMounted(load)
</script>

<style scoped>
.beschaffung-offerten { padding: 8px 0 24px; }
.tab-intro { margin: 0 0 16px; color: #64748b; font-size: 0.9rem; }
.lines-list { display: flex; flex-direction: column; gap: 12px; }
.line-card { border: 1px solid #e5e7eb; border-radius: 10px; padding: 12px 14px; background: #fff; }
.line-card.is-focus { border-color: #86efac; box-shadow: 0 0 0 2px #dcfce7; }
.quotes-block { margin-top: 12px; padding-top: 12px; border-top: 1px dashed #e5e7eb; }
.quotes-block h4 { margin: 0 0 8px; font-size: 0.85rem; font-weight: 600; }
.quotes-list { list-style: none; margin: 0 0 10px; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.quote-row { display: flex; justify-content: space-between; gap: 8px; padding: 8px 10px; border: 1px solid #e5e7eb; border-radius: 6px; }
.quote-row.is-selected { border-color: #93c5fd; background: #eff6ff; }
.quote-amount { margin-left: 8px; font-weight: 600; }
.quote-source {
  margin-left: 8px;
  padding: 1px 8px;
  border-radius: 999px;
  background: #ecfeff;
  color: #0e7490;
  font-size: 0.72rem;
  font-weight: 700;
}
.quote-schedule { font-size: 0.78rem; color: #475569; }
.quote-schedule.is-late { color: #b45309; font-weight: 600; }
.quote-late { margin-left: 4px; font-size: 0.72rem; }
.quote-notes { margin: 4px 0 0; font-size: 0.75rem; color: #64748b; }
.quote-pdf-link { display: inline-block; margin-top: 4px; font-size: 0.75rem; color: #2563eb; }
.quote-actions { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.selected-badge { font-size: 0.72rem; font-weight: 600; color: #1d4ed8; }
.muted { font-size: 0.8rem; color: #94a3b8; margin: 0 0 8px; }
.icon-btn { border: 1px solid #e5e7eb; border-radius: 6px; background: #fff; width: 28px; height: 28px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
.icon-btn--danger { color: #dc2626; }
</style>
