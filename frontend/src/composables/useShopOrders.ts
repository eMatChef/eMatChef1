import { computed, ref } from 'vue'
import { getLabelShop, type LabelOrder } from '@/api/labelShop'
import { getDepartmentOrders, type SupplierOrder } from '@/api/supplierOrders'

export type ShopOrder = {
  id: string
  number: string
  created_at: string
  /** Noch nicht abgeschlossen */
  open: boolean
  /** Das Department ist am Zug: Angebot annehmen, Lieferung übernehmen, Eingang bestätigen */
  action: boolean
} & ({ kind: 'labels'; label: LabelOrder } | { kind: 'suppliers'; supplier: SupplierOrder })

/** null = noch nicht geladen */
const orders = ref<ShopOrder[] | null>(null)
let current = ''

const fromLabel = (label: LabelOrder): ShopOrder => ({
  kind: 'labels', label, id: label.id, number: label.number, created_at: label.created_at,
  open: !['received', 'cancelled'].includes(label.status),
  action: label.status === 'shipped',
})

/** Verbindlich bestellt bleibt offen, bis das Department die Lieferung ins Material übernommen hat. */
const fromSupplier = (supplier: SupplierOrder): ShopOrder => ({
  kind: 'suppliers', supplier, id: supplier.id, number: supplier.number, created_at: supplier.created_at,
  open: ['requested', 'offered'].includes(supplier.status) || (supplier.status === 'confirmed' && ['draft', 'submitted'].includes(supplier.delivery_status ?? '')),
  action: supplier.status === 'offered' || (supplier.status === 'confirmed' && supplier.delivery_status === 'submitted'),
})

/** Bestellungen eines Departments bei allen Anbietern des Shops, neueste zuerst; Kopf und Seite teilen sich den Stand. */
export function useShopOrders() {
  async function load(departmentId: string): Promise<void> {
    if (departmentId !== current) orders.value = null
    current = departmentId
    if (!departmentId) return
    const [shop, suppliers] = await Promise.all([getLabelShop(departmentId), getDepartmentOrders(departmentId)])
    if (departmentId === current) orders.value = [...shop.orders.map(fromLabel), ...suppliers.map(fromSupplier)].sort((a, b) => Date.parse(b.created_at) - Date.parse(a.created_at))
  }

  return { orders, actions: computed(() => orders.value?.filter((order) => order.action).length ?? 0), load }
}
