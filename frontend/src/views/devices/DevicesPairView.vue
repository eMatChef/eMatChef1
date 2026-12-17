<template>
  <div class="devices-gate">
    <header class="devices-gate-header">
      <EmcLogoMark size="sm" />
      <h1 class="devices-gate-title">{{ t('devices.pair.title') }}</h1>
    </header>

    <ECard variant="outlined" class="devices-gate-panel">
      <p class="devices-gate-lead">{{ t('devices.pair.lead') }}</p>
      <div class="devices-gate-qr">
        <img v-if="qrDataUrl" :src="qrDataUrl" :alt="t('devices.pair.qrAlt')" width="240" height="240" />
        <span v-else-if="startError" class="devices-gate-error">{{ startError }}</span>
        <span v-else class="muted">{{ t('devices.pair.preparing') }}</span>
      </div>
      <p v-if="userCode" class="devices-gate-code-label">
        {{ t('devices.pair.verifyCode') }}
        <strong class="devices-gate-code">{{ userCode }}</strong>
      </p>
      <ol class="devices-gate-steps">
        <li>{{ t('devices.pair.step1') }}</li>
        <li>{{ t('devices.pair.step2') }}</li>
        <li>{{ t('devices.pair.step3') }}</li>
      </ol>
      <!-- Eigenes Handy: QR lässt sich nicht selbst scannen, darum direkt auf diesem Gerät freigeben. -->
      <a v-if="pairUrl" :href="pairUrl" target="_blank" rel="noopener" class="devices-gate-link">
        {{ t('devices.pair.sameDevice') }}
      </a>
    </ECard>
  </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import QRCode from 'qrcode'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import { ECard } from '@/components/form/base'
import { pollWarehousePairing, startWarehousePairing, type WarehousePairingStart } from '@/api/warehouseDevices'
import { forgetWarehouseDeviceState } from '@/utils/devicesGate'

const RETRY_AFTER_ERROR_MS = 10_000

const router = useRouter()
const { t } = useI18n()

const qrDataUrl = ref('')
const pairUrl = ref('')
const userCode = ref('')
const startError = ref<string | null>(null)

let pairing: WarehousePairingStart | null = null
let timer: ReturnType<typeof setTimeout> | null = null
let stopped = false

function schedule(fn: () => void, ms: number) {
  if (stopped) return
  timer = setTimeout(fn, ms)
}

async function start() {
  if (stopped) return
  pairing = null
  try {
    const next = await startWarehousePairing()
    qrDataUrl.value = await QRCode.toDataURL(next.pair_url, { width: 480, margin: 2 })
    pairUrl.value = next.pair_url
    userCode.value = next.user_code
    startError.value = null
    pairing = next
    schedule(poll, next.poll_interval_seconds * 1000)
  } catch {
    startError.value = t('devices.pair.startError')
    schedule(start, RETRY_AFTER_ERROR_MS)
  }
}

async function poll() {
  if (stopped || !pairing) return
  const current = pairing
  try {
    const result = await pollWarehousePairing(current.request_id, current.poll_secret)
    if (result.status === 'approved') {
      stopped = true
      forgetWarehouseDeviceState()
      await router.replace({ name: 'DevicesUnlock' })
      return
    }
    if (result.status === 'pending') {
      schedule(poll, current.poll_interval_seconds * 1000)
      return
    }
    qrDataUrl.value = ''
    pairUrl.value = ''
    userCode.value = ''
    void start()
  } catch {
    schedule(poll, RETRY_AFTER_ERROR_MS)
  }
}

onMounted(() => void start())

onBeforeUnmount(() => {
  stopped = true
  if (timer) clearTimeout(timer)
})
</script>

<style scoped src="./devices-gate.css"></style>
