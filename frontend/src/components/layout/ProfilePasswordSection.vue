<template>
  <section class="mt-5 border-t border-slate-200 pt-3" data-onboarding="profile-password" data-testid="password-section">
    <div class="mb-1 flex flex-wrap items-center gap-2">
      <h4 class="text-[0.82rem] font-bold text-slate-700">{{ t('layout.profileModal.password.title') }}</h4>
      <span
        v-if="hasPassword !== null"
        class="rounded-full px-2 py-0.5 text-[0.72rem] font-semibold"
        :class="hasPassword ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'"
        data-testid="password-status"
      >
        {{ hasPassword ? t('layout.profileModal.password.statusSet') : t('layout.profileModal.password.statusNone') }}
      </span>
    </div>
    <p class="mb-3 text-[0.82rem] text-slate-500">
      {{ hasPassword === false ? t('layout.profileModal.password.hintNone') : t('layout.profileModal.password.hintSet') }}
    </p>

    <!-- Konto mit Passwort: ändern (altes Passwort) oder entfernen -->
    <form v-if="hasPassword" class="flex flex-col gap-2" data-testid="password-change-form" @submit.prevent="change">
      <ETextField v-model="form.current" type="password" autocomplete="current-password" :label="t('layout.profileModal.currentPassword')" hide-details="auto" />
      <ETextField v-model="form.next" type="password" autocomplete="new-password" :label="t('layout.profileModal.newPassword')" :placeholder="t('layout.profileModal.newPasswordPlaceholder')" hide-details="auto" />
      <ETextField v-model="form.confirm" type="password" autocomplete="new-password" :label="t('layout.profileModal.confirmNewPassword')" hide-details="auto" />
      <small v-if="inlineError" class="text-[0.78rem] text-red-700">{{ inlineError }}</small>
      <div class="flex flex-wrap justify-end gap-2">
        <EButton v-if="canRemove" variant="text" size="small" type="button" :disabled="busy" data-testid="password-remove" @click="remove">
          {{ t('layout.profileModal.password.remove') }}
        </EButton>
        <EButton variant="primary" size="small" type="submit" :loading="busy" :disabled="!form.current || !!inlineError || !form.next">
          {{ t('layout.profileModal.password.change') }}
        </EButton>
      </div>
      <small v-if="!canRemove" class="text-[0.75rem] text-slate-500">{{ t('layout.profileModal.password.removeHint') }}</small>
    </form>

    <!-- Konto ohne Passwort: Code an die Hauptadresse, dann festlegen -->
    <div v-else-if="hasPassword === false" class="flex flex-col gap-2" data-testid="password-set">
      <EButton v-if="!codeSentTo" variant="secondary" size="small" class="self-start" :loading="busy" data-testid="password-send-code" @click="sendCode">
        {{ t('layout.profileModal.password.set') }}
      </EButton>
      <form v-else class="flex flex-col gap-2" @submit.prevent="setWithCode">
        <p class="text-[0.82rem] text-slate-600">{{ t('layout.profileModal.password.codeSent', { email: codeSentTo }) }}</p>
        <ETextField v-model="form.code" autocomplete="one-time-code" :label="t('layout.profileModal.password.code')" hide-details="auto" data-testid="password-code" />
        <ETextField v-model="form.next" type="password" autocomplete="new-password" :label="t('layout.profileModal.newPassword')" :placeholder="t('layout.profileModal.newPasswordPlaceholder')" hide-details="auto" />
        <ETextField v-model="form.confirm" type="password" autocomplete="new-password" :label="t('layout.profileModal.confirmNewPassword')" hide-details="auto" />
        <small v-if="inlineError" class="text-[0.78rem] text-red-700">{{ inlineError }}</small>
        <div class="flex flex-wrap justify-end gap-2">
          <EButton variant="text" size="small" type="button" :disabled="busy" @click="sendCode">{{ t('layout.profileModal.password.sendCode') }}</EButton>
          <EButton variant="primary" size="small" type="submit" :loading="busy" :disabled="!form.code.trim() || !form.next || !!inlineError">
            {{ t('layout.profileModal.password.save') }}
          </EButton>
        </div>
      </form>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { useConfirm } from '@/composables/useConfirm'
