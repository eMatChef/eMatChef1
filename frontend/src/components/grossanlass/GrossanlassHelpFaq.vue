<template>
  <v-expansion-panels v-if="faqIds.length" variant="accordion" class="ga-help-faq">
    <v-expansion-panel v-for="faqId in faqIds" :key="faqId" :value="faqId">
      <v-expansion-panel-title>{{ t(gaHelpKey.question(topicId, faqId)) }}</v-expansion-panel-title>
      <v-expansion-panel-text>
        <p class="ga-help-faq__answer">{{ t(gaHelpKey.answer(topicId, faqId)) }}</p>
      </v-expansion-panel-text>
    </v-expansion-panel>
  </v-expansion-panels>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { gaFaqIds } from '@/composables/useHelpTextEdits'
import { gaHelpKey } from '@/config/gaHelp'

defineOptions({ name: 'GrossanlassHelpFaq' })

const props = defineProps<{ topicId: string }>()

const { t } = useI18n()
const faqIds = computed(() => gaFaqIds(props.topicId))
</script>

<style scoped>
.ga-help-faq :deep(.v-expansion-panel) {
  border: 1px solid #e2e8f0;
  border-radius: 12px !important;
  overflow: hidden;
  margin-bottom: 8px;
}

.ga-help-faq__answer {
  margin: 0;
  font-size: 14px;
  color: #475569;
  line-height: 1.5;
}
</style>
