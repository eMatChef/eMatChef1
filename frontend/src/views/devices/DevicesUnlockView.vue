<template>
  <div class="devices-gate">
    <header class="devices-gate-header">
      <EmcLogoMark size="sm" />
      <h1 class="devices-gate-title">{{ departmentName || t('devices.brand') }}</h1>
    </header>

    <ECard variant="outlined" class="devices-gate-panel">
      <ELoadingState v-if="loading" variant="inline" />

      <template v-else-if="!selected">
        <p v-if="route.query.noAccess" class="devices-gate-error" role="alert">{{ t('devices.unlock.noAccess') }}</p>
        <p class="devices-gate-lead">{{ t('devices.unlock.whoAreYou') }}</p>
        <p v-if="!users.length" class="muted">{{ t('devices.unlock.noUsers') }}</p>
        <div v-else class="devices-gate-users">
          <button
            v-for="u in users"
            :key="u.id"
            type="button"
            class="devices-gate-user"
            @click="choose(u)"
          >
            {{ u.name }}
          </button>
        </div>
      </template>

      <form v-else class="devices-gate-pin" @submit.prevent="submit">
        <p class="devices-gate-lead">{{ t('devices.unlock.pinFor', { name: selected.name }) }}</p>
        <ETextField
          id="devicesPin"
          v-model="pin"
          type="password"
          inputmode="numeric"
          autocomplete="off"
          maxlength="6"
          :label="t('devices.unlock.pinLabel')"
          autofocus
          :disabled="submitting"
        />
        <p v-if="error" class="devices-gate-error" role="alert">{{ error }}</p>
        <EButton type="submit" variant="primary" block :loading="submitting" :disabled="pin.length !== 6">
          {{ t('devices.unlock.submit') }}
        </EButton>
        <EButton variant="text" block :disabled="submitting" @click="back">{{ t('devices.unlock.otherPerson') }}</EButton>
      </form>
    </ECard>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton, ECard, ETextField } from '@/components/form/base'
import { unlockWarehouseDevice } from '@/api/warehouseDevices'
import { useAuthStore } from '@/stores/auth'
import { loadWarehouseDeviceState } from '@/utils/devicesGate'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const authStore = useAuthStore()

const loading = ref(true)
const departmentId = ref('')
const departmentName = ref('')
const users = ref<{ id: string; name: string }[]>([])
const selected = ref<{ id: string; name: string } | null>(null)
const pin = ref('')
const error = ref<string | null>(null)
const submitting = ref(false)

function choose(u: { id: string; name: string }) {
  selected.value = u
  pin.value = ''
  error.value = null
}

function back() {
  selected.value = null
  pin.value = ''
  error.value = null
}

async function submit() {
  if (!selected.value || pin.value.length !== 6) return
  submitting.value = true
  error.value = null
  try {
    await unlockWarehouseDevice(selected.value.id, pin.value)
    await authStore.loadUserSessionFromCookie()
    const redirect = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : ''
    await router.replace(redirect || `/${departmentId.value}`)
  } catch (err) {
    const status = (err as { response?: { status?: number } })?.response?.status
    error.value = status === 429 ? t('devices.unlock.locked') : status === 401 ? t('devices.unlock.wrongPin') : t('devices.unlock.failed')
    pin.value = ''
  } finally {
    submitting.value = false
  }
}

onMounted(async () => {
  const state = await loadWarehouseDeviceState(true)
  if (!state.paired) {
    await router.replace({ name: 'DevicesPair' })
    return
  }
  departmentId.value = state.department.id
  departmentName.value = state.department.name ?? ''
  users.value = state.users
  loading.value = false
})
</script>

<style scoped src="./devices-gate.css"></style>
