<template>
  <EDialog v-model="open" :title="t('printJob.title')" :max-width="880" :retain-focus="false">
    <ELoadingState v-if="loading" variant="inline" :message="t('printJob.loading')" />
    <p v-else-if="loadError" class="error">{{ loadError }}</p>
    <div v-else class="job-body" :class="{ 'job-body--plain': !hasPrinters }">
      <div class="job-grid">
        <p v-if="items.length" class="muted">{{ t('printJob.itemCount', items.length) }}</p>
        <div v-if="!hasPrinters" class="empty-printers">
          <p class="muted">{{ t('printJob.noPrinters') }}</p>
          <router-link
            class="setup-link"
            :to="addPrinterTo"
            @click="store.close()"
          >
            {{ t('printJob.addPrinterLink') }}
          </router-link>
        </div>
        <template v-else>
          <ESelect
            :model-value="printerId"
            :label="t('printJob.printer')"
            :items="printerItems"
            hide-details
            @update:model-value="pickPrinter"
          />
          <template v-if="papers.length > 1 || isLabelPrinter">
            <span class="field-picks__label">{{ paperLabel }}</span>
            <div class="paper-grid">
              <PrintMediaCard
                v-for="item in papers"
                :key="item.media_id"
                :media="item.media"
                :cut-length-mm="item.media_id === selectedLayout?.media_id ? item.media.is_continuous ? cutLength : null : item.sheet.label_height_mm"
                :title="item.media.catalog_key === 'iso_a4' ? t('printJob.wholeA4') : item.media.name"
                :extra="paperExtra(item)"
                :selected="selectedLayout?.media_id === item.media_id"
                :aria-pressed="selectedLayout?.media_id === item.media_id"
                @select="layoutId = item.id"
              />
            </div>
          </template>
          <template v-if="isLabelPrinter && selectedLayout">
            <label v-if="selectedLayout.media.is_continuous" class="start-field">
              <span>{{ t('printJob.tapeLength', { min: MIN_CUT_LENGTH_MM, max: MAX_CUT_LENGTH_MM }) }}</span>
              <input
                :value="cutLength"
                type="number"
                :min="MIN_CUT_LENGTH_MM"
                :max="MAX_CUT_LENGTH_MM"
                @change="onCutLengthInput"
              />
            </label>
            <p class="muted">{{ t('printJob.tapeDriverHint') }}</p>
            <div v-if="canAdoptTape || canPropose" class="size-row">
              <EButton v-if="canAdoptTape" variant="secondary" size="small" :loading="adopting" @click="adoptTape">
                {{ t('printJob.tapeAdopt') }}
              </EButton>
              <router-link v-if="canPropose" class="setup-link" :to="addTapeTo" @click="store.close()">
                {{ t('printJob.tapeMissing') }}
              </router-link>
            </div>
          </template>
          <ESelect
            v-if="layoutItems.length > 1"
            v-model="layoutId"
            :label="t('printJob.designPick')"
            :items="layoutItems"
            hide-details
          />
          <label v-if="selectedLayout && selectedLayout.cells.length > 1" class="start-field">
            <span>{{ t('tasksPrint.startCell') }}</span>
            <input
              v-model.number="startCell"
              type="number"
              min="1"
              :max="selectedLayout.cells.length"
            />
          </label>
          <template v-if="selectedLayout">
            <span id="print-style-label" class="field-picks__label">{{ t('printJob.styleTitle') }}</span>
            <div class="style-grid" role="group" aria-labelledby="print-style-label">
              <button
                v-for="item in styleItems"
                :key="item.value"
                type="button"
                class="style-card"
                :class="{ 'is-on': item.on }"
                :aria-pressed="item.on"
                @click="pickStyle(item.value)"
              >
                <PrintStyleThumb :width="cellSize.w" :height="cellSize.h" :fields="item.fields" />
                {{ t(`printJob.style.${item.value}`) }}
              </button>
            </div>
            <p v-for="hint in sizeWarnings" :key="hint" class="warn" role="status">{{ hint }}</p>
          </template>
          <template v-if="fieldKeys.includes('title')">
            <ESelect
              v-if="items.length > 1"
              v-model="textIndex"
              :label="t('printJob.textEntry')"
              :items="textItems"
              hide-details
            />
            <ETextarea
              v-model="texts[textIndex]"
              :label="t('printJob.textLabel')"
              :rows="1"
              :maxlength="200"
              auto-grow
              hide-details
            />
            <ETextField
              v-model="extraLine"
              :label="t(items.length > 1 ? 'printJob.extraLineAll' : 'printJob.extraLine')"
              :maxlength="100"
              hide-details
            />
            <div class="size-row">
              <p class="muted">{{ t('printJob.textHint') }}</p>
              <EButton v-if="textChanged" variant="text" size="small" @click="resetTexts">
                {{ t('printJob.textReset') }}
              </EButton>
            </div>
            <p v-if="canQueue && extraLine" class="muted">{{ t('printJob.extraCartHint') }}</p>
          </template>
          <div v-if="face.design === 'label'" class="text-row">
            <ESelect v-model="textStyle.size" :label="t('printJob.textSize')" :items="sizeItems" hide-details />
            <ESelect v-model="textStyle.align" :label="t('printJob.textAlign')" :items="alignItems" hide-details />
            <ECheckbox v-model="textStyle.bold" hide-details :label="t('printJob.textBold')" />
          </div>
          <div class="field-picks">
            <ECheckbox v-model="face.color" hide-details :label="t('printJob.designColor')" />
            <ECheckbox v-model="face.rounded" hide-details :label="t('printJob.designRounded')" />
          </div>
          <div class="field-picks">
            <span class="field-picks__label">{{ t('printLayout.fieldsTitle') }}</span>
            <ECheckbox
              v-for="id in availableFields"
              :key="id"
              :model-value="fieldKeys.includes(id)"
              hide-details
              :label="t(`printLayout.field.${id}`)"
              @update:model-value="onFieldToggle(id, $event)"
            />
          </div>
          <p class="muted">{{ t('printJob.fieldsHint') }}</p>
          <div v-if="face.design === 'label'" class="size-row">
            <EButton variant="secondary" size="small" :disabled="!jobFields.length" @click="scaleSelected(0.85)">
              {{ t('printJob.fieldSmaller') }}
            </EButton>
            <EButton variant="secondary" size="small" :disabled="!jobFields.length" @click="scaleSelected(1.15)">
              {{ t('printJob.fieldBigger') }}
            </EButton>
          </div>
          <p v-if="face.design === 'label'" class="muted">{{ t('printJob.arrangeHint') }}</p>
          <p v-else class="muted">{{ t('printJob.arrangeBadgeHint') }}</p>
          <p v-if="items.length > 1 && selectedLayout && selectedLayout.cells.length > 1" class="muted">
            {{ t('printJob.sheetHint') }}
          </p>
          <p v-if="continueHint" class="muted">{{ continueHint }}</p>
          <p v-if="selectedLayout" class="muted">{{ t('printJob.officeHint') }}</p>
        </template>
      </div>
      <PrintJobPreview
        v-if="selectedPrinter || selectedLayout"
        :printer="selectedPrinter"
        :layout="selectedLayout"
        :items="jobItems"
        :sample-index="textIndex"
        :paper-title="paperLabel"
        :start-cell="startCell"
        :enabled-fields="fieldKeys"
        :face="jobFace"
        :fields="jobFields"
        :editable="face.design === 'label'"
        :selected-field-id="selectedFieldId"
        @update:start-cell="startCell = $event"
        @update:fields="jobFields = $event"
        @update:selected-id="selectedFieldId = $event"
      />
    </div>
    <template #actions>
      <EButton variant="text" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton v-if="!loading && !hasPrinters" variant="primary" @click="goAddPrinter">
        {{ t('printJob.addPrinter') }}
      </EButton>
      <EButton
        v-if="!loading && hasPrinters && canQueue"
        variant="secondary"
        :loading="queuing"
        :disabled="!canPrint || printing"
        @click="addToCart"
      >
        {{ t('printJob.addToCart') }}
      </EButton>
      <EButton
        v-if="!loading && hasPrinters && stationAvailable"
        variant="secondary"
        :loading="stationSending"
        :disabled="!canPrint || printing || queuing"
        @click="sendToPrintStation"
      >
        {{ t('printJob.sendToStation') }}
      </EButton>
      <EButton
        v-if="!loading && hasPrinters"
        variant="primary"
        :loading="printing"
        :disabled="!canPrint || queuing || stationSending"
        @click="runPrint"
      >
        {{ t('common.print') }}
      </EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import EButton from '@/components/form/base/EButton.vue'
