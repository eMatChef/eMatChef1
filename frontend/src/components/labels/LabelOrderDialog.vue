<template>
  <EDialog v-model="open" :title="t('namedLabels.order')" :max-width="720">
    <ELoadingState v-if="!cart" variant="inline" :message="t('common.loading')" />
    <LabelObjectPicker v-else :key="version" :department-id="departmentId" :objects="matching" :products="cart.products" @added="cart = $event" @changed="load" />
    <template #actions>
      <a v-if="cart?.items.length" :href="getShopHostUrl(`/shop?area=labels&department=${departmentId}&view=cart`)" target="_blank" rel="noopener">{{ t('namedLabels.toCart', { count: cart.labels }) }}</a>
      <EButton variant="secondary" @click="open = false">{{ t('common.close') }}</EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getLabelCart, getLabelObjects, type LabelCart, type LabelObject } from '@/api/labelShop'
import { EButton, EDialog } from '@/components/form/base'
import LabelObjectPicker from '@/components/labels/LabelObjectPicker.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { useToast } from '@/composables/useToast'
import { getShopHostUrl } from '@/utils/shopHost'

/** «Etiketten bestellen» in der App: `match` wählt die Objekte der Ansicht, die Bestellung schliesst man im Shop ab. */
const props = defineProps<{ departmentId: string; match: (object: LabelObject) => boolean }>()
const open = defineModel<boolean>({ required: true })
const { t } = useI18n()
const toast = useToast()
const cart = ref<LabelCart | null>(null)
const objects = ref<LabelObject[]>([])
/** Neue Objekte bauen die Auswahl neu auf. */
const version = ref(0)
const matching = computed(() => objects.value.filter(props.match))

async function load(): Promise<void> {
  try {
    const [loaded, current] = await Promise.all([getLabelObjects(props.departmentId), getLabelCart(props.departmentId)])
    objects.value = loaded
    cart.value = current
    version.value += 1
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
    open.value = false
  }
}

watch(open, (value) => {
  if (!value) return
  cart.value = null
  void load()
}, { immediate: true })
</script>

<style scoped>
a { color: #047857; text-decoration: underline; }
</style>
