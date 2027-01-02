<template>
  <EDialog v-model="open" :title="t('publicCodeBlocks.misprint')" :max-width="460">
    <p>{{ t('publicCodeBlocks.misprintText') }}</p>
    <p v-if="copies && copies > 1"><strong>{{ t('publicCodeBlocks.misprintSet', { copies }) }}</strong></p>
    <form class="misprint" @submit.prevent="submit">
      <ETextField v-model="code" :label="t('publicCodeBlocks.misprintCode')" hide-details />
      <ScanButton mode="all" @detected="onDetected" />
    </form>
    <template #actions>
      <EButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton variant="primary" :disabled="!code.trim()" :loading="loading" @click="submit">
        {{ t('publicCodeBlocks.misprintOk') }}
      </EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ScanButton from '@/components/common/scan/ScanButton.vue'
import { EButton, EDialog, ETextField } from '@/components/form/base'
import { useToast } from '@/composables/useToast'
import { isOwnPublicCode } from '@/utils/publicCodeFormat'

/** Code eines unbrauchbaren Etiketts erfassen; Sperren und Ersetzen übernimmt die Seite. */
defineProps<{ loading: boolean; copies?: number }>()
const emit = defineEmits<{ submit: [code: string] }>()
const open = defineModel<boolean>({ required: true })
const { t } = useI18n()
const toast = useToast()
const code = ref('')

watch(open, () => { code.value = '' })

function onDetected(text: string): void {
  if (isOwnPublicCode(text)) code.value = text
  else toast.error(t('components.labelScan.notOwnCode'))
}

function submit(): void {
  if (!code.value.trim()) return
  if (isOwnPublicCode(code.value)) emit('submit', code.value)
  else toast.error(t('components.labelScan.notOwnCode'))
}
</script>

<style scoped>
.misprint { display: flex; gap: 8px; align-items: center; margin-top: 12px; }
</style>