import ECheckbox from '@/components/form/base/ECheckbox.vue'
import EDialog from '@/components/form/base/EDialog.vue'
import ESelect from '@/components/form/base/ESelect.vue'
import ETextarea from '@/components/form/base/ETextarea.vue'
import ETextField from '@/components/form/base/ETextField.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import PrintMediaCard from '@/components/print/PrintMediaCard.vue'
import PrintJobPreview from '@/components/print/PrintJobPreview.vue'
import PrintStyleThumb from '@/components/print/PrintStyleThumb.vue'
import {
  getDepartmentPrintCatalog,
  getDepartmentPrintPresets,
  updateDepartmentPrintPreset,
  type DepartmentPrintPreset,
  type PrintMedia,
} from '@/api/printCatalog'
import { listDepartmentPrintLayouts, type PrintLayout, type PrintLayoutField } from '@/api/printLayouts'
import { defaultFieldsFor, executePrintJob, sampleForPrint, type PrintJobItem } from '@/print/printJob'
import { layoutKeysFromContent, layoutWithEnabledFields, type PrintContentKey } from '@/print/layoutFields'
import { cloneLayoutFields, scaleField } from '@/print/layoutFieldGeom'
import {
  LABEL_STYLES,
  MIN_QR_MM,
  QR_ONLY_BELOW_MM,
  defaultTextStyle,
  sameFields,
  styleFields,
  styleTooSmall,
  suggestedStyle,
  type LabelStyle,
} from '@/print/labelStyles'
import {
  fieldsStorageKey,
  layoutStorageKey,
  loadLabelStyle,
  loadNextStartCell,
  loadPrintFace,
  loadJobFieldBoxes,
  printerStorageKey,
  saveLabelStyle,
  saveNextStartCell,
  savePrintChoiceLabels,
  savePrintFace,
  saveJobFieldBoxes,
} from '@/print/printChoice'
import { defaultPrintFace, type PrintFace, type PrintTextStyle } from '@/print/printFace'
import { nextStartCell } from '@/print/sheetPlacement'
import {
  MAX_CUT_LENGTH_MM,
  MIN_CUT_LENGTH_MM,
  clampCutLength,
  cutLengthFor,
  defaultLabelPrinter,
  layoutForPrinter,
  layoutsForPrinter as printerLayouts,
  printerKind,
} from '@/print/printerPreset'
import type { AddPrintCartItemRequest } from '@/api/tasks'
import { usePrintJobStore } from '@/stores/printJob'
import { usePrintCartStore } from '@/stores/printCart'
import { usePrintCart } from '@/composables/usePrintCart'
import { getPrintQueueStatus, submitPrintQueueJob } from '@/api/printStation'
import { buildCartLayoutPdfBytes } from '@/print/printCartLayout'

