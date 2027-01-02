<template>
  <EDialog v-model="open" :title="t('printJob.title')" :max-width="880" :retain-focus="false">
    <ELoadingState v-if="loading" variant="inline" :message="t('printJob.loading')" />
    <p v-else-if="loadError" class="error">{{ loadError }}</p>
    <div v-else class="job-body" :class="{ 'job-body--plain': !hasPrinters }">
      <div class="job-grid">
        <p v-if="items.length" class="muted">{{ t('printJob.itemCount', expandPlan(plans, LABEL_MARKINGS).length) }}</p>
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
          <template v-if="canMark">
            <span id="print-marking-label" class="field-picks__label">{{ t('printJob.markingTitle') }}</span>
            <div class="marking-grid" role="group" aria-labelledby="print-marking-label">
              <button
                v-for="item in markingItems"
                :key="item"
                type="button"
                class="style-card"
                :class="{ 'is-on': markingName === item }"
                :aria-pressed="markingName === item"
                :disabled="item !== 'qr' && !canBarcode"
                @click="pickMarking(item)"
              >
                {{ t(`printJob.marking.${item}`) }}
              </button>
            </div>
            <p v-if="!canBarcode" class="muted">{{ t('printJob.barcodeNoPaper', { mm: MIN_BARCODE_LABEL_MM }) }}</p>
            <template v-else>
              <component :is="items.length > 1 ? 'details' : 'div'">
                <summary v-if="items.length > 1" class="muted">{{ t('printJob.perObject') }}</summary>
                <div class="plan-list">
                  <div v-for="(plan, index) in plans" :key="index" class="plan-row">
                    <span v-if="items.length > 1" class="plan-row__name">{{ jobItems[index]?.label }}</span>
                    <label v-for="marking in LABEL_MARKINGS" :key="marking" class="start-field">
                      <span>{{ t(`printJob.copies.${marking}`) }}</span>
                      <input :value="plan[marking]" type="number" min="0" :max="MAX_LABEL_COPIES" @change="onCopiesInput(index, marking, $event)" />
                    </label>
                  </div>
                </div>
              </component>
              <p v-if="steps.includes('barcode')" class="muted">{{ t('printJob.barcodeHint') }}</p>
              <p v-if="canQueue && steps.includes('barcode')" class="muted">{{ t('printJob.markingCartHint') }}</p>
              <template v-if="steps.length > 1">
                <ECheckbox :model-value="oneSize" hide-details :label="t('printJob.oneSize')" @update:model-value="setOneSize($event === true)" />
                <div class="marking-grid" role="group" :aria-label="t('printJob.stepsAria')">
                  <button
                    v-for="(marking, index) in steps"
                    :key="marking"
                    type="button"
                    class="style-card"
                    :class="{ 'is-on': step === marking }"
                    :aria-pressed="step === marking"
                    @click="goStep(marking)"
                  >
                    {{ stepText(marking, index) }}
                  </button>
                </div>
                <p v-if="!oneSize" class="warn" role="status">{{ rollHint }}</p>
              </template>
            </template>
          </template>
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
                :disabled="needsBarcodePaper && !carriesBarcode(item)"
                @select="layoutId = item.id"
              />
            </div>
            <p v-if="needsBarcodePaper && papers.some((item) => !carriesBarcode(item))" class="muted">{{ t('printJob.barcodeTooNarrow', { mm: MIN_BARCODE_LABEL_MM }) }}</p>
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
            <span v-if="step === 'qr'" id="print-style-label" class="field-picks__label">{{ t('printJob.styleTitle') }}</span>
            <div v-if="step === 'qr'" class="style-grid" role="group" aria-labelledby="print-style-label">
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
          <div v-if="isLabelDesign" class="text-row">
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
              v-for="id in shownFields"
              :key="id"
              :model-value="fieldKeys.includes(id)"
              hide-details
              :label="t(`printLayout.field.${id}`)"
              @update:model-value="onFieldToggle(id, $event)"
            />
          </div>
          <p class="muted">{{ t('printJob.fieldsHint') }}</p>
          <div v-if="isLabelDesign" class="size-row">
            <EButton variant="secondary" size="small" :disabled="!jobFields.length" @click="scaleSelected(0.85)">
              {{ t('printJob.fieldSmaller') }}
            </EButton>
            <EButton variant="secondary" size="small" :disabled="!jobFields.length" @click="scaleSelected(1.15)">
              {{ t('printJob.fieldBigger') }}
            </EButton>
          </div>
          <p v-if="isLabelDesign" class="muted">{{ t('printJob.arrangeHint') }}</p>
          <p v-else class="muted">{{ t('printJob.arrangeBadgeHint') }}</p>
          <p v-if="jobLabels.length > 1 && selectedLayout && selectedLayout.cells.length > 1" class="muted">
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
        :items="jobLabels"
        :sample-index="sampleIndex"
        :paper-title="paperLabel"
        :start-cell="startCell"
        :enabled-fields="fieldKeys"
        :face="jobFace"
        :fields="jobFields"
        :editable="isLabelDesign"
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
        v-if="!loading && hasPrinters"
        variant="primary"
        :loading="printing"
        :disabled="!canPrint || queuing"
        @click="runPrint"
      >
        {{ printText }}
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
import { defaultFieldsFor, executePrintJob, type PrintJobItem, type PrintJobLabel } from '@/print/printJob'
import { MIN_BARCODE_LABEL_MM, barcodeDpi, barcodeFieldFits, barcodeFields, barcodeFits, barcodeTextStyle } from '@/print/barcode'
import { LABEL_MARKINGS, LABEL_PLANS, MAX_LABEL_COPIES, expandPlan, planName, type LabelMarking, type LabelPlan, type LabelPlanName } from '@/print/labelPlan'
import { isOwnPublicCode } from '@/utils/publicCodeFormat'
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
  loadLabelPlan,
  loadLabelStyle,
  loadNextStartCell,
  loadPrintFace,
  loadJobFieldBoxes,
  printerStorageKey,
  saveLabelPlan,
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

