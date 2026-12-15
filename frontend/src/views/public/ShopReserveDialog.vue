<template>
  <EDialog :model-value="modelValue" :title="t('grossanlass.shop.public.reserve')" :max-width="460" @update:model-value="emit('update:modelValue', $event)">
    <template v-if="done">
      <p data-testid="shop-reserved">{{ t('grossanlass.shop.public.reserved', { days: 7 }) }}</p>
    </template>
    <form v-else class="form" @submit.prevent="submit">
      <ETextField v-model="form.name" :label="t('grossanlass.shop.public.name')" hide-details density="compact" />
      <ETextField v-model="form.email" type="email" :label="t('grossanlass.shop.public.email')" hide-details density="compact" />
      <ETextField v-model="form.phone" :label="t('grossanlass.shop.public.phone')" hide-details density="compact" />
      <ETextField v-model="form.address" :label="t('grossanlass.shop.public.address')" hide-details density="compact" />
      <ETextField v-model="form.quantity" type="number" min="1" :label="t('grossanlass.shop.public.quantity')" hide-details density="compact" />
      <p v-if="formError" class="error" role="alert">{{ formError }}</p>
    </form>
    <template #actions>
      <EButton variant="secondary" @click="emit('update:modelValue', false)">{{ done ? t('common.close') : t('common.cancel') }}</EButton>
      <EButton v-if="!done" variant="primary" :loading="busy" data-testid="shop-submit" @click="submit">{{ t('grossanlass.shop.public.send') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, EDialog, ETextField } from '@/components/form/base'
import { reserveInPublicShop } from '@/api/grossanlassShop'

// Reservierungsformular des öffentlichen Shops (Übersicht und Angebotsseite).
const props = defineProps<{ modelValue: boolean; departmentId: string; offerId: string; member?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [boolean]; reserved: [] }>()
const { t } = useI18n()
const done = ref(false)
const busy = ref(false)
const formError = ref('')
const form = reactive({ name: '', email: '', phone: '', address: '', quantity: '1' })

watch(() => props.modelValue, (open) => {
  if (open) {
    done.value = false
    formError.value = ''
  }
})

async function submit() {
  busy.value = true
  formError.value = ''
  try {
    await reserveInPublicShop(props.departmentId, props.offerId, { ...form, quantity: Number(form.quantity) }, props.member)
    done.value = true
    emit('reserved')
  } catch (e: unknown) {
    formError.value = (e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.shop.public.error')
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.form { display: grid; gap: 10px; }
.error { color: #b3261e; margin: 0; }
</style>