const store = usePrintJobStore()
const printCartStore = usePrintCartStore()
const { addItems: addToPrintCart } = usePrintCart()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()

const loading = ref(false)
const printing = ref(false)
const queuing = ref(false)
const stationSending = ref(false)
const stationPresetIds = ref<string[]>([])
const loadError = ref('')
const presets = ref<DepartmentPrintPreset[]>([])
const layouts = ref<PrintLayout[]>([])
const media = ref<PrintMedia[]>([])
const printerId = ref('')
const layoutId = ref('')
const startCell = ref(1)
const fieldKeys = ref<PrintContentKey[]>(['qr', 'title', 'code'])
const face = ref<PrintFace>(defaultPrintFace('label'))
const jobFields = ref<PrintLayoutField[]>([])
const selectedFieldId = ref('')
const canManagePresets = ref(false)
const canPropose = ref(false)
const adopting = ref(false)
const cutLength = ref(55)
const style = ref<LabelStyle>('standard')
const textStyle = reactive<PrintTextStyle>(defaultTextStyle('standard', 1, 1))
const texts = ref<string[]>([])
const textIndex = ref(0)
const extraLine = ref('')

const open = computed({
  get: () => store.isOpen,
  set: (value: boolean) => {
    if (!value) store.close()
  },
})
const items = computed(() => store.items)
const availableFields = computed(() => store.availableFields)
const hasPrinters = computed(() => presets.value.length > 0)
const addPrinterTo = computed(() => ({
  name: 'SettingsPrint' as const,
  params: { departmentId: store.departmentId },
  query: { add: '1' },
}))
const selectedPrinter = computed(
  () => presets.value.find((item) => item.id === printerId.value) || null,
)
const layoutsForPrinter = computed(() => {
  const printer = selectedPrinter.value
  if (!printer) return []
  return printerLayouts(printer, layouts.value, media.value)
})
const pickedLayout = computed(
  () => layoutsForPrinter.value.find((item) => item.id === layoutId.value) || null,
)
/** Gewähltes Papier oder Band; bei Endlosband so lang, wie es im Dialog eingestellt ist. */
const selectedLayout = computed(() => {
  const layout = pickedLayout.value
  return layout && layoutForPrinter(layout, { media_id: layout.media_id, cut_length_mm: cutLength.value })
})
const isLabelPrinter = computed(
  () => !!selectedPrinter.value && printerKind(selectedPrinter.value.device_model.family) === 'label',
)
const paperLabel = computed(() => t(isLabelPrinter.value ? 'printJob.tape' : 'printJob.paper'))
const canAdoptTape = computed(() => {
  const printer = selectedPrinter.value
  const layout = selectedLayout.value
  if (!canManagePresets.value || !printer || !layout) return false
  return printer.media_id !== layout.media_id
    || (layout.media.is_continuous && cutLengthFor(printer, layout.media) !== cutLength.value)
})
const addTapeTo = computed(() => ({
  ...addPrinterTo.value,
  query: { add: 'media', family: selectedPrinter.value?.device_model.family },
}))
const cellSize = computed(() => {
  const cell = selectedLayout.value?.cells[0]
  return { w: cell?.w || 50, h: cell?.h || 30 }
})
/** Anordnung des Stils auf dieser Etikette, bevor jemand Felder verschiebt. */
const baseFields = computed(() => fieldsOf(style.value))
const boxesId = computed(() => {
  const id = selectedLayout.value?.id || ''
  return style.value === 'standard' ? id : `${id}:${style.value}:${cellSize.value.w}x${cellSize.value.h}`
})
const suggested = computed(() => {
  const first = items.value[0]?.entity
  const same = items.value.every((item) => item.entity === first)
  return suggestedStyle(same ? first : undefined, cellSize.value.w, cellSize.value.h)
})
const styleItems = computed(() => [
  ...LABEL_STYLES.map((value) => ({
    value,
    fields: fieldsOf(value),
    on: face.value.design === 'label' && style.value === value,
  })),
  {
    value: 'badge' as const,
    fields: styleFields('large', cellSize.value.w, cellSize.value.h).map((item) => (
      item.id === 'title' ? { ...item, x: 15, y: 6, w: 70, h: 18 }
        : item.id === 'qr' ? { ...item, ...centredQr.value }
          : { ...item, x: 25, y: 86, w: 50, h: 8 }
    )),
    on: face.value.design === 'badge',
  },
])
const centredQr = computed(() => {
  const { w, h } = cellSize.value
  const size = Math.min(w * 0.7, h * 0.55)
  return { x: 50 - (50 * size) / w, y: 28, w: (100 * size) / w, h: (100 * size) / h }
})
const sizeWarnings = computed(() => {
  if (face.value.design !== 'label' || !selectedLayout.value) return []
  const { w, h } = cellSize.value
  const qr = jobFields.value.find((item) => item.type === 'qr')
  const qrMm = qr ? Math.round(Math.min((qr.w * w) / 100, (qr.h * h) / 100)) : MIN_QR_MM
  return [
    styleTooSmall(style.value, w, h) && t('printJob.styleTooSmall', { style: t(`printJob.style.${style.value}`) }),
    qrMm < MIN_QR_MM && t('printJob.qrTooSmall', { mm: qrMm, min: MIN_QR_MM }),
  ].filter((hint): hint is string => !!hint)
})
const jobFace = computed<PrintFace>(() => ({
  ...face.value,
  text: { ...textStyle, shorten: style.value === 'small' },
}))
const jobItems = computed<PrintJobItem[]>(() =>
  items.value.map((item, index) => ({ ...item, label: texts.value[index] ?? item.label, extra: extraLine.value })),
)
const textItems = computed(() => jobItems.value.map((item, index) => ({ title: `${index + 1}. ${item.label}`, value: index })))
const textChanged = computed(() => jobItems.value.some((item, index) => item.label !== items.value[index]?.label))
const sizeItems = computed(() =>
  (['auto', 'medium', 'small'] as const).map((value) => ({ title: t(`printJob.textSizes.${value}`), value })),
)
const alignItems = computed(() =>
  (['left', 'center', 'right'] as const).map((value) => ({ title: t(`printJob.textAligns.${value}`), value })),
)
const printerItems = computed(() =>
  presets.value.map((item) => ({
    title: `${item.name} · ${item.device_model.brand} ${item.device_model.name}`,
    value: item.id,
  })),
)
const layoutItems = computed(() =>
  layoutsForPrinter.value.filter((item) => item.media_id === selectedLayout.value?.media_id).map((item) => ({
    title: paperTitle(item),
    value: item.id,
  })),
)
/** Ein Eintrag je Papier; das erste Design darauf ist vorgewählt. */
const papers = computed(() =>
  layoutsForPrinter.value.filter((item, index, all) => all.findIndex((other) => other.media_id === item.media_id) === index),
)
function paperTitle(item: PrintLayout) {
  if (item.name !== item.media.name) return `${item.name} · ${item.media.name}`
  return item.media.catalog_key === 'iso_a4' ? t('printJob.wholeA4') : item.name
}
const canPrint = computed(
  () => !!selectedLayout.value && items.value.length > 0 && !printing.value && !queuing.value && fieldKeys.value.length > 0,
)
/** Nur Drucker, die gerade ein gekoppelter Druck-PC bedient. */
const stationAvailable = computed(() => stationPresetIds.value.includes(printerId.value))
const canQueue = computed(
  () => items.value.length > 0 && items.value.every((item) => !!item.cart),
)
const continueHint = computed(() => {
  const layout = selectedLayout.value
  if (!layout || layout.cells.length <= 1) return ''
  const start = Math.max(1, startCell.value)
  if (start <= 1) return ''
  const next = nextStartCell(items.value.length, layout.cells.length, start - 1)
  return t('printJob.continueHint', { start, next, total: layout.cells.length })
})

