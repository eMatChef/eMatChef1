<template>
  <EDialog v-model="open" :title="item ? t('grossanlass.rueckbau.decide.title', { name: item.name }) : ''" max-width="560">
    <form v-if="item" class="decide" @submit.prevent="save">
      <p class="decide__meta">
        {{ t('grossanlass.rueckbau.openQty', { n: item.open, total: item.quantity }) }}
        <template v-if="item.holder"> · {{ item.holder }}</template>
      </p>
      <p class="decide__meta">{{ t('grossanlass.rueckbau.decide.hint') }}</p>
      <p v-if="item.resale" class="decide__meta">{{ t('grossanlass.rueckbau.decide.resaleHint') }}</p>

      <div v-for="way in item.ways" :key="way" class="decide__way">
        <ETextField
          v-model="qty[way]"
          type="number"
          min="0"
          :max="item.open"
          :label="wayLabel(way)"
          hide-details
          :data-testid="`ga-teardown-${way}`"
        />
        <ETextField
          v-if="NEEDS_REASON.includes(way) && amount(way) > 0"
          v-model="reason[way]"
          :label="t('grossanlass.rueckbau.decide.reason')"
          hide-details
          :data-testid="`ga-teardown-reason-${way}`"
        />
        <ESelect
          v-else-if="way === 'returned_to_store' && amount(way) > 0 && placeItems.length"
          v-model="placeId"
          :items="placeItems"
          clearable
          :label="t('grossanlass.rueckbau.decide.place')"
          hide-details
        />
      </div>

      <p class="decide__sum" :class="{ 'decide__sum--bad': sum > item.open }" aria-live="polite">
        {{ t('grossanlass.rueckbau.decide.sum', { sum, open: item.open }) }}
      </p>
    </form>
    <template #actions>
      <EButton variant="secondary" @click="open = false">{{ t('common.cancel') }}</EButton>
      <EButton variant="primary" :loading="busy" :disabled="!valid" data-testid="ga-teardown-save" @click="save">
        {{ t('grossanlass.rueckbau.decide.confirm') }}
      </EButton>
    </template>
  </EDialog>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton, EDialog, ESelect, ETextField } from '@/components/form/base'
import type { GaTeardownItem, GaTeardownPart, GaTeardownWay } from '@/api/grossanlassTeardown'
import type { GaStoragePlaceOption } from '@/views/grossanlass/wareneingang/gaStoragePlaces'

const NEEDS_REASON: GaTeardownWay[] = ['consumed', 'lost', 'disposed']

const props = defineProps<{ item: GaTeardownItem | null; places: GaStoragePlaceOption[]; busy: boolean }>()
const emit = defineEmits<{ close: []; save: [parts: GaTeardownPart[]] }>()
const { t } = useI18n()

const open = computed({
  get: () => props.item !== null,
  set: (value: boolean) => { if (!value) emit('close') },
})
const placeItems = computed(() => props.places.map((place) => ({ value: place.id, title: place.name })))
const qty = reactive<Partial<Record<GaTeardownWay, string>>>({})
const reason = reactive<Partial<Record<GaTeardownWay, string>>>({})
const placeId = ref<string | null>(null)

watch(() => props.item, (item) => {
  for (const way of item?.ways ?? []) {
    qty[way] = way === item?.intended ? String(item.open) : ''
    reason[way] = ''
  }
  placeId.value = null
}, { immediate: true })

const amount = (way: GaTeardownWay) => Number(qty[way] || 0)
const used = computed(() => (props.item?.ways ?? []).filter((way) => amount(way) !== 0))
const sum = computed(() => used.value.reduce((total, way) => total + amount(way), 0))
const valid = computed(() =>
  used.value.length > 0
  && sum.value <= (props.item?.open ?? 0)
  && used.value.every((way) => Number.isInteger(amount(way)) && amount(way) > 0 && (!NEEDS_REASON.includes(way) || !!reason[way]?.trim())),
)

function wayLabel(way: GaTeardownWay): string {
  const label = t(`grossanlass.rueckbau.way.${way}`)
  return way === 'returned_to_owner' && props.item?.owner ? `${label} (${props.item.owner})` : label
}

function save() {
  if (!valid.value || props.busy) return
  emit('save', used.value.map((way) => ({
    kind: way,
    quantity: amount(way),
    ...(NEEDS_REASON.includes(way) ? { note: reason[way]?.trim() } : {}),
    ...(way === 'returned_to_store' ? { place_id: placeId.value } : {}),
  })))
}
</script>

<style scoped>
.decide { display: grid; gap: 12px; }
.decide__meta { margin: 0; color: #64748b; font-size: 0.88rem; }
.decide__way { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px; }
.decide__sum { margin: 0; font-size: 0.88rem; color: #15803d; }
.decide__sum--bad { color: #b91c1c; }
</style>
