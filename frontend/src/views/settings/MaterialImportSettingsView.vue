<template>
  <div class="material-import-settings">
    <PageShell>
      <template #title>{{ t('settings.materialImport.title') }}</template>
      <template #subtitle>{{ t('settings.materialImport.subtitle') }}</template>

      <template #filters>
        <v-tabs v-model="activeTab" color="primary" class="material-import-settings-tabs">
          <v-tab value="import">{{ t('settings.materialImport.tabImport') }}</v-tab>
          <v-tab value="export">{{ t('settings.materialImport.tabExport') }}</v-tab>
        </v-tabs>
      </template>

      <div v-if="activeTab === 'export'" class="card export-placeholder">
      <h2>{{ t('settings.materialImport.exportTitle') }}</h2>
      <p>{{ t('settings.materialImport.exportComingSoon') }}</p>
    </div>

    <template v-else>
      <div class="card storage-card">
        <ESelect
          v-if="storageAddresses.length"
          v-model="importStorageId"
          :items="storageSelectItems"
          :label="t('settings.materialImport.storageFirstLabel')"
          :hint="t('settings.materialImport.storageFirstHint')"
          persistent-hint
          data-testid="import-storage"
        />
        <StorageSetupNotice v-if="storageMissing" :department-id="departmentId" :missing="storageMissing" />
      </div>

      <div class="card actions-card">
        <EButton variant="secondary" @click="onDownloadTemplate">
          {{ t('settings.materialImport.downloadTemplate') }}
        </EButton>
        <EButton variant="primary" :disabled="!storageReady" data-testid="import-upload" @click="importFileInputRef?.click()">
          {{ t('settings.materialImport.uploadFile') }}
        </EButton>
        <input
          ref="importFileInputRef"
          type="file"
          accept=".csv,.xlsx,.xls,text/csv"
          class="file-input"
          tabindex="-1"
          @change="onFileSelected"
        />
        <span v-if="fileName" class="file-name">{{ fileName }}</span>
      </div>

      <p class="hint">{{ t('settings.materialImport.uploadHint') }}</p>
      <p class="hint hint-secondary">{{ t('settings.materialImport.qrAutoHint') }}</p>

      <div v-if="showMappingPanel && rawImport" class="card mapping-card">
        <h2>{{ t('settings.materialImport.mappingTitle') }}</h2>
        <p class="mapping-hint">{{ t('settings.materialImport.mappingHint') }}</p>

        <div class="mapping-row-header">
          <label>
            {{ t('settings.materialImport.headerRowLabel') }}
            <select v-model.number="headerRowIndex" class="form-select-sm" @change="onHeaderRowChange">
              <option v-for="n in headerRowOptions" :key="n" :value="n">
                {{ t('settings.materialImport.headerRowOption', { n: n + 1 }) }}
              </option>
            </select>
          </label>
          <EButton variant="secondary" size="small" @click="resetSuggestedMapping">
            {{ t('settings.materialImport.mappingAutoDetect') }}
          </EButton>
        </div>

        <p class="mapping-table-hint">{{ t('settings.materialImport.mappingTableHint') }}</p>

        <div class="table-wrap source-table-wrap">
          <table class="source-mapping-table">
            <thead>
              <tr class="mapping-dropdown-row">
                <th v-for="col in tableColumnIndices" :key="`map-${col}`" class="mapping-th">
                  <v-select
                    :model-value="assignmentAt(col) || ''"
                    :items="columnFieldSelectItems"
                    item-title="title"
                    item-value="value"
                    density="compact"
                    hide-details
                    variant="outlined"
                    class="column-field-select"
                    :class="{ 'column-field-select--mapped': !!assignmentAt(col) }"
                    @update:model-value="onColumnFieldSelect(col, String($event ?? ''))"
                  />
                </th>
              </tr>
              <tr class="source-file-header-row">
                <th v-for="col in tableColumnIndices" :key="`hdr-${col}`">
                  <span class="col-letter">{{ excelColumnLetter(col) }}</span>
                  <span class="col-file-label">{{ fileColumnLabels[col] || '—' }}</span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, ri) in sourcePreviewRows" :key="ri">
                <td
                  v-for="col in tableColumnIndices"
                  :key="col"
                  :class="{ 'cell-mapped': assignmentAt(col) }"
                >
                  {{ row[col] ?? '' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="mappingLivePreview.length > 0" class="mapping-live-preview">
          <p class="mapping-live-title">{{ t('settings.materialImport.mappingLivePreview') }}</p>
          <table class="mapping-live-table">
            <thead>
              <tr>
                <th>{{ t('settings.materialImport.colName') }}</th>
                <th>{{ t('settings.materialImport.colQty') }}</th>
                <th>{{ t('common.manufacturer') }}</th>
                <th>{{ t('settings.materialImport.colSupplier') }}</th>
                <th>{{ t('settings.materialImport.colStorage') }}</th>
                <th>{{ t('settings.materialImport.colYear') }}</th>
                <th>{{ t('settings.materialImport.colPrice') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(pr, i) in mappingLivePreview" :key="i">
                <td>{{ pr.name }}</td>
                <td>{{ pr.qty }}</td>
                <td>{{ pr.manufacturer || '—' }}</td>
                <td>{{ pr.supplier_name || '—' }}</td>
                <td>{{ storagePreviewLabel(pr) }}</td>
                <td>{{ pr.acquired_year || '—' }}</td>
                <td>{{ pr.unit_price || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="mapping-actions">
          <EButton variant="primary" size="small" @click="applyColumnMapping">
            {{ t('settings.materialImport.mappingApply') }}
          </EButton>
          <span v-if="previewLoaded" class="mapping-auto-hint">{{ t('settings.materialImport.mappingAutoRefresh') }}</span>
        </div>
      </div>

      <div v-if="rows.length > 0" class="card preview-card preview-card--compact">
        <p class="preview-storage-hint">{{ t('settings.materialImport.storageRequiredHint') }}</p>
        <p v-if="specWarningCount > 0" class="preview-spec-warn-banner">
          {{ t('settings.materialImport.specWarningBanner', { count: specWarningCount }) }}
        </p>
        <div class="preview-toolbar">
          <h2>
            {{
              t('settings.materialImport.previewTitleSelected', {
                selected: selectedImportCount,
                total: rows.length,
              })
            }}
          </h2>
          <div class="toolbar-actions">
            <EButton
              v-if="rawImport"
              variant="secondary"
              size="small"
              @click="showMappingPanel = true"
            >
              {{ t('settings.materialImport.mappingEdit') }}
            </EButton>
            <label class="duplicate-default">
              {{ t('settings.materialImport.duplicateDefault') }}
              <select v-model="defaultDuplicateAction" class="form-select-sm">
                <option value="add_batch">{{ t('settings.materialImport.duplicateAddBatch') }}</option>
                <option value="skip">{{ t('settings.materialImport.duplicateSkip') }}</option>
                <option value="create">{{ t('settings.materialImport.duplicateCreate') }}</option>
              </select>
            </label>
            <EButton variant="secondary" size="small" :disabled="isBusy || !storageReady" @click="runDryRun">
              {{ t('settings.materialImport.validate') }}
            </EButton>
            <EButton
              variant="primary"
              size="small"
              :disabled="isBusy || !storageReady || hasBlockingErrors"
              :loading="isImporting"
              @click="onImportClick"
            >
              {{ isImporting ? t('settings.materialImport.importing') : t('settings.materialImport.importSubmit') }}
            </EButton>
          </div>
        </div>

        <div class="table-wrap">
          <table class="preview-table">
            <thead>
              <tr>
                <th class="col-import-select">
                  <input
                    type="checkbox"
                    class="import-select-all"
                    :checked="allRowsImportSelected"
                    :title="t('settings.materialImport.colImportAllTitle')"
                    @change="toggleAllImportSelected"
                  />
                </th>
                <th>#</th>
                <th>{{ t('settings.materialImport.colName') }}</th>
                <th>{{ t('settings.materialImport.colQty') }}</th>
                <th>{{ t('settings.materialImport.colLength') }}</th>
                <th>{{ t('common.manufacturer') }}</th>
                <th>{{ t('settings.materialImport.colSupplier') }}</th>
                <th>{{ t('settings.materialImport.colStorage') }}</th>
                <th>{{ t('settings.materialImport.colYear') }}</th>
                <th>{{ t('settings.materialImport.colPrice') }}</th>
                <th class="col-duplicate">{{ t('settings.materialImport.colDuplicate') }}</th>
                <th class="col-status">{{ t('common.status') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, idx) in rows"
                :key="row.row_index"
                :class="{
                  'row-error': row.import_selected !== false && rowErrors(idx).length > 0,
                  'row-duplicate': !!row._existingMaterialId,
                  'row-spec-warn': row.import_selected !== false && rowSpecWarnings(idx).length > 0,
                  'row-not-imported': row.import_selected === false,
                }"
              >
                <td class="col-import-select">
                  <input v-model="row.import_selected" type="checkbox" @change="onRowImportToggle" />
                </td>
                <td>{{ idx + 1 }}</td>
                <td class="col-name">
                  <div class="name-cell-stack">
                    <input v-model="row.name" class="cell-input" type="text" :title="rowSpecWarnings(idx).length ? rowSpecWarningsText(idx) : undefined" />
                    <button
                      v-if="canAppendLengthToImportName(row) && rowSpecWarnings(idx).some((w) => w.code.startsWith('name_exists'))"
                      type="button"
                      class="name-append-btn"
                      @click="applyLengthToName(row)"
                    >
                      {{ t('settings.materialImport.appendLengthToName', { suffix: formatImportLengthNameSuffix(row.size_length) }) }}
                    </button>
                  </div>
                </td>
                <td><input v-model="row.qty" class="cell-input cell-input-narrow" type="number" min="1" /></td>
                <td><input v-model="row.size_length" class="cell-input cell-input-narrow" type="text" :placeholder="t('settings.materialImport.lengthPlaceholder')" :title="rowSpecWarnings(idx).length ? rowSpecWarningsText(idx) : undefined" /></td>
                <td><input v-model="row.manufacturer" class="cell-input" type="text" /></td>
                <td class="supplier-cell">
                  <input
                    v-model="row.supplier_name"
                    class="cell-input"
                    type="text"
                    :list="`supplier-list-${idx}`"
                    @change="onSupplierNameChange(row)"
                  />
                  <datalist :id="`supplier-list-${idx}`">
                    <option v-for="s in supplierOptions" :key="s.id" :value="supplierLabel(s)" />
                  </datalist>
                </td>
                <td class="storage-cell">
                  <button
                    type="button"
                    class="storage-pick-btn"
                    :class="{ 'storage-pick-btn--empty': !isImportRowStorageComplete(row) }"
                    :title="t('settings.materialImport.storageModalPickTitle')"
                    @click="openStorageModal(row)"
                  >
                    {{ storagePreviewLabel(row) }}
                  </button>
                </td>
                <td><input v-model="row.acquired_year" class="cell-input cell-input-narrow" type="text" maxlength="10" @blur="syncAcquiredOn(row)" /></td>
                <td><input v-model="row.unit_price" class="cell-input cell-input-narrow" type="text" /></td>
                <td class="col-duplicate">
                  <select v-if="row._existingMaterialId" v-model="row.duplicate_action" class="cell-select">
                    <option value="add_batch">{{ t('settings.materialImport.duplicateAddBatch') }}</option>
                    <option value="skip">{{ t('settings.materialImport.duplicateSkip') }}</option>
                    <option value="create">{{ t('settings.materialImport.duplicateCreate') }}</option>
                  </select>
                  <span v-else class="muted">—</span>
                </td>
                <td class="status-cell col-status">
                  <span v-if="row.import_selected === false" class="badge badge-muted" :title="t('settings.materialImport.statusSkippedRow')">
                    {{ t('settings.materialImport.statusSkippedShort') }}
                  </span>
                  <span v-else-if="rowErrors(idx).length" class="badge badge-error" :title="rowErrors(idx).join(', ')">
                    {{ t('settings.materialImport.statusErrorShort') }}
                  </span>
                  <span
                    v-else-if="rowSpecWarnings(idx).length || previewByIndex[idx]?.warnings?.length"
                    class="badge badge-warn"
                    :title="rowStatusWarningText(idx)"
                  >
                    {{ t('settings.materialImport.statusWarnShort') }}
                  </span>
                  <span v-else-if="previewByIndex[idx]" class="badge badge-ok" :title="t('settings.materialImport.statusOk')">
                    {{ t('settings.materialImport.statusOkShort') }}
                  </span>
                  <span v-else-if="row._existingMaterialId" class="badge badge-dup" :title="t('settings.materialImport.statusDuplicate')">
                    {{ t('settings.materialImport.statusDuplicateShort') }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-else-if="!showMappingPanel" class="card empty-card">
        <p>{{ t('settings.materialImport.emptyHint') }}</p>
      </div>
    </template>
    </PageShell>

    <ImportStoragePickerModal
      :open="storageModalOpen"
      :department-id="departmentId"
      :row="storageModalRow"
      :storage-addresses="storageAddresses"
      @close="closeStorageModal"
      @apply="applyStorageModal"
    />

    <EDialog
      v-model="showSpecWarningDialog"
      :max-width="560"
      :title="t('settings.materialImport.specWarningDialogTitle')"
    >
      <p>{{ t('settings.materialImport.specWarningDialogBody', { count: specWarningCount }) }}</p>
      <ul v-if="specWarningPreviewLines.length" class="spec-warning-list">
        <li v-for="(line, i) in specWarningPreviewLines" :key="i">{{ line }}</li>
      </ul>
      <p class="spec-warning-hint">{{ t('settings.materialImport.specWarningDialogHint') }}</p>
      <EButton
        v-if="rowsEligibleForLengthAppend.length > 0"
        variant="secondary"
        size="small"
        class="spec-warning-append-all"
        @click="appendLengthToAllWarnedRows"
      >
        {{ t('settings.materialImport.appendLengthToAll', { count: rowsEligibleForLengthAppend.length }) }}
      </EButton>
      <template #actions>
        <EButton variant="secondary" @click="showSpecWarningDialog = false">
          {{ t('settings.materialImport.specWarningDialogBack') }}
        </EButton>
        <EButton variant="primary" :disabled="isImporting" :loading="isImporting" @click="confirmImportAfterSpecWarning">
          {{ t('settings.materialImport.specWarningDialogContinue') }}
        </EButton>
      </template>
    </EDialog>

    <EDialog
      v-model="showDuplicateDialog"
      :title="t('settings.materialImport.duplicateDialogTitle')"
    >
      <p>{{ t('settings.materialImport.duplicateDialogBody', { count: duplicateCount }) }}</p>
      <label class="duplicate-default">
        {{ t('settings.materialImport.duplicateDefault') }}
        <select v-model="defaultDuplicateAction" class="form-select-sm">
          <option value="add_batch">{{ t('settings.materialImport.duplicateAddBatch') }}</option>
          <option value="skip">{{ t('settings.materialImport.duplicateSkip') }}</option>
          <option value="create">{{ t('settings.materialImport.duplicateCreate') }}</option>
        </select>
      </label>
      <template #actions>
        <EButton variant="secondary" @click="showDuplicateDialog = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :disabled="isImporting" :loading="isImporting" @click="confirmImport">
          {{ t('settings.materialImport.importSubmit') }}
        </EButton>
      </template>
    </EDialog>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import { apiErrorMessage } from '@/utils/apiErrorMessage'
import { getMaterials, type Material } from '@/api/materials'
import { getAddresses, getMaterialWizardSuppliers, type Address } from '@/api/addresses'
import PageShell from '@/components/layout/PageShell.vue'
import ImportStoragePickerModal from '@/components/material/ImportStoragePickerModal.vue'
import StorageSetupNotice from '@/components/storage/StorageSetupNotice.vue'
import { EButton, EDialog, ESelect } from '@/components/form/base'
import { getStorageSetup, type StorageSetup, type StorageSetupMissing } from '@/api/storageLocations'
import { importMaterials, type MaterialImportResultRow, type MaterialImportDuplicateAction } from '@/api/materialImport'
import {
  rowsToApiPayload,
  rowsForImport,
  downloadTemplateCsv,
  acquiredDateFromYear,
  readImportMatrixFromFile,
  ImportFileError,
  MAX_IMPORT_FILE_BYTES,
  parseMatrixWithMapping,
  buildSuggestedMapping,
  getColumnLabels,
  excelColumnLetter,
  mappingToColumnAssignments,
  columnAssignmentsToMapping,
  getSourcePreviewRows,
  IMPORT_UI_FIELDS,
  buildMaterialImportMatchKey,
  computeMaterialImportSpecWarnings,
  appendLengthSuffixToImportName,
  canAppendLengthToImportName,
  findImportMaterialMatch,
  formatImportLengthNameSuffix,
  type MaterialImportSpecWarning,
  type MaterialImportRow,
  type MaterialImportColumn,
  type ColumnMapping,
  type ColumnAssignment,
  getImportRowStorageIssues,
  isImportRowStorageComplete,
  mergeImportRowOverrides,
  type ImportFileRaw,
  type ImportRowStorageIssue,
} from '@/utils/materialImportParse'
const route = useRoute()
const { t } = useI18n()
const toast = useToast()

const departmentId = computed(() => route.params.departmentId as string)
const activeTab = ref<'import' | 'export'>('import')
const rows = ref<MaterialImportRow[]>([])
const rawImport = ref<ImportFileRaw | null>(null)
const showMappingPanel = ref(false)
const headerRowIndex = ref(0)
const columnMapping = ref<ColumnMapping>({})
const columnAssignments = ref<ColumnAssignment[]>([])
const importUiFields = IMPORT_UI_FIELDS

const columnFieldSelectItems = computed(() => [
  { title: t('settings.materialImport.mappingColumnSkip'), value: '' },
  ...importUiFields.map((field) => ({
    title: mappingFieldShort(field),
    value: field,
  })),
])
const fileName = ref('')
const importFileInputRef = ref<HTMLInputElement | null>(null)
const materials = ref<Material[]>([])
const supplierOptions = ref<Address[]>([])
const storageAddresses = ref<Address[]>([])
const storageSetup = ref<StorageSetup | null>(null)
const importStorageId = ref('')
const storageSelectItems = computed(() =>
  storageAddresses.value.map((a) => ({ title: a.name || a.company || a.id, value: a.id })),
)
/** Fehlt etwas am gewählten Standort (ohne Standort im Department: dieser selbst). */
const storageMissing = computed<StorageSetupMissing | null>(() => {
  const setup = storageSetup.value
  if (!setup) return null
  if (setup.addresses.length === 0) return 'address'
  return setup.addresses.find((a) => a.id === importStorageId.value)?.missing ?? null
})
const storageReady = computed(() => !!storageSetup.value && !!importStorageId.value && !storageMissing.value)
const storageModalOpen = ref(false)
const storageModalRow = ref<MaterialImportRow | null>(null)
const defaultDuplicateAction = ref<MaterialImportDuplicateAction>('add_batch')
const previewRows = ref<MaterialImportResultRow[]>([])
const isValidating = ref(false)
const isImporting = ref(false)
const showDuplicateDialog = ref(false)
const showSpecWarningDialog = ref(false)
const previewLoaded = ref(false)
let mappingRefreshTimer: ReturnType<typeof setTimeout> | null = null

const isBusy = computed(() => isValidating.value || isImporting.value)

const previewByIndex = computed(() => {
  const map: Record<number, MaterialImportResultRow> = {}
  for (const pr of previewRows.value) {
    const idx = rows.value.findIndex((r) => r.row_index === pr.row_index)
    if (idx >= 0) map[idx] = pr
  }
  return map
})

const selectedImportCount = computed(() => rows.value.filter((r) => r.import_selected !== false).length)

const allRowsImportSelected = computed(
  () => rows.value.length > 0 && rows.value.every((r) => r.import_selected !== false),
)

const duplicateCount = computed(() =>
  rows.value.filter((r) => r.import_selected !== false && r._existingMaterialId).length,
)

const specWarningsByRowIndex = computed(() =>
  rows.value.map((row) => computeMaterialImportSpecWarnings(row, rows.value, materials.value)),
)

const specWarningCount = computed(() =>
  specWarningsByRowIndex.value.filter((warnings, idx) =>
    rows.value[idx]?.import_selected !== false && warnings.length > 0,
  ).length,
)

const specWarningPreviewLines = computed(() => {
  const lines: string[] = []
  rows.value.forEach((row, idx) => {
    if (row.import_selected === false) return
    for (const warning of specWarningsByRowIndex.value[idx] ?? []) {
      lines.push(formatSpecWarningMessage(warning, idx + 1))
    }
  })
  return lines.slice(0, 8)
})

const rowsEligibleForLengthAppend = computed(() =>
  rows.value.filter(
    (row) => row.import_selected !== false && canAppendLengthToImportName(row),
  ),
)

const fileColumnLabels = computed(() => {
  if (!rawImport.value) return [] as string[]
  return getColumnLabels(rawImport.value.matrix, headerRowIndex.value)
})

const headerRowOptions = computed(() => {
  const len = rawImport.value?.matrix.filter((r) => r.some((c) => c)).length ?? 0
  return Array.from({ length: Math.min(Math.max(len, 1), 25) }, (_, i) => i)
})

const tableColumnCount = computed(() => {
  if (!rawImport.value) return 0
  const m = rawImport.value.matrix
  let max = 0
  const from = headerRowIndex.value
  const to = Math.min(m.length, from + 25)
  for (let i = from; i < to; i++) {
    max = Math.max(max, m[i]?.length ?? 0)
  }
  return max
})

const tableColumnIndices = computed(() =>
  Array.from({ length: tableColumnCount.value }, (_, i) => i),
)

const sourcePreviewRows = computed(() => {
  if (!rawImport.value) return [] as string[][]
  return getSourcePreviewRows(rawImport.value.matrix, headerRowIndex.value, 8)
})

const columnAssignmentsByIndex = computed(() => {
  const len = tableColumnCount.value
  const arr = columnAssignments.value
  return Array.from({ length: len }, (_, i) => arr[i] ?? '')
})

const mappingLivePreview = computed(() => {
  if (!rawImport.value || columnMapping.value.name === undefined) return [] as MaterialImportRow[]
  return parseMatrixWithMapping(
    rawImport.value.matrix,
    headerRowIndex.value,
    columnMapping.value,
  ).slice(0, 2)
})

function assignmentAt(col: number): string {
  return columnAssignmentsByIndex.value[col] || ''
}

const hasBlockingErrors = computed(() => {
  if (selectedImportCount.value === 0) return true
  const selected = rowsForImport(rows.value)
  if (selected.some((r) => !r.name.trim() || !(parseInt(r.qty, 10) > 0))) return true
  if (selected.some((r) => !isImportRowStorageComplete(r))) return true
  if (previewRows.value.some((pr) => {
    const row = rows.value.find((r) => r.row_index === pr.row_index)
    return row && row.import_selected !== false && pr.errors?.length > 0
  })) return true
  return false
})

function normalizeName(name: string): string {
  return name.trim().toLowerCase()
}

function rowSpecWarnings(idx: number) {
  return specWarningsByRowIndex.value[idx] ?? []
}

function formatSpecWarningMessage(warning: MaterialImportSpecWarning, rowNumber?: number): string {
  const prefix = rowNumber ? `#${rowNumber}: ` : ''
  if (warning.code === 'name_exists_other_specs_db') {
    return prefix + t('settings.materialImport.specWarnNameDb', {
      name: warning.existingMaterialName ?? '',
      existing: warning.existingSpecs ?? '—',
      imported: warning.importSpecs ?? '—',
    })
  }
  if (warning.code === 'name_exists_other_specs_file') {
    return prefix + t('settings.materialImport.specWarnNameFile', {
      row: warning.otherRowNumber ?? '?',
      existing: warning.existingSpecs ?? '—',
      imported: warning.importSpecs ?? '—',
    })
  }
  if (warning.code === 'matched_existing_by_specs') {
    return prefix + t('settings.materialImport.specWarnMatchedBySpecs', {
      name: warning.existingMaterialName ?? '',
      existing: warning.existingSpecs ?? '—',
      imported: warning.importSpecs ?? '—',
    })
  }
  if (warning.code === 'would_create_duplicate_catalog') {
    return prefix + t('settings.materialImport.specWarnWouldDuplicateCatalog', {
      name: warning.existingMaterialName ?? '',
      existing: warning.existingSpecs ?? '—',
      imported: warning.importSpecs ?? '—',
    })
  }
  return prefix + t('settings.materialImport.specWarnAddBatch', {
    name: warning.existingMaterialName ?? '',
    specs: warning.existingSpecs ?? warning.importSpecs ?? '—',
  })
}

function rowSpecWarningsText(idx: number): string {
  return rowSpecWarnings(idx).map((w) => formatSpecWarningMessage(w)).join('\n')
}

function rowStatusWarningText(idx: number): string {
  const parts = [...rowSpecWarnings(idx).map((w) => formatSpecWarningMessage(w))]
  const pr = previewByIndex.value[idx]
  if (pr?.warnings?.length) parts.push(...pr.warnings)
  return parts.join('\n')
}

function applyLengthToName(row: MaterialImportRow) {
  if (!appendLengthSuffixToImportName(row)) return
  enrichWithExisting(rows.value)
  previewRows.value = []
  const match = findImportMaterialMatch(row, materials.value)
  if (match?.kind === 'specs') {
    toast.info(t('settings.materialImport.appendLengthMatchedExisting', { name: match.material.name }))
  }
}

function appendLengthToAllWarnedRows() {
  let changed = 0
  for (const row of rows.value) {
    if (row.import_selected === false) continue
    if (appendLengthSuffixToImportName(row)) changed++
  }
  if (changed > 0) {
    enrichWithExisting(rows.value)
    previewRows.value = []
    toast.success(t('settings.materialImport.appendLengthDone', { count: changed }))
  }
}

function enrichWithExisting(list: MaterialImportRow[]) {
  for (const row of list) {
    const match = findImportMaterialMatch(row, materials.value)
    row._existingMaterialId = match?.material.id ?? null
    row._existingMaterialName = match?.material.name ?? null
    row._existingMatchKind = match?.kind ?? null
    if (match && !row.duplicate_action) {
      row.duplicate_action = defaultDuplicateAction.value
    }
  }
}

function syncAcquiredOn(row: MaterialImportRow) {
  const y = row.acquired_year.trim()
  if (/^\d{4}-\d{2}-\d{2}$/.test(y)) {
    row.acquired_on = y
    return
  }
  if (/^\d{4}$/.test(y)) {
    row.acquired_on = acquiredDateFromYear(y)
    return
  }
  row.acquired_on = ''
}

function toggleAllImportSelected(ev: Event) {
  const checked = (ev.target as HTMLInputElement).checked
  for (const row of rows.value) {
    row.import_selected = checked
  }
  previewRows.value = []
}

function onRowImportToggle() {
  previewRows.value = []
}

function rowErrors(idx: number): string[] {
  const row = rows.value[idx]
  if (row.import_selected === false) return []
  const errs: string[] = []
  if (!row.name.trim()) errs.push(t('settings.materialImport.errName'))
  if (!(parseInt(row.qty, 10) > 0)) errs.push(t('settings.materialImport.errQty'))
  if (!row.acquired_on && !/^\d{4}$/.test(row.acquired_year.trim())) {
    errs.push(t('settings.materialImport.errYear'))
  }
  for (const code of getImportRowStorageIssues(row)) {
    errs.push(storageIssueLabel(code))
  }
  const pr = previewByIndex.value[idx]
  if (pr?.errors?.length) errs.push(...pr.errors)
  return errs
}

function supplierLabel(addr: Address): string {
  return (addr.name || addr.company || '').trim()
}

function onSupplierNameChange(row: MaterialImportRow) {
  const key = normalizeName(row.supplier_name)
  const hit = supplierOptions.value.find((s) => normalizeName(supplierLabel(s)) === key)
  row.supplier_id = hit?.id ?? ''
}

function storageIssueLabel(code: ImportRowStorageIssue): string {
  const key = `settings.materialImport.errStorage.${code}` as const
  return t(key)
}

function storagePreviewLabel(row: MaterialImportRow): string {
  if (!isImportRowStorageComplete(row)) {
    return t('settings.materialImport.storagePickPlaceholder')
  }
  const parts: string[] = []
  if (row.storage_name?.trim()) parts.push(row.storage_name.trim())
  if (row.stock_location_mode === 'kiste' && row.container_name?.trim()) {
    parts.push(`Kiste: ${row.container_name.trim()}`)
  } else if (row.stock_location_mode === 'slot') {
    const rack = row.rack_name?.trim()
    const slot = row.slot_name?.trim()
    if (rack || slot) parts.push([rack, slot].filter(Boolean).join(' / '))
  }
  return parts.length ? parts.join(' · ') : '—'
}

function openStorageModal(row: MaterialImportRow) {
  storageModalRow.value = row
  storageModalOpen.value = true
}

function closeStorageModal() {
  storageModalOpen.value = false
  storageModalRow.value = null
}

function applyStorageModal(patch: Partial<MaterialImportRow>) {
  const row = storageModalRow.value
  if (!row) return
  Object.assign(row, patch)
  previewRows.value = []
}

function mergeRowsWithExistingEdits(parsed: MaterialImportRow[]): MaterialImportRow[] {
  const previous = rows.value
  if (previous.length === 0) return parsed

  const byRowIndex = new Map(previous.map((r) => [r.row_index, r]))
  const byName = new Map(previous.map((r) => [normalizeName(r.name), r]))

  return parsed.map((p) => {
    const existing = byRowIndex.get(p.row_index) ?? byName.get(normalizeName(p.name))
    return existing ? mergeImportRowOverrides(p, existing) : p
  })
}

async function loadStorageAddresses() {
  const res = await getAddresses(departmentId.value, 'storage').catch(() => ({ addresses: [] as Address[] }))
  storageAddresses.value = res.addresses || []
  if (storageAddresses.value.length === 1) importStorageId.value = storageAddresses.value[0].id
}

async function loadStorageSetup() {
  storageSetup.value = await getStorageSetup(departmentId.value).catch((e: unknown) => {
    toast.error(apiErrorMessage(e, t('settings.materialImport.importFailed')))
    return null
  })
}

/** Zeilen ohne eigenen Standort liegen am gewählten Standort; eigene Angaben der Datei oder Zeile bleiben. */
function applyImportStorage(list: MaterialImportRow[], previousId = '') {
  const addr = storageAddresses.value.find((a) => a.id === importStorageId.value)
  if (!addr) return
  for (const row of list) {
    const isDefault = !!previousId && row.storage_address_id === previousId && !row.rack_id && !row.container_batch_id
    if (!isDefault && (row.storage_address_id?.trim() || row.storage_name?.trim())) continue
    row.storage_address_id = addr.id
    row.storage_name = (addr.name || addr.company || '').trim()
  }
}

async function loadSuppliers() {
  const res = await getMaterialWizardSuppliers(departmentId.value).catch(() => ({ addresses: [] as Address[] }))
  supplierOptions.value = res.addresses || []
}

async function loadMaterials() {
  materials.value = await getMaterials(departmentId.value).catch(() => [])
}

function mappingFieldLabel(field: MaterialImportColumn): string {
  const key = `settings.materialImport.mappingField.${field}` as const
  return t(key)
}

function mappingFieldShort(field: MaterialImportColumn): string {
  const key = `settings.materialImport.mappingFieldShort.${field}` as const
  const short = t(key)
  if (short !== key) return short
  return mappingFieldLabel(field)
}

function syncColumnAssignmentsFromMapping() {
  columnAssignments.value = mappingToColumnAssignments(
    tableColumnCount.value,
    columnMapping.value,
  )
}

function onColumnFieldSelect(colIdx: number, field: string) {
  const len = tableColumnCount.value
  const next = Array.from({ length: len }, (_, i) => columnAssignmentsByIndex.value[i] ?? '')
  const f = field as ColumnAssignment
  if (f) {
    for (let i = 0; i < next.length; i++) {
      if (i !== colIdx && next[i] === f) next[i] = ''
    }
  }
  next[colIdx] = f
  columnAssignments.value = next
  columnMapping.value = columnAssignmentsToMapping(next)
  schedulePreviewRefresh()
}

function onHeaderRowChange() {
  columnMapping.value = buildSuggestedMapping(fileColumnLabels.value)
  syncColumnAssignmentsFromMapping()
  schedulePreviewRefresh()
}

function resetSuggestedMapping() {
  columnMapping.value = { ...buildSuggestedMapping(fileColumnLabels.value) }
  syncColumnAssignmentsFromMapping()
  schedulePreviewRefresh()
}

function refreshPreviewFromMapping(showToast = false): boolean {
  if (!rawImport.value) return false
  if (columnMapping.value.name === undefined) {
    if (previewLoaded.value) rows.value = []
    return false
  }
  const parsed = parseMatrixWithMapping(
    rawImport.value.matrix,
    headerRowIndex.value,
    columnMapping.value,
  )
  if (parsed.length === 0) {
    if (showToast) toast.error(t('settings.materialImport.parseEmpty'))
    return false
  }
  const merged = mergeRowsWithExistingEdits(parsed)
  applyImportStorage(merged)
  enrichWithExisting(merged)
  rows.value = merged
  previewRows.value = []
  return true
}

function schedulePreviewRefresh() {
  if (!previewLoaded.value) return
  if (mappingRefreshTimer) clearTimeout(mappingRefreshTimer)
  mappingRefreshTimer = setTimeout(() => {
    mappingRefreshTimer = null
    if (refreshPreviewFromMapping(false)) {
      // stillstehende Vorschau aktualisiert
    }
  }, 350)
}

function applyColumnMapping() {
  if (!rawImport.value) return
  if (columnMapping.value.name === undefined) {
    toast.error(t('settings.materialImport.mappingNameRequired'))
    return
  }
  if (!refreshPreviewFromMapping(true)) return
  previewLoaded.value = true
  toast.success(t('settings.materialImport.parseSuccess', { count: rows.value.length }))
}

function onDownloadTemplate() {
  downloadTemplateCsv(import.meta.env.BASE_URL || '/')
}

async function onFileSelected(ev: Event) {
  const input = ev.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  fileName.value = file.name
  try {
    const raw = await readImportMatrixFromFile(file)
    if (!raw.matrix.some((r) => r.some((c) => c))) {
      toast.error(t('settings.materialImport.parseEmpty'))
      return
    }
    rawImport.value = raw
    headerRowIndex.value = raw.headerRowIndex
    columnMapping.value = { ...raw.suggestedMapping }
    syncColumnAssignmentsFromMapping()
    rows.value = []
    previewRows.value = []
    previewLoaded.value = false
    showMappingPanel.value = true
    toast.info(t('settings.materialImport.mappingPleaseMap'))
  } catch (e) {
    if (e instanceof ImportFileError) {
      toast.error(
        e.code === 'too_large'
          ? t('settings.materialImport.fileTooLarge', { max: MAX_IMPORT_FILE_BYTES / (1024 * 1024) })
          : t('settings.materialImport.fileBadType'),
      )
    } else {
      console.error(e)
      toast.error(t('settings.materialImport.parseFailed'))
    }
  }
  input.value = ''
}

async function runDryRun() {
  const toImport = rowsForImport(rows.value)
  if (!toImport.length) {
    toast.warning(t('settings.materialImport.noRowsSelected'))
    return
  }
  if (toImport.some((r) => !isImportRowStorageComplete(r))) {
    toast.warning(t('settings.materialImport.storageRequiredHint'))
    return
  }
  isValidating.value = true
  try {
    for (const row of toImport) syncAcquiredOn(row)
    const res = await importMaterials(departmentId.value, rowsToApiPayload(rows.value), {
      dryRun: true,
      defaultDuplicateAction: defaultDuplicateAction.value,
    })
    previewRows.value = res.rows || []
    if (res.stats?.errors) {
      toast.warning(t('settings.materialImport.validateWithErrors', { n: res.stats.errors }))
    } else {
      toast.success(t('settings.materialImport.validateOk'))
    }
  } catch (e: unknown) {
    const msg = (e as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(msg || t('settings.materialImport.importFailed'))
  } finally {
    isValidating.value = false
  }
}

function onImportClick() {
  if (selectedImportCount.value === 0) {
    toast.warning(t('settings.materialImport.noRowsSelected'))
    return
  }
  if (specWarningCount.value > 0) {
    showSpecWarningDialog.value = true
    return
  }
  proceedImportAfterWarnings()
}

function confirmImportAfterSpecWarning() {
  showSpecWarningDialog.value = false
  proceedImportAfterWarnings()
}

function proceedImportAfterWarnings() {
  if (duplicateCount.value > 0) {
    showDuplicateDialog.value = true
    return
  }
  void confirmImport()
}

async function confirmImport() {
  showDuplicateDialog.value = false
  showSpecWarningDialog.value = false
  isImporting.value = true
  try {
    for (const row of rows.value) syncAcquiredOn(row)
    const res = await importMaterials(departmentId.value, rowsToApiPayload(rows.value), {
      dryRun: false,
      defaultDuplicateAction: defaultDuplicateAction.value,
    })
    const s = res.stats
    toast.success(
      t('settings.materialImport.importSuccess', {
        created: s?.created ?? 0,
        batches: s?.batches_added ?? 0,
        skipped: s?.skipped ?? 0,
      }),
    )
    await loadMaterials()
    enrichWithExisting(rows.value)
    previewRows.value = res.rows || []
    if ((s?.errors ?? 0) > 0) {
      toast.warning(t('settings.materialImport.importPartial', { n: s?.errors ?? 0 }))
    }
  } catch (e: unknown) {
    const msg = (e as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(msg || t('settings.materialImport.importFailed'))
  } finally {
    isImporting.value = false
  }
}

watch(importStorageId, (_id, previousId) => {
  applyImportStorage(rows.value, previousId)
  previewRows.value = []
})

watch(defaultDuplicateAction, (action) => {
  for (const row of rows.value) {
    if (row._existingMaterialId) row.duplicate_action = action
  }
})

onMounted(async () => {
  await Promise.all([loadMaterials(), loadSuppliers(), loadStorageAddresses(), loadStorageSetup()])
})
</script>

<style scoped>
.material-import-settings {
  width: 100%;
  max-width: 100%;
  min-width: 0;
  overflow-x: hidden;
  font-size: 0.8125rem;
}

.material-import-settings-tabs {
  margin-bottom: 8px;
}

.material-import-settings-tabs :deep(.v-tab) {
  text-transform: none;
  font-weight: 500;
  letter-spacing: normal;
}

.card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  padding: 0.75rem 0.85rem;
  margin-bottom: 0.65rem;
}

.actions-card {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.file-input {
  display: none;
}

.file-name {
  color: #6b7280;
  font-size: 0.875rem;
}

.hint {
  font-size: 0.875rem;
  color: #6b7280;
  margin: 0 0 1rem;
}

.hint-secondary {
  margin-top: -0.65rem;
  font-size: 0.8125rem;
}

.storage-cell {
  min-width: 120px;
  vertical-align: top;
}

.storage-pick-btn {
  display: block;
  width: 100%;
  text-align: left;
  padding: 0.25rem 0.4rem;
  border: 1px dashed #cbd5e1;
  border-radius: 4px;
  background: #f8fafc;
  font-size: 0.7rem;
  color: #334155;
  cursor: pointer;
  line-height: 1.35;
}

.storage-pick-btn:hover {
  border-color: #2563eb;
  background: #eff6ff;
}

.storage-pick-btn--empty {
  color: #64748b;
  font-style: italic;
}

.preview-storage-hint {
  margin: 0 0 0.5rem;
  font-size: 0.8125rem;
  color: #b45309;
}

.preview-spec-warn-banner {
  margin: 0 0 0.75rem;
  padding: 0.625rem 0.75rem;
  border-radius: 8px;
  background: #fff7ed;
  border: 1px solid #fed7aa;
  color: #9a3412;
  font-size: 0.8125rem;
}

.preview-toolbar {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1rem;
}

.preview-toolbar h2 {
  margin: 0;
  font-size: 1.125rem;
}

.toolbar-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.75rem;
}

.duplicate-default {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
}

.form-select-sm {
  padding: 0.35rem 0.5rem;
  border-radius: 6px;
  border: 1px solid #d1d5db;
}

.table-wrap {
  max-width: 100%;
  min-width: 0;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

.preview-table {
  width: 100%;
  min-width: 72rem;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 0.875rem;
}

.preview-table th,
.preview-table td {
  border: 1px solid #e5e7eb;
  padding: 0.35rem 0.5rem;
  vertical-align: middle;
}

.preview-table th {
  background: #f9fafb;
  text-align: left;
  white-space: nowrap;
}

.cell-input {
  width: 100%;
  min-width: 80px;
  padding: 0.25rem 0.35rem;
  border: 1px solid #d1d5db;
  border-radius: 4px;
  font-size: 0.875rem;
}

.cell-input-narrow {
  min-width: 56px;
  max-width: 90px;
}

.cell-select {
  font-size: 0.8rem;
  width: 100%;
  min-width: 7.5rem;
  max-width: none;
}

.col-name {
  min-width: 9rem;
}

.name-cell-stack {
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  min-width: 8rem;
}

.name-append-btn {
  align-self: flex-start;
  border: none;
  background: none;
  padding: 0;
  font-size: 0.65rem;
  color: #c2410c;
  cursor: pointer;
  text-decoration: underline;
  white-space: nowrap;
}

.name-append-btn:hover {
  color: #9a3412;
}

.col-duplicate {
  min-width: 8.5rem;
}

.col-status,
.status-cell {
  min-width: 4.5rem;
  white-space: nowrap;
}

.preview-table th.col-status,
.preview-table td.status-cell {
  position: sticky;
  right: 0;
  z-index: 2;
  box-shadow: -4px 0 8px -4px rgba(15, 23, 42, 0.15);
}

.preview-table th.col-duplicate,
.preview-table td.col-duplicate {
  position: sticky;
  right: 4.5rem;
  z-index: 1;
  box-shadow: -4px 0 8px -4px rgba(15, 23, 42, 0.08);
}

.preview-table th.col-status,
.preview-table th.col-duplicate {
  background: #f9fafb;
}

.preview-table td.status-cell,
.preview-table td.col-duplicate {
  background: #fff;
}

.row-error td.status-cell,
.row-error td.col-duplicate {
  background: #fef2f2;
}

.row-duplicate td.status-cell,
.row-duplicate td.col-duplicate {
  background: #fffbeb;
}

.row-spec-warn td.status-cell,
.row-spec-warn td.col-duplicate {
  background: #fff7ed;
}

.row-not-imported td.status-cell,
.row-not-imported td.col-duplicate {
  background: #f8fafc;
}

.status-cell .badge {
  white-space: nowrap;
}

.row-error {
  background: #fef2f2;
}

.row-duplicate {
  background: #fffbeb;
}

.row-spec-warn {
  background: #fff7ed;
}

.row-spec-warn td:first-of-type + td + td {
  box-shadow: inset 3px 0 0 #f97316;
}

.spec-warning-list {
  margin: 12px 0;
  padding-left: 1.25rem;
  font-size: 13px;
  color: #374151;
}

.spec-warning-list li + li {
  margin-top: 6px;
}

.spec-warning-hint {
  font-size: 13px;
  color: #6b7280;
  margin: 0 0 12px;
}

.row-not-imported {
  opacity: 0.6;
}

.col-import-select {
  width: 2.25rem;
  text-align: center;
  vertical-align: middle;
}

.import-select-all {
  cursor: pointer;
}

.badge-muted {
  background: #e2e8f0;
  color: #64748b;
}

.badge {
  display: inline-block;
  padding: 0.15rem 0.45rem;
  border-radius: 4px;
  font-size: 0.75rem;
}

.badge-error {
  background: #fecaca;
  color: #991b1b;
}

.badge-warn {
  background: #fde68a;
  color: #92400e;
}

.badge-ok {
  background: #bbf7d0;
  color: #166534;
}

.badge-dup {
  background: #fde68a;
  color: #92400e;
}

.muted {
  color: #9ca3af;
}

.export-placeholder h2 {
  margin: 0 0 0.5rem;
  font-size: 1.125rem;
}

.empty-card p {
  margin: 0;
  color: #6b7280;
}

.mapping-card {
  min-width: 0;
  overflow-x: hidden;
}

.mapping-card h2 {
  margin: 0 0 0.35rem;
  font-size: 1rem;
}

.mapping-hint,
.mapping-table-hint {
  margin: 0 0 0.5rem;
  font-size: 0.75rem;
  color: #6b7280;
}

.mapping-row-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1rem;
}

.source-table-wrap {
  display: block;
  width: 100%;
  max-width: 100%;
  min-width: 0;
  max-height: 280px;
  overflow-x: auto;
  overflow-y: auto;
  margin-bottom: 0.5rem;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  -webkit-overflow-scrolling: touch;
}

.source-mapping-table {
  width: max-content;
  border-collapse: collapse;
  font-size: 0.75rem;
}

.source-mapping-table th,
.source-mapping-table td {
  border: 1px solid #e5e7eb;
  padding: 0.2rem 0.35rem;
  vertical-align: top;
  min-width: 88px;
  max-width: 200px;
  white-space: nowrap;
}

.source-mapping-table td {
  overflow: hidden;
  text-overflow: ellipsis;
}

.mapping-th {
  min-width: 120px;
}

.mapping-dropdown-row th {
  background: #eff6ff;
  position: sticky;
  top: 0;
  z-index: 2;
}

.source-file-header-row th {
  background: #f9fafb;
  font-weight: 500;
  color: #374151;
  position: sticky;
  top: 1.85rem;
  z-index: 1;
  font-size: 0.7rem;
}

.col-letter {
  display: inline-block;
  min-width: 1.25rem;
  margin-right: 0.35rem;
  font-weight: 600;
  color: #6b7280;
}

.col-file-label {
  font-weight: 400;
}

.column-field-select {
  width: 100%;
  min-width: 88px;
  max-width: 130px;
  font-size: 12px;
}

.column-field-select :deep(.v-field) {
  font-size: 12px;
  min-height: 32px;
}

.column-field-select :deep(.v-field__input) {
  min-height: 32px;
  padding-top: 4px;
  padding-bottom: 4px;
}

.column-field-select--mapped :deep(.v-field) {
  background: #f0f9ff !important;
  box-shadow: inset 0 0 0 1px #2563eb !important;
}

.source-mapping-table td.cell-mapped {
  background: #f0fdf4;
}

.source-mapping-table tbody tr:nth-child(even) td {
  background: #fafafa;
}

.source-mapping-table tbody tr:nth-child(even) td.cell-mapped {
  background: #ecfdf5;
}

.mapping-live-preview {
  margin-bottom: 0.5rem;
  padding: 0.45rem 0.5rem;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
}

.mapping-live-title {
  margin: 0 0 0.35rem;
  font-size: 0.7rem;
  font-weight: 600;
  color: #475569;
}

.mapping-live-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.7rem;
}

.mapping-live-table th,
.mapping-live-table td {
  border: 1px solid #e2e8f0;
  padding: 0.15rem 0.35rem;
  text-align: left;
}

.mapping-live-table th {
  background: #f1f5f9;
  font-weight: 600;
}

.mapping-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 0.5rem;
}

.mapping-auto-hint {
  font-size: 0.7rem;
  color: #64748b;
}

.preview-card--compact {
  padding: 0.65rem 0.75rem;
  overflow: visible;
}

.spec-warning-append-all {
  margin-bottom: 0.5rem;
}

.preview-card--compact .preview-toolbar {
  margin-bottom: 0.5rem;
}

.preview-card--compact .preview-toolbar h2 {
  font-size: 0.95rem;
}

.preview-card--compact .preview-table {
  font-size: 0.75rem;
}

.preview-card--compact .cell-input {
  font-size: 0.75rem;
  padding: 0.15rem 0.3rem;
  min-width: 64px;
}

.preview-card--compact .cell-input-narrow {
  max-width: 72px;
}
</style>