function paperExtra(item: PrintLayout) {
  if (!isLabelPrinter.value) return t('printJob.perSheet', item.cells.length)
  return t(item.media.is_continuous ? 'printJob.tapeEndless' : 'printJob.tapeDieCut')
}

function fieldsOf(value: LabelStyle): PrintLayoutField[] {
  const layout = selectedLayout.value
  if (!layout) return []
  if (value === 'standard') return layout.fields
  return styleFields(value, cellSize.value.w, cellSize.value.h, layout.sheet.shape === 'round')
}

/** Felder, die wirklich gedruckt werden: wieder eingeschaltete kommen an ihren Platz zurück. */
function enabledFields(current: PrintLayoutField[]): PrintLayoutField[] {
  const layout = selectedLayout.value
  if (!layout) return []
  const all = [...current, ...baseFields.value.filter((field) => !current.some((item) => item.id === field.id))]
  const keys: string[] = layoutKeysFromContent(fieldKeys.value)
  // Stile und Kleinstetiketten lassen bewusst Felder weg, eigene Designs werden ergänzt.
  if (style.value !== 'standard' || Math.min(cellSize.value.w, cellSize.value.h) < QR_ONLY_BELOW_MM) {
    const on = all.filter((item) => keys.includes(item.id))
    return on.length ? on : all.slice(0, 1)
  }
  return layoutWithEnabledFields({ ...layout, fields: all }, layoutKeysFromContent(fieldKeys.value)).fields
}

