<template>
  <EDialog v-model="open" :title="t('components.assignLabel.title')" :max-width="520" :retain-focus="false">
    <p>{{ t('components.assignLabel.intro', { code: formatForPrint(code) }) }}</p>
    <GlobalSearchInput
      v-model="query"
      mode="inline"
      pick-on-select
      teleport-dropdown
      :department-id="departmentId"
      default-type="material"
      :placeholder="t('components.assignLabel.search')"
      @select="selectMaterial"
    />
    <ELoadingState v-if="loading" />
    <template v-else-if="material">
      <h3 class="assign-label__material">{{ material.name }}</h3>
      <p v-if="material.is_food">{{ t('components.labelScan.food') }}</p>
      <template v-else>
        <EButton variant="secondary" block @click="newBatch">
          {{ t(material.tracking_type === 'serialized' ? 'components.assignLabel.newUnit' : 'components.assignLabel.newBatch') }}
        </EButton>
        <ul v-if="batches.length" class="assign-label__batches">
          <li v-for="batch in batches" :key="batch.id">
            <EButton variant="text" block :disabled="saving" @click="assign(batch)">{{ batchLabel(batch) }}</EButton>
          </li>
        </ul>
      </template>
    </template>
    <BatchModal
      v-if="batchOpen && material"
      :material-id="material.id"
      :department-id="departmentId"
      :tracking-type="material.tracking_type ?? null"
      :is-serialized="material.tracking_type === 'serialized'"
      :material-name="material.name"
      :existing-batches="batches"
      :pack-unit="material.pack_unit"
      :pack-size="material.pack_size"
      :packaging-unit="material.packaging_unit"
      :size-length-cm="material.size_length"
      :reference-purchase-unit-chf="material.reference_purchase_unit_chf"
      :initial-label-code="code"
      @close="batchOpen = false"
      @saved="onBatchSaved"
    />
    <template #actions>
      <EButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { defineAsyncComponent, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { getMaterial, getMaterialBatches, type Material, type MaterialBatch } from '@/api/materials'
import { assignLabelToBatch } from '@/api/publicCodeBlocks'
import GlobalSearchInput from '@/components/common/GlobalSearchInput.vue'
import EButton from '@/components/form/base/EButton.vue'
import EDialog from '@/components/form/base/EDialog.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { useConfirm } from '@/composables/useConfirm'
import type { SearchSuggestion } from '@/composables/useSearchNavigation'
import { useToast } from '@/composables/useToast'
import { apiErrorMessage } from '@/utils/apiErrorMessage'
import { isDevicesHost } from '@/utils/devicesHost'
import { formatForPrint } from '@/utils/publicCodeFormat'

/** Gescanntes, freies Etikett einer bestehenden Charge geben oder damit eine neue Charge anlegen. */
const BatchModal = defineAsyncComponent(() => import('@/components/material/BatchModal.vue'))
const props = defineProps<{ departmentId: string; code: string }>()
const emit = defineEmits<{ done: [] }>()
const open = defineModel<boolean>({ required: true })

const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const { confirm } = useConfirm()
const query = ref('')
const loading = ref(false)
const saving = ref(false)
const batchOpen = ref(false)
const material = ref<Material | null>(null)
const batches = ref<MaterialBatch[]>([])

watch(open, () => {
  query.value = ''
  material.value = null
})

async function selectMaterial(suggestion: SearchSuggestion): Promise<void> {
  loading.value = true
  try {
    const [item, rows] = await Promise.all([getMaterial(suggestion.id), getMaterialBatches(suggestion.id)])
    material.value = item
    // Serialisiertes Material: Codes gibt es nur pro Seriennummer.
    batches.value = rows.filter((b) => b.qty > 0 && (item.tracking_type !== 'serialized' || b.serial_number))
  } catch (e) {
    toast.error(apiErrorMessage(e, t('components.assignLabel.error')))
  } finally {
    loading.value = false
  }
}

function batchLabel(batch: MaterialBatch): string {
  return [batch.serial_number, batch.label, t('components.assignLabel.batch', { qty: batch.qty, date: batch.acquired_on })].filter(Boolean).join(' · ')
}

function finish(query: Record<string, string>): void {
  const path = `/${props.departmentId}/dep/materials/${material.value?.id}`
  open.value = false
  emit('done')
  // Lager-Geräte haben keine Materialseiten: dort bleibt die Person beim Scannen.
  if (!isDevicesHost()) void router.push({ path, query })
}

function newBatch(): void {
  if (isDevicesHost()) {
    batchOpen.value = true
    return
  }
  finish({ new_batch_label: props.code })
}

function onBatchSaved(): void {
  batchOpen.value = false
  toast.success(t('components.assignLabel.success'))
  finish({})
}

async function assign(batch: MaterialBatch): Promise<void> {
  if (batch.public_code) {
    const ok = await confirm({
      title: t('components.assignLabel.replaceTitle'),
      message: t('components.assignLabel.replaceText'),
      confirmText: t('components.assignLabel.replaceOk'),
    })
    if (!ok) return
  }
  saving.value = true
  try {
    await assignLabelToBatch(props.departmentId, { code: props.code, batch_id: batch.id, replace_existing: !!batch.public_code })
    toast.success(t('components.assignLabel.success'))
    finish({ batch: batch.id })
  } catch (e) {
    toast.error(apiErrorMessage(e, t('components.assignLabel.error')))
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.assign-label__material {
  margin: 16px 0 8px;
}

.assign-label__batches {
  list-style: none;
  margin: 8px 0 0;
  padding: 0;
}
</style>
