<template>
  <span class="label-badge" :class="{ 'label-badge--outside': outside && kind }">
    <slot />
    <span v-if="kind" class="label-badge__icon" :class="`label-badge__icon--${kind}`" role="img" :title="text" :aria-label="text">
      <v-icon icon="mdi-barcode" size="13" aria-hidden="true" />
    </span>
  </span>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { LabelCounts } from '@/api/materials'

/**
 * Barcode-Zeichen unten rechts: welches Etikett heute klebt. Blau = selbst gedruckt, grün = vom Etikettenservice.
 * Grün nur, wenn alle Etiketten von dort sind. `outside` lässt den Inhalt (QR mit Ruhezone) ganz frei.
 */
const props = defineProps<{ labels?: LabelCounts | null; outside?: boolean }>()
const { t } = useI18n()

const kind = computed(() => (props.labels?.self ? 'self' : props.labels?.delivered ? 'delivered' : null))
const text = computed(() => {
  const counts = props.labels
  if (!counts || !kind.value) return ''
  if (counts.self + counts.delivered + counts.other === 1) return t(`labelBadge.${kind.value}`)
  return (['delivered', 'self', 'other'] as const).filter((key) => counts[key]).map((key) => t(`labelBadge.count.${key}`, { count: counts[key] })).join(', ')
})
</script>

<style scoped>
.label-badge { position: relative; display: inline-flex; flex: none; }
.label-badge--outside { padding: 0 14px 14px 0; }
.label-badge__icon { position: absolute; right: -6px; bottom: -6px; display: flex; align-items: center; justify-content: center; width: 20px; height: 20px; border: 2px solid #fff; border-radius: 50%; background: #1d4ed8; color: #fff; }
.label-badge--outside .label-badge__icon { right: 0; bottom: 0; width: 18px; height: 18px; border-width: 1px; }
.label-badge__icon--delivered { background: #15803d; }
</style>
