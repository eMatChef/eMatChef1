<template>
  <EDialog :model-value="!!missing" :max-width="480" @update:model-value="(open: boolean) => !open && emit('close')">
    <StorageSetupNotice v-if="missing" :department-id="departmentId" :missing="missing">
      <slot />
      <EButton variant="secondary" @click="emit('close')">{{ t('common.close') }}</EButton>
    </StorageSetupNotice>
  </EDialog>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { EButton, EDialog } from '@/components/form/base'
import type { StorageSetupMissing } from '@/api/storageLocations'
import StorageSetupNotice from './StorageSetupNotice.vue'

defineProps<{ departmentId: string; missing: StorageSetupMissing | null }>()
const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
</script>
