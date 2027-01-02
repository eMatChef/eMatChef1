<template>
  <div class="scanner-panel">
    <video ref="scannerVideo" class="scanner-video" autoplay muted playsinline></video>
    <div class="hint-row">
      <p class="hint">{{ displayHint }}</p>
      <button
        v-if="cameras.length > 1"
        type="button"
        class="switch-camera"
        :aria-label="t('components.barcodeScanner.switchCamera')"
        :title="t('components.barcodeScanner.switchCamera')"
        @click="switchCamera"
      >
        <v-icon icon="mdi-camera-flip" size="20" />
        <span>{{ t('components.barcodeScanner.switchCamera') }}</span>
      </button>
    </div>
    <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
  </div>
</template>

<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref, watch, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BrowserMultiFormatReader } from '@zxing/browser'
import {
  canRequestCamera,
  listCameras,
  openCameraStream,
  pickRearCamera,
  readPreferredCameraId,
  stopCameraStream,
  writePreferredCameraId,
} from '@/utils/cameraAccess'
import { localizedBarcodeScannerError } from '@/utils/barcodeScannerErrors'
import { BarcodeFormat, DecodeHintType } from '@zxing/library'

const props = withDefaults(defineProps<{
  active: boolean
  mode?: 'qr' | 'all' | '1d'
  hint?: string
}>(), {
  mode: 'all',
  hint: undefined,
})

const { t } = useI18n()

const displayHint = computed(() => props.hint || t('components.barcodeScanner.hintDefault'))

const emit = defineEmits<{
  detected: [payload: { text: string; format: string }]
  error: [message: string]
}>()

const scannerVideo = ref<HTMLVideoElement | null>(null)
const errorMessage = ref<string | null>(null)

let reader: BrowserMultiFormatReader | null = null
let controls: { stop: () => void } | null = null
let stream: MediaStream | null = null
const cameras = ref<{ deviceId: string; label: string }[]>([])
const currentDeviceId = ref<string | null>(null)
/** Zählt Starts: ein Start, der noch auf die Kamera wartet, wenn schon gestoppt wurde, gibt sie sofort wieder frei. */
let runId = 0

function getFormats(mode: 'qr' | 'all' | '1d'): BarcodeFormat[] {
  if (mode === 'qr') return [BarcodeFormat.QR_CODE]
  if (mode === '1d') {
    return [
      BarcodeFormat.CODE_128,
      BarcodeFormat.CODE_39,
      BarcodeFormat.CODE_93,
      BarcodeFormat.EAN_13,
      BarcodeFormat.EAN_8,
      BarcodeFormat.UPC_A,
      BarcodeFormat.UPC_E,
      BarcodeFormat.ITF,
      BarcodeFormat.CODABAR
    ]
  }
  return [
    BarcodeFormat.QR_CODE,
    BarcodeFormat.DATA_MATRIX,
    BarcodeFormat.AZTEC,
    BarcodeFormat.PDF_417,
    BarcodeFormat.CODE_128,
    BarcodeFormat.CODE_39,
    BarcodeFormat.CODE_93,
    BarcodeFormat.EAN_13,
    BarcodeFormat.EAN_8,
    BarcodeFormat.UPC_A,
    BarcodeFormat.UPC_E,
    BarcodeFormat.ITF,
    BarcodeFormat.CODABAR
  ]
}

function onScanResult(result: { getText(): string; getBarcodeFormat(): unknown } | undefined) {
  if (!result) return
  emit('detected', {
    text: result.getText(),
    format: String(result.getBarcodeFormat()),
  })
}

