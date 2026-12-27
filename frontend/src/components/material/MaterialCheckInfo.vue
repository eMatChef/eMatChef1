<template>
  <p v-if="check" class="material-check-info">
    <span v-if="check.unchecked_since" class="material-check-info__open">
      {{ check.returned_activity_name
        ? t('components.materialCheck.uncheckedFrom', { date: date(check.unchecked_since), activity: check.returned_activity_name })
        : t('components.materialCheck.unchecked', { date: date(check.unchecked_since) }) }}
    </span>
    <span v-if="check.checked_at">
      {{ t(check.checked_by ? 'components.materialCheck.lastBy' : 'components.materialCheck.last', { date: date(check.checked_at), name: check.checked_by ?? '', occasion }) }}
      <template v-if="check.result === 'deviations'"> · {{ t('components.materialCheck.results.deviations') }}</template>
    </span>
  </p>
  <p v-else-if="showNever" class="material-check-info">{{ t('components.materialCheck.never') }}</p>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { MaterialCheckState } from '@/api/materialChecks'

const props = defineProps<{ check: MaterialCheckState | null | undefined; showNever?: boolean }>()
const { t } = useI18n()

const occasion = computed(() => {
  const c = props.check
  if (!c?.occasion) return ''
  const name = c.activity_name ?? c.inventory_title
  const label = t(`components.materialCheck.occasions.${c.occasion}`)
  return name ? `${label} «${name}»` : label
})

function date(value: string): string {
  return new Date(value).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' })
}
</script>

<style scoped>
.material-check-info {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin: 0;
  font-size: 13px;
  color: var(--color-text-muted);
}

.material-check-info__open {
  padding: 0 8px;
  border: 1px solid var(--color-warning-border);
  border-radius: 6px;
  background: var(--color-warning-bg);
  color: var(--color-warning-text);
}
</style>
