<template>
  <div class="print-settings-panel">
    <div v-if="useAccordions" class="header">
      <h1>{{ t('printSettings.title') }}</h1>
      <p class="description">{{ t('printSettings.description') }}</p>
    </div>

    <ELoadingState v-if="loading" variant="inline" :message="t('printSettings.loading')" />

    <p v-else-if="loadError" class="error">{{ loadError }}</p>

    <template v-else>
      <p v-if="showDevices && !catalog?.can_manage_presets" class="muted">{{ t('printSettings.noPermission') }}</p>

      <details v-if="showDevices && useAccordions" class="info-card print-accordion" :open="openAccordion === 'printers'">
        <summary class="print-accordion__summary" @click="onAccordionClick('printers', $event)">
          <span class="print-accordion__title">{{ t('printSettings.accordionPrinters') }}</span>
          <span class="print-accordion__chevron" aria-hidden="true">▾</span>
        </summary>
        <div class="print-accordion__body">
          <PrinterFavoritesBlock
            :catalog="catalog"
            :presets="presets"
            @add="openPresetDialog()"
            @edit="openPresetDialog"
            @remove="removePreset"
            @test="testPrint"
            @default="setDefault"
            @propose-model="proposeKind = 'model'"
            @propose-media="proposeKind = 'media'"
            @request-global="requestGlobal"
          />
        </div>
      </details>

      <section v-else-if="showDevices" class="card">
        <PrinterFavoritesBlock
          :catalog="catalog"
          :presets="presets"
          @add="openPresetDialog()"
          @edit="openPresetDialog"
          @remove="removePreset"
          @test="testPrint"
          @default="setDefault"
          @propose-model="proposeKind = 'model'"
          @propose-media="proposeKind = 'media'"
          @request-global="requestGlobal"
        />
      </section>

      <details
        v-if="showDevices && useAccordions && catalog?.can_manage_presets && departmentId"
        class="info-card print-accordion"
        :open="openAccordion === 'station'"
      >
        <summary class="print-accordion__summary" @click="onAccordionClick('station', $event)">
          <span class="print-accordion__title">{{ t('printSettings.accordionPrintStation') }}</span>
          <span class="print-accordion__chevron" aria-hidden="true">▾</span>
        </summary>
        <div class="print-accordion__body">
          <PrintStationBlock :department-id="departmentId" />
        </div>
      </details>

      <details v-if="showLayouts && useAccordions && departmentId" class="info-card print-accordion" :open="openAccordion === 'layouts'">
        <summary class="print-accordion__summary" @click="onAccordionClick('layouts', $event)">
          <span class="print-accordion__title">{{ t('printSettings.accordionLayouts') }}</span>
          <span class="print-accordion__chevron" aria-hidden="true">▾</span>
        </summary>
        <div class="print-accordion__body">
          <PrintLayoutEditor :department-id="departmentId" embedded @add-printer="openPresetDialog()" />
        </div>
      </details>
      <PrintLayoutEditor
        v-else-if="showLayouts && departmentId"
        :department-id="departmentId"
        @add-printer="openPresetDialog()"
      />
    </template>

    <EDialog v-model="presetDialogOpen" :title="presetEdit ? t('printSettings.editFavorite') : t('printSettings.addFavorite')" :max-width="680">
      <div class="dialog-grid">
        <template v-if="!presetEdit">
          <span id="printer-kind-label" class="step-label">{{ t('printSettings.kindQuestion') }}</span>
          <div class="kind-grid" role="group" aria-labelledby="printer-kind-label">
            <button
              v-for="kind in kindOptions"
              :key="kind.value"
              type="button"
              class="kind-card"
              :class="{ 'is-on': presetForm.kind === kind.value }"
              :aria-pressed="presetForm.kind === kind.value"
              @click="pickKind(kind.value)"
            >
              <PrintDeviceThumb class="kind-card__art" :family="kind.family" :label="kind.title" />
              <strong>{{ kind.title }}</strong>
              <span class="muted">{{ kind.hint }}</span>
            </button>
          </div>
        </template>
        <template v-if="presetForm.kind === 'label'">
          <template v-if="!presetEdit">
            <span class="step-label">{{ t('printSettings.connectedQuestion') }}</span>
            <div v-if="usbSupported" class="usb-row">
              <EButton variant="secondary" size="small" @click="detectUsb">{{ t('printSettings.usbSearch') }}</EButton>
              <span class="muted" role="status">{{ usbMessage || t('printSettings.usbHint') }}</span>
            </div>
            <p v-else class="muted">{{ t('printSettings.usbUnsupported') }}</p>
          </template>
          <ESelect
            v-model="presetForm.device_model_id"
            :label="t('printSettings.device')"
            :items="modelItems"
            hide-details
            @update:model-value="onModelChange"
          />
        </template>
        <template v-if="presetForm.kind">
          <ETextField v-model="presetForm.name" :label="t('printSettings.favoriteName')" hide-details />
          <ESelect
            v-if="presetForm.kind === 'office'"
            v-model="presetForm.media_id"
            :label="t('printSettings.labelSheet')"
            :items="sheetItems"
            :hint="t('printSettings.officePrinterHint')"
            persistent-hint
          />
          <template v-else-if="selectedModel">
            <span class="step-label">{{ t('printLayout.pickPaper') }}</span>
            <div class="media-grid">
              <PrintMediaCard
                v-for="item in mediaForModel"
                :key="item.id"
                :media="item"
                :cut-length-mm="item.is_continuous ? cutLengthFor(item) : null"
                :selected="presetForm.media_id === item.id"
                @select="pickMedia(item)"
              />
            </div>
            <ETextField
              v-if="selectedMedia?.is_continuous"
              v-model="presetForm.cut_length_mm"
              type="number"
              :label="t('printSettings.cutLength')"
              hide-details
            />
          </template>
          <ECheckbox
            v-model="presetForm.is_default"
            :label="t(presetForm.kind === 'office' ? 'printSettings.markDefaultOffice' : 'printSettings.markDefaultLabel')"
            hide-details
          />
        </template>
      </div>
      <template #actions>
        <EButton variant="text" @click="presetDialogOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="saving" :disabled="!canSavePreset" @click="savePreset">
          {{ t('common.save') }}
        </EButton>
      </template>
    </EDialog>

    <EDialog
      v-model="proposeOpen"
      :title="proposeKind === 'model' ? t('printSettings.proposeModel') : t('printSettings.proposeMedia')"
      :max-width="520"
    >
      <div class="dialog-grid">
        <ESelect v-model="proposeForm.family" :label="t('printSettings.family')" :items="familyItems" hide-details />
        <ETextField v-model="proposeForm.brand" :label="t('printSettings.brand')" hide-details />
        <ETextField v-if="proposeKind === 'model'" v-model="proposeForm.name" :label="t('printSettings.modelName')" hide-details />
        <template v-else>
          <ETextField v-model="proposeForm.sku" :label="t('printSettings.sku')" hide-details />
          <ETextField v-model="proposeForm.name" :label="t('printSettings.mediaName')" hide-details />
          <ETextField v-model="proposeForm.width_mm" type="number" :label="t('printSettings.widthMm')" hide-details />
          <ECheckbox v-model="proposeForm.is_continuous" :label="t('printSettings.continuous')" hide-details />
          <ETextField
            v-if="!proposeForm.is_continuous"
            v-model="proposeForm.height_mm"
            type="number"
            :label="t('printSettings.heightMm')"
            hide-details
          />
          <ETextField
            v-else
            v-model="proposeForm.default_cut_length_mm"
            type="number"
            :label="t('printSettings.cutLength')"
            hide-details
          />
        </template>
        <ECheckbox v-model="proposeForm.request_global" :label="t('printSettings.requestGlobalNow')" hide-details />
      </div>
      <template #actions>
        <EButton variant="text" @click="proposeKind = ''">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="saving" @click="submitPropose">
          {{ t('printSettings.submitPropose') }}
        </EButton>
      </template>
    </EDialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import EButton from '@/components/form/base/EButton.vue'
