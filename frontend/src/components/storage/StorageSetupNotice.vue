<template>
  <EEmptyState icon="mdi-bookshelf" compact :heading-level="3" :title="t(`storageSetup.${missing}Title`)">
    <template #description>
      {{ t(`storageSetup.${missing}Text`) }}
      <template v-if="!canSetup">{{ t('storageSetup.askManager') }}</template>
    </template>
    <template #actions>
      <slot />
      <EButton v-if="canSetup" :to="{ name: routeName, params: { departmentId } }">
        {{ t(`storageSetup.${missing}Action`) }}
      </EButton>
    </template>
  </EEmptyState>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import { EButton } from '@/components/form/base'
import type { StorageSetupMissing } from '@/api/storageLocations'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { isDevicesHost } from '@/utils/devicesHost'

const props = defineProps<{ departmentId: string; missing: StorageSetupMissing }>()

const { t } = useI18n()
const { can } = useDepartmentPermissions()

// Auf dem Lager-Gerät gibt es keine Einstellungen.
const canSetup = computed(() => can(DepartmentPermission.MATERIAL_MANAGE, props.departmentId) && !isDevicesHost())
const routeName = computed(() => (props.missing === 'address' ? 'SettingsMyDepartmentStorageLocations' : 'SettingsStorage'))
</script>