function pickPrinter(id: unknown) {
  printerId.value = String(id || '')
  layoutId.value = layoutsForPrinter.value[0]?.id || ''
}

function onCutLengthInput(event: Event) {
  const input = event.target as HTMLInputElement
  cutLength.value = clampCutLength(Number(input.value))
  input.value = String(cutLength.value)
}

async function adoptTape() {
  const printer = selectedPrinter.value
  const layout = selectedLayout.value
  if (!printer || !layout) return
  adopting.value = true
  try {
    const saved = await updateDepartmentPrintPreset(store.departmentId, printer.id, {
      media_id: layout.media_id,
      cut_length_mm: layout.media.is_continuous ? cutLength.value : null,
    })
    presets.value = presets.value.map((item) => (item.id === saved.id ? saved : item))
    toast.success(t('printJob.tapeAdopted', { printer: saved.name }))
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printSettings.saveError'))
  } finally {
    adopting.value = false
  }
}

function pickStyle(value: LabelStyle | 'badge') {
  if (value === 'badge') {
    face.value.design = 'badge'
    return
  }
  face.value.design = 'label'
  style.value = value
  saveLabelStyle(store.departmentId, suggested.value, value)
}

/** Eigene Designs und selbst verschobene Felder bleiben, wie sie sind; sonst gilt der Stil zum Eintrag. */
function initialStyle(layout: PrintLayout): LabelStyle {
  if (store.kind === 'user_card') return 'standard'
  const stored = loadJobFieldBoxes(store.departmentId, layout.id)
  const printer = selectedPrinter.value
  const untouched = [layout.media.starter_fields, printer?.media_id === layout.media_id ? printer.starter_fields : []]
    .some((fields) => sameFields(fields, layout.fields))
  if (!untouched || (stored && !sameFields(stored, layout.fields))) return 'standard'
  return loadLabelStyle(store.departmentId, suggested.value)
}