import ECheckbox from '@/components/form/base/ECheckbox.vue'
import EDialog from '@/components/form/base/EDialog.vue'
import ESelect from '@/components/form/base/ESelect.vue'
import ETextField from '@/components/form/base/ETextField.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import PrintLayoutEditor from '@/components/print/PrintLayoutEditor.vue'
import PrintDeviceThumb from '@/components/print/PrintDeviceThumb.vue'
import PrintMediaCard from '@/components/print/PrintMediaCard.vue'
import PrinterFavoritesBlock from '@/components/print/PrinterFavoritesBlock.vue'
import PrintStationBlock from '@/components/print/PrintStationBlock.vue'
import {
  createDepartmentPrintPreset,
  deleteDepartmentPrintPreset,
  getDepartmentPrintCatalog,
  getDepartmentPrintPresets,
  proposeDepartmentPrintMedia,
  proposeDepartmentPrintModel,
  requestDepartmentPrintMediaGlobal,
  requestDepartmentPrintModelGlobal,
  updateDepartmentPrintPreset,
  type DepartmentPrintCatalog,
  type DepartmentPrintPreset,
  type PrintDeviceModel,
  type PrintMedia,
} from '@/api/printCatalog'
import { defaultMediaForModel, mediaCompatibleWithModel } from '@/print/mediaCompatibility'
import { labelPrinterModels, printerKind, testPrintLayout, type PrinterKind } from '@/print/printerPreset'
import { buildLayoutPdf, printPdfBytes } from '@/print/renderPrintLayout'
import { modelFromUsbName, pickUsbPrinterName, webUsbSupported } from '@/print/usbPrinter'

