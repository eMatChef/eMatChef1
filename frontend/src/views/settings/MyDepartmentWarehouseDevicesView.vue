<template>
  <div class="settings-page">
    <div class="header">
      <h1>{{ t('settings.warehouseDevices.title') }}</h1>
      <p class="description">{{ t('settings.warehouseDevices.description') }}</p>
      <p class="muted">
        {{ t('settings.warehouseDevices.howTo') }}
        <a :href="devicesUrl" target="_blank" rel="noopener">{{ devicesUrl }}</a>
      </p>
    </div>

    <div v-if="forbidden" class="card">
      <p class="muted">{{ t('settings.warehouseDevices.noPermission') }}</p>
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
      <EButton variant="secondary" size="small" :loading="revoking === d.id" @click="revoke(d.id)">
        {{ t('settings.warehouseDevices.revoke') }}
      </EButton>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton } from '@/components/form/base'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'
import { listWarehouseDevices, revokeWarehouseDevice, type WarehouseDeviceRow } from '@/api/warehouseDevices'
import { buildDevicesUrl } from '@/utils/devicesHost'

const route = useRoute()
const { t } = useI18n()
const confirm = useConfirm()
const toast = useToast()

const departmentId = computed(() => String(route.params.departmentId || ''))
const devicesUrl = computed(() => buildDevicesUrl('/'))
const devices = ref<WarehouseDeviceRow[]>([])
const loading = ref(true)
const forbidden = ref(false)
const revoking = ref<string | null>(null)

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('de-CH', { dateStyle: 'short', timeStyle: 'short' })
}

async function load() {
  loading.value = true
  try {
    devices.value = await listWarehouseDevices(departmentId.value)
  } catch (err) {
    forbidden.value = (err as { response?: { status?: number } })?.response?.status === 403
  } finally {
    loading.value = false
  }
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

onMounted(load)
</script>
