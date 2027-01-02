<template>
  <div>
    <div class="settings-header">
      <div>
        <h1>{{ t('settings.log.title') }}</h1>
        <p class="subtitle">{{ t('settings.log.subtitle') }}</p>
      </div>
    </div>
    <LogOverview v-if="departmentId" :key="departmentId" :department-id="departmentId" />
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import LogOverview from '@/components/log/LogOverview.vue'

const { t } = useI18n()
const route = useRoute()
const departmentId = computed(() => String(route.params.departmentId ?? ''))
</script>
