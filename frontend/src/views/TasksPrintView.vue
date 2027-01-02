<template>
  <div class="tasks-print-panel">
    <div class="page-header header-content print-toolbar">
      <div class="header-left">
        <span class="print-panel-label">{{ t('common.print') }}</span>
        <span class="subtitle">{{ t('tasksPrint.subtitle') }}</span>
        <PrintCartQueueHint class="print-queue-hint" />
        <div class="print-subtabs" role="tablist">
          <button
            v-if="!needsPrinter"
            type="button"
            class="print-subtab"
            :class="{ 'print-subtab--on': panel === 'cart' }"
            role="tab"
            :aria-selected="panel === 'cart'"
            @click="panel = 'cart'"
          >
            {{ t('tasksPrint.tabCart') }}
          </button>
          <button
            v-if="!needsPrinter"
            type="button"
            class="print-subtab"
            :class="{ 'print-subtab--on': panel === 'layouts' }"
            role="tab"
            :aria-selected="panel === 'layouts'"
            @click="panel = 'layouts'"
          >
            {{ t('tasksPrint.tabLayouts') }}
          </button>
          <button
            type="button"
            class="print-subtab"
            :class="{ 'print-subtab--on': panel === 'printers' }"
            role="tab"
            :aria-selected="panel === 'printers'"
            @click="panel = 'printers'"
          >
            {{ t('printSettings.favoritesTitle') }}
          </button>
        </div>
      </div>
      <div v-if="panel === 'cart' || needsPrinter" class="header-right">
        <button
          class="btn-outline btn-sm"
          :disabled="isLoading"
          @click="openStorageQrPdfDialog"
        >
          {{ t('tasksPrint.exportStorageQrPdf') }}
        </button>
        <button
          class="btn-outline btn-sm"
          :disabled="isLoading"
          @click="openMaterialQrPdfDialog"
        >
          {{ t('tasksPrint.exportMaterialQrPdf') }}
        </button>
        <template v-if="!needsPrinter">
        <button class="btn-outline btn-sm" :disabled="isLoading || items.length === 0" @click="printAll">
          {{ t('tasksPrint.bulkPrint') }}
        </button>
        <button class="btn-outline btn-sm" :disabled="isLoading || items.length === 0" @click="markAllAsPrinted">
          {{ t('tasksPrint.markAllAsPrinted') }}
        </button>
        <button class="btn-secondary btn-sm" :disabled="isLoading || items.length === 0" @click="clearAll">
          {{ t('tasksPrint.clearAll') }}
        </button>
        </template>
      </div>
    </div>

    <PrintLayoutEditor v-if="panel === 'layouts'" :department-id="departmentId" @add-printer="panel = 'printers'" />
    <DepartmentPrintSettingsPanel
      v-else-if="panel === 'printers'"
      :department-id="departmentId"
      sections="devices"
      @loaded="needsPrinter = $event"
    />

    <template v-else>
    <div v-if="isLoading" class="loading-state">
      <div class="spinner"></div>
      <p>{{ t('common.loading') }}</p>
    </div>
    <template v-else>
      <div v-if="items.length === 0" class="empty-state">
        <h3>{{ t('tasksPrint.emptyTitle') }}</h3>
        <p>{{ t('tasksPrint.emptyDescription') }}</p>
      </div>
      <div v-else class="tasks-table-wrapper">
      <table class="tasks-table">
        <thead>
          <tr>
            <th>{{ t('tasksPrint.table.type') }}</th>
            <th>{{ t('tasksPrint.table.label') }}</th>
            <th>{{ t('tasksPrint.table.code') }}</th>
            <th>{{ t('tasksPrint.table.quantity') }}</th>
            <th>{{ t('tasksPrint.table.created') }}</th>
            <th>{{ t('tasksPrint.table.action') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in items" :key="item.id">
            <td>{{ entityTypeLabel(item.entity_type) }}</td>
            <td>{{ item.label }}</td>
            <td><code>{{ item.public_code || t('tasksPrint.codeFallback') }}</code></td>
            <td class="tasks-qty-cell">
              <input
                type="number"
                class="tasks-qty-input"
                :value="item.print_quantity ?? 1"
                min="1"
                max="999"
                :aria-label="t('tasksPrint.table.quantity')"
                @change="onQuantityChange(item, $event)"
              />
            </td>
            <td>{{ formatDate(item.created_at) }}</td>
            <td class="tasks-actions-cell">
              <button type="button" class="btn-outline btn-sm" @click="printOne(item)">{{ t('common.print') }}</button>
              <button type="button" class="btn-outline btn-sm" @click="markPrinted(item.id)">{{ t('tasksPrint.markPrinted') }}</button>
              <button type="button" class="btn-secondary btn-sm" @click="removeItem(item.id)">{{ t('common.remove') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
      </div>
    </template>
    </template>

    <StorageLocationQrPdfDialog
      v-model="showStorageQrPdfDialog"
      :department-id="departmentId"
      pick-location
    />

    <MaterialCategoryQrPdfDialog
      v-model="showMaterialQrPdfDialog"
      :department-id="departmentId"
    />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import { usePrintJob } from '@/composables/usePrintJob'
import { useConfirm } from '@/composables/useConfirm'
import { usePrintCart } from '@/composables/usePrintCart'
import {
  clearPrintCart,
  deletePrintCartItem,
  getPrintCartItems,
  markPrintCartItemPrinted,
  updatePrintCartItemQuantity,
  type PrintCartItem,
} from '@/api/tasks'
import { expandPrintJobItems } from '@/print/expandPrintJobItems'
import StorageLocationQrPdfDialog from '@/components/storage/StorageLocationQrPdfDialog.vue'
import MaterialCategoryQrPdfDialog from '@/components/material/MaterialCategoryQrPdfDialog.vue'
import { getDepartmentPrintCatalog, getDepartmentPrintPresets } from '@/api/printCatalog'
import DepartmentPrintSettingsPanel from '@/components/print/DepartmentPrintSettingsPanel.vue'
import PrintLayoutEditor from '@/components/print/PrintLayoutEditor.vue'
import PrintCartQueueHint from '@/components/print/PrintCartQueueHint.vue'
import type { PrintJobItem } from '@/print/printJob'

const route = useRoute()
const toast = useToast()
const { openPrint } = usePrintJob()
const { confirm } = useConfirm()
const { setCount: setPrintCartCount } = usePrintCart()
const { t } = useI18n()
const isLoading = ref(false)
const showStorageQrPdfDialog = ref(false)
const showMaterialQrPdfDialog = ref(false)
const panel = ref<'cart' | 'layouts' | 'printers'>('cart')
const needsPrinter = ref(false)
const items = ref<PrintCartItem[]>([])
const departmentId = computed(() => String(route.params.departmentId || ''))

function toPrintItem(item: PrintCartItem): PrintJobItem | null {
  const url = String(item.public_url || '').trim()
  if (!url) return null
  return {
    label: item.label,
    public_code: item.public_code,
    public_url: url,
    entity: item.entity_type.startsWith('storage_') ? 'storage' : undefined,
  }
}

async function checkPrinters() {
  try {
    const [catalog, presets] = await Promise.all([
      getDepartmentPrintCatalog(departmentId.value),
      getDepartmentPrintPresets(departmentId.value),
    ])
    needsPrinter.value = catalog.can_manage_presets && presets.length === 0
    if (needsPrinter.value) panel.value = 'printers'
  } catch {
    // Ohne Antwort bleiben alle Tabs sichtbar; «Meine Drucker» zeigt den Fehler selbst.
  }
}

async function load() {
  if (!departmentId.value) return
  isLoading.value = true
  await checkPrinters()
  try {
    items.value = await getPrintCartItems(departmentId.value)
    setPrintCartCount(items.value.length)
  } catch (err: any) {
    toast.error(err?.response?.data?.error || t('tasksPrint.errors.loadCart'))
    items.value = []
    setPrintCartCount(0)
  } finally {
    isLoading.value = false
  }
}

function entityTypeLabel(entityType: string): string {
  const key = `tasksPrint.entityTypes.${entityType}`
  const label = t(key)
  return label !== key ? label : entityType
}

function formatDate(value: string): string {
  if (!value) return t('tasksPrint.codeFallback')
  return new Date(value).toLocaleString('de-CH')
}

function printQuantity(item: PrintCartItem): number {
  return Math.max(1, Math.min(999, item.print_quantity ?? 1))
}

function printOne(item: PrintCartItem) {
  const row = toPrintItem(item)
  if (!row || !departmentId.value) {
    toast.info(t('tasksPrint.noPublicUrl'))
    return
  }
  const expanded = expandPrintJobItems([row], [printQuantity(item)])
  openPrint({ departmentId: departmentId.value, items: expanded, kind: 'label', onPrinted: () => askPrinted([item]) })
}

function printAll() {
  if (!departmentId.value) return
  const printable = items.value
    .map((item) => ({ item, row: toPrintItem(item) }))
    .filter((entry): entry is { item: PrintCartItem; row: PrintJobItem } => !!entry.row)
  if (!printable.length) {
    toast.info(t('tasksPrint.noPublicUrl'))
    return
  }
  const rows = printable.map((entry) => entry.row)
  const quantities = printable.map((entry) => printQuantity(entry.item))
  const printed = printable.map((entry) => entry.item)
  openPrint({
    departmentId: departmentId.value,
    items: expandPrintJobItems(rows, quantities),
    kind: 'label',
    onPrinted: () => askPrinted(printed),
  })
}

async function onQuantityChange(item: PrintCartItem, event: Event) {
  const input = event.target as HTMLInputElement
  const qty = Math.max(1, Math.min(999, Number(input.value) || 1))
  input.value = String(qty)
  try {
    const updated = await updatePrintCartItemQuantity(item.id, qty)
    const idx = items.value.findIndex((row) => row.id === item.id)
    if (idx >= 0) items.value[idx] = updated
  } catch (err: unknown) {
    const ax = err as { response?: { data?: { error?: string } } }
    toast.error(ax.response?.data?.error || t('tasksPrint.errors.loadCart'))
    input.value = String(printQuantity(item))
  }
}

async function askPrinted(printed: PrintCartItem[]) {
  const ok = await confirm({
    title: t('tasksPrint.confirmPrintedTitle'),
    message: t('tasksPrint.confirmPrintedMessage', printed.length),
    confirmText: t('tasksPrint.confirmPrintedYes'),
    cancelText: t('tasksPrint.confirmPrintedNo'),
    persistent: true,
  })
  if (!ok) return
  try {
    for (const item of printed) await markPrinted(item.id)
  } catch {
    toast.error(t('tasksPrint.errors.markPrinted'))
  }
}

function openStorageQrPdfDialog() {
  showStorageQrPdfDialog.value = true
}

function openMaterialQrPdfDialog() {
  showMaterialQrPdfDialog.value = true
}

async function markPrinted(id: string) {
  await markPrintCartItemPrinted(id)
  items.value = items.value.filter((x) => x.id !== id)
  setPrintCartCount(items.value.length)
}

async function markAllAsPrinted() {
  const ids = items.value.map((x) => x.id)
  for (const id of ids) {
    await markPrintCartItemPrinted(id)
  }
  items.value = []
  setPrintCartCount(0)
}

async function removeItem(id: string) {
  await deletePrintCartItem(id)
  items.value = items.value.filter((x) => x.id !== id)
  setPrintCartCount(items.value.length)
}

async function clearAll() {
  if (!departmentId.value) return
  await clearPrintCart(departmentId.value)
  items.value = []
  setPrintCartCount(0)
}

onMounted(load)
</script>

<style scoped>
.print-toolbar {
  margin-bottom: 20px;
}

.print-panel-label {
  display: block;
  font-size: 16px;
  font-weight: 600;
  color: #111827;
  margin-bottom: 2px;
}

.print-queue-hint {
  margin-top: 4px;
}

.print-subtabs {
  display: flex;
  gap: 6px;
  margin-top: 10px;
}

.print-subtab {
  border: 1px solid #d1d5db;
  background: #fff;
  border-radius: 999px;
  padding: 4px 12px;
  font-size: 13px;
  cursor: pointer;
}

.print-subtab--on {
  border-color: #10b981;
  background: #ecfdf3;
  font-weight: 600;
}

.tasks-qty-cell {
  width: 88px;
}

.tasks-qty-input {
  width: 72px;
  padding: 4px 8px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 14px;
}

.tasks-actions-cell {
  white-space: nowrap;
}
.tasks-actions-cell .btn-outline,
.tasks-actions-cell .btn-secondary {
  margin-right: 4px;
}
.tasks-actions-cell .btn-outline:last-child,
.tasks-actions-cell .btn-secondary:last-child {
  margin-right: 0;
}
</style>
