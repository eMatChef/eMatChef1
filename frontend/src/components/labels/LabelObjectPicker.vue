<template>
  <div class="label-picker">
    <div v-if="filterable" class="filters">
      <ESearchField v-model="search" :label="t('namedLabels.search')" class="filters__wide" />
      <ESelect v-model="address" :items="addressItems" :label="t('namedLabels.address')" hide-details @update:model-value="rack = ''" />
      <ESelect v-model="rack" :items="rackItems" :label="t('namedLabels.rack')" hide-details />
      <ESelect v-model="category" :items="categoryItems" :label="t('namedLabels.category')" hide-details />
      <ESelect v-model="kind" :items="kindItems" :label="t('namedLabels.kind')" hide-details />
      <ESelect v-model="origin" :items="originItems" :label="t('namedLabels.origin')" hide-details />
    </div>

    <p v-if="!filtered.length" class="muted">{{ t('namedLabels.nothing') }}</p>
    <template v-else>
      <ECheckbox
        :model-value="allSelected"
        :label="t('namedLabels.selectAll', filtered.length)"
        hide-details
        data-testid="label-select-all"
        @update:model-value="selectAll(!allSelected)"
      />
      <ul class="objects">
        <li v-for="object in filtered.slice(0, shown)" :key="labelObjectKey(object)" class="object">
          <label class="object__main">
            <input type="checkbox" :checked="selected.has(labelObjectKey(object))" @change="toggle(object)" />
            <span class="object__text">
              <strong>{{ object.title }}</strong>
              <span class="muted">{{ [object.line, object.address, object.rack, object.slot].filter(Boolean).join(' · ') }}</span>
            </span>
            <span class="origin" :class="`origin--${object.origin}`">{{ t(`namedLabels.origins.${object.origin}`) }}</span>
          </label>
          <template v-if="products.length && selected.has(labelObjectKey(object))">
            <button type="button" class="link" :aria-expanded="openKey === labelObjectKey(object)" @click="openKey = openKey === labelObjectKey(object) ? '' : labelObjectKey(object)">
              {{ choiceText(object) }}
            </button>
            <div v-if="openKey === labelObjectKey(object)" class="object__choice">
              <LabelChoiceFields :model-value="choiceFor(object)" :kind="object.kind" :products="products" @update:model-value="own[labelObjectKey(object)] = $event" />
              <LabelPreview v-for="template in templatesFor(object)" :key="template" :template="template" :label="object" />
            </div>
          </template>
        </li>
      </ul>
      <EButton v-if="filtered.length > shown" variant="secondary" size="small" @click="shown += PAGE">{{ t('namedLabels.more', { count: filtered.length - shown }) }}</EButton>
    </template>

    <div v-if="chosen.length" class="choice">
      <template v-if="products.length">
        <div v-for="value in chosenKinds" :key="value" class="choice__kind">
          <strong>{{ t(`namedLabels.kinds.${value}`) }}</strong>
          <LabelChoiceFields :model-value="kindChoice[value]" :kind="value === 'rack' || value === 'slot' ? 'storage' : value" :products="products" @update:model-value="setKind(value, $event)" />
        </div>
        <p data-testid="label-picker-sum"><strong>{{ t('namedLabels.sum', { labels, codes: chosen.length }) }}</strong></p>
        <p v-if="labels > MAX_NAMED_LABELS" class="warning" role="alert">{{ t('namedLabels.tooMany', { max: MAX_NAMED_LABELS }) }}</p>
        <p v-if="smallTitles" class="warning" role="note">{{ t('namedLabels.tooSmallCount', smallTitles) }}</p>
      </template>
      <p v-else class="muted">{{ t('namedLabels.noProducts') }}</p>
      <div class="actions">
        <EButton v-if="products.length" variant="primary" :loading="busy" :disabled="labels > MAX_NAMED_LABELS" @click="add">{{ t('namedLabels.addToCart') }}</EButton>
        <ESelect
          v-if="unknown.length"
          :model-value="null"
          :items="settableOrigins"
          :label="t('namedLabels.setOrigin')"
          :disabled="busy"
          hide-details
          class="actions__origin"
          @update:model-value="(value: unknown) => setOrigin(value as LabelOrigin)"
        />
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  addToLabelCart,
  labelObjectKey,
  LABEL_ORIGINS,
  MAX_NAMED_LABELS,
  setLabelOrigin,
  type LabelCart,
  type LabelKind,
  type LabelObject,
  type LabelOrigin,
  type LabelProduct,
} from '@/api/labelShop'
import { EButton, ECheckbox, ESearchField, ESelect } from '@/components/form/base'
import LabelChoiceFields from '@/components/labels/LabelChoiceFields.vue'
import LabelPreview from '@/components/labels/LabelPreview.vue'
import { useToast } from '@/composables/useToast'
import { choiceCopies, choiceKind, choicePositions, suggestedLabel, titleTooSmall, type LabelChoice, type LabelChoiceKind } from '@/print/labelTemplates'

