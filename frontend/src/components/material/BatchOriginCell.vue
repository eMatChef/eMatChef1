<template>
  <span>{{ t(`components.batchOwnership.origins.${batch.origin ?? 'own'}`) }}</span>
  <small v-if="batch.return_required" class="origin-line">
    {{ t('components.batchOwnership.belongsTo', { name: batch.owner_name || t(`components.batchOwnership.owners.${batch.owner_kind ?? 'external'}`) }) }}
  </small>
  <small v-if="batch.resale_price" class="origin-line">
    {{ t('components.batchOwnership.forSale', { price: `${batch.currency ?? 'CHF'} ${batch.resale_price}` }) }}
  </small>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { MaterialBatch } from '@/api/materials'

defineProps<{ batch: MaterialBatch }>()
const { t } = useI18n()
</script>

<style scoped>
.origin-line {
  display: block;
  color: #6b7280;
}
</style>