function resetTexts() {
  texts.value = items.value.map((item) => item.label)
}

function onFieldToggle(id: PrintContentKey, on: boolean | unknown) {
  if (on === true) {
    if (!fieldKeys.value.includes(id)) fieldKeys.value = [...fieldKeys.value, id]
    return
  }
  if (fieldKeys.value.length <= 1) return
  fieldKeys.value = fieldKeys.value.filter((item) => item !== id)
}

function applyStartCellForLayout(layout: PrintLayout) {
  const n = layout.cells.length
  if (n <= 1) {
    startCell.value = 1
    return
  }
  const stored = loadNextStartCell(store.departmentId, layout.id)
  startCell.value = stored ? Math.min(Math.max(1, stored), n) : 1
}

function loadJobFields() {
  const stored = loadJobFieldBoxes(store.departmentId, boxesId.value)
  jobFields.value = cloneLayoutFields(enabledFields(stored || []))
  Object.assign(textStyle, defaultTextStyle(style.value, cellSize.value.w, cellSize.value.h))
  if (!jobFields.value.some((item) => item.id === selectedFieldId.value)) {
    selectedFieldId.value = jobFields.value[0]?.id || ''
  }
}

function startWithLayout() {
  const printer = selectedPrinter.value
  const picked = pickedLayout.value
  if (!printer || !picked) return
  cutLength.value = cutLengthFor(printer, picked.media)
  style.value = initialStyle(picked)
  applyStartCellForLayout(picked)
  loadJobFields()
}

function persistJobFields() {
  const moved = !sameFields(jobFields.value, enabledFields([]))
  saveJobFieldBoxes(store.departmentId, boxesId.value, moved ? jobFields.value : [])
}

function scaleSelected(factor: number) {
  if (face.value.design !== 'label' || !jobFields.value.length) return
  if (!jobFields.value.some((item) => item.id === selectedFieldId.value)) {
    selectedFieldId.value = jobFields.value[0]?.id || ''
  }
  const id = selectedFieldId.value
  jobFields.value = jobFields.value.map((item) => (item.id === id ? scaleField(item, factor) : item))
}

function persistChoiceLabels() {
  const layout = selectedLayout.value
  const printer = selectedPrinter.value
  if (!store.departmentId || !layout || !printer) return
  savePrintChoiceLabels(store.departmentId, {
    printer: `${printer.name} · ${printer.device_model.brand} ${printer.device_model.name}`,
    layout: paperTitle(layout),
  })
  printCartStore.syncFormat(store.departmentId)
  savePrintFace(store.departmentId, store.kind, face.value)
}