/** Objekte auswählen, Vorlage und Anzahl festlegen, in den Warenkorb des Departments legen. */
const props = defineProps<{ departmentId: string; objects: LabelObject[]; products: LabelProduct[]; filterable?: boolean }>()
const emit = defineEmits<{ added: [cart: LabelCart]; changed: [] }>()
const { t } = useI18n()
const toast = useToast()

const PAGE = 100
const KINDS: LabelKind[] = ['crate', 'device', 'small', 'storage']
const CHOICE_KINDS: LabelChoiceKind[] = [...KINDS, 'rack', 'slot']
const shown = ref(PAGE)
const search = ref('')
const address = ref('')
const rack = ref('')
const category = ref('')
const kind = ref('')
const origin = ref('')
const busy = ref(false)
const openKey = ref('')
const selected = ref(new Set(props.filterable ? [] : props.objects.map(labelObjectKey)))
/** Auswahl je Art gilt für alle dieser Art, `own` für ein einzelnes Objekt. */
const kindChoice = reactive(Object.fromEntries(CHOICE_KINDS.map((value) => [value, suggestedLabel(value, props.products)])) as Record<LabelChoiceKind, LabelChoice>)
const own = reactive<Record<string, LabelChoice>>({})

const all = computed(() => ({ value: '', title: t('namedLabels.all') }))
function options(id: 'address_id' | 'rack_id' | 'category_id', title: 'address' | 'rack' | 'category', from = props.objects) {
  const map = new Map(from.filter((object) => object[id]).map((object) => [object[id] as string, object[title] ?? '']))
  return [all.value, ...[...map].map(([value, text]) => ({ value, title: text })).sort((a, b) => a.title.localeCompare(b.title, 'de'))]
}
const addressItems = computed(() => options('address_id', 'address'))
const rackItems = computed(() => options('rack_id', 'rack', address.value ? props.objects.filter((object) => object.address_id === address.value) : props.objects))
const categoryItems = computed(() => options('category_id', 'category'))
const kindItems = computed(() => [all.value, ...KINDS.map((value) => ({ value, title: t(`namedLabels.kinds.${value}`) }))])
const originItems = computed(() => [all.value, { value: 'missing', title: t('namedLabels.missing') }, ...LABEL_ORIGINS.map((value) => ({ value, title: t(`namedLabels.origins.${value}`) }))])
const settableOrigins = computed(() => (['self', 'none'] as const).map((value) => ({ value, title: t(`namedLabels.origins.${value}`) })))

const filtered = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/).filter(Boolean)
  return props.objects.filter((object) => {
    if (address.value && object.address_id !== address.value) return false
    if (rack.value && object.rack_id !== rack.value) return false
    if (category.value && object.category_id !== category.value) return false
    if (kind.value && object.kind !== kind.value) return false
    // «Noch ohne Etikett» zeigt auch alten Bestand ohne Angabe.
    if (origin.value === 'missing' ? !['none', 'unknown'].includes(object.origin) : origin.value && object.origin !== origin.value) return false
    const text = `${object.title} ${object.line} ${object.public_code ?? ''}`.toLowerCase()
    return words.every((word) => text.includes(word))
  })
})
watch([search, address, rack, category, kind, origin], () => { shown.value = PAGE })

