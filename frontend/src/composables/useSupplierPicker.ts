import { ref } from 'vue'
import type { Address } from '@/api/addresses'

/** Lieferant suchen und wählen (Artikel-Wizard und Chargen-Dialog). `onSelect` erhält die Adress-ID, leer beim Entfernen. */
export function useSupplierPicker(onSelect: (supplierId: string) => void) {
  const allSuppliers = ref<Address[]>([])
  const filteredSuppliers = ref<Address[]>([])
  const supplierSearch = ref('')
  const showSupplierDropdown = ref(false)
  const selectedSupplier = ref<Address | null>(null)

  function filterSuppliers() {
    const query = supplierSearch.value.toLowerCase().trim()
    filteredSuppliers.value = allSuppliers.value
      .filter((a) => !query || a.name?.toLowerCase().includes(query) || a.company?.toLowerCase().includes(query))
      .slice(0, 10)
  }

  function selectSupplier(addr: Address) {
    selectedSupplier.value = addr
    supplierSearch.value = addr.name || addr.company || ''
    showSupplierDropdown.value = false
    onSelect(addr.id)
  }

  function clearSupplier() {
    selectedSupplier.value = null
    supplierSearch.value = ''
    onSelect('')
  }

  function hideSupplierDropdownDelayed() {
    setTimeout(() => { showSupplierDropdown.value = false }, 200)
  }

  return {
    allSuppliers,
    filteredSuppliers,
    supplierSearch,
    showSupplierDropdown,
    selectedSupplier,
    filterSuppliers,
    selectSupplier,
    clearSupplier,
    hideSupplierDropdownDelayed,
  }
}