import { changePassword } from '@/api/auth'
import { getExternalIdentities, removePassword, requestPasswordCode, setPasswordWithCode, type ExternalIdentities } from '@/api/profileSecurity'

/** Gleiches Signal wie beim Trennen einer Identität: andere Anzeigen der Anmeldung laden neu. */
const LOGIN_CHANGED_EVENT = 'emc-profile-identities-changed'

const { t, te } = useI18n()
const authStore = useAuthStore()
const toast = useToast()
const confirm = useConfirm()

const hasPassword = ref<boolean | null>(null)
const identityCount = ref(0)
const busy = ref(false)
const codeSentTo = ref('')
const form = reactive({ current: '', next: '', confirm: '', code: '' })

const canRemove = computed(() => identityCount.value > 0)
const inlineError = computed(() => {
  if (!form.next && !form.confirm) return ''
  if (form.next.length < 8) return t('layout.passwordValidation.minLength')
  if (form.next !== form.confirm) return t('layout.passwordValidation.mismatch')
  return ''
})

const profileId = () => authStore.profileId || authStore.profile?.id || ''

function apply(data: ExternalIdentities) {
  hasPassword.value = data.has_password
  identityCount.value = data.identities.length
}

async function load() {
  const id = profileId()
  if (!id) return
  try {
    apply(await getExternalIdentities(id))
  } catch {
    hasPassword.value = null
  }
}

function errorText(e: unknown): string {
  const data = (e as { response?: { data?: { error?: string } } }).response?.data
  const key = `layout.profileModal.password.errors.${data?.error ?? ''}`
  if (data?.error && te(key)) return t(key)
  return data?.error || t('layout.profileModal.password.errors.generic')
}

function reset() {
  Object.assign(form, { current: '', next: '', confirm: '', code: '' })
  codeSentTo.value = ''
}

function changed() {
  window.dispatchEvent(new CustomEvent(LOGIN_CHANGED_EVENT))
}

async function run(fn: () => Promise<void>) {
  if (busy.value) return
  busy.value = true
  try {
    await fn()
  } catch (e: unknown) {
    toast.error(errorText(e))
  } finally {
    busy.value = false
  }
}

const sendCode = () =>
  run(async () => {
    codeSentTo.value = (await requestPasswordCode(profileId())).sent_to
  })

const setWithCode = () =>
  run(async () => {
    apply(await setPasswordWithCode(profileId(), { code: form.code.trim(), new_password: form.next, confirm_new_password: form.confirm }))
    reset()
    toast.success(t('layout.profileModal.password.setDone'))
    changed()
  })

const change = () =>
  run(async () => {
    await changePassword(profileId(), { current_password: form.current, new_password: form.next, confirm_new_password: form.confirm })
    reset()
    toast.success(t('layout.profileModal.password.changed'))
  })

async function remove() {
  if (!form.current) {
    toast.error(t('layout.profileModal.password.errors.current_password_invalid'))
    return
  }
  const ok = await confirm.confirm({
    title: t('layout.profileModal.password.removeConfirmTitle'),
    message: t('layout.profileModal.password.removeConfirmMessage'),
    confirmText: t('layout.profileModal.password.remove'),
    cancelText: t('common.cancel'),
    variant: 'danger',
  })
  if (!ok) return
  await run(async () => {
    apply(await removePassword(profileId(), form.current))
    reset()
    toast.success(t('layout.profileModal.password.removed'))
    changed()
  })
}

onMounted(() => {
  void load()
  window.addEventListener(LOGIN_CHANGED_EVENT, load)
})
onBeforeUnmount(() => window.removeEventListener(LOGIN_CHANGED_EVENT, load))
</script>
