<template>
  <aside v-if="printer || layout" class="job-preview" :aria-label="t('printJob.previewAria')">
    <div v-if="printer" class="preview-printer">
      <PrintDeviceThumb
        class="preview-printer__art"
        :family="printer.device_model.family"
        :label="printerTitle"
      />
      <div class="preview-printer__copy">
        <strong>{{ printer.name }}</strong>
        <span>{{ printer.device_model.brand }} {{ printer.device_model.name }}</span>
      </div>
    </div>

    <div v-if="layout && showSheet" class="preview-paper">
      <p class="preview-kicker">{{ paperKicker }}</p>
      <div class="sheet-frame" :style="{ aspectRatio: sheetAspect }">
        <svg
          class="sheet"
          :viewBox="`0 0 ${layout.sheet.sheet_width_mm} ${layout.sheet.sheet_height_mm}`"
          role="img"
          :aria-label="t('printJob.previewSheetAria')"
        >
          <rect
            class="sheet__page"
            x="0"
            y="0"
            :width="layout.sheet.sheet_width_mm"
            :height="layout.sheet.sheet_height_mm"
          />
          <rect
            v-for="cell in layout.cells"
            :key="cell.index"
            class="sheet__cell"
            :class="cellClass(cell.index)"
            :x="cell.x"
            :y="cell.y"
            :width="cell.w"
            :height="cell.h"
            :rx="cellRadius"
            @click="onCellClick(cell.index)"
          />
        </svg>
      </div>
      <p v-if="layout.cells.length > 1" class="preview-hint">{{ t('printJob.previewStartHint') }}</p>
      <p v-if="extraPages > 0" class="preview-hint">{{ t('printJob.previewPages', extraPages) }}</p>
    </div>

    <div v-if="layout" class="preview-label">
      <p class="preview-kicker">{{ t('printJob.previewLabel') }}</p>
      <div class="label-frame" :style="{ aspectRatio: labelAspect }">
        <svg
          class="label"
          :viewBox="`0 0 ${previewCell.w} ${previewCell.h}`"
          role="img"
          :aria-label="t('printJob.previewLabelAria')"
        >
          <image v-if="rendered" :href="rendered" x="0" y="0" :width="previewCell.w" :height="previewCell.h" />
          <PrintFieldBoxes
            v-if="editable"
            :fields="previewFields"
            :cell-w="previewCell.w"
            :cell-h="previewCell.h"
            :editable="true"
            :selected-id="selectedFieldId"
            variant="overlay"
            @update:fields="emit('update:fields', $event)"
            @update:selected-id="emit('update:selectedId', $event)"
          />
        </svg>
      </div>
    </div>
  </aside>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { DepartmentPrintPreset } from '@/api/printCatalog'
import type { PrintLayout, PrintLayoutField } from '@/api/printLayouts'
import PrintDeviceThumb from '@/components/print/PrintDeviceThumb.vue'
import PrintFieldBoxes from '@/components/print/PrintFieldBoxes.vue'
import { layoutKeysFromContent, layoutWithEnabledFields, type PrintContentKey } from '@/print/layoutFields'
import { defaultPrintFace, type PrintFace } from '@/print/printFace'
import { sampleForPrint, type PrintJobItem } from '@/print/printJob'
import { renderLayoutCellToCanvas } from '@/print/renderPrintLayout'
import { filledCellIndexesOnPage, sheetPageCount } from '@/print/sheetPlacement'

const props = defineProps<{
  printer?: DepartmentPrintPreset | null
  layout?: PrintLayout | null
  items?: PrintJobItem[]
  /** Welcher Eintrag als Etikette gezeigt wird. */
  sampleIndex?: number
  paperTitle?: string
  startCell?: number
  enabledFields?: PrintContentKey[]
  face?: PrintFace
  fields?: PrintLayoutField[]
  editable?: boolean
  selectedFieldId?: string
}>()

const emit = defineEmits<{
  'update:startCell': [value: number]
  'update:fields': [value: PrintLayoutField[]]
  'update:selectedId': [value: string]
}>()

const { t } = useI18n()

const printer = computed(() => props.printer || null)
const layout = computed(() => props.layout || null)
const items = computed(() => props.items || [])
const startIndex = computed(() => Math.max(0, (props.startCell || 1) - 1))
const enabled = computed(() => props.enabledFields || [])
const face = computed(() => props.face || defaultPrintFace('label'))
const isBadge = computed(() => face.value.design === 'badge')
const editable = computed(() => !!props.editable && !isBadge.value)
const selectedFieldId = computed(() => props.selectedFieldId || '')

const printerTitle = computed(() => {
  if (!printer.value) return ''
  return `${printer.value.name} · ${printer.value.device_model.brand} ${printer.value.device_model.name}`
})

