<template>
  <div class="batch-label">
    <p>
      {{ t('namedLabels.origin') }}:
      <span class="chip" :class="`chip--${origin}`">
        <v-icon v-if="origin !== 'none' && origin !== 'unknown'" icon="mdi-barcode" size="16" aria-hidden="true" />
        {{ text }}
      </span>
    </p>
    <p v-if="origin === 'ordered' && sticker?.stuck" class="muted">{{ t('batchLabel.until', { label: stuckText }) }}</p>
    <p v-if="origin === 'unknown'" class="muted">
      {{ t('batchLabel.unknown') }}
      <a v-if="can(DepartmentPermission.SUPPLIER_SHOP_USE, departmentId)" :href="getNamedLabelsUrl(departmentId)" target="_blank" rel="noopener">{{ t('batchLabel.unknownLink') }}</a>
    </p>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { BatchSticker } from '@/api/materials'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { getNamedLabelsUrl } from '@/utils/shopHost'

/** Etikett einer Charge im QR-Dialog, reine Anzeige: Der Stand folgt aus Zuordnen, Drucken, Bestellen und Eingang. */
const props = defineProps<{ departmentId: string; sticker?: BatchSticker | null }>()
const { t } = useI18n()
const { can } = useDepartmentPermissions()

const origin = computed(() => props.sticker?.origin ?? 'none')
const stuckText = computed(() => {
  const { stuck, since } = props.sticker ?? {}
  return stuck ? [t(`labelBadge.${stuck}`), since ? new Date(since).toLocaleDateString('de-CH') : ''].filter(Boolean).join(', ') : ''
})
const text = computed(() => (origin.value === 'self' || origin.value === 'delivered'
  ? stuckText.value
  : [t(`namedLabels.origins.${origin.value}`), origin.value === 'ordered' ? props.sticker?.order?.number : ''].filter(Boolean).join(', ')))
</script>

<style scoped>
.batch-label { display: grid; gap: 6px; }
.batch-label p { margin: 0; }
.muted { color: #6b7280; font-size: 14px; }
.muted a { color: #047857; text-decoration: underline; }
.chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 10px; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: 14px; font-weight: 600; }
.chip--self, .chip--ordered { background: #dbeafe; color: #1d4ed8; }
.chip--delivered { background: #dcfce7; color: #15803d; }
</style>
