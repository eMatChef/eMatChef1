<template>
  <EDialog v-model="open" :title="t('activities.packListPrint.title')" :max-width="480">
    <div class="pack-list-print">
      <ESelect v-model="sort" :label="t('activities.packListPrint.sort')" :items="sortItems" hide-details />
      <ESwitch v-model="parts" :label="t('activities.packListPrint.parts')" :hint="t('activities.packListPrint.partsHint')" persistent-hint />
      <ESwitch v-model="signatures" :label="t('activities.packListPrint.signatures')" />
    </div>
    <template #actions>
      <v-spacer />
      <EButton variant="secondary" :disabled="loading" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton variant="primary" :loading="loading" :disabled="loading" @click="print">{{ t('common.print') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { fetchActivityPackListPdf } from '@/api/activities'
import { EButton, EDialog, ESelect, ESwitch } from '@/components/form/base'
import { useToast } from '@/composables/useToast'
import { openPdfBlob } from '@/utils/openPdfBlob'

const props = defineProps<{ activityId: string }>()
const open = defineModel<boolean>({ default: false })

const { t } = useI18n()
const toast = useToast()

const sort = ref<'location' | 'category'>('location')
const parts = ref(true)
const signatures = ref(true)
const loading = ref(false)

const sortItems = computed(() => [
  { title: t('activities.packListPrint.sortLocation'), value: 'location' },
  { title: t('activities.packListPrint.sortCategory'), value: 'category' },
])

async function print() {
  loading.value = true
  try {
    const blob = await fetchActivityPackListPdf(props.activityId, {
      sort: sort.value,
      parts: parts.value,
      signatures: signatures.value,
    })
    openPdfBlob(blob, 'packliste.pdf')
    open.value = false
  } catch {
    toast.error(t('activities.packListPrint.error'))
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.pack-list-print {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
</style>
