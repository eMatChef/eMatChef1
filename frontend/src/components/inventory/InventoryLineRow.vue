<template>
  <li class="inventory-line" :class="{ 'inventory-line--done': counted, 'inventory-line--diff': diff !== 0, 'inventory-line--highlight': highlighted }">
    <div class="inventory-line__main">
      <RouterLink v-if="line.material_item_id" class="inventory-line__name" :to="`/${departmentId}/dep/materials/${line.material_item_id}`">{{ line.material_name }}</RouterLink>
      <span v-else class="inventory-line__name">{{ line.material_name }}</span>
      <span v-if="line.serial" class="inventory-line__serial">{{ line.serial }}</span>
      <div class="inventory-line__meta">
        <span v-if="!line.serialized">{{ t('tasksInventory.expected', { count: line.expected_qty }) }}</span>
        <span v-if="line.away_qty" class="inventory-line__hint">
          {{ line.activities.length ? t('tasksInventory.awayIn', { count: line.away_qty, activities: line.activities.join(', ') }) : t('tasksInventory.away', { count: line.away_qty }) }}
        </span>
        <span v-if="line.put_back_qty" class="inventory-line__hint">{{ t('tasksInventory.putBackHint', { count: line.put_back_qty }) }}</span>
        <span v-if="line.owners.length" class="inventory-line__hint">{{ t('tasksInventory.ownedBy', { owners: line.owners.join(', ') }) }}</span>
        <RouterLink
          v-for="ticket in line.tickets"
          :key="ticket.id"
          class="inventory-line__hint"
          :to="{ path: `/${departmentId}/dep/workshop`, query: { ticket: ticket.id } }"
        >{{ t('tasksInventory.ticketHint', { title: ticket.title }) }}</RouterLink>
        <span v-if="counted">{{ t('tasksInventory.countedBy', { name: line.counted_by ?? '–', time: formatTime(line.counted_at) }) }}</span>
      </div>
    </div>

    <div v-if="counted" class="inventory-line__result">
      <strong>{{ line.serialized ? t(line.counted_qty ? 'tasksInventory.present' : 'tasksInventory.missing') : line.counted_qty }}</strong>
      <span v-if="diff !== 0 && !line.serialized" class="inventory-line__diff">{{ signed(diff) }}</span>
      <EButton v-if="editable" variant="text" size="small" @click="emit('count', null)">{{ t('tasksInventory.recount') }}</EButton>
    </div>
    <div v-else-if="editable && line.serialized" class="inventory-line__actions">
      <EButton variant="primary" size="small" @click="emit('count', 1)">{{ t('tasksInventory.present') }}</EButton>
      <EButton variant="secondary" size="small" @click="emit('count', 0)">{{ t('tasksInventory.missing') }}</EButton>
    </div>
    <form v-else-if="editable" class="inventory-line__actions" @submit.prevent="submit">
      <EButton variant="primary" size="small" :disabled="line.expected_qty < 0" @click="emit('count', line.expected_qty)">{{ t('tasksInventory.matches') }}</EButton>
      <input
        ref="input"
        v-model="qty"
        class="inventory-line__input"
        type="number"
        inputmode="numeric"
        min="0"
        step="1"
        :placeholder="t('tasksInventory.qtyPlaceholder')"
        :aria-label="t('tasksInventory.qtyAria', { name: line.material_name })"
      >
      <EButton v-if="validQty !== null" type="submit" variant="secondary" size="small">{{ t('common.save') }}</EButton>
    </form>
    <span v-else class="inventory-line__open">{{ t('tasksInventory.notCounted') }}</span>
  </li>
</template>

<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { InventoryLine } from '@/api/inventoryTasks'
import { EButton } from '@/components/form/base'
import { lineDifference } from '@/utils/inventoryCount'

const props = defineProps<{ line: InventoryLine; departmentId: string; editable: boolean; highlighted: boolean }>()
/** null = zurück auf «nicht gezählt» */
const emit = defineEmits<{ count: [qty: number | null] }>()

const { t } = useI18n()
const qty = ref<string | number>('')
const input = useTemplateRef<HTMLInputElement>('input')

const counted = computed(() => props.line.counted_qty !== null)
const diff = computed(() => lineDifference(props.line))
const validQty = computed(() => (/^\d+$/.test(String(qty.value)) ? Number(qty.value) : null))

function submit() {
  if (validQty.value === null) return
  emit('count', validQty.value)
  qty.value = ''
}

function signed(value: number): string {
  return value > 0 ? `+${value}` : String(value)
}

function formatTime(value: string | null): string {
  return value ? new Date(value).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }) : ''
}

// Gescannt: gleich die Menge eintippen können
watch(() => props.highlighted, (now) => { if (now) input.value?.focus() }, { flush: 'post' })
</script>

<style scoped>
.inventory-line {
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

.inventory-line--done {
  background: var(--color-primary-muted-bg);
  border-color: var(--color-primary-muted-border);
}

.inventory-line--diff {
  background: var(--color-warning-bg);
  border-color: var(--color-warning-border);
}

.inventory-line--highlight {
  box-shadow: 0 0 0 3px var(--color-primary-ring);
}

.inventory-line__main {
  flex: 1 1 220px;
  min-width: 0;
}

.inventory-line__name {
  font-weight: 600;
  color: var(--color-text);
  text-decoration: none;
}

a.inventory-line__name:hover {
  text-decoration: underline;
}

.inventory-line__serial {
  margin-left: 8px;
  font-family: monospace;
}

.inventory-line__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 12px;
  font-size: 13px;
  color: var(--color-text-muted);
}

.inventory-line__hint,
.inventory-line__diff {
  color: var(--color-warning-text);
}

.inventory-line__result,
.inventory-line__actions {
  display: flex;
  align-items: center;
  gap: 8px;
}

.inventory-line__input {
  width: 84px;
  min-height: 36px;
  padding: 4px 8px;
  font-size: 16px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: #fff;
}

.inventory-line__open {
  font-size: 13px;
  color: var(--color-text-muted);
}
</style>
