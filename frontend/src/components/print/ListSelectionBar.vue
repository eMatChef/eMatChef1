<template>
  <div v-if="count > 0" class="list-selection-bar" role="status">
    <span>{{ t('listPrint.selectedCount', count) }}</span>
    <div class="list-selection-bar__actions">
      <EButton variant="primary" size="small" :disabled="disabled" @click="emit('print')">
        {{ t('common.print') }}
      </EButton>
      <EButton variant="secondary" size="small" @click="emit('clear')">
        {{ t('listPrint.clearSelection') }}
      </EButton>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import EButton from '@/components/form/base/EButton.vue'

defineProps<{
  count: number
  disabled?: boolean
}>()

const emit = defineEmits<{
  print: []
  clear: []
}>()

const { t } = useI18n()
</script>

<style scoped>
.list-selection-bar {
  position: sticky;
  bottom: 0;
  z-index: 4;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-top: 12px;
  padding: 10px 14px;
  border-radius: 8px;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  font-size: 14px;
  font-weight: 500;
  color: #1e3a8a;
}

.list-selection-bar__actions {
  display: flex;
  gap: 8px;
}
</style>