async function startScanner(deviceId?: string) {
  stopScanner()
  const run = runId
  errorMessage.value = null
  await nextTick()
  const videoEl = scannerVideo.value
  if (!videoEl) {
    showError(t('components.barcodeScanner.cameraStartError'))
    return
  }

  if (!canRequestCamera()) {
    showError(t('components.barcodeScanner.errorSecureContext'))
    return
  }

  const hints = new Map()
  hints.set(DecodeHintType.POSSIBLE_FORMATS, getFormats(props.mode))
  reader = new BrowserMultiFormatReader(hints)

  const stale = () => run !== runId
  let lastError: unknown = null
  /** Öffnet und merkt sich den Stream sofort, damit Schliessen ihn auch mitten im Start beenden kann. */
  const open = async (video: MediaTrackConstraints): Promise<MediaStream | null> => {
    try {
      // Strichcodes brauchen mehr Bildpunkte als QR-Codes; lehnt die Kamera den Wunsch ab, ohne ihn.
      const opened = await openCameraStream({ video: { ...video, width: { ideal: 1920 } } }).catch((err: unknown) => {
        // Ohne Erlaubnis oder nach Zeitüberschreitung hilft ein zweiter Versuch nicht.
        if (stale() || ['NotAllowedError', 'AbortError'].includes((err as { name?: string } | null)?.name ?? '')) throw err
        return openCameraStream({ video })
      })
      if (stale()) {
        stopCameraStream(opened)
        return null
      }
      stream = opened
      return opened
    } catch (err) {
      lastError = err
      return null
    }
  }
  const byId = (id: string): MediaTrackConstraints => ({ deviceId: { exact: id } })

  const preferred = deviceId ?? readPreferredCameraId()
  // Rückkamera zuerst verlangen; Windows-Geräte melden keine Richtung, dort hilft danach die Geräteliste.
  const attempts: MediaTrackConstraints[] = [
    ...(preferred ? [byId(preferred)] : []),
    { facingMode: { exact: 'environment' } },
    { facingMode: { ideal: 'environment' } },
    {},
  ]
  let opened: MediaStream | null = null
  for (const [index, constraints] of attempts.entries()) {
    opened = await open(constraints)
    if (stale()) return
    if (opened) break
    if (index === 0 && preferred) writePreferredCameraId(null)
  }

  try {
    cameras.value = await listCameras()
  } catch {
    cameras.value = []
  }
  if (stale()) return

  if (!opened) {
    for (const camera of cameras.value) {
      opened = await open(byId(camera.deviceId))
      if (stale()) return
      if (opened) break
    }
  } else if (!preferred) {
    const rear = pickRearCamera(cameras.value)
    const currentId = opened.getVideoTracks()[0]?.getSettings().deviceId
    if (rear && rear !== currentId) {
      // Viele Windows-Tablets öffnen nicht zwei Kameras gleichzeitig: erst die Frontkamera freigeben.
      stopStream(opened)
      opened = (await open(byId(rear))) ?? (stale() ? null : await open(currentId ? byId(currentId) : {}))
      if (stale()) return
    }
  }

  if (!opened) {
    showError(localizedBarcodeScannerError(errorText(lastError), t))
    return
  }
  currentDeviceId.value = opened.getVideoTracks()[0]?.getSettings().deviceId ?? null

  try {
    const started = await reader.decodeFromStream(opened, videoEl, onScanResult)
    if (stale()) {
      started.stop()
      stopStream(opened)
    } else {
      controls = started
    }
  } catch (err) {
    stopStream(opened)
    if (!stale()) showError(localizedBarcodeScannerError(errorText(err), t))
  }
}

function errorText(err: unknown): string {
  const e = err as { name?: string; message?: string } | null
  return `${e?.name ?? ''} ${e?.message ?? ''}`.trim()
}

function showError(message: string) {
  errorMessage.value = cameras.value.length > 1 ? `${message} ${t('components.barcodeScanner.trySwitchCamera')}` : message
  emit('error', message)
}

/** Nächste Kamera (zyklisch); die Wahl gilt für diesen Browser auch beim nächsten Öffnen. */
function switchCamera() {
  if (cameras.value.length < 2) return
  const index = cameras.value.findIndex((c) => c.deviceId === currentDeviceId.value)
  const next = cameras.value[(index + 1) % cameras.value.length]!
  writePreferredCameraId(next.deviceId)
  void startScanner(next.deviceId)
}

function stopStream(target: MediaStream | null) {
  stopCameraStream(target)
  if (stream === target) stream = null
}

/** Kamera wirklich freigeben (Aufnahme-Anzeige im Tab aus); auch nach dem Aushängen, wenn das Video-Element schon weg ist. */
function stopScanner() {
  runId++
  controls?.stop()
  controls = null
  stopStream(stream)
  const videoEl = scannerVideo.value
  if (videoEl) {
    ;(videoEl.srcObject as MediaStream | null)?.getTracks?.().forEach((track) => track.stop())
    videoEl.pause()
    videoEl.srcObject = null
    videoEl.removeAttribute('src')
    videoEl.load()
  }
}

watch(
  () => props.active,
  async (active) => {
    if (active) {
      await startScanner()
      return
    }
    stopScanner()
  },
)

onMounted(async () => {
  if (props.active) {
    await startScanner()
  }
})

onUnmounted(() => {
  stopScanner()
})
</script>

<style scoped>
.scanner-panel { margin-top: 14px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 10px; background: #f9fafb; }
.scanner-video {
  width: 100%;
  max-width: 420px;
  aspect-ratio: 4 / 3;
  object-fit: cover;
  border-radius: 8px;
  background: #111827;
}
.hint { margin-top: 8px; color: #6b7280; font-size: 12px; }
.hint-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.switch-camera {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: 8px;
  padding: 6px 10px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: #fff;
  font-size: 13px;
  cursor: pointer;
}
.error { color: #b91c1c; margin-top: 12px; }
</style>