const store = usePrintJobStore()
const printCartStore = usePrintCartStore()
const { addItems: addToPrintCart } = usePrintCart()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()

const loading = ref(false)
const printing = ref(false)
const queuing = ref(false)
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
/** Anzahl QR- und Barcode-Etiketten je Eintrag. */
const plans = ref<LabelPlan[]>([])
/** Der Drucker hat nur eine Rolle: jede Kennzeichnung ist ein eigener Druckschritt, ausser alles kommt auf dasselbe Papier. */
const step = ref<LabelMarking>('qr')
const oneSize = ref(false)
const printedSteps = ref<LabelMarking[]>([])
type PaperChoice = { layoutId: string; cutLength: number }
const sizes = ref<Record<LabelMarking, PaperChoice>>({ qr: { layoutId: '', cutLength: 55 }, barcode: { layoutId: '', cutLength: 55 } })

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
const paperCell = computed(() => {
  const cell = selectedLayout.value?.cells[0]
  return { w: cell?.w || 50, h: cell?.h || 30 }
})
const cellSize = computed(() => sizeFor(step.value))
const steps = computed(() => LABEL_MARKINGS.filter((marking) => plans.value.some((plan) => plan[marking] > 0)))
/** Was der nächste Druck enthält. */
const printMarkings = computed(() => (oneSize.value ? steps.value : [step.value]))
const needsBarcodePaper = computed(() => printMarkings.value.includes('barcode'))
const canMark = computed(() => store.kind !== 'user_card' && items.value.length > 0 && items.value.every((item) => isOwnPublicCode(item.public_code || '')))
const canBarcode = computed(() => canMark.value && layoutsForPrinter.value.some(carriesBarcode))
const markingName = computed(() => planName(plans.value))
const markingItems = computed<LabelPlanName[]>(() => (
  markingName.value === 'set' || items.value.some((item) => item.entity === 'crate') ? ['qr', 'barcode', 'set'] : ['qr', 'barcode']
))
const rollHint = computed(() => {
  const [qr, barcode] = [sizes.value.qr, sizes.value.barcode].map((size) => layoutsForPrinter.value.find((item) => item.id === size.layoutId)?.media_id)
  return t(qr === barcode ? 'printJob.sameRoll' : 'printJob.changeRoll')
})
const printText = computed(() => (steps.value.length > 1 && !oneSize.value
  ? t('printJob.printStep', { step: steps.value.indexOf(step.value) + 1 })
  : t('common.print')))