const props = defineProps<{
  departmentId: string
  sections?: 'all' | 'devices' | 'layouts'
}>()

const emit = defineEmits<{ loaded: [needsPrinter: boolean] }>()

const { t } = useI18n()
const toast = useToast()
const route = useRoute()
const router = useRouter()

const loading = ref(false)
const saving = ref(false)
const loadError = ref('')
const catalog = ref<DepartmentPrintCatalog | null>(null)
const presets = ref<DepartmentPrintPreset[]>([])
const presetDialogOpen = ref(false)
const presetEdit = ref<DepartmentPrintPreset | null>(null)
const usbSupported = webUsbSupported()
const usbMessage = ref('')
const proposeKind = ref<'' | 'model' | 'media'>('')

const presetForm = reactive({
  name: '',
  kind: '' as PrinterKind | '',
  device_model_id: '',
  media_id: '',
  cut_length_mm: '55',
  is_default: false,
})

const proposeForm = reactive({
  family: 'brother_ql',
  brand: '',
  name: '',
  sku: '',
  width_mm: '38',
  height_mm: '29',
  is_continuous: true,
  default_cut_length_mm: '55',
  request_global: false,
})

const proposeOpen = computed({
  get: () => proposeKind.value !== '',
  set: (open: boolean) => {
    if (!open) proposeKind.value = ''
  },
})

const showDevices = computed(() => props.sections !== 'layouts')
const showLayouts = computed(() => props.sections !== 'devices')
const useAccordions = computed(() => showDevices.value && showLayouts.value)
const openAccordion = ref<'printers' | 'layouts' | 'station' | ''>('layouts')

function onAccordionClick(id: 'printers' | 'layouts' | 'station', event: MouseEvent) {
  event.preventDefault()
  openAccordion.value = openAccordion.value === id ? '' : id
}

const familyItems = computed(() =>
  (catalog.value?.families || []).map((item) => ({ title: item.label, value: item.id })),
)

const kindOptions = computed(() => [
  { value: 'label' as const, family: 'brother_ql', title: t('printSettings.kindLabel'), hint: t('printSettings.kindLabelHint') },
  { value: 'office' as const, family: 'office_a4', title: t('printSettings.kindOffice'), hint: t('printSettings.kindOfficeHint') },
])

const labelModels = computed(() => labelPrinterModels(catalog.value?.published_models || []))

const modelItems = computed(() =>
  labelModels.value.map((model) => ({ title: modelTitle(model), value: model.id })),
)

function modelTitle(model: PrintDeviceModel) {
  return `${model.brand} ${model.name}`
}

const selectedModel = computed(() =>
  (catalog.value?.published_models || []).find((model) => model.id === presetForm.device_model_id) || null,
)

const mediaForModel = computed(() => {
  const model = selectedModel.value
  if (!model) return []
  return (catalog.value?.published_media || []).filter((media) => mediaCompatibleWithModel(model, media))
})

const sheetItems = computed(() =>
  mediaForModel.value.map((item) => ({
    title: item.catalog_key === 'iso_a4' ? t('printSettings.noLabelSheet') : item.name,
    value: item.id,
  })),
)

const selectedMedia = computed(() =>
  (catalog.value?.published_media || []).find((media) => media.id === presetForm.media_id) || null,
)

