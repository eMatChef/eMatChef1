<template>
  <!-- Eigener PIN für genau dieses Lager-Gerät; ohne PIN erscheint man dort nicht zur Auswahl. mw/dc setzen PINs anderer zurück. -->
  <section class="mt-3 border-t border-slate-200 pt-3" data-testid="devices-pin-section">
    <div class="mb-2 flex flex-wrap items-center gap-2">
      <h4 class="text-[0.9rem] font-bold text-slate-700">{{ t('settings.warehouseDevices.pin.title') }}</h4>
      <span
        class="rounded-full px-2 py-0.5 text-[0.72rem] font-semibold"
        :class="device.has_my_pin ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700'"
      >
        {{ device.has_my_pin ? t('settings.warehouseDevices.pin.statusSet') : t('settings.warehouseDevices.pin.statusNone') }}
      </span>
    </div>

    <form v-if="editing" class="flex flex-col gap-2" @submit.prevent="save">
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
      <div class="flex flex-wrap gap-2">
        <EButton variant="primary" size="small" type="submit" :loading="busy" :disabled="!valid">{{ t('common.save') }}</EButton>
        <EButton variant="text" size="small" type="button" :disabled="busy" @click="close">{{ t('common.cancel') }}</EButton>
      </div>
    </form>
    <div v-else class="flex flex-wrap gap-2">
      <EButton variant="secondary" size="small" @click="editing = true">
        {{ device.has_my_pin ? t('settings.warehouseDevices.pin.change') : t('settings.warehouseDevices.pin.set') }}
      </EButton>
      <EButton v-if="device.has_my_pin && userId" variant="text" size="small" :disabled="busy" @click="remove(userId)">
        {{ t('settings.warehouseDevices.pin.remove') }}
      </EButton>
    </div>

    <template v-if="others.length">
      <h4 class="mb-1 mt-3 text-[0.9rem] font-bold text-slate-700">{{ t('settings.warehouseDevices.pin.others') }}</h4>
      <ul class="m-0 list-none p-0">
        <li v-for="u in others" :key="u.id" class="flex flex-wrap items-center justify-between gap-2">
          <span>{{ u.name }}</span>
          <EButton variant="text" size="small" :disabled="busy" @click="reset(u)">{{ t('settings.warehouseDevices.pin.reset') }}</EButton>
        </li>
      </ul>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, ETextField } from '@/components/form/base'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'
import { deleteDevicePin, setDevicePin, type WarehouseDeviceRow } from '@/api/warehouseDevices'
import { useAuthStore } from '@/stores/auth'

const props = defineProps<{ departmentId: string; device: WarehouseDeviceRow }>()
const emit = defineEmits<{ changed: [] }>()

const { t } = useI18n()
const toast = useToast()
const confirm = useConfirm()
const authStore = useAuthStore()

const userId = computed(() => authStore.userId)
const others = computed(() => props.device.pin_users.filter((u) => u.id !== userId.value))
const editing = ref(false)
const pin = ref('')
const busy = ref(false)
const valid = computed(() => /^\d{6}$/.test(pin.value))

function close() {
  editing.value = false
  pin.value = ''
}

async function run(action: () => Promise<void>, success: string) {
  busy.value = true
  try {
    await action()
    close()
    toast.success(success)
    emit('changed')
  } catch (err) {
    const code = (err as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(code === 'reauth_required' ? t('settings.warehouseDevices.pin.reauth') : t('settings.warehouseDevices.pin.failed'))
  } finally {
    busy.value = false
  }
}

async function save() {
  if (!valid.value) return
  await run(() => setDevicePin(props.departmentId, props.device.id, pin.value), t('settings.warehouseDevices.pin.saved'))
}

async function remove(id: string) {
  await run(() => deleteDevicePin(props.departmentId, props.device.id, id), t('settings.warehouseDevices.pin.removed'))
}

async function reset(u: { id: string; name: string }) {
  const message = t('settings.warehouseDevices.pin.resetConfirm', { name: u.name, device: props.device.name })
  if (await confirm.confirm({ title: t('settings.warehouseDevices.pin.reset'), message, variant: 'warning' })) await remove(u.id)
}
</script>