const isLabelDesign = computed(() => step.value === 'barcode' || face.value.design === 'label')
const shownFields = computed(() => (step.value === 'barcode' ? availableFields.value.filter((id) => id !== 'qr') : availableFields.value))
/** Anordnung des Stils auf dieser Etikette, bevor jemand Felder verschiebt. */
const baseFields = computed(() => baseFieldsFor(step.value))
const boxesId = computed(() => boxesIdFor(step.value))
function boxesIdFor(marking: LabelMarking) {
  const id = selectedLayout.value?.id || ''
  const { w, h } = sizeFor(marking)
  if (marking === 'barcode') return `${id}:barcode:${w}x${h}`
  return style.value === 'standard' ? id : `${id}:${style.value}:${w}x${h}`
}
const suggested = computed(() => {
  const first = items.value[0]?.entity
  const same = items.value.every((item) => item.entity === first)
  return suggestedStyle(same ? first : undefined, paperCell.value.w, paperCell.value.h)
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
  if (!isLabelDesign.value || !selectedLayout.value) return []
  const { w, h } = cellSize.value
  if (step.value === 'barcode') return barcodeReady('barcode') ? [] : [t('printJob.barcodeTooSmall')]
  const qr = jobFields.value.find((item) => item.type === 'qr')
  const qrMm = qr ? Math.round(Math.min((qr.w * w) / 100, (qr.h * h) / 100)) : MIN_QR_MM
  return [
    styleTooSmall(style.value, w, h) && t('printJob.styleTooSmall', { style: t(`printJob.style.${style.value}`) }),
    qrMm < MIN_QR_MM && t('printJob.qrTooSmall', { mm: qrMm, min: MIN_QR_MM }),
  ].filter((hint): hint is string => !!hint)
})
const jobFace = computed<PrintFace>(() => faceFor(step.value))
const jobItems = computed<PrintJobItem[]>(() =>
  items.value.map((item, index) => ({ ...item, label: texts.value[index] ?? item.label, extra: extraLine.value })),
)
/** Ein Eintrag je Etikett dieses Drucks. */
const labelRows = computed(() => expandPlan(plans.value, printMarkings.value))
const jobLabels = computed(() => labelRows.value.flatMap(({ index }) => jobItems.value[index] ?? []))
const sampleIndex = computed(() => Math.max(0, labelRows.value.findIndex(({ index, marking }) => index === textIndex.value && marking === step.value)))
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
  () => !!selectedLayout.value && jobLabels.value.length > 0 && !printing.value && !queuing.value && fieldKeys.value.length > 0
    && printMarkings.value.every(barcodeReady),
)
const canQueue = computed(
  () => items.value.length > 0 && items.value.every((item) => !!item.cart),
)
const continueHint = computed(() => {
  const layout = selectedLayout.value
  if (!layout || layout.cells.length <= 1) return ''
  const start = Math.max(1, startCell.value)
  if (start <= 1) return ''
  const next = nextStartCell(jobLabels.value.length, layout.cells.length, start - 1)
  return t('printJob.continueHint', { start, next, total: layout.cells.length })
})

/** Ein Barcode darf auch quer auf hochkantes Papier; ein Endlosband wird dafür lang genug geschnitten. */
function carriesBarcode(layout: PrintLayout): boolean {
  const cell = layout.cells[0]
  if (!cell || layout.sheet.shape === 'round') return false
  return layout.media.is_continuous ? barcodeFits(MIN_BARCODE_LABEL_MM, cell.w) || barcodeFits(cell.w, MIN_BARCODE_LABEL_MM) : barcodeFits(cell.w, cell.h) || barcodeFits(cell.h, cell.w)
}

function turned(marking: LabelMarking): boolean {
  const { w, h } = paperCell.value
  return marking === 'barcode' && !barcodeFits(w, h) && barcodeFits(h, w)
}

function sizeFor(marking: LabelMarking) {
  const { w, h } = paperCell.value
  return turned(marking) ? { w: h, h: w } : { w, h }
}

function baseFieldsFor(marking: LabelMarking): PrintLayoutField[] {
  const { w, h } = sizeFor(marking)
  return marking === 'barcode' ? barcodeFields(w, h) : fieldsOf(style.value)
}

function textStyleFor(marking: LabelMarking): PrintTextStyle {
  const { w, h } = sizeFor(marking)
  return marking === 'barcode' ? barcodeTextStyle() : defaultTextStyle(style.value, w, h)
}