const canSavePreset = computed(() =>
  Boolean(presetForm.name.trim() && presetForm.device_model_id && presetForm.media_id),
)

function pickMedia(item: PrintMedia) {
  if (item.is_continuous) presetForm.cut_length_mm = String(cutLengthFor(item))
  presetForm.media_id = item.id
}

function cutLengthFor(item: PrintMedia): number {
  if (item.id === presetForm.media_id) return Number(presetForm.cut_length_mm)
  return item.default_cut_length_mm || 55
}

function onModelChange() {
  presetForm.media_id = ''
  const model = selectedModel.value
  if (!model) return
  const preferred = defaultMediaForModel(model, catalog.value?.published_media || [])
  if (preferred) pickMedia(preferred)
  const otherNames = [...labelModels.value.map(modelTitle), '']
  if (presetForm.kind === 'label' && otherNames.includes(presetForm.name)) presetForm.name = modelTitle(model)
}

function pickKind(kind: PrinterKind) {
  presetForm.kind = kind
  presetForm.name = ''
  usbMessage.value = ''
  presetForm.is_default = !presets.value.some((item) => printerKind(item.device_model.family) === kind)
  const office = (catalog.value?.published_models || []).find((model) => printerKind(model.family) === 'office')
  presetForm.device_model_id = kind === 'office' ? office?.id || '' : ''
  onModelChange()
}

async function detectUsb() {
  usbMessage.value = ''
  try {
    const name = await pickUsbPrinterName()
    if (name === null) return
    const model = modelFromUsbName(name, labelModels.value)
    if (!model) {
      usbMessage.value = t('printSettings.usbUnknown', { name: name || '–' })
      return
    }
    presetForm.device_model_id = model.id
    onModelChange()
    usbMessage.value = t('printSettings.usbFound', { name: modelTitle(model) })
  } catch {
    usbMessage.value = t('printSettings.usbError')
  }
}

async function testPrint(preset: DepartmentPrintPreset) {
  try {
    printPdfBytes(await buildLayoutPdf({
      layout: testPrintLayout(preset),
      startIndex: 0,
      items: [{ label: t('printSettings.testLabel'), public_url: window.location.origin, public_code: 'TEST' }],
    }))
  } catch {
    toast.error(t('printJob.printError'))
  }
}

function openPresetDialog(preset?: DepartmentPrintPreset) {
  presetEdit.value = preset || null
  usbMessage.value = ''
  presetForm.name = preset?.name || ''
  presetForm.kind = preset ? printerKind(preset.device_model.family) : ''
  presetForm.device_model_id = preset?.device_model_id || ''
  presetForm.media_id = preset?.media_id || ''
  presetForm.cut_length_mm = String(preset?.cut_length_mm || preset?.media.default_cut_length_mm || 55)
  presetForm.is_default = preset?.is_default || false
  presetDialogOpen.value = true
}

async function load() {
  if (!props.departmentId) return
  loading.value = true
  loadError.value = ''
  try {
    const [nextCatalog, nextPresets] = await Promise.all([
      getDepartmentPrintCatalog(props.departmentId),
      getDepartmentPrintPresets(props.departmentId),
    ])
    catalog.value = nextCatalog
    presets.value = nextPresets
    emit('loaded', nextCatalog.can_manage_presets && nextPresets.length === 0)
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    loadError.value = err.response?.data?.error || t('printSettings.loadError')
  } finally {
    loading.value = false
    const addMedia = route.query.add === 'media' && catalog.value?.can_propose
    if (addMedia || (route.query.add === '1' && catalog.value?.can_manage_presets)) {
      openAccordion.value = 'printers'
      if (addMedia) {
        proposeForm.family = String(route.query.family || proposeForm.family)
        proposeKind.value = 'media'
      } else {
        openPresetDialog()
      }
      const nextQuery = { ...route.query }
      delete nextQuery.add
      delete nextQuery.family
      void router.replace({ query: nextQuery })
    }
  }
}

async function savePreset() {
  if (!props.departmentId || !canSavePreset.value) return
  saving.value = true
  try {
    const payload = {
      name: presetForm.name.trim(),
      device_model_id: presetForm.device_model_id,
      media_id: presetForm.media_id,
      cut_length_mm: selectedMedia.value?.is_continuous ? Number(presetForm.cut_length_mm) : null,
      is_default: presetForm.is_default,
    }
    if (presetEdit.value) {
      await updateDepartmentPrintPreset(props.departmentId, presetEdit.value.id, payload)
    } else {
      await createDepartmentPrintPreset(props.departmentId, payload)
    }
    presetDialogOpen.value = false
    toast.success(t('printSettings.saveSuccess'))
    await load()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printSettings.saveError'))
  } finally {
    saving.value = false
  }
}