function applyStoredChoices() {
  const dept = store.departmentId
  const storedPrinter = localStorage.getItem(printerStorageKey(dept)) || ''
  const defaultPrinter =
    presets.value.find((item) => item.id === storedPrinter)
    || defaultLabelPrinter(presets.value)
  printerId.value = defaultPrinter?.id || ''
  const storedLayout = localStorage.getItem(layoutStorageKey(dept)) || ''
  // Das Papier des Druckers geht vor; ohne festen Bogen gilt das zuletzt benutzte.
  const anyPaper = defaultPrinter?.media.catalog_key === 'iso_a4'
  const match = layoutsForPrinter.value.find(
    (item) => item.id === storedLayout && (anyPaper || item.media_id === defaultPrinter?.media_id),
  )
  layoutId.value = match?.id || layoutsForPrinter.value[0]?.id || ''
  const storedFieldsRaw = localStorage.getItem(fieldsStorageKey(dept, store.kind)) || ''
  const storedFields = storedFieldsRaw
    .split(',')
    .map((item) => item.trim())
    .filter((item): item is PrintContentKey => availableFields.value.includes(item as PrintContentKey))
  fieldKeys.value = storedFields.length ? storedFields : defaultFieldsFor(availableFields.value)
  face.value = loadPrintFace(dept, store.kind)
  resetTexts()
  textIndex.value = 0
  extraLine.value = ''
  startWithLayout()
  persistChoiceLabels()
}

async function load() {
  if (!store.departmentId) return
  loading.value = true
  loadError.value = ''
  try {
    const [nextPresets, nextLayouts, catalog, queueStatus] = await Promise.all([
      getDepartmentPrintPresets(store.departmentId),
      listDepartmentPrintLayouts(store.departmentId),
      getDepartmentPrintCatalog(store.departmentId),
      getPrintQueueStatus(store.departmentId).catch(() => ({ preset_ids: [] })),
    ])
    stationPresetIds.value = queueStatus.preset_ids
    presets.value = nextPresets
    media.value = catalog.published_media
    canManagePresets.value = catalog.can_manage_presets
    canPropose.value = catalog.can_propose
    layouts.value = nextLayouts.filter((item) => item.status === 'published')
    applyStoredChoices()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    loadError.value = err.response?.data?.error || t('printJob.loadError')
  } finally {
    loading.value = false
  }
}

function bytesToBase64(bytes: Uint8Array): string {
  let binary = ''
  const chunk = 0x8000
  for (let i = 0; i < bytes.length; i += chunk) {
    binary += String.fromCharCode(...bytes.subarray(i, i + chunk))
  }
  return btoa(binary)
}

async function sendToPrintStation() {
  const layout = selectedLayout.value
  const printer = selectedPrinter.value
  if (!layout || !printer || !canPrint.value) return
  stationSending.value = true
  try {
    const enabledLayout = layoutWithEnabledFields(layout, layoutKeysFromContent(fieldKeys.value))
    const jobLayout = jobFields.value.length
      ? { ...enabledLayout, fields: jobFields.value }
      : enabledLayout
    const bytes = await buildCartLayoutPdfBytes(
      store.departmentId,
      jobLayout,
      jobItems.value.map((item) => sampleForPrint(item, fieldKeys.value)),
      Math.max(0, startCell.value - 1),
      jobFace.value,
    )
    const title = jobItems.value.length === 1 ? jobItems.value[0]!.label : t('printJob.stationJobTitle', { count: jobItems.value.length })
    await submitPrintQueueJob(store.departmentId, {
      preset_id: printer.id,
      title,
      item_count: jobItems.value.length,
      pdf_base64: bytesToBase64(bytes),
    })
    toast.success(t('printJob.stationQueued'))
    persistJobFields()
    const after = store.onPrinted
    store.close()
    if (after) await after()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printJob.stationError'))
  } finally {
    stationSending.value = false
  }
}

