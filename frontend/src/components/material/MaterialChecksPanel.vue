<template>
  <div v-if="states.length" class="material-checks-panel">
    <div v-for="state in states" :key="state.container_batch_id ?? state.material_item_id" class="material-checks-panel__row">
      <strong v-if="states.length > 1 && state.container_code">{{ state.container_code }}</strong>
      <MaterialCheckInfo :check="state" />
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, watch } from 'vue'
import MaterialCheckInfo from '@/components/material/MaterialCheckInfo.vue'
import { useMaterialChecks } from '@/composables/useMaterialChecks'

/** Letzte Kontrolle einer Kiste (`batchId`) oder eines Artikels; ohne Kontrolle bleibt der Baustein leer. */
const props = defineProps<{ departmentId: string; materialId?: string | null; batchId?: string | null }>()
const { loadChecks, checksFor } = useMaterialChecks()

const states = computed(() => checksFor(props.materialId, props.batchId))
watch(() => [props.departmentId, props.materialId, props.batchId], () => void loadChecks(props.departmentId), { immediate: true })
</script>

<style scoped>
.material-checks-panel {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 8px 0;
}

.material-checks-panel__row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  font-size: 13px;
}
</style>
