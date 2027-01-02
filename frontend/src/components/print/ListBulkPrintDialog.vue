<template>
  <EDialog v-model="open" :title="t('listPrint.dialogTitle')" :max-width="560">
    <ELoadingState v-if="loading" variant="inline" :message="t('common.loading')" />
    <div v-else class="list-bulk-print">
      <p v-if="items.length" class="muted">{{ t('listPrint.dialogIntro', items.length) }}</p>
      <p v-if="!items.length" class="muted">{{ t('listPrint.nothing') }}</p>
      <div v-if="showModePick" class="list-bulk-print__modes" role="radiogroup" :aria-label="t('listPrint.dialogTitle')">
        <label v-if="anyLabel" class="mode-card" :class="{ 'is-on': mode === 'label' }">
          <input v-model="mode" type="radio" value="label" />
          {{ t('listPrint.modeLabel') }}
        </label>
        <label v-if="anySheet" class="mode-card" :class="{ 'is-on': mode === 'sheet' }">
          <input v-model="mode" type="radio" value="sheet" />
          {{ t('listPrint.modeSheet') }}
        </label>
      </div>

      <template v-if="mode === 'sheet' && source === 'activity'">
        <ESelect v-model="sort" :label="t('activities.packListPrint.sort')" :items="sortItems" hide-details />
        <ESwitch v-model="parts" :label="t('activities.packListPrint.parts')" />
        <ESwitch v-model="signatures" :label="t('activities.packListPrint.signatures')" />
      </template>

      <div v-if="mode === 'label'" class="qty-list">
        <div v-for="(row, idx) in labelItems" :key="row.source_id" class="qty-row">
          <span class="qty-row__label">{{ row.label }}</span>
          <ETextField
            v-model.number="quantities[idx]"
            type="number"
            :min="1"
            :max="999"
            :label="t('listPrint.quantity')"
            hide-details
            class="qty-row__field"
          />
        </div>
      </div>
    </div>
    <template #actions>
      <v-spacer />
      <EButton variant="secondary" :disabled="busy" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton variant="primary" :loading="busy" :disabled="busy || !canSubmit" @click="submit">
        {{ t('common.print') }}
      </EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ListPrintSource, ResolvedListPrintItem } from '@/api/listPrint'
import { useListBulkPrint, type ListBulkPrintMode } from '@/composables/useListBulkPrint'
import { EButton, EDialog, ESelect, ESwitch, ETextField } from '@/components/form/base'
import ELoadingState from '@/components/layout/ELoadingState.vue'

const props = defineProps<{
  departmentId: string
  source: ListPrintSource
  ids: string[]
}>()

const open = defineModel<boolean>({ default: false })

const { t } = useI18n()
const { resolving, printing, resolveSelection, printLabels, printSheets } = useListBulkPrint()

const loading = ref(false)
const items = ref<ResolvedListPrintItem[]>([])
const mode = ref<ListBulkPrintMode>('label')
const quantities = ref<number[]>([])
const sort = ref<'location' | 'category'>('location')
const parts = ref(true)
const signatures = ref(true)

const anyLabel = computed(() => items.value.some((i) => i.can_label))
const anySheet = computed(() => items.value.some((i) => i.can_sheet))
const showModePick = computed(() => anyLabel.value && anySheet.value)
const labelItems = computed(() => items.value.filter((i) => i.can_label && i.public_url))
const busy = computed(() => loading.value || resolving.value || printing.value)

const sortItems = computed(() => [
  { title: t('activities.packListPrint.sortLocation'), value: 'location' },
  { title: t('activities.packListPrint.sortCategory'), value: 'category' },
])

const canSubmit = computed(() => {
  if (mode.value === 'label') return labelItems.value.length > 0
  return items.value.some((i) => i.can_sheet)
})

async function load() {
  if (!props.departmentId || !props.ids.length) {
    items.value = []
    return
  }
  loading.value = true
  try {
    items.value = await resolveSelection(props.departmentId, props.source, props.ids)
    if (anyLabel.value && !anySheet.value) mode.value = 'label'
    else if (anySheet.value && !anyLabel.value) mode.value = 'sheet'
    quantities.value = labelItems.value.map(() => 1)
  } finally {
    loading.value = false
  }
}

watch(open, (isOpen) => {
  if (isOpen) void load()
})

watch(labelItems, (rows) => {
  quantities.value = rows.map((_, idx) => quantities.value[idx] ?? 1)
})

async function submit() {
  if (mode.value === 'label') {
    await printLabels(props.departmentId, labelItems.value, quantities.value)
  } else {
    await printSheets(items.value, { sort: sort.value, parts: parts.value, signatures: signatures.value })
  }
  open.value = false
}
</script>

<style scoped>
.list-bulk-print {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.list-bulk-print__modes {
  display: flex;
  gap: 12px;
}

.mode-card {
  flex: 1;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  padding: 12px;
  cursor: pointer;
  display: flex;
  align-items: center;
  gap: 8px;
}

.mode-card.is-on {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.06);
}

.mode-card input {
  margin: 0;
}

.qty-list {
  max-height: 280px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.qty-row {
  display: flex;
  align-items: center;
  gap: 12px;
}

.qty-row__label {
  flex: 1;
  font-size: 14px;
}

.qty-row__field {
  max-width: 100px;
}
</style>
