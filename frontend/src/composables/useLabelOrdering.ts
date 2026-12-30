import { computed, ref, watch } from 'vue'
import { getSupplierShopAvailability } from '@/api/supplierShop'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'

/** «Etiketten bestellen» zeigen: Shop-Recht im Department und Etikettenservice eingeschaltet. */
export function useLabelOrdering(departmentId: () => string) {
  const { can } = useDepartmentPermissions()
  const enabledFor = ref('')
  const allowed = computed(() => can(DepartmentPermission.SUPPLIER_SHOP_USE, departmentId()))
  watch([allowed, departmentId], async ([ok, id]) => {
    if (ok && await getSupplierShopAvailability(id).then((r) => r.labels_enabled, () => false)) enabledFor.value = id
  }, { immediate: true })
  return computed(() => allowed.value && enabledFor.value === departmentId())
}
