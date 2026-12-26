<template>
  <!-- PIN für gekoppelte Lager-Geräte (devices.); ohne PIN erscheint man dort nicht zur Auswahl. -->
  <section data-testid="devices-pin-section">
    <div class="mb-1 flex flex-wrap items-center gap-2">
      <h4 class="text-[0.82rem] font-bold text-slate-700">{{ t('settings.warehouseDevices.pin.title') }}</h4>
      <span
        v-if="hasPin !== null"
        class="rounded-full px-2 py-0.5 text-[0.72rem] font-semibold"
        :class="hasPin ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'"
      >
        {{ hasPin ? t('settings.warehouseDevices.pin.statusSet') : t('settings.warehouseDevices.pin.statusNone') }}
      </span>
    </div>
    <p class="mb-3 text-[0.82rem] text-slate-500">{{ t('settings.warehouseDevices.pin.hint') }}</p>

    <form class="flex flex-col gap-2" @submit.prevent="save">
      <ETextField
        v-model="pin"
        type="password"
        inputmode="numeric"
        autocomplete="new-password"
        maxlength="6"
        :label="t('settings.warehouseDevices.pin.label')"
        hide-details="auto"
      />
      <small v-if="pin && !valid" class="text-[0.78rem] text-red-700">{{ t('settings.warehouseDevices.pin.invalid') }}</small>
      <div class="flex flex-wrap justify-end gap-2">
        <EButton v-if="hasPin" variant="text" size="small" type="button" :disabled="busy" @click="remove">
          {{ t('settings.warehouseDevices.pin.remove') }}
        </EButton>
        <EButton variant="primary" size="small" type="submit" :loading="busy" :disabled="!valid">
          {{ hasPin ? t('settings.warehouseDevices.pin.change') : t('settings.warehouseDevices.pin.set') }}
        </EButton>
      </div>
    </form>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import { useToast } from '@/composables/useToast'
import { deleteDevicesPin, getDevicesPinStatus, setDevicesPin } from '@/api/warehouseDevices'

const { t } = useI18n()
const toast = useToast()

const hasPin = ref<boolean | null>(null)
const pin = ref('')
const busy = ref(false)
const valid = computed(() => /^\d{6}$/.test(pin.value))

async function save() {
  if (!valid.value) return
  busy.value = true
  try {
    await setDevicesPin(pin.value)
    hasPin.value = true
    pin.value = ''
    toast.success(t('settings.warehouseDevices.pin.saved'))
  } catch (err) {
    toast.error(failText(err))
  } finally {
    busy.value = false
  }
}

function failText(err: unknown): string {
  const code = (err as { response?: { data?: { error?: string } } })?.response?.data?.error
  return code === 'reauth_required' ? t('settings.warehouseDevices.pin.reauth') : t('settings.warehouseDevices.pin.failed')
}

async function remove() {
  busy.value = true
  try {
    await deleteDevicesPin()
    hasPin.value = false
  } catch (err) {
    toast.error(failText(err))
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  hasPin.value = await getDevicesPinStatus().catch(() => null)
})
</script>
