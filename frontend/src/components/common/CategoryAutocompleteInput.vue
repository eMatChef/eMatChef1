<template>
  <div class="category-autocomplete-field">
    <div ref="wrapperRef" class="autocomplete-wrapper">
      <input
        v-model="categorySearch"
        type="text"
        class="form-input"
        :disabled="disabled"
        :placeholder="placeholder || t('components.categoryAutocomplete.placeholderDefault')"
        autocomplete="off"
        @input="onSearchInput"
        @focus="onInputFocus"
        @blur="hideDropdownDelayed"
      />
      <button
        v-if="modelValue"
        type="button"
        class="clear-selection category-inline-btn"
        :disabled="disabled"
        :title="t('components.categoryAutocomplete.removeCategoryTitle')"
        :aria-label="t('components.categoryAutocomplete.removeCategoryTitle')"
        @mousedown.prevent
        @click="clearCategory"
      >
        ×
      </button>
      <button
        v-else-if="allowCreate"
        type="button"
        class="add-inline-btn category-inline-btn"
        :disabled="disabled"
        :title="t('components.categoryAutocomplete.addCategoryTitle')"
        :aria-label="t('components.categoryAutocomplete.addCategoryTitle')"
        @click="openAddCategoryModal"
      >
        +
      </button>
    </div>

    <Teleport to="body">
      <div
        v-if="showDropdown"
        class="autocomplete-dropdown category-dropdown category-autocomplete-dropdown-portal"
        :style="dropdownFixedStyle"
        role="listbox"
      >
        <template v-if="categories.length === 0">
          <div class="autocomplete-item autocomplete-empty">
            <span class="item-name">{{ t('components.categoryAutocomplete.emptyHint') }}</span>
          </div>
        </template>
        <template v-else>
          <div
            v-for="cat in filteredCategories"
            :key="cat.id"
            class="autocomplete-item"
            :class="{ 'is-child': !!cat.parent_id, 'is-selected': cat.id === modelValue }"
            @mousedown.prevent="selectCategory(cat)"
          >
            <span class="item-name">
              <span v-if="cat.parent_id" class="cat-indent">└ </span>{{ cat.name }}
            </span>
            <span class="item-count">{{ t('components.categoryAutocomplete.articleCount', { n: cat.material_count }) }}</span>
          </div>
          <div
            v-if="filteredCategories.length === 0 && categorySearch.trim().length > 0 && categorySearch.trim().length < 2"
            class="autocomplete-item autocomplete-empty"
          >
            <span class="item-name">{{ t('components.categoryAutocomplete.typeMoreHint') }}</span>
          </div>
          <div
            v-if="allowCreate && filteredCategories.length === 0 && categorySearch.trim().length >= 2"
            class="autocomplete-item create-new"
            @mousedown.prevent="openAddCategoryModal"
          >
            <span class="item-name">+ {{ t('components.categoryAutocomplete.createNamed', { name: categorySearch }) }}</span>
          </div>
        </template>
      </div>
    </Teleport>

    <CategoryModal
      v-if="showCategoryModal && departmentId"
      :department-id="departmentId"
      :default-name="categoryModalDefaultName"
      @close="showCategoryModal = false"
      @saved="onCategoryModalSaved"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, watch, onUnmounted, nextTick } from 'vue'
import { useI18n } from 'vue-i18n'
import CategoryModal from '@/components/CategoryModal.vue'
import type { Category } from '@/api/categories'
import '@/styles/material-wizard.css'

const props = withDefaults(
  defineProps<{
    modelValue: string
    categories: Category[]
    departmentId: string
    disabled?: boolean
    allowCreate?: boolean
    placeholder?: string
  }>(),
  {
    disabled: false,
    allowCreate: true,
    placeholder: undefined,
  }
)

const { t } = useI18n()

const emit = defineEmits<{
  'update:modelValue': [value: string]
  'reload-categories': [saved?: Category]
  focus: []
  blur: []
  change: []
}>()

const wrapperRef = ref<HTMLElement | null>(null)
const categorySearch = ref('')
const filteredCategories = ref<Category[]>([])
const showDropdown = ref(false)
const showCategoryModal = ref(false)
const categoryModalDefaultName = ref('')

const dropdownFixedStyle = ref<Record<string, string>>({
  position: 'fixed',
  top: '0px',
  left: '0px',
  width: '240px',
  zIndex: '99999',
})

let positionListenersBound = false
let positionHandler: (() => void) | null = null

function sortCategoriesHierarchical(all: Category[]): Category[] {
  const mains = all
    .filter((c) => !c.parent_id)
    .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name, 'de-CH'))
  const out: Category[] = []
  for (const m of mains) {
    out.push(m)
    const children = all
      .filter((c) => c.parent_id === m.id)
      .sort((a, b) => a.sort_order - b.sort_order || a.name.localeCompare(b.name, 'de-CH'))
    out.push(...children)
  }
  return out
}