async function runPrint() {
  const layout = selectedLayout.value
  if (!layout || !canPrint.value) return
  printing.value = true
  try {
    await executePrintJob({
      departmentId: store.departmentId,
      layout,
      items: jobItems.value,
      enabledFields: fieldKeys.value,
      startIndex: Math.max(0, startCell.value - 1),
      face: jobFace.value,
      fields: jobFields.value,
    })
    toast.success(t('printJob.printOk'))
    localStorage.setItem(printerStorageKey(store.departmentId), printerId.value)
    localStorage.setItem(layoutStorageKey(store.departmentId), layout.id)
    localStorage.setItem(fieldsStorageKey(store.departmentId, store.kind), fieldKeys.value.join(','))
    persistJobFields()
    if (layout.cells.length > 1) {
      saveNextStartCell(
        store.departmentId,
        layout.id,
        nextStartCell(items.value.length, layout.cells.length, Math.max(0, startCell.value - 1)),
      )
    }
    persistChoiceLabels()
    const after = store.onPrinted
    store.close()
    if (after) await after()
  } catch (e: unknown) {
    toast.error((e as Error).message || t('printJob.printError'))
  } finally {
    printing.value = false
  }
}

async function addToCart() {
  const layout = selectedLayout.value
  if (!layout || !canQueue.value || !canPrint.value) return
  const payloads = jobItems.value
    .map((item) => item.cart && { ...item.cart, label: item.label.replace(/\s+/g, ' ').trim() || item.cart.label })
    .filter((row): row is AddPrintCartItemRequest => !!row)
  if (!payloads.length) return
  queuing.value = true
  try {
    localStorage.setItem(printerStorageKey(store.departmentId), printerId.value)
    localStorage.setItem(layoutStorageKey(store.departmentId), layout.id)
    localStorage.setItem(fieldsStorageKey(store.departmentId, store.kind), fieldKeys.value.join(','))
    persistJobFields()
    persistChoiceLabels()
    const ok = await addToPrintCart(payloads)
    if (ok) store.close()
  } finally {
    queuing.value = false
  }
}

function goAddPrinter() {
  const to = addPrinterTo.value
  store.close()
  if (!to.params.departmentId) return
  void router.push(to)
}

watch(
  () => store.isOpen,
  (value) => {
    if (value) void load()
  },
)

watch([printerId, layoutId], () => {
  if (!loading.value && store.isOpen) startWithLayout()
})

watch([style, () => cellSize.value.w, () => cellSize.value.h], () => {
  if (!loading.value && store.isOpen) loadJobFields()
})

watch(fieldKeys, () => {
  if (selectedLayout.value && store.isOpen) jobFields.value = enabledFields(jobFields.value)
})

watch(selectedLayout, (layout) => {
  if (!layout) return
  if (startCell.value > layout.cells.length) startCell.value = 1
  if (store.isOpen && !loading.value) persistChoiceLabels()
})

watch(selectedPrinter, () => {
  if (store.isOpen && !loading.value) persistChoiceLabels()
})

watch(face, () => {
  if (store.isOpen && !loading.value) persistChoiceLabels()
}, { deep: true })
</script>

<style scoped>
.job-body {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(220px, 280px);
  gap: 20px;
  align-items: start;
}
.job-body--plain {
  grid-template-columns: 1fr;
}
.job-grid { display: flex; flex-direction: column; gap: 12px; }
.muted { margin: 0; color: #6b7280; font-size: 13px; }
.empty-printers {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
}
.setup-link {
  color: #15803d;
  font-size: 14px;
  font-weight: 700;
  text-decoration: underline;
  text-underline-offset: 3px;
}
.error { color: #b91c1c; }
.start-field { display: flex; flex-direction: column; gap: 4px; font-size: 12px; color: #4b5563; }
.start-field input {
  min-height: 32px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  padding: 4px 8px;
}
.paper-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
  gap: 8px;
  max-height: 300px;
  overflow: auto;
}
.field-picks { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
.field-picks__label { font-size: 13px; font-weight: 700; color: #334155; }
.size-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
.style-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(92px, 1fr));
  gap: 8px;
}
.style-card {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  border: 1px solid #d1d5db;
  background: #fff;
  border-radius: 10px;
  padding: 8px 6px;
  font-size: 12px;
  color: #334155;
  cursor: pointer;
}
.style-card.is-on {
  border-color: #16a34a;
  background: #ecfdf3;
  color: #166534;
  font-weight: 700;
}
.text-row { display: grid; grid-template-columns: 1fr 1fr auto; align-items: center; gap: 8px 14px; }
.warn { margin: 0; color: #b45309; font-size: 13px; }
@media (max-width: 720px) {
  .job-body { grid-template-columns: 1fr; }
}
</style>