async function setDefault(preset: DepartmentPrintPreset) {
  try {
    await updateDepartmentPrintPreset(props.departmentId, preset.id, { is_default: true })
    await load()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printSettings.saveError'))
  }
}

async function removePreset(preset: DepartmentPrintPreset) {
  try {
    await deleteDepartmentPrintPreset(props.departmentId, preset.id)
    toast.success(t('printSettings.deleted'))
    await load()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printSettings.saveError'))
  }
}

async function submitPropose() {
  if (!props.departmentId) return
  saving.value = true
  try {
    if (proposeKind.value === 'model') {
      await proposeDepartmentPrintModel(props.departmentId, {
        family: proposeForm.family,
        brand: proposeForm.brand.trim(),
        name: proposeForm.name.trim(),
        request_global: proposeForm.request_global,
      })
    } else {
      await proposeDepartmentPrintMedia(props.departmentId, {
        family: proposeForm.family,
        brand: proposeForm.brand.trim(),
        sku: proposeForm.sku.trim(),
        name: proposeForm.name.trim(),
        width_mm: Number(proposeForm.width_mm),
        height_mm: proposeForm.is_continuous ? null : Number(proposeForm.height_mm),
        is_continuous: proposeForm.is_continuous,
        default_cut_length_mm: proposeForm.is_continuous ? Number(proposeForm.default_cut_length_mm) : null,
        request_global: proposeForm.request_global,
      })
    }
    proposeKind.value = ''
    toast.success(
      proposeForm.request_global ? t('printSettings.proposeSuccessReview') : t('printSettings.proposeSuccess'),
    )
    await load()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printSettings.saveError'))
  } finally {
    saving.value = false
  }
}

async function requestGlobal(kind: 'model' | 'media', id: string) {
  if (!props.departmentId) return
  try {
    if (kind === 'model') await requestDepartmentPrintModelGlobal(props.departmentId, id)
    else await requestDepartmentPrintMediaGlobal(props.departmentId, id)
    toast.success(t('printSettings.requestGlobalSuccess'))
    await load()
  } catch (e: unknown) {
    const err = e as { response?: { data?: { error?: string } } }
    toast.error(err.response?.data?.error || t('printSettings.saveError'))
  }
}

watch(() => props.departmentId, () => { void load() })
onMounted(() => { void load() })
</script>

<style scoped>
.print-settings-panel { display: flex; flex-direction: column; gap: 16px; }
.header h1 { margin: 0; font-size: 24px; }
.description { margin: 4px 0 0; color: #6b7280; }
.muted { color: #6b7280; font-size: 14px; margin: 0 0 12px; }
.error { color: #b91c1c; }
.card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 16px;
}
.info-card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
}
.print-accordion { padding: 0; overflow: hidden; }
.print-accordion__summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 16px;
  cursor: pointer;
  list-style: none;
  user-select: none;
}
.print-accordion__summary::-webkit-details-marker { display: none; }
.print-accordion__title { font-size: 1rem; font-weight: 650; color: #0f172a; }
.print-accordion__chevron { flex-shrink: 0; color: #64748b; transition: transform 0.15s ease; }
.print-accordion[open] .print-accordion__chevron { transform: rotate(180deg); }
.print-accordion__body { padding: 0 16px 16px; border-top: 1px solid #e5e7eb; }
.media-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(132px, 1fr));
  gap: 8px;
  max-height: 340px;
  overflow: auto;
}
.step-label { font-size: 14px; font-weight: 600; color: #334155; }
.kind-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px; }
.kind-card {
  display: flex;
  flex-direction: column;
  gap: 4px;
  text-align: left;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  padding: 12px;
  background: #fff;
  cursor: pointer;
}
.kind-card.is-on { border-color: #16a34a; background: #ecfdf3; }
.kind-card .muted, .usb-row .muted { margin: 0; }
.kind-card__art { width: 72px; }
.usb-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.dialog-grid { display: flex; flex-direction: column; gap: 12px; padding: 4px 0 8px; }
</style>
