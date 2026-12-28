<template>
  <div class="settings-page">
    <div class="header">
      <div class="header-row">
        <h1>{{ t('settings.warehouseDevices.title') }}</h1>
        <EButton v-if="canManage" variant="primary" @click="addOpen = true">
          {{ t('settings.warehouseDevices.add') }}
        </EButton>
      </div>
      <p class="description">{{ t('settings.warehouseDevices.description') }}</p>
    </div>

    <EDialog v-model="addOpen" :max-width="520" :title="t('settings.warehouseDevices.add')">
      <h3 class="section-heading">{{ t('settings.warehouseDevices.otherDevice') }}</h3>
      <p class="muted">
        {{ t('settings.warehouseDevices.howTo') }}
        <strong>{{ devicesUrl }}</strong>
      </p>
      <BarcodeScannerPanel :active="addOpen" mode="qr" :hint="t('settings.warehouseDevices.scanHint')" @detected="pairByScan" />
      <p v-if="scanError" class="scan-error" role="alert">{{ scanError }}</p>
      <form class="code-row" @submit.prevent="pairByCode">
        <ETextField v-model="pairCode" :label="t('settings.warehouseDevices.codeLabel')" maxlength="4" autocomplete="off" hide-details />
        <EButton type="submit" variant="primary" :disabled="pairCode.trim().length !== 4">
          {{ t('settings.warehouseDevices.codeContinue') }}
        </EButton>
      </form>
      <h3 class="section-heading section-heading--next">{{ t('settings.warehouseDevices.thisDevice') }}</h3>
      <p class="muted">{{ t('settings.warehouseDevices.thisDeviceHint') }}</p>
      <EButton variant="secondary" :href="devicesUrl" target="_blank" rel="noopener">
        {{ t('settings.warehouseDevices.thisDeviceOpen') }}
      </EButton>
    </EDialog>

    <h2 class="section-heading">{{ t('settings.warehouseDevices.listTitle') }}</h2>
    <p v-if="devices.length" class="muted">{{ t('settings.warehouseDevices.pin.hint') }}</p>
    <div v-if="failed" class="card">
      <p class="muted">{{ failed }}</p>
    </div>
    <ELoadingState v-else-if="loading" variant="inline" />
    <div v-else-if="!devices.length" class="card">
      <p class="muted">{{ t('settings.warehouseDevices.empty') }}</p>
    </div>
    <div v-for="d in devices" v-else :key="d.id" class="card">
      <h3 class="section-heading">{{ d.name }}</h3>
      <p class="muted">
        {{ t('settings.warehouseDevices.pairedBy', { name: d.created_by || '–', date: formatDate(d.created_at) }) }}
        · {{ t('settings.warehouseDevices.validUntil', { date: formatDate(d.expires_at) }) }}
      </p>
      <p class="muted">
        {{
          d.last_unlock_at
            ? t('settings.warehouseDevices.lastUnlock', { name: d.last_unlock_by || '–', date: formatDate(d.last_unlock_at) })
            : t('settings.warehouseDevices.neverUnlocked')
        }}
      </p>
      <EButton v-if="canManage" variant="secondary" size="small" :loading="revoking === d.id" @click="revoke(d.id)">
        {{ t('settings.warehouseDevices.revoke') }}
      </EButton>
      <DevicesPinSection :department-id="departmentId" :device="d" @changed="load" />
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import BarcodeScannerPanel from '@/components/common/BarcodeScannerPanel.vue'
import DevicesPinSection from '@/components/settings/DevicesPinSection.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton, EDialog, ETextField } from '@/components/form/base'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'
import { listWarehouseDevices, revokeWarehouseDevice, type WarehouseDeviceRow } from '@/api/warehouseDevices'
import { buildDevicesUrl } from '@/utils/devicesHost'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const confirm = useConfirm()
const toast = useToast()

const departmentId = computed(() => String(route.params.departmentId || ''))
const devicesUrl = computed(() => buildDevicesUrl('/'))
const devices = ref<WarehouseDeviceRow[]>([])
const loading = ref(true)
const addOpen = ref(false)
const pairCode = ref('')
const canManage = ref(false)
const failed = ref('')
const scanError = ref('')
const revoking = ref<string | null>(null)

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' })
}

async function load() {
  try {
    const list = await listWarehouseDevices(departmentId.value)
    devices.value = list.devices
    canManage.value = list.can_manage
    failed.value = ''
  } catch (err) {
    const status = (err as { response?: { status?: number } })?.response?.status
    failed.value = t(status === 403 ? 'settings.warehouseDevices.noPermission' : 'settings.warehouseDevices.loadFailed')
  } finally {
    loading.value = false
  }
}

watch(addOpen, () => { scanError.value = '' })

/** Aus dem QR-Code nur das Token übernehmen, nie eine fremde Adresse öffnen. */
function pairByScan({ text }: { text: string }) {
  const token = /\/connect-device\/([\w-]+)/.exec(text)?.[1]
  if (!token) {
    scanError.value = t('settings.warehouseDevices.scanInvalid')
    return
  }
  addOpen.value = false
  return router.push(`/connect-device/${token}`)
}

/** Kurzcode statt QR-Token: gleiche Freigabeseite wie nach dem Scannen. */
function pairByCode() {
  return router.push(`/connect-device/${encodeURIComponent(pairCode.value.trim().toUpperCase())}`)
}

async function revoke(deviceId: string) {
  if (!(await confirm.confirm({ title: t('settings.warehouseDevices.revoke'), message: t('settings.warehouseDevices.revokeConfirm'), variant: 'warning' }))) return
  revoking.value = deviceId
  try {
    await revokeWarehouseDevice(departmentId.value, deviceId)
    devices.value = devices.value.filter((d) => d.id !== deviceId)
  } catch {
    toast.error(t('settings.warehouseDevices.revokeFailed'))
  } finally {
    revoking.value = null
  }
}

// Das Gerät holt die Freigabe erst nach 2 Sekunden ab und steht dann in der Liste; koppelt man in einem anderen Tab, lädt der Fokus neu.
let reload: ReturnType<typeof setTimeout> | undefined
onMounted(() => {
  void load()
  if (route.query.paired) reload = setTimeout(load, 4000)
  window.addEventListener('focus', load)
})
onBeforeUnmount(() => {
  clearTimeout(reload)
  window.removeEventListener('focus', load)
})
</script>

<style scoped>
.settings-page { display: flex; flex-direction: column; gap: 16px; }
.header-row { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; }
.header h1 { margin: 0; font-size: 24px; }
.description, .muted { color: #6b7280; }
.card { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; }
.card .muted { margin-bottom: 8px; }
.section-heading { margin: 0 0 6px; font-size: 16px; }
.section-heading--next { margin-top: 24px; }
.scan-error { color: #b91c1c; margin-top: 8px; }
.code-row { display: flex; gap: 8px; align-items: center; margin-top: 12px; }
</style>
