<template>
  <EDialog v-model="open" :title="t('tasksInventory.createTitle')" :max-width="560" :retain-focus="false" scrollable>
    <div class="inventory-create">
      <ETextField v-model="title" :label="t('tasksInventory.createTitleLabel')" hide-details="auto" data-testid="inventory-title" />
      <ESelect v-model="scopeType" :label="t('tasksInventory.scopeLabel')" :items="scopeItems" hide-details="auto" />
      <EAutocomplete
        v-if="scopeType !== 'all'"
        v-model="ids"
        :label="t(`tasksInventory.scopePick.${scopeType}`)"
        :items="options"
        :loading="loadingOptions"
        multiple
        chips
        closable-chips
        clearable
        hide-details="auto"
      />
      <p class="inventory-create__preview" aria-live="polite">
        <template v-if="preview">
          {{ t('tasksInventory.preview', { materials: preview.materials, places: preview.places, positions: preview.positions }) }}
          <template v-if="preview.unplaced"> {{ t('tasksInventory.previewUnplaced', { count: preview.unplaced }) }}</template>
        </template>
        <template v-else-if="scopeReady">{{ t('tasksInventory.previewLoading') }}</template>
        <template v-else>{{ t('tasksInventory.previewPick') }}</template>
      </p>
      <p v-if="error" class="inventory-create__error" role="alert">{{ error }}</p>
    </div>
    <template #actions>
      <EButton variant="secondary" size="small" :disabled="saving" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton variant="primary" size="small" :loading="saving" :disabled="!title.trim() || !preview?.positions" @click="create">
        {{ t('tasksInventory.createStart') }}
      </EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getCategories } from '@/api/categories'
import {
  createInventoryTask,
  getInventoryPlaces,
  previewInventory,
  type InventoryPreview,
  type InventoryScope,
  type InventoryScopeType,
  type InventoryTaskDetail,
} from '@/api/inventoryTasks'
import { getMaterials } from '@/api/materials'
import { EAutocomplete, EButton, EDialog, ESelect, ETextField } from '@/components/form/base'
import { apiErrorMessage } from '@/utils/apiErrorMessage'

const props = defineProps<{ departmentId: string }>()
const emit = defineEmits<{ created: [task: InventoryTaskDetail] }>()
const open = defineModel<boolean>({ required: true })

const { t } = useI18n()

const title = ref('')
const scopeType = ref<InventoryScopeType>('all')
const ids = ref<string[]>([])
const options = ref<{ title: string; value: string }[]>([])
const loadingOptions = ref(false)
const preview = ref<InventoryPreview | null>(null)
const error = ref('')
const saving = ref(false)

const scopeItems = computed(() =>
  (['all', 'places', 'categories', 'items'] as const).map((value) => ({ value, title: t(`tasksInventory.scope.${value}`) })),
)
const scope = computed<InventoryScope>(() => ({ type: scopeType.value, ids: scopeType.value === 'all' ? [] : ids.value }))
const scopeReady = computed(() => scopeType.value === 'all' || ids.value.length > 0)

async function loadOptions(type: InventoryScopeType): Promise<{ title: string; value: string }[]> {
  if (type === 'places') return (await getInventoryPlaces(props.departmentId)).map((p) => ({ title: p.label, value: p.key }))
  if (type === 'categories') return (await getCategories(props.departmentId)).map((c) => ({ title: c.name, value: c.id }))
  if (type === 'items') {
    return (await getMaterials(props.departmentId, { material_source: 'internal' }))
      .filter((m) => m.material_type !== 'virtual_combo')
      .map((m) => ({ title: m.name, value: m.id }))
  }
  return []
}

watch(open, (isOpen) => {
  if (!isOpen) return
  title.value = ''
  scopeType.value = 'all'
  ids.value = []
  error.value = ''
})

watch(scopeType, async (type) => {
  ids.value = []
  options.value = []
  loadingOptions.value = true
  try {
    const loaded = await loadOptions(type)
    if (scopeType.value === type) options.value = loaded
  } catch (err) {
    error.value = apiErrorMessage(err, t('tasksInventory.loadFailed'))
  } finally {
    loadingOptions.value = false
  }
})

let previewRun = 0
watch([open, scope], async () => {
  const run = ++previewRun
  preview.value = null
  if (!open.value || !scopeReady.value) return
  error.value = ''
  try {
    const result = await previewInventory(props.departmentId, scope.value)
    if (run === previewRun) preview.value = result
  } catch (err) {
    if (run === previewRun) error.value = apiErrorMessage(err, t('tasksInventory.loadFailed'))
  }
}, { immediate: true })

async function create() {
  saving.value = true
  error.value = ''
  try {
    const task = await createInventoryTask({ department_id: props.departmentId, title: title.value.trim(), scope: scope.value })
    open.value = false
    emit('created', task)
  } catch (err) {
    error.value = apiErrorMessage(err, t('tasksInventory.createFailed'))
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.inventory-create {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.inventory-create__preview {
  margin: 0;
  font-size: 14px;
  color: var(--color-text-muted);
}

.inventory-create__error {
  margin: 0;
  font-size: 14px;
  color: var(--color-error);
}
</style>
