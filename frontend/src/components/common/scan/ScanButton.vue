<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import BarcodeScannerPanel from '@/components/common/BarcodeScannerPanel.vue'
import EButton from '@/components/form/base/EButton.vue'
import { useMaterialJourneySheetDialog } from '@/composables/useMaterialJourneySheetDialog'
import { useToast } from '@/composables/useToast'
import { canRequestCamera, stopAllCameraStreams } from '@/utils/cameraAccess'
import { localizedBarcodeScannerError } from '@/utils/barcodeScannerErrors'

/**
 * Kamera-Scan als eigener Baustein: Knopf plus Dialog. Gibt nur den erkannten Text weiter;
 * was ein Scan bewirkt, entscheidet der Bildschirm, der den Knopf einbindet.
 */
const props = withDefaults(
  defineProps<{
    mode?: 'qr' | '1d' | 'all'
    disabled?: boolean
    hint?: string
    ariaLabel?: string
  }>(),
  { mode: 'all', disabled: false, hint: undefined, ariaLabel: undefined },
)

defineOptions({ inheritAttrs: false })

const emit = defineEmits<{ detected: [text: string] }>()

const { t } = useI18n()
const toast = useToast()
const { sheetFullscreen, sheetMaxWidth } = useMaterialJourneySheetDialog({ maxWidth: 520 })
const cameraOpen = ref(false)
const scanCooldown = ref(false)

function open(): void {
  if (!canRequestCamera()) {
    toast.error(t('components.barcodeScanner.errorSecureContext'))
    return
  }
  cameraOpen.value = true
}

// Jede Art zu schliessen (Knopf, Escape, daneben, Scan, Tabwechsel): Panel hängt aus, danach alles stoppen.
watch(cameraOpen, (open) => {
  if (!open) void nextTick(stopAllCameraStreams)
})

function close(): void {
  cameraOpen.value = false
}

function onDetected(payload: { text: string }): void {
  if (scanCooldown.value) return
  const text = payload.text.trim()
  if (!text) return
  scanCooldown.value = true
  close()
  emit('detected', text)
  // Abklingzeit: dasselbe Bild liefert sonst mehrere Treffer hintereinander.
  window.setTimeout(() => {
    scanCooldown.value = false
  }, 1200)
}

/** Tab verborgen: Kamera nicht im Hintergrund weiterlaufen lassen. */
function onVisibilityChange(): void {
  if (document.hidden) close()
}

onMounted(() => document.addEventListener('visibilitychange', onVisibilityChange))
onUnmounted(() => {
  document.removeEventListener('visibilitychange', onVisibilityChange)
  if (cameraOpen.value) stopAllCameraStreams()
})

function onError(message: string): void {
  toast.error(localizedBarcodeScannerError(message, t))
}

defineExpose({ open })
</script>

<template>
  <button
    type="button"
    class="scan-button"
    v-bind="$attrs"
    :aria-label="props.ariaLabel ?? t('components.scanButton.openCamera')"
    :title="props.ariaLabel ?? t('components.scanButton.openCamera')"
    :disabled="props.disabled"
    @click="open"
  >
    <v-icon icon="mdi-barcode-scan" size="22" />
  </button>

  <v-dialog
    v-model="cameraOpen"
    :fullscreen="sheetFullscreen"
    :max-width="sheetMaxWidth"
    scrollable
    class="material-journey-sheet-dialog material-journey-scan-camera-dialog"
    transition="dialog-bottom-transition"
  >
    <div class="material-journey-scan-camera">
      <header class="material-journey-scan-camera__header">
        <EButton variant="secondary" size="small" @click="close">
          {{ t('common.close') }}
        </EButton>
        <h2 class="material-journey-scan-camera__title">
          {{ t('components.scanButton.cameraTitle') }}
        </h2>
      </header>
      <div class="material-journey-scan-camera__body">
        <BarcodeScannerPanel
          v-if="cameraOpen"
          :active="cameraOpen"
          :mode="props.mode"
          :hint="props.hint ?? t('components.scanButton.cameraHint')"
          @detected="onDetected"
          @error="onError"
        />
      </div>
    </div>
  </v-dialog>
</template>

<style scoped>
@import '@/styles/views/activities/material-journey.css';

.scan-button {
  flex: 0 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  padding: 0;
  border: 0;
  border-radius: 10px;
  background: rgba(var(--v-theme-primary), 0.08);
  color: rgb(var(--v-theme-primary));
  cursor: pointer;
}

.scan-button:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.material-journey-scan-camera-dialog:not(.v-dialog--fullscreen) .material-journey-scan-camera {
  max-height: min(85vh, 640px);
}

.material-journey-scan-camera-dialog:not(.v-dialog--fullscreen) .material-journey-scan-camera__body {
  overflow-y: auto;
}
</style>

<style src="@/styles/views/activities/material-journey-sheet.css"></style>