const paperKicker = computed(() => {
  return layout.value ? props.paperTitle || t('printJob.previewSheet') : ''
})

const sheetAspect = computed(() => {
  const spec = layout.value?.sheet
  if (!spec) return '1 / 1'
  return `${spec.sheet_width_mm} / ${spec.sheet_height_mm}`
})

const jobLayout = computed(() => {
  const item = layout.value
  if (!item) return null
  const next = layoutWithEnabledFields(item, layoutKeysFromContent(enabled.value))
  if (props.fields?.length) return { ...next, fields: props.fields }
  return next
})

const previewFields = computed(() => jobLayout.value?.fields || [])
const previewCell = computed(() => {
  const cells = layout.value?.cells || []
  const cell = cells[startIndex.value] || cells[0] || { x: 0, y: 0, w: 50, h: 30, col: 0, row: 0, index: 0 }
  return face.value.turned ? { ...cell, w: cell.h, h: cell.w } : cell
})
const labelAspect = computed(() => `${previewCell.value.w} / ${previewCell.value.h}`)
const cellRadius = computed(() => {
  const spec = layout.value?.sheet
  if (spec?.shape === 'round') return Math.min(previewCell.value.w, previewCell.value.h) / 2
  if (face.value.rounded) return Math.min(1.8, previewCell.value.w / 6)
  return Math.min(0.4, previewCell.value.w / 12)
})
const showSheet = computed(() => (layout.value?.cells.length || 0) > 1)

const filledOnFirstPage = computed(() => {
  const n = layout.value?.cells.length || 0
  if (!n) return new Set<number>()
  return new Set(filledCellIndexesOnPage(items.value.length, n, startIndex.value, 0))
})

const extraPages = computed(() => {
  const n = layout.value?.cells.length || 0
  if (!n) return 0
  return Math.max(0, sheetPageCount(items.value.length, n, startIndex.value) - 1)
})

const firstSample = computed(() => {
  const row = items.value[props.sampleIndex || 0]
  if (!row) return { label: '', public_url: '', public_code: '' }
  return sampleForPrint(row, enabled.value)
})

function cellClass(index: number) {
  if (filledOnFirstPage.value.has(index)) {
    return index === startIndex.value ? 'is-start is-fill' : 'is-fill'
  }
  if (index < startIndex.value) return 'is-used'
  return 'is-free'
}

function onCellClick(index: number) {
  if ((layout.value?.cells.length || 0) <= 1) return
  emit('update:startCell', index + 1)
}

/** Dasselbe Bild wie im PDF, nur kleiner gerechnet. */
const rendered = ref('')
let renderRun = 0
watch(
  [jobLayout, firstSample, face, startIndex],
  async () => {
    const run = ++renderRun
    const target = jobLayout.value
    if (!target?.cells.length) {
      rendered.value = ''
      return
    }
    const dpi = (900 * 25.4) / Math.max(previewCell.value.w, previewCell.value.h)
    const canvas = await renderLayoutCellToCanvas(target, firstSample.value, startIndex.value, dpi, face.value)
    if (run === renderRun) rendered.value = canvas.toDataURL('image/png')
  },
  { immediate: true, deep: true },
)
</script>

<style scoped>
.job-preview {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
}
.preview-printer {
  display: flex;
  align-items: center;
  gap: 10px;
}
.preview-printer__art {
  width: 76px;
  flex-shrink: 0;
}
.preview-printer__copy {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.preview-printer__copy strong {
  font-size: 13px;
  color: #0f172a;
  line-height: 1.25;
}
.preview-printer__copy span {
  font-size: 12px;
  color: #64748b;
  line-height: 1.3;
}
.preview-paper,
.preview-label {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.preview-kicker {
  margin: 0;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #64748b;
}
.sheet-frame,
.label-frame {
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #f8fafc;
  overflow: hidden;
}
.sheet,
.label {
  display: block;
  width: 100%;
  height: auto;
}
.sheet__page {
  fill: #fff;
  stroke: #cbd5e1;
  stroke-width: 0.7;
}
.sheet__cell {
  fill: #f8fafc;
  stroke: #94a3b8;
  stroke-width: 0.35;
  cursor: pointer;
}
.sheet__cell.is-used {
  fill: #e2e8f0;
  stroke: #94a3b8;
  stroke-dasharray: 1.2 0.8;
  cursor: pointer;
}
.sheet__cell.is-fill {
  fill: #bbf7d0;
  stroke: #16a34a;
  stroke-width: 0.55;
}
.sheet__cell.is-start {
  stroke: #15803d;
  stroke-width: 0.9;
}
.sheet__cell.is-free:hover,
.sheet__cell.is-used:hover {
  fill: #dcfce7;
}
.preview-hint {
  margin: 0;
  font-size: 12px;
  color: #6b7280;
  line-height: 1.35;
}
</style>
