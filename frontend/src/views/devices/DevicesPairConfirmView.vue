<template>
  <div class="devices-gate">
    <header class="devices-gate-header">
      <EmcLogoMark size="sm" />
      <h1 class="devices-gate-title">{{ t('devices.pairConfirm.title') }}</h1>
    </header>

    <ELoadingState v-if="loading" variant="inline" />

    <ECard v-else-if="done" variant="outlined" class="devices-gate-panel">
      <p class="devices-gate-lead">{{ t('devices.pairConfirm.done') }}</p>
      <EButton variant="secondary" block @click="toList">{{ t('devices.pairConfirm.toList') }}</EButton>
    </ECard>

    <ECard v-else-if="requestError" variant="outlined" class="devices-gate-panel">
      <p class="devices-gate-error">{{ requestError }}</p>
    </ECard>

    <ECard v-else variant="outlined" class="devices-gate-panel">
      <p>{{ t('devices.pairConfirm.verify') }}</p>
      <p class="devices-gate-code">{{ userCode }}</p>

      <p v-if="!departments.length" class="muted">{{ t('devices.pairConfirm.noDepartments') }}</p>
      <template v-else>
        <ESelect
          v-model="departmentId"
          :items="departments.map((d) => ({ value: d.id, title: d.name }))"
          :label="t('devices.pairConfirm.department')"
          hide-details
        />
        <ETextField v-model="name" :label="t('devices.pairConfirm.name')" :placeholder="t('devices.pairConfirm.namePlaceholder')" />
        <p v-if="submitError" class="devices-gate-error">{{ submitError }}</p>
        <!-- Ohne Passkey/TOTP: Freigabe nur mit frischer Anmeldung (höchstens 10 Minuten alt). -->
        <EButton v-if="reauthRequired" variant="secondary" block @click="reauth">{{ t('devices.pairConfirm.reauth') }}</EButton>
        <EButton variant="primary" block :disabled="!departmentId || submitting" :loading="submitting" @click="confirm">
          {{ t('devices.pairConfirm.confirm') }}
        </EButton>
      </template>
    </ECard>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton, ECard, ESelect, ETextField } from '@/components/form/base'
import { approveWarehousePairing, getWarehousePairing } from '@/api/warehouseDevices'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const reauthRequired = ref(false)
const { t } = useI18n()

const token = computed(() => String(route.params.token || ''))
const loading = ref(true)
const done = ref(false)
const requestError = ref<string | null>(null)
const submitError = ref<string | null>(null)
const submitting = ref(false)
const userCode = ref('')
const departments = ref<{ id: string; name: string }[]>([])
const departmentId = ref<string | null>(null)
const name = ref('')

function statusOf(err: unknown): number | undefined {
  return (err as { response?: { status?: number } })?.response?.status
}

async function confirm() {
  if (!departmentId.value) return
  submitting.value = true
  submitError.value = null
  try {
    await approveWarehousePairing(token.value, departmentId.value, name.value)
    done.value = true
  } catch (err) {
    const status = statusOf(err)
    const code = (err as { response?: { data?: { error?: string } } })?.response?.data?.error
    reauthRequired.value = code === 'reauth_required'
    if (reauthRequired.value) submitError.value = t('devices.pairConfirm.reauthHint')
    else if (status === 403) submitError.value = t('devices.pairConfirm.forbidden')
    else if (status === 410) requestError.value = t('devices.pairConfirm.expired')
    else submitError.value = t('devices.pairConfirm.failed')
  } finally {
    submitting.value = false
  }
}

function toList() {
  const area = authStore.isDepartmentGrossanlass(departmentId.value) ? 'ga' : 'dep'
  return router.push(`/${departmentId.value}/${area}/settings/my-department/warehouse-devices?paired=1`)
}

async function reauth() {
  await authStore.logout()
  await router.push({ path: '/login', query: { redirect: route.fullPath } })
}

onMounted(async () => {
  try {
    const info = await getWarehousePairing(token.value)
    userCode.value = info.user_code
    departments.value = info.departments
    departmentId.value = info.departments.length === 1 ? info.departments[0]!.id : null
  } catch (err) {
    requestError.value = statusOf(err) === 410 ? t('devices.pairConfirm.expired') : t('devices.pairConfirm.failed')
  } finally {
    loading.value = false
  }
})
</script>

<style scoped src="./devices-gate.css"></style>
