<template>
  <div class="batch-label">
    <ESelect
      v-if="allowed"
      :model-value="origin"
      :items="items"
      :label="t('namedLabels.setOrigin')"
      :disabled="busy"
      hide-details
      @update:model-value="(value: unknown) => setOrigin(value as LabelOrigin)"
    />
    <p v-else>{{ t('namedLabels.origin') }}: {{ label(origin) }}</p>
    <p v-if="note" class="muted" data-testid="batch-label-note">{{ note }}</p>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { setLabelOrigin, type LabelOrigin } from '@/api/labelShop'
import type { BatchSticker } from '@/api/materials'
import { ESelect } from '@/components/form/base'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { useToast } from '@/composables/useToast'
import { labelOrderText } from '@/utils/labelOrderText'

/** Etikett einer Charge im QR-Dialog: was klebt, von Hand änderbar. */
const props = defineProps<{ departmentId: string; batchId: string; sticker?: BatchSticker | null }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const toast = useToast()
const { can } = useDepartmentPermissions()

const SETTABLE: LabelOrigin[] = ['none', 'self', 'delivered']
const allowed = computed(() => can(DepartmentPermission.SUPPLIER_SHOP_USE, props.departmentId))
const busy = ref(false)
const origin = computed(() => props.sticker?.origin ?? 'none')

const label = (value: LabelOrigin) => {
  const name = value === 'self' || value === 'delivered' ? t(`labelBadge.${value}`) : t(`namedLabels.origins.${value}`)
  return value === origin.value && value === props.sticker?.stuck && props.sticker.since ? `${name}, ${new Date(props.sticker.since).toLocaleDateString('de-CH')}` : name
}
/** «Bestellt» und «Unbekannt» entstehen nur von selbst: sichtbar, aber nicht wählbar. */
const items = computed(() => [...new Set([origin.value, ...SETTABLE])].map((value) => ({ value, title: label(value), props: { disabled: !SETTABLE.includes(value) } })))
const note = computed(() => {
  const { order, stuck } = props.sticker ?? {}
  if (origin.value !== 'ordered' || !order) return ''
  return [labelOrderText(order, t), stuck ? t('batchLabel.until', { label: label(stuck) }) : ''].filter(Boolean).join('. ')
})

async function setOrigin(value: LabelOrigin): Promise<void> {
  if (busy.value || value === origin.value) return
  busy.value = true
  try {
    await setLabelOrigin(props.departmentId, [{ entity_type: 'batch', entity_id: props.batchId }], value)
    toast.success(t('namedLabels.originSaved'))
    emit('changed')
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.batch-label { display: grid; gap: 6px; width: 100%; text-align: left; }
.batch-label p { margin: 0; }
.muted { color: #6b7280; font-size: 14px; }
</style>
