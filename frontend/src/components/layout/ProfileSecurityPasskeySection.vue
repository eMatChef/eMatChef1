<template>
  <section class="mt-5 border-t border-slate-200 pt-3" data-onboarding="profile-passkeys">
    <h4 class="mb-1 text-[0.82rem] font-bold text-slate-700">{{ t('layout.profileModal.passkeys.title') }}</h4>
    <p class="mb-3 text-[0.82rem] text-slate-500">{{ t('layout.profileModal.passkeys.hint') }}</p>

    <p v-if="!supported" class="text-[0.82rem] text-slate-600">{{ t('layout.profileModal.passkeys.unsupported') }}</p>
    <p v-else-if="loadError" class="text-[0.85rem] text-red-700">{{ loadError }}</p>
    <p v-else-if="totpEnabled === false" class="text-[0.82rem] text-slate-600">{{ t('layout.profileModal.passkeys.needsTotp') }}</p>

    <template v-else-if="totpEnabled">
      <ul v-if="passkeys.length" class="mb-3 flex flex-col gap-2">
        <li
          v-for="p in passkeys"
          :key="p.id"
          class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2"
        >
          <div class="min-w-0">
            <p class="truncate text-[0.85rem] font-semibold text-slate-800">{{ p.name }}</p>
            <p class="text-[0.75rem] text-slate-500">
              {{ t('layout.profileModal.passkeys.created', { date: formatDate(p.created_at) }) }}
              ·
              {{ p.last_used_at ? t('layout.profileModal.passkeys.lastUsed', { date: formatDate(p.last_used_at) }) : t('layout.profileModal.passkeys.neverUsed') }}
            </p>
          </div>
          <div class="flex gap-1">
            <EButton variant="text" size="small" :disabled="busy" @click="rename(p)">{{ t('layout.profileModal.passkeys.rename') }}</EButton>
            <EButton variant="text" size="small" :disabled="busy" @click="remove(p)">{{ t('layout.profileModal.passkeys.remove') }}</EButton>
          </div>
        </li>
      </ul>

      <!-- Zweiter Schritt: Name wählen und Passkey im Browser erstellen (direkt aus dem Klick, sonst blockiert Safari). -->
      <form v-if="pendingOptions" class="flex flex-col gap-2 rounded-lg border border-slate-200 px-3 py-3" @submit.prevent="create">
        <ETextField v-model="newName" :label="t('layout.profileModal.passkeys.nameLabel')" maxlength="80" hide-details="auto" autofocus />
        <div class="flex flex-wrap gap-2">
          <EButton variant="primary" size="small" type="submit" :loading="busy">{{ t('layout.profileModal.passkeys.create') }}</EButton>
          <EButton variant="text" size="small" type="button" :disabled="busy" @click="pendingOptions = null">{{ t('common.cancel') }}</EButton>
        </div>
      </form>
      <EButton v-else variant="secondary" size="small" :loading="busy" data-testid="passkey-add" @click="start">
        {{ t('layout.profileModal.passkeys.add') }}
      </EButton>
    </template>
  </section>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { useConfirm } from '@/composables/useConfirm'
import { usePrompt } from '@/composables/usePrompt'
import { getTotpStatus } from '@/api/profileTotp'
import {
  finishPasskeyRegistration,
  listPasskeys,
  removePasskey,
  renamePasskey,
  startPasskeyRegistration,
  type Passkey,
} from '@/api/profilePasskeys'
import { createPasskey, passkeysSupported } from '@/utils/passkey'

const props = defineProps<{ open?: boolean }>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const toast = useToast()
const confirm = useConfirm()
const { prompt } = usePrompt()

const supported = passkeysSupported()
const passkeys = ref<Passkey[]>([])
const totpEnabled = ref<boolean | null>(null)
const loadError = ref('')
const busy = ref(false)
const pendingOptions = ref<Record<string, unknown> | null>(null)
const newName = ref('')

const profileId = () => authStore.profileId || authStore.profile?.id || ''

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen && supported) void load()
  },
  { immediate: true },
)

function errorMessage(e: unknown, fallback: string): string {
  const err = e as { response?: { data?: { error?: string } } }
  return err.response?.data?.error || fallback
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString(locale.value)
}

async function load() {
  const id = profileId()
  if (!id) return
  loadError.value = ''
  try {
    const [status, list] = await Promise.all([getTotpStatus(id), listPasskeys(id)])
    totpEnabled.value = status.enabled
    passkeys.value = list
  } catch (e: unknown) {
    loadError.value = errorMessage(e, t('layout.profileModal.passkeys.loadError'))
  }
}

async function start() {
  const id = profileId()
  if (!id || busy.value) return
  busy.value = true
  try {
    pendingOptions.value = await startPasskeyRegistration(id)
    newName.value = ''
  } catch (e: unknown) {
    toast.error(errorMessage(e, t('layout.profileModal.passkeys.saveError')))
  } finally {
    busy.value = false
  }
}

async function create() {
  const id = profileId()
  const options = pendingOptions.value
  if (!id || !options || busy.value) return
  busy.value = true
  try {
    const credential = await createPasskey(options)
    passkeys.value = await finishPasskeyRegistration(id, credential, newName.value)
    pendingOptions.value = null
    toast.success(t('layout.profileModal.passkeys.added'))
  } catch (e: unknown) {
    // Abbruch im Browser oder abgelehnte Prüfung: die Challenge ist verbraucht, neu starten.
    pendingOptions.value = null
    toast.error(errorMessage(e, t('layout.profileModal.passkeys.createFailed')))
  } finally {
    busy.value = false
  }
}

async function rename(p: Passkey) {
  const id = profileId()
  const name = await prompt({ title: t('layout.profileModal.passkeys.rename'), placeholder: t('layout.profileModal.passkeys.nameLabel'), defaultValue: p.name, required: true })
  if (!id || name === null || !name.trim()) return
  busy.value = true
  try {
    passkeys.value = await renamePasskey(id, p.id, name)
  } catch (e: unknown) {
    toast.error(errorMessage(e, t('layout.profileModal.passkeys.saveError')))
  } finally {
    busy.value = false
  }
}

async function remove(p: Passkey) {
  const id = profileId()
  if (!id) return
  const ok = await confirm.confirm({
    title: t('layout.profileModal.passkeys.removeTitle'),
    message: t('layout.profileModal.passkeys.removeMessage', { name: p.name }),
    confirmText: t('layout.profileModal.passkeys.remove'),
    variant: 'danger',
  })
  if (!ok) return
  busy.value = true
  try {
    passkeys.value = await removePasskey(id, p.id)
    toast.success(t('layout.profileModal.passkeys.removed'))
  } catch (e: unknown) {
    toast.error(errorMessage(e, t('layout.profileModal.passkeys.saveError')))
  } finally {
    busy.value = false
  }
}
</script>
