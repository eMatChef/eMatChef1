<template>
  <ul class="inventory-places">
    <li v-for="item in items" :key="item.place.key">
      <button type="button" class="inventory-places__item" :class="{ 'inventory-places__item--done': item.counted === item.total }" @click="emit('open', item.place.key)">
        <v-icon :icon="ICONS[item.place.kind]" size="20" />
        <span class="inventory-places__label">{{ item.place.label }}</span>
        <span v-if="item.differences" class="inventory-places__diff">{{ t('tasksInventory.placeDifferences', { count: item.differences }) }}</span>
        <span>{{ item.counted }}/{{ item.total }}</span>
      </button>
    </li>
  </ul>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { PlaceProgress } from '@/utils/inventoryCount'

const ICONS = { address: 'mdi-warehouse', rack: 'mdi-bookshelf', slot: 'mdi-inbox', container: 'mdi-package-variant-closed', none: 'mdi-help-circle-outline' }

defineProps<{ items: PlaceProgress[] }>()
const emit = defineEmits<{ open: [key: string] }>()
const { t } = useI18n()
</script>

<style scoped>
.inventory-places {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.inventory-places__item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: 44px;
  padding: 8px 12px;
  border: 1px solid var(--color-border);
  border-radius: 8px;
  background: #fff;
  text-align: left;
  cursor: pointer;
}

.inventory-places__item--done {
  background: var(--color-primary-muted-bg);
  border-color: var(--color-primary-muted-border);
}

.inventory-places__label {
  flex: 1 1 auto;
}

.inventory-places__diff {
  color: var(--color-warning-text);
}
</style>
