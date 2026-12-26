<template>
  <section class="mt-5 border-t border-slate-200 pt-3" data-onboarding="profile-security-mails">
    <h4 class="mb-1 text-[0.82rem] font-bold text-slate-700">{{ t('layout.profileModal.securityMails.title') }}</h4>
    <p class="mb-2 text-[0.82rem] text-slate-500">{{ t('layout.profileModal.securityMails.hint') }}</p>
    <ESwitch
      v-model="newDeviceLogin"
      :label="t('layout.profileModal.securityMails.newDevice')"
      :disabled="busy || newDeviceLogin === null"
      hide-details
      data-testid="security-mail-new-device"
      @update:model-value="save"
    />
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ESwitch } from '@/components/form/base'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { getSecurityNotifications, setSecurityNotifications } from '@/api/profileSecurity'

const { t } = useI18n()
const authStore = useAuthStore()
const toast = useToast()

const newDeviceLogin = ref<boolean | null>(null)
const busy = ref(false)
const profileId = () => authStore.profileId || authStore.profile?.id || ''

onMounted(async () => {
  const id = profileId()
  if (!id) return
  try {
    newDeviceLogin.value = (await getSecurityNotifications(id)).new_device_login
  } catch {
    toast.error(t('layout.profileModal.securityMails.loadError'))
  }
})

async function save(value: boolean | null) {
  const id = profileId()
  if (!id || value === null) return
  busy.value = true
  try {
    newDeviceLogin.value = (await setSecurityNotifications(id, value)).new_device_login
    toast.success(t('layout.profileModal.securityMails.saved'))
  } catch {
    newDeviceLogin.value = !value
    toast.error(t('layout.profileModal.securityMails.saveError'))
  } finally {
    busy.value = false
  }
}
</script>
