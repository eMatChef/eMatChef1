<template>
  <PageShell :title="t('grossanlass.closure.title')" :subtitle="t('grossanlass.closure.subtitle')" max-width="820px">
    <ELoadingState v-if="loading" variant="list" :message="t('common.loading')" />
    <v-alert v-else-if="error" type="error" variant="tonal" :text="error" />

    <template v-else-if="status">
      <v-alert v-if="status.archived" type="info" variant="tonal" data-testid="ga-closure-archived">
        {{ t('grossanlass.closure.archivedInfo') }}
        <template v-if="status.archive_reason"> {{ t('grossanlass.closure.archivedReason', { reason: status.archive_reason }) }}</template>
      </v-alert>

      <section class="block">
        <h3>{{ t('grossanlass.closure.checklist') }}</h3>
        <ul class="checks">
          <li v-for="item in status.checklist" :key="item.id" :class="{ 'is-open': item.open }" :data-testid="`ga-closure-${item.id}`">
            <v-icon :icon="item.open ? 'mdi-alert-circle-outline' : 'mdi-check-circle-outline'" size="18" />
            <span>{{ t(`grossanlass.closure.items.${item.id}`, { count: item.count, units: item.units ?? 0 }) }}</span>
          </li>
        </ul>
        <p class="muted">{{ t('grossanlass.closure.notChecked') }}</p>
        <EButton v-if="!status.archived && status.can_close && openItem('material_on_hand')" variant="secondary" size="small" :loading="busy" data-testid="ga-closure-hand-over" @click="handOver">
          {{ t('grossanlass.closure.handOver') }}
        </EButton>
      </section>

      <section class="block">
        <h3>{{ t('grossanlass.closure.approvals') }}</h3>
        <ul class="checks">
          <li v-for="role in ['mw', 'dc', 'lw']" :key="role" :class="{ 'is-open': !status.approvals[role] }">
            <v-icon :icon="status.approvals[role] ? 'mdi-check-circle-outline' : 'mdi-clock-outline'" size="18" />
            <span>{{ t(`grossanlass.closure.roles.${role}`) }}</span>
          </li>
        </ul>
        <div v-if="!status.archived && status.can_close" class="actions">
          <EButton v-if="!status.approvals[status.my_approval_role ?? '']" variant="primary" :loading="busy" data-testid="ga-closure-approve" @click="approve">
            {{ t('grossanlass.closure.approve') }}
          </EButton>
          <EButton v-else variant="text" :loading="busy" @click="withdraw">{{ t('grossanlass.closure.withdraw') }}</EButton>
        </div>
      </section>

      <section class="block">
        <h3>{{ t('grossanlass.closure.export') }}</h3>
        <p class="muted">{{ t('grossanlass.closure.exportHint') }}</p>
        <div class="actions">
          <EButton v-for="module in GA_EXPORT_MODULES" :key="module" variant="secondary" size="small" :data-testid="`ga-export-${module}`" @click="exportModule(module)">
            {{ t(`grossanlass.closure.exportModules.${module}`) }}
          </EButton>
        </div>
        <template v-if="status.can_close || status.my_approval_role">
          <h4 class="mt-3">{{ t('grossanlass.closure.report') }}</h4>
          <p class="muted">{{ t('grossanlass.closure.reportHint') }}</p>
          <ECheckbox v-if="!status.archived" v-model="watermark" :label="t('grossanlass.closure.watermark')" hide-details data-testid="ga-report-watermark" />
          <div class="actions">
            <EButton v-for="variant in (['short', 'full'] as const)" :key="variant" variant="secondary" size="small" :data-testid="`ga-report-${variant}`" @click="report(variant, !status.archived)">
              {{ t(status.archived ? `grossanlass.closure.reportFinal.${variant}` : `grossanlass.closure.reportInterim.${variant}`) }}
            </EButton>
          </div>
        </template>
      </section>

      <section v-if="reportFiles.length" class="block" data-testid="ga-report-files">
        <h3>{{ t('grossanlass.closure.storedReports') }}</h3>
        <p class="muted">{{ t('grossanlass.closure.storedReportsHint') }}</p>
        <ul class="reports">
          <li v-for="file in reportFiles" :key="file.id">
            <span>{{ t(`grossanlass.closure.scope.${file.scope}`) }} · {{ file.filename }} · {{ t('grossanlass.closure.version', { n: file.version }) }} · {{ new Date(file.created_at).toLocaleString() }}</span>
            <EButton variant="text" size="small" @click="downloadReport(file)">{{ t('grossanlass.closure.download') }}</EButton>
            <EButton v-if="!status.archived && status.can_close" variant="text" size="small" @click="removeReport(file)">{{ t('common.delete') }}</EButton>
          </li>
        </ul>
      </section>

      <section v-if="!status.archived && status.can_close" class="block">
        <h3>{{ t('grossanlass.closure.archive') }}</h3>
        <p class="muted">{{ t('grossanlass.closure.archiveHint') }}</p>
        <ETextarea v-if="status.open_count > 0" v-model="reason" :label="t('grossanlass.closure.reason')" rows="2" hide-details data-testid="ga-closure-reason" />
        <EButton variant="primary" class="mt-3" :loading="busy" :disabled="status.missing_approvals.length > 0 || (status.open_count > 0 && !reason.trim())" data-testid="ga-closure-archive" @click="archive">
          {{ t('grossanlass.closure.archiveAction') }}
        </EButton>
      </section>
    </template>
  </PageShell>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import PageShell from '@/components/layout/PageShell.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton, ECheckbox, ETextarea } from '@/components/form/base'