const chosen = computed(() => props.objects.filter((object) => selected.value.has(labelObjectKey(object))))
const chosenKinds = computed(() => CHOICE_KINDS.filter((value) => chosen.value.some((object) => choiceKind(object) === value)))
const allSelected = computed(() => filtered.value.every((object) => selected.value.has(labelObjectKey(object))))
const choiceFor = (object: LabelObject) => own[labelObjectKey(object)] ?? kindChoice[choiceKind(object)]
const productById = (id: string) => props.products.find((product) => product.id === id)
const templatesFor = (object: LabelObject) => choicePositions(choiceFor(object)).flatMap((position) => productById(position.product_id)?.template ?? [])
const choiceText = (object: LabelObject) => choicePositions(choiceFor(object)).map(({ product_id, copies }) => t('namedLabels.choice', { name: productById(product_id)?.name ?? '', copies })).join(' + ')
const labels = computed(() => chosen.value.reduce((sum, object) => sum + choiceCopies(choiceFor(object)), 0))
const smallTitles = computed(() => chosen.value.filter((object) => templatesFor(object).some((template) => titleTooSmall(template, object))).length)

function toggle(object: LabelObject): void {
  const key = labelObjectKey(object)
  if (!selected.value.delete(key)) selected.value.add(key)
}

function selectAll(on: boolean): void {
  for (const object of filtered.value) {
    if (on) selected.value.add(labelObjectKey(object))
    else selected.value.delete(labelObjectKey(object))
  }
}

function setKind(value: LabelChoiceKind, choice: LabelChoice): void {
  kindChoice[value] = choice
  for (const object of chosen.value) if (choiceKind(object) === value) delete own[labelObjectKey(object)]
}

/** Nur alter Bestand ohne Angabe lässt sich von Hand setzen, sonst folgt der Stand aus den Vorgängen. */
const unknown = computed(() => chosen.value.filter((object) => object.origin === 'unknown'))

async function run(action: () => Promise<void>): Promise<void> {
  if (busy.value) return
  busy.value = true
  try {
    await action()
    selected.value = new Set()
    openKey.value = ''
  } catch (e) {
    toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
  } finally {
    busy.value = false
  }
}

const add = () => run(async () => {
  const cart = await addToLabelCart(props.departmentId, chosen.value.flatMap((object) => choicePositions(choiceFor(object)).map((position) => ({ entity_type: object.entity_type, entity_id: object.entity_id, ...position }))))
  toast.success(t('namedLabels.added'))
  emit('added', cart)
})

const setOrigin = (value: LabelOrigin) => run(async () => {
  await setLabelOrigin(props.departmentId, unknown.value.map(({ entity_type, entity_id }) => ({ entity_type, entity_id })), value)
  toast.success(t('namedLabels.originSaved'))
  emit('changed')
})
</script>

<style scoped>
.label-picker { display: grid; gap: 12px; min-width: 0; }
.filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 8px; }
.filters__wide { grid-column: 1 / -1; }
.muted { margin: 0; color: #6b7280; }
.warning { margin: 0; color: #92400e; font-weight: 600; }
.objects { list-style: none; margin: 0; padding: 0; max-height: 60vh; overflow-y: auto; }
.object { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; padding: 8px 4px; border-top: 1px solid #e5e7eb; }
.object__main { flex: 1 1 240px; display: flex; align-items: center; gap: 10px; min-width: 0; cursor: pointer; }
.object__main input { flex: none; width: 18px; height: 18px; }
.object__text { flex: 1; display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.object__text .muted { font-size: 13px; }
.object__choice { flex: 1 0 100%; display: grid; gap: 12px; padding: 8px 0 8px 28px; }
.link { padding: 4px; border: 0; background: none; color: #047857; font: inherit; font-size: 14px; text-decoration: underline; cursor: pointer; }
.origin { flex: none; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: 12px; font-weight: 600; }
.origin--self, .origin--ordered { background: #dbeafe; color: #1d4ed8; }
.origin--delivered { background: #dcfce7; color: #15803d; }
.choice { display: grid; gap: 10px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 8px; background: #f9fafb; }
.choice p { margin: 0; }
.choice__kind { display: grid; gap: 6px; }
.actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.actions__origin { flex: 0 1 260px; }
</style>
