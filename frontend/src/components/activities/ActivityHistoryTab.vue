<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import ActivityTabHeader from '@/components/activities/ActivityTabHeader.vue'
import LogHistoryPanel from '@/components/log/LogHistoryPanel.vue'

defineProps<{ activityId: string }>()

const { t } = useI18n()
</script>

<template>
  <div>
    <ActivityTabHeader :title="t('activities.detail.sectionHistory')" />
    <LogHistoryPanel :subject="`activity:${activityId}`" pack-filter />
  </div>
</template>
