<template>
  <section class="inventory-review">
    <p v-if="uncounted" class="inventory-review__notice">{{ t('tasksInventory.review.uncounted', { count: uncounted }) }}</p>

    <template v-if="suggestions.length">
      <h3>{{ t('tasksInventory.review.relocate') }}</h3>
      <ul class="inventory-review__list">
        <li v-for="s in suggestions" :key="`${s.materialId}${s.from}${s.to}`" class="inventory-review__row">
          <span>{{ t('tasksInventory.review.relocateText', { name: s.name, count: s.qty, from: label(s.from), to: label(s.to) }) }}</span>
          <EButton variant="secondary" size="small" :disabled="busy || !/^[rsc]:/.test(s.to)" @click="emit('relocate', s)">{{ t('tasksInventory.review.relocateAction') }}</EButton>
        </li>
      </ul>
    </template>

    <h3>{{ t('tasksInventory.review.differences', { count: differences.length }) }}</h3>
    <p v-if="!differences.length" class="inventory-review__empty">{{ t('tasksInventory.review.none') }}</p>
    <ul class="inventory-review__list">
      <li v-for="line in differences" :key="line.id" class="inventory-review__row">
        <div class="inventory-review__main">
          <strong>{{ line.material_name }}</strong> <span v-if="line.serial">{{ line.serial }}</span>
          <div class="inventory-review__meta">{{ label(line.place_key) }}</div>
          <div class="inventory-review__meta">
            {{ t('tasksInventory.review.numbers', { expected: line.expected_qty, counted: line.counted_qty ?? 0, diff: signed(lineDifference(line)) }) }}
            · {{ line.counted_by }}
          </div>
        </div>
        <div class="inventory-review__reason">
          <ESelect
            :model-value="reasonOf(line)"
            :items="reasonItems"
            :label="t('tasksInventory.review.reason')"
            :disabled="busy"
            hide-details="auto"
            @update:model-value="onReason(line, $event)"
          />
        </div>
        <form v-if="reasonOf(line) === 'other'" class="inventory-review__note" @submit.prevent="emit('reason', line, 'other', notes[line.id] ?? '')">
          <ETextField v-model="notes[line.id]" :label="t('tasksInventory.review.note')" hide-details="auto" />
          <EButton type="submit" variant="secondary" size="small" :disabled="busy || !notes[line.id]?.trim() || notes[line.id] === line.reason_note">{{ t('common.save') }}</EButton>
        </form>
        <EButton variant="text" size="small" :disabled="busy" @click="emit('recount', line)">{{ t('tasksInventory.recount') }}</EButton>
      </li>
    </ul>

    <div class="inventory-review__actions">
      <span v-if="withoutReason" class="inventory-review__meta">{{ t('tasksInventory.review.reasonMissing', { count: withoutReason }) }}</span>
      <EButton variant="primary" :disabled="busy || withoutReason > 0 || uncounted === lines.length" @click="emit('complete')">{{ t('tasksInventory.complete') }}</EButton>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import type { InventoryLine, InventoryPlace, InventoryReason } from '@/api/inventoryTasks'
import { EButton, ESelect, ETextField } from '@/components/form/base'
import { lineDifference, relocationSuggestions, type RelocationSuggestion } from '@/utils/inventoryCount'

const props = defineProps<{ lines: InventoryLine[]; places: InventoryPlace[]; busy: boolean }>()
const emit = defineEmits<{
  reason: [line: InventoryLine, reason: InventoryReason, note: string | null]
  recount: [line: InventoryLine]
  relocate: [suggestion: RelocationSuggestion]
  complete: []
}>()

const { t } = useI18n()
/** «Anderer Grund» wird erst mit der Angabe gespeichert. */
const pendingOther = reactive<Record<string, boolean>>({})
const notes = reactive<Record<string, string>>(Object.fromEntries(props.lines.map((l) => [l.id, l.reason_note ?? ''])))

const differences = computed(() => props.lines.filter((l) => lineDifference(l) !== 0))
const uncounted = computed(() => props.lines.filter((l) => l.counted_qty === null).length)
const withoutReason = computed(() => differences.value.filter((l) => l.reason === null).length)
const suggestions = computed(() => relocationSuggestions(props.lines))
const reasonItems = computed(() =>
  (['loss', 'found', 'wrong_record', 'consumed', 'other'] as const).map((value) => ({ value, title: t(`tasksInventory.reasons.${value}`) })),
)

function label(key: string): string {
  return props.places.find((p) => p.key === key)?.label ?? key
}

function signed(value: number): string {
  return value > 0 ? `+${value}` : String(value)
}

function reasonOf(line: InventoryLine): InventoryReason | null {
  return pendingOther[line.id] ? 'other' : line.reason
}

function onReason(line: InventoryLine, value: unknown) {
  pendingOther[line.id] = value === 'other' && line.reason !== 'other'
  if (value && value !== 'other') emit('reason', line, value as InventoryReason, null)
}
</script>

<style scoped>
.inventory-review h3 {
  margin: 16px 0 8px;
  font-size: 1rem;
}

.inventory-review__notice {
  margin: 0;
  padding: 10px 12px;
  border: 1px solid var(--color-warning-border);
  border-radius: 8px;
  background: var(--color-warning-bg);
  color: var(--color-warning-text);
}

.inventory-review__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.inventory-review__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
  padding: 10px 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: #fff;
}

.inventory-review__main {
  flex: 1 1 220px;
}

.inventory-review__meta,
.inventory-review__empty {
  font-size: 13px;
  color: var(--color-text-muted);
}

.inventory-review__reason {
  flex: 1 1 200px;
}

.inventory-review__note {
  display: flex;
  flex: 1 1 240px;
  align-items: end;
  gap: 8px;
}

.inventory-review__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
  margin-top: 16px;
}
</style>
