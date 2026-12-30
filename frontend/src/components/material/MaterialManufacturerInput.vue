<template>
  <!-- `input` ist das native Ereignis aus dem Suchfeld: ganz geleert = Hersteller entfernen. -->
  <DepartmentAddressAutocomplete
    :addresses="contacts"
    :selected-id="selectedId"
    :selected-extra-label="selectedId ? '' : modelValue"
    primary-type="supplier"
    inline-create-label-key="components.materialCreateWizard.createManufacturerNamed"
    :input-id="inputId"
    :placeholder="t('components.materialDetail.manufacturerSearchPlaceholder')"
    :add-button-title="t('components.materialDetail.manufacturerAddTitle')"
    @input="onNativeInput"
    @update:selected-id="onSelect"
    @create="openCreate"
  />
  <AddressModal
    v-if="showCreate"
    :department-id="departmentId"
    default-type="supplier"
    :default-name="createName"
    @close="showCreate = false"
    @saved="onCreated"
  />
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AddressModal from '@/components/AddressModal.vue'
import { DepartmentAddressAutocomplete } from '@/components/addresses'
import { getMaterialWizardSuppliers, type Address } from '@/api/addresses'
import { useToast } from '@/composables/useToast'

/** Gespeichert wird wie im Material-Assistenten der Name des Kontakts, nicht seine ID. */
const props = defineProps<{
  modelValue: string
  departmentId: string
  inputId?: string
}>()

const emit = defineEmits<{
  'update:modelValue': [value: string]
  change: []
}>()

const { t } = useI18n()
const toast = useToast()
const contacts = ref<Address[]>([])
const showCreate = ref(false)
const createName = ref('')

const contactName = (a: Address) => (a.name || a.company || '').trim()

const selectedId = computed(
  () => (props.modelValue && contacts.value.find((a) => contactName(a) === props.modelValue)?.id) || null,
)

async function loadContacts() {
  try {
    contacts.value = (await getMaterialWizardSuppliers(props.departmentId)).addresses
  } catch {
    toast.error(t('components.materialDetail.errLoadManufacturers'))
  }
}

function setName(name: string) {
  if (name === props.modelValue) return
  emit('update:modelValue', name)
  emit('change')
}

function onSelect(id: string | null) {
  const contact = contacts.value.find((a) => a.id === id)
  if (contact) setName(contactName(contact))
}

function onNativeInput(event: Event) {
  if ((event.target as HTMLInputElement).value.trim() === '') setName('')
}

function openCreate(query: string) {
  createName.value = query === props.modelValue ? '' : query
  showCreate.value = true
}

async function onCreated(address?: Address) {
  showCreate.value = false
  await loadContacts()
  if (address) setName(contactName(address))
}

onMounted(() => void loadContacts())
</script>
