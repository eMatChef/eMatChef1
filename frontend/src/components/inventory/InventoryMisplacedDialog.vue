<template>
  <EDialog :model-value="found !== null" :title="found?.name ?? ''" :max-width="520" @update:model-value="emit('close')">
    <template v-if="found">
      <template v-if="found.positions.length">
        <p class="misplaced__text">{{ t('tasksInventory.misplaced.text', { place: found.placeLabel }) }}</p>
        <v-radio-group v-model="selected" hide-details density="comfortable" :aria-label="t('tasksInventory.misplaced.registered')">
          <v-radio v-for="(p, index) in found.positions" :key="index" :value="index" :label="positionLabel(p)" />
        </v-radio-group>
        <ETextField
          v-if="position && position.batch_id === null"
          v-model="qty"
          type="number"
          min="1"
          :max="position.qty"
          class="misplaced__qty"
          :label="t('tasksInventory.misplaced.qty')"
          hide-details="auto"
        />
        <dl class="misplaced__help">
          <dt>{{ t('tasksInventory.misplaced.putBack') }}</dt>
          <dd>{{ t('tasksInventory.misplaced.putBackHelp') }}</dd>
          <dt>{{ t('tasksInventory.misplaced.move') }}</dt>
          <dd>{{ t(canMove ? 'tasksInventory.misplaced.moveHelp' : 'tasksInventory.misplaced.moveImpossible') }}</dd>
        </dl>
      </template>
      <p v-else class="misplaced__text">{{ t('tasksInventory.misplaced.unknown', { place: found.placeLabel }) }}</p>
    </template>
    <template #actions>
      <EButton variant="secondary" size="small" @click="emit('close')">{{ t('common.cancel') }}</EButton>
      <EButton v-if="found && !found.serialized" variant="secondary" size="small" @click="emit('add')">{{ t('tasksInventory.misplaced.addHere') }}</EButton>
      <template v-if="position">
        <EButton variant="secondary" size="small" :disabled="!validQty" @click="submit('put_back')">{{ t('tasksInventory.misplaced.putBack') }}</EButton>
        <EButton variant="primary" size="small" :disabled="!validQty || !canMove" @click="submit('move')">{{ t('tasksInventory.misplaced.move') }}</EButton>
      </template>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type { InventoryPosition } from '@/api/inventoryTasks'
import { EButton, EDialog, ETextField } from '@/components/form/base'

export interface FoundMaterial {
  materialId: string
  name: string
  serialized: boolean
  place: string
  placeLabel: string
  /** Wo es eingetragen ist (ohne den Fundort) */
  positions: InventoryPosition[]
}

const props = defineProps<{ found: FoundMaterial | null }>()
const emit = defineEmits<{
  close: []
  add: []
  report: [action: 'put_back' | 'move', position: InventoryPosition, qty: number]
}>()

const { t } = useI18n()
const selected = ref(0)
const qty = ref<string | number>(1)

watch(() => props.found, () => {
  selected.value = 0
  qty.value = 1
})

const position = computed(() => props.found?.positions[selected.value] ?? null)
const canMove = computed(() => /^[rsc]:/.test(props.found?.place ?? ''))
const amount = computed(() => (position.value?.batch_id ? 1 : Number(qty.value)))
const validQty = computed(() => Number.isInteger(amount.value) && amount.value >= 1 && amount.value <= (position.value?.qty ?? 0))

function positionLabel(p: InventoryPosition): string {
  return p.batch_id ? `${p.serial ?? '–'} · ${p.place_label}` : t('tasksInventory.misplaced.position', { place: p.place_label, count: p.qty })
}

function submit(action: 'put_back' | 'move') {
  if (position.value && validQty.value) emit('report', action, position.value, amount.value)
}
</script>

<style scoped>
.misplaced__text {
  margin: 0 0 8px;
}

.misplaced__qty {
  max-width: 160px;
  margin-top: 12px;
}

.misplaced__help {
  margin: 16px 0 0;
  font-size: 13px;
  color: var(--color-text-muted);
}

.misplaced__help dt {
  font-weight: 600;
}

.misplaced__help dd {
  margin: 0 0 6px;
}
</style>