/** Anordnung für einen Druckschritt; was gerade bearbeitet wird, steht in `jobFields` und `textStyle`. */
function fieldsFor(marking: LabelMarking): PrintLayoutField[] {
  if (marking === step.value) return jobFields.value
  return cloneLayoutFields(enabledFields(loadJobFieldBoxes(store.departmentId, boxesIdFor(marking)) || [], marking))
}

function faceFor(marking: LabelMarking): PrintFace {
  return {
    ...face.value,
    design: marking === 'barcode' ? 'label' : face.value.design,
    turned: turned(marking),
    text: { ...(marking === step.value ? textStyle : textStyleFor(marking)), shorten: marking === 'qr' && style.value === 'small' },
  }
}

function barcodeReady(marking: LabelMarking): boolean {
  if (marking === 'qr') return true
  const { w, h } = sizeFor(marking)
  const field = fieldsFor(marking).find((item) => item.type === 'barcode')
  return barcodeFits(w, h) && !!field && barcodeFieldFits(field, w, h)
}

function stepText(marking: LabelMarking, index: number): string {
  const count = expandPlan(plans.value, [marking]).length
  const text = t(`printJob.stepLabels.${marking}`, count)
  return oneSize.value ? text : t('printJob.step', { step: index + 1, text })
}

function paperExtra(item: PrintLayout) {
  if (!isLabelPrinter.value) return t('printJob.perSheet', item.cells.length)
  return t(item.media.is_continuous ? 'printJob.tapeEndless' : 'printJob.tapeDieCut')
}

function fieldsOf(value: LabelStyle): PrintLayoutField[] {
  const layout = selectedLayout.value
  if (!layout) return []
  if (value === 'standard') return layout.fields
  return styleFields(value, paperCell.value.w, paperCell.value.h, layout.sheet.shape === 'round')
}

/** Felder, die wirklich gedruckt werden: wieder eingeschaltete kommen an ihren Platz zurück. */
function enabledFields(current: PrintLayoutField[], marking = step.value): PrintLayoutField[] {
  const layout = selectedLayout.value
  if (!layout) return []
  const base = marking === step.value ? baseFields.value : baseFieldsFor(marking)
  const all = [...current, ...base.filter((field) => !current.some((item) => item.id === field.id))]
  const keys: string[] = layoutKeysFromContent(fieldKeys.value)
  if (marking === 'barcode') return all.filter((item) => item.type === 'barcode' || keys.includes(item.id))
  // Stile und Kleinstetiketten lassen bewusst Felder weg, eigene Designs werden ergänzt.
  if (style.value !== 'standard' || Math.min(paperCell.value.w, paperCell.value.h) < QR_ONLY_BELOW_MM) {
    const on = all.filter((item) => keys.includes(item.id))
    return on.length ? on : all.slice(0, 1)
  }
  return layoutWithEnabledFields({ ...layout, fields: all }, layoutKeysFromContent(fieldKeys.value)).fields
}

function pickPrinter(id: unknown) {
  printerId.value = String(id || '')
  choosePapers(layoutsForPrinter.value[0]?.id || '')
}

/** Länge des Bands: für Barcodes mindestens so lang, dass er quer Platz hat. */
function lengthFor(layout: PrintLayout, barcode: boolean): number {
  const printer = selectedPrinter.value
  const own = printer ? cutLengthFor(printer, layout.media) : 55
  const width = layout.media.width_mm
  return barcode && layout.media.is_continuous && !barcodeFits(width, own) && !barcodeFits(own, width) ? 76 : own
}

/** Vorschlag je Kennzeichnung: genau die empfohlene Grösse, sonst das Papier des Druckers, sonst das ähnlichste. */
function paperFor(marking: LabelMarking, fallbackId: string): PaperChoice {
  const barcode = marking === 'barcode'
  const usable = layoutsForPrinter.value.filter((item) => !barcode || carriesBarcode(item))
  const size = barcode ? [76, 25] : steps.value.length > 1 ? [100, 50] : null
  const distance = (item: PrintLayout) => {
    const sides = [item.media.width_mm, item.media.is_continuous ? 76 : item.media.height_mm ?? 0].sort((a, b) => b - a)
    return Math.abs(sides[0]! - size![0]!) + Math.abs(sides[1]! - size![1]!)
  }
  const layout = (size && usable.find((item) => !item.media.is_continuous && distance(item) === 0))
    || usable.find((item) => item.id === fallbackId)
    || (size && [...usable].sort((a, b) => distance(a) - distance(b))[0])
  return { layoutId: layout?.id || fallbackId, cutLength: layout ? lengthFor(layout, barcode) : 55 }
}

