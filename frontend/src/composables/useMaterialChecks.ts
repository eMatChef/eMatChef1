import { ref } from 'vue'
import { getMaterialChecks, type MaterialCheckState } from '@/api/materialChecks'

/** Letzte Kontrolle der Kisten und Kombos eines Departments. Ergänzende Angabe: ein Ladefehler blendet sie nur aus. */
export function useMaterialChecks() {
  const checks = ref<MaterialCheckState[]>([])

  async function loadChecks(departmentId: string): Promise<void> {
    if (!departmentId) return
    try {
      checks.value = await getMaterialChecks(departmentId)
    } catch {
      checks.value = []
    }
  }

  /** Stand zur Kiste (Charge), sonst alle zum Artikel; die Kiste einer Kombo gilt auch für die Kombo. */
  function checksFor(materialId: string | null | undefined, batchId?: string | null): MaterialCheckState[] {
    if (batchId) return checks.value.filter((c) => c.container_batch_id === batchId)
    return materialId ? checks.value.filter((c) => c.material_item_id === materialId || c.container_material_id === materialId) : []
  }

  return { checks, loadChecks, checksFor }
}
