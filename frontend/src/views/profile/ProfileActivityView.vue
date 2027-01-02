<template>
  <div>
    <h4 class="mb-1 text-[0.82rem] font-bold text-slate-700">{{ t('profile.activity.title') }}</h4>
    <p class="mb-3 text-[0.82rem] text-slate-500">{{ t('profile.activity.hint') }}</p>
    <LogOverview />
  </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import LogOverview from '@/components/log/LogOverview.vue'

const { t } = useI18n()
</script>