function choosePapers(fallbackId: string) {
  // Dieser Drucker hat kein Papier für Barcodes: dann QR wie bisher.
  if (!canBarcode.value) plans.value = plans.value.map((plan) => ({ qr: Math.max(1, plan.qr), barcode: 0 }))
  printedSteps.value = []
  sizes.value = { qr: paperFor('qr', fallbackId), barcode: paperFor('barcode', fallbackId) }
  oneSize.value = steps.value.length > 1 && sizes.value.qr.layoutId === sizes.value.barcode.layoutId && sizes.value.qr.cutLength === sizes.value.barcode.cutLength
  step.value = steps.value[0] || 'qr'
  layoutId.value = sizes.value[step.value].layoutId
  startWithLayout()
}

function rememberPaper() {
  const choice = { layoutId: layoutId.value, cutLength: cutLength.value }
  for (const marking of oneSize.value ? LABEL_MARKINGS : [step.value]) sizes.value[marking] = choice
}

function goStep(marking: LabelMarking) {
  if (marking === step.value) return
  persistJobFields()
  step.value = marking
  layoutId.value = sizes.value[marking].layoutId
  startWithLayout()
}

function pickMarking(name: LabelPlanName) {
  plans.value = items.value.map(() => ({ ...LABEL_PLANS[name] }))
  choosePapers(defaultLayoutId())
}

function onCopiesInput(index: number, marking: LabelMarking, event: Event) {
  const input = event.target as HTMLInputElement
  const plan = plans.value[index]
  if (!plan) return
  const copies = Math.min(MAX_LABEL_COPIES, Math.max(0, Math.round(Number(input.value)) || 0))
  const next = { ...plan, [marking]: copies }
  // Mindestens ein Etikett je Auftrag, sonst gäbe es nichts zu drucken.
  if (plans.value.some((other, i) => (i === index ? next : other).qr + (i === index ? next : other).barcode > 0)) {
    const before = steps.value.length
    plans.value = plans.value.map((other, i) => (i === index ? next : other))
    if (steps.value.length !== before) choosePapers(defaultLayoutId())
  }
  input.value = String(plans.value[index]?.[marking] ?? 0)
}

function setOneSize(on: boolean) {
  oneSize.value = on
  printedSteps.value = []
  if (!on) return
  const current = pickedLayout.value
  const choice = current && carriesBarcode(current)
    ? { layoutId: current.id, cutLength: lengthFor(current, true) }
    : sizes.value.barcode
  persistJobFields()
  sizes.value = { qr: choice, barcode: choice }
  layoutId.value = choice.layoutId
  startWithLayout()
}

function onCutLengthInput(event: Event) {
  const input = event.target as HTMLInputElement
  cutLength.value = clampCutLength(Number(input.value))
  input.value = String(cutLength.value)
  rememberPaper()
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
  Object.assign(textStyle, textStyleFor(step.value))
  if (!jobFields.value.some((item) => item.id === selectedFieldId.value)) {
    selectedFieldId.value = jobFields.value[0]?.id || ''
  }
}

function startWithLayout() {
  const printer = selectedPrinter.value
  const picked = pickedLayout.value
  if (!printer || !picked) return
  const known = sizes.value[step.value]
  cutLength.value = known.layoutId === picked.id ? known.cutLength : lengthFor(picked, needsBarcodePaper.value)
  rememberPaper()
  style.value = initialStyle(picked)
  applyStartCellForLayout(picked)
  loadJobFields()
}

function persistJobFields() {
  const moved = !sameFields(jobFields.value, enabledFields([]))
  saveJobFieldBoxes(store.departmentId, boxesId.value, moved ? jobFields.value : [])
}