/** Treffer bleiben im Baum: Hauptkategorie über dem Treffer, Unterkategorien unter einer getroffenen. */
function searchCategories(search = categorySearch.value) {
  const query = search.toLowerCase().trim()
  const hits = new Set(props.categories.filter((c) => c.name.toLowerCase().includes(query)).map((c) => c.id))
  const parentsOfHits = new Set(props.categories.filter((c) => hits.has(c.id)).map((c) => c.parent_id))
  filteredCategories.value = sortCategoriesHierarchical(props.categories).filter(
    (c) => hits.has(c.id) || parentsOfHits.has(c.id) || (!!c.parent_id && hits.has(c.parent_id)),
  )
}

function getCategoryPath(cat: Category): string {
  if (!cat.parent_id) return cat.name
  const parent = props.categories.find((c) => c.id === cat.parent_id)
  return parent ? `${parent.name} › ${cat.name}` : cat.name
}

function syncFromModel() {
  const cat = props.categories.find((c) => c.id === props.modelValue)
  categorySearch.value = cat ? getCategoryPath(cat) : ''
}

watch(
  () => [props.modelValue, props.categories] as const,
  () => {
    syncFromModel()
  },
  { immediate: true, deep: true }
)

function updateDropdownPosition(retry = 0) {
  const wrap = wrapperRef.value
  if (!wrap) return
  const input = wrap.querySelector('input')
  const r = (input ?? wrap).getBoundingClientRect()
  if ((r.width < 2 || r.height < 2) && retry < 30) {
    requestAnimationFrame(() => updateDropdownPosition(retry + 1))
    return
  }
  const w = Math.max(Math.round(r.width), 240)
  dropdownFixedStyle.value = {
    position: 'fixed',
    top: `${Math.round(r.bottom + 4)}px`,
    left: `${Math.round(r.left)}px`,
    width: `${w}px`,
    zIndex: '99999',
  }
}

function bindPositionListeners() {
  if (positionListenersBound) return
  positionListenersBound = true
  positionHandler = () => updateDropdownPosition(0)
  window.addEventListener('resize', positionHandler)
  window.addEventListener('scroll', positionHandler, true)
}

function unbindPositionListeners() {
  if (!positionListenersBound || !positionHandler) return
  positionListenersBound = false
  window.removeEventListener('resize', positionHandler)
  window.removeEventListener('scroll', positionHandler, true)
  positionHandler = null
}

function onInputFocus(event: FocusEvent) {
  emit('focus')
  showDropdown.value = true
  // Beim Öffnen den ganzen Baum zeigen; Tippen ersetzt den markierten Pfad durch die Suche.
  searchCategories('')
  ;(event.target as HTMLInputElement).select()
  void nextTick(() => {
    updateDropdownPosition(0)
    requestAnimationFrame(() => updateDropdownPosition(0))
    bindPositionListeners()
  })
}

function onSearchInput() {
  searchCategories()
  void nextTick(() => updateDropdownPosition(0))
}

function hideDropdownDelayed() {
  setTimeout(() => {
    showDropdown.value = false
    unbindPositionListeners()
    // Suchtext ohne Auswahl ist kein Wert: wieder die gespeicherte Kategorie zeigen.
    syncFromModel()
    emit('blur')
  }, 200)
}

function selectCategory(cat: Category) {
  categorySearch.value = getCategoryPath(cat)
  emit('update:modelValue', cat.id)
  emit('change')
  showDropdown.value = false
  unbindPositionListeners()
}

function clearCategory() {
  categorySearch.value = ''
  searchCategories()
  emit('update:modelValue', '')
  emit('change')
}

function openAddCategoryModal() {
  categoryModalDefaultName.value = categorySearch.value.trim()
  showDropdown.value = false
  showCategoryModal.value = true
}

function onCategoryModalSaved(cat: Category) {
  showCategoryModal.value = false
  categoryModalDefaultName.value = ''
  emit('update:modelValue', cat.id)
  emit('reload-categories', cat)
  emit('change')
}

watch(showDropdown, (open) => {
  if (!open) unbindPositionListeners()
})

onUnmounted(() => {
  unbindPositionListeners()
})
</script>

<style scoped>
.category-autocomplete-field {
  width: 100%;
}

/* Plus bzw. × sitzen im Eingabefeld */
.autocomplete-wrapper .form-input {
  padding-right: 44px;
}

.category-inline-btn {
  position: absolute;
  right: 8px;
  bottom: 6px;
  width: 30px;
  height: 30px;
  min-height: 30px;
  margin: 0;
}

.autocomplete-item.is-selected .item-name {
  font-weight: 600;
  color: var(--color-primary, #059669);
}

/* Teleport-Dropdown: gleiche Fixes wie Wizard-Portal */
:global(.category-autocomplete-dropdown-portal) {
  position: fixed !important;
  right: auto !important;
  margin-top: 0 !important;
  min-width: 240px;
  min-height: 44px;
  pointer-events: auto;
  background: #fff;
  max-height: 280px;
  overflow-y: auto;
}
</style>