import { useToast } from '@/composables/useToast'
import { GA_EXPORT_MODULES, approveGaClosure, archiveGaEvent, deleteGaReportFile, downloadGaExport, downloadGaReport, downloadGaReportFile, listGaReportFiles, type GaReportFile, getGaClosure, handOverGaStock, withdrawGaClosureApproval, type GaClosureStatus } from '@/api/grossanlassClosure'

defineOptions({ name: 'GrossanlassAbschlussView' })

// Abschluss: Prüfliste, Freigabe durch mw, dc und den Rollenchef von lw, Restbestand an die Organisation, Archiv (Entscheid PO, 2026-10-27).
const { t } = useI18n()
const route = useRoute()
const toast = useToast()
const departmentId = computed(() => String(route.params.departmentId || ''))
const status = ref<GaClosureStatus | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const reason = ref('')

const openItem = (id: string) => status.value?.checklist.find((item) => item.id === id)?.open === true

async function run(action: () => Promise<GaClosureStatus | unknown>) {
  busy.value = true
  try {
    const result = await action()
    if (result && typeof result === 'object' && 'checklist' in result) status.value = result as GaClosureStatus
    else status.value = await getGaClosure(departmentId.value)
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.closure.error'))
  } finally {
    busy.value = false
  }
}

const watermark = ref(true)
const reportFiles = ref<GaReportFile[]>([])

async function loadReportFiles() {
  try {
    reportFiles.value = await listGaReportFiles(departmentId.value)
  } catch {
    reportFiles.value = []
  }
}
async function downloadReport(file: GaReportFile) {
  try {
    await downloadGaReportFile(departmentId.value, file)
  } catch {
    toast.error(t('grossanlass.closure.error'))
  }
}
async function removeReport(file: GaReportFile) {
  try {
    await deleteGaReportFile(departmentId.value, file.id)
    await loadReportFiles()
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.closure.error'))
  }
}

async function report(variant: 'short' | 'full', interim: boolean) {
  try {
    await downloadGaReport(departmentId.value, variant, interim, watermark.value)
    await loadReportFiles()
  } catch (e: unknown) {
    toast.error(t('grossanlass.closure.error'))
  }
}

async function exportModule(module: (typeof GA_EXPORT_MODULES)[number]) {
  try {
    await downloadGaExport(departmentId.value, module)
  } catch (e: unknown) {
    toast.error((e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.closure.error'))
  }
}

const approve = () => run(() => approveGaClosure(departmentId.value))
const withdraw = () => run(() => withdrawGaClosureApproval(departmentId.value))
const handOver = () => run(() => handOverGaStock(departmentId.value))
const archive = () => run(() => archiveGaEvent(departmentId.value, reason.value.trim()))

onMounted(async () => {
  try {
    status.value = await getGaClosure(departmentId.value)
    void loadReportFiles()
  } catch (e: unknown) {
    error.value = (e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.closure.error')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.block { margin-bottom: 28px; }
.checks { list-style: none; margin: 0 0 8px; padding: 0; display: grid; gap: 6px; }
.checks li { display: flex; align-items: center; gap: 8px; }
.checks li.is-open { color: #b45309; }
.muted { color: #64748b; font-size: 0.88rem; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; }
.reports { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; }
.reports li { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
</style>