function scaleSelected(factor: number) {
  if (!isLabelDesign.value || !jobFields.value.length) return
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

function defaultLayoutId(): string {
  const printer = selectedPrinter.value
  const storedLayout = localStorage.getItem(layoutStorageKey(store.departmentId)) || ''
  // Das Papier des Druckers geht vor; ohne festen Bogen gilt das zuletzt benutzte.
  const anyPaper = printer?.media.catalog_key === 'iso_a4'
  const match = layoutsForPrinter.value.find(
    (item) => item.id === storedLayout && (anyPaper || item.media_id === printer?.media_id),
  )
  return match?.id || layoutsForPrinter.value[0]?.id || ''
}

function applyStoredChoices() {
  const dept = store.departmentId
  const storedPrinter = localStorage.getItem(printerStorageKey(dept)) || ''
  const defaultPrinter =
    presets.value.find((item) => item.id === storedPrinter)
    || defaultLabelPrinter(presets.value)
  printerId.value = defaultPrinter?.id || ''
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
  plans.value = items.value.map((item) => (canMark.value ? loadLabelPlan(dept, item.entity) : { ...LABEL_PLANS.qr }))
  choosePapers(defaultLayoutId())
  persistChoiceLabels()
}

async function load() {
  if (!store.departmentId) return
  loading.value = true
  loadError.value = ''
  try {
    const [nextPresets, nextLayouts, catalog] = await Promise.all([
      getDepartmentPrintPresets(store.departmentId),
      listDepartmentPrintLayouts(store.departmentId),
      getDepartmentPrintCatalog(store.departmentId),
    ])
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

/** Gemerkt wird nur, was für alle Einträge derselben Art gilt, nicht die Ausnahme für einen einzelnen. */
function savePlans() {
  if (!canBarcode.value) return
  items.value.forEach((item, index) => {
    const plan = plans.value[index]
    const same = plans.value.every((other, i) => items.value[i]?.entity !== item.entity || (other.qr === plan?.qr && other.barcode === plan?.barcode))
    if (plan && same) saveLabelPlan(store.departmentId, item.entity, plan)
  })
}

async function runPrint() {
  const layout = selectedLayout.value
  if (!layout || !canPrint.value) return
  printing.value = true
  try {
    const dpi = barcodeDpi(selectedPrinter.value?.device_model.family || '')
    const labels: PrintJobLabel[] = labelRows.value.map(({ index, marking }) => ({
      ...jobItems.value[index]!,
      fields: fieldsFor(marking),
      face: faceFor(marking),
      dpi: marking === 'barcode' ? dpi : undefined,
    }))
    await executePrintJob({
      departmentId: store.departmentId,
      layout,
      items: labels,
      enabledFields: fieldKeys.value,
      startIndex: Math.max(0, startCell.value - 1),
      face: jobFace.value,
      fields: jobFields.value,
    })
    toast.success(t('printJob.printOk'))
    localStorage.setItem(printerStorageKey(store.departmentId), printerId.value)
    // Beim zweiten Schritt eines Sets bleibt das Papier des ersten gemerkt.
    if (printMarkings.value[0] === steps.value[0]) localStorage.setItem(layoutStorageKey(store.departmentId), layout.id)
    localStorage.setItem(fieldsStorageKey(store.departmentId, store.kind), fieldKeys.value.join(','))
    persistJobFields()
    savePlans()
    if (layout.cells.length > 1) {
      saveNextStartCell(
        store.departmentId,
        layout.id,
        nextStartCell(labels.length, layout.cells.length, Math.max(0, startCell.value - 1)),
      )
    }
    persistChoiceLabels()
    printedSteps.value = [...new Set([...printedSteps.value, ...printMarkings.value])]
    const nextStep = steps.value.find((marking) => !printedSteps.value.includes(marking))
    if (nextStep) {
      goStep(nextStep)
      return
    }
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

watch([style, step, () => cellSize.value.w, () => cellSize.value.h], () => {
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
.marking-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 8px; }
.plan-list { display: grid; gap: 8px; max-height: 220px; overflow: auto; }
.plan-row { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 12px; }
.plan-row__name { grid-column: 1 / -1; font-size: 13px; font-weight: 600; overflow-wrap: anywhere; }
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
.style-card:disabled { opacity: 0.5; cursor: not-allowed; }
.text-row { display: grid; grid-template-columns: 1fr 1fr auto; align-items: center; gap: 8px 14px; }
.warn { margin: 0; color: #b45309; font-size: 13px; }
@media (max-width: 720px) {
  .job-body { grid-template-columns: 1fr; }
}
</style>
