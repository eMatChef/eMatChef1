<template>
  <!-- Kombo-Ticket: nur einzelne Unterartikel in die Reparatur geben. Ohne Auswahl ist die ganze Kombo gemeint. -->
  <section v-if="isCombo" class="combo-parts" data-testid="workshop-combo-parts">
    <h4 class="combo-parts__title">{{ t('workshop.comboParts.title') }}</h4>
    <p class="combo-parts__hint">{{ editable ? t('workshop.comboParts.hint') : t('workshop.comboParts.hintClosed') }}</p>
    <ELoadingState v-if="loading" variant="inline" />
    <ul v-else class="combo-parts__list">
      <li v-for="row in rows" :key="row.id" class="combo-parts__row">
        <ECheckbox
          :model-value="row.selected > 0"
          :label="row.label"
          :disabled="!editable || saving"
          hide-details
          @update:model-value="save(row.id, $event ? row.max : 0)"
        />
        <ETextField
          v-if="row.selected > 0 && row.max > 1"
          :model-value="row.selected"
          type="number"
          min="1"
          :max="row.max"
          :label="t('workshop.comboParts.qty')"
          :disabled="!editable || saving"
          hide-details
          @change="onQty(row, $event)"
        />
      </li>
    </ul>
    <p v-if="error" class="combo-parts__error" role="alert">{{ error }}</p>
    <v-alert v-if="incompleteText" type="warning" variant="tonal" density="compact" :text="incompleteText" />
    <EButton v-if="needsReplacement" class="mt-2" variant="secondary" size="small" :loading="saving" @click="markReplaced">
      {{ t('workshop.comboParts.replaced') }}
    </EButton>
  </section>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { comboPartsText } from '@/utils/workshopComboParts'
import { EButton, ECheckbox, ETextField } from '@/components/form/base'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { getComboComponents, type ComboComponent } from '@/api/materials'
import { markComboPartsReplaced, updateWorkshopTicket, type WorkshopTicket } from '@/api/workshop'

const props = defineProps<{ ticket: WorkshopTicket }>()
const emit = defineEmits<{ updated: [ticket: WorkshopTicket] }>()

const { t } = useI18n()
const components = ref<ComboComponent[]>([])
const loading = ref(false)
const saving = ref(false)
const error = ref('')

const isCombo = computed(() => ['physical_combo', 'virtual_combo'].includes(props.ticket.material_item.material_type ?? ''))
const parts = computed(() => props.ticket.combo_parts ?? [])
const closed = computed(() => ['completed', 'cancelled'].includes(props.ticket.status))
/** Gleiche Regel wie im Backend: nach dem Senden an die Firma oder dem Abschluss ist die Auswahl fix. */
const editable = computed(() => {
  const external = ['external_repair', 'external_cleaning'].includes(props.ticket.strategy)
  return !closed.value && (!external || [null, 'planning', 'ready'].includes(props.ticket.phase))
})

const rows = computed(() =>
  components.value
    .filter((c) => c.component_source !== 'self_provided')
    .map((c) => {
      const serial = c.component_batch?.serial_number
      const max = c.qty * Math.max(1, props.ticket.affected_quantity ?? 1)
      return {
        id: c.id,
        max,
        label: `${max > 1 ? `${max}× ` : ''}${c.component_material.name}${serial ? ` · ${serial}` : ''}`,
        selected: parts.value.find((p) => p.component_id === c.id)?.qty ?? 0,
      }
    }),
)

const needsReplacement = computed(
  () =>
    props.ticket.status === 'completed' &&
    props.ticket.resolution_action === 'writeoff' &&
    props.ticket.material_item.material_type === 'physical_combo' &&
    parts.value.length > 0 &&
    !props.ticket.combo_parts_replaced_at,
)

const incompleteText = computed(() => {
  if (!parts.value.length || (closed.value && !needsReplacement.value)) return ''
  const names = comboPartsText(parts.value)
  return t(needsReplacement.value ? 'workshop.comboParts.incompleteWrittenOff' : 'workshop.comboParts.incomplete', { parts: names })
})

watch(
  () => props.ticket.material_item.id,
  async (id) => {
    components.value = []
    error.value = ''
    if (!isCombo.value) return
    loading.value = true
    try {
      const loaded = await getComboComponents(id)
      if (id === props.ticket.material_item.id) components.value = loaded
    } catch {
      error.value = t('workshop.comboParts.loadFailed')
    } finally {
      loading.value = false
    }
  },
  { immediate: true },
)

async function run(action: () => Promise<WorkshopTicket>) {
  saving.value = true
  error.value = ''
  try {
    emit('updated', await action())
  } catch (err) {
    error.value = (err as { response?: { data?: { error?: string } } })?.response?.data?.error || t('workshop.comboParts.saveFailed')
  } finally {
    saving.value = false
  }
}

function save(componentId: string, qty: number) {
  const next = parts.value
    .filter((p) => p.component_id !== componentId)
    .map((p) => ({ component_id: p.component_id, qty: p.qty }))
  if (qty > 0) next.push({ component_id: componentId, qty })
  return run(() => updateWorkshopTicket(props.ticket.id, { combo_parts: next }))
}

function onQty(row: { id: string; max: number }, event: Event) {
  const qty = Math.round(Number((event.target as HTMLInputElement).value))
  return save(row.id, Math.min(row.max, Math.max(1, qty || 1)))
}

function markReplaced() {
  return run(() => markComboPartsReplaced(props.ticket.id))
}
</script>

<style scoped>
.combo-parts__title { margin: 0 0 4px; font-size: 14px; font-weight: 600; }
.combo-parts__hint { margin: 0 0 8px; font-size: 13px; color: #6b7280; }
.combo-parts__list { margin: 0 0 8px; padding: 0; list-style: none; }
.combo-parts__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; }
.combo-parts__error { margin: 8px 0; font-size: 13px; color: #b91c1c; }
</style>
