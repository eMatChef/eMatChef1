import { ref, watch } from 'vue'
import { resolveListPrintItems, type ListPrintSource, type ResolvedListPrintItem } from '@/api/listPrint'
import { fetchActivityPackListPdf } from '@/api/activities'
import { fetchWorkshopTicketSheetPdf } from '@/api/workshop'
import { usePrintJob } from '@/composables/usePrintJob'
import { useToast } from '@/composables/useToast'
import { expandPrintJobItems } from '@/print/expandPrintJobItems'
import type { PrintJobItem } from '@/print/printJob'
import type { PrintEntity } from '@/print/labelStyles'
import { mergePdfBlobs } from '@/utils/mergePdfBlobs'
import { openPdfBlob } from '@/utils/openPdfBlob'
import { useI18n } from 'vue-i18n'

export type ListBulkPrintMode = 'label' | 'sheet'

/** Mehrfachauswahl einer Liste; ausgefilterte Einträge fallen aus der Auswahl. */
export function useListSelection(visibleIds: () => string[]) {
  const selectionMode = ref(false)
  const selectedIds = ref<string[]>([])
  const printOpen = ref(false)

  function toggleSelectionMode() {
    selectionMode.value = !selectionMode.value
    selectedIds.value = []
  }

  watch(visibleIds, (ids) => {
    const visible = new Set(ids)
    if (selectedIds.value.some((id) => !visible.has(id))) {
      selectedIds.value = selectedIds.value.filter((id) => visible.has(id))
    }
  })

  return { selectionMode, selectedIds, printOpen, toggleSelectionMode }
}

export function useListBulkPrint() {
  const { t } = useI18n()
  const toast = useToast()
  const { openPrint } = usePrintJob()
  const resolving = ref(false)
  const printing = ref(false)

  async function resolveSelection(
    departmentId: string,
    source: ListPrintSource,
    ids: string[],
  ): Promise<ResolvedListPrintItem[]> {
    resolving.value = true
    try {
      return await resolveListPrintItems(departmentId, source, ids)
    } catch (err: unknown) {
      const ax = err as { response?: { data?: { error?: string } } }
      toast.error(ax.response?.data?.error || t('listPrint.errors.resolve'))
      return []
    } finally {
      resolving.value = false
    }
  }

  function toPrintJobItems(rows: ResolvedListPrintItem[]): PrintJobItem[] {
    return rows
      .filter((row) => row.can_label && row.public_url)
      .map((row) => {
        const entity = row.entity === 'crate' ? ('crate' as PrintEntity) : row.entity === 'storage' ? ('storage' as PrintEntity) : undefined
        const item: PrintJobItem = {
          label: row.label,
          public_code: row.public_code,
          public_url: row.public_url,
          entity,
          cart: {
            department_id: '',
            entity_type: row.entity_type,
            entity_id: row.entity_id,
            label: row.label,
            public_code: row.public_code,
            public_url: row.public_url,
          },
        }
        return item
      })
  }

  async function printLabels(
    departmentId: string,
    rows: ResolvedListPrintItem[],
    quantities: number[],
  ) {
    const labelRows = rows.filter((r) => r.can_label && r.public_url)
    if (!labelRows.length) {
      toast.info(t('listPrint.errors.noLabel'))
      return
    }
    const items = toPrintJobItems(labelRows).map((item) => ({
      ...item,
      cart: item.cart ? { ...item.cart, department_id: departmentId } : undefined,
    }))
    const expanded = expandPrintJobItems(items, quantities)
    openPrint({ departmentId, items: expanded, kind: 'label' })
  }

  async function printSheets(
    rows: ResolvedListPrintItem[],
    sheetOptions?: { sort?: 'location' | 'category'; parts?: boolean; signatures?: boolean },
  ) {
    const sheetRows = rows.filter((r) => r.can_sheet)
    if (!sheetRows.length) {
      toast.info(t('listPrint.errors.noSheet'))
      return
    }
    printing.value = true
    try {
      const blobs: Blob[] = []
      for (const row of sheetRows) {
        if (row.entity_type === 'activity') {
          blobs.push(await fetchActivityPackListPdf(row.entity_id, {
            sort: sheetOptions?.sort ?? 'location',
            parts: sheetOptions?.parts !== false,
            signatures: sheetOptions?.signatures !== false,
          }))
        } else if (row.entity_type === 'workshop') {
          blobs.push(await fetchWorkshopTicketSheetPdf(row.entity_id))
        }
      }
      if (blobs.length === 1) {
        openPdfBlob(blobs[0], 'druck.pdf')
        return
      }
      const bytes = await mergePdfBlobs(blobs)
      openPdfBlob(new Blob([bytes as BlobPart], { type: 'application/pdf' }), 'sammeldruck.pdf')
    } catch {
      toast.error(t('listPrint.errors.sheet'))
    } finally {
      printing.value = false
    }
  }

  return {
    resolving,
    printing,
    resolveSelection,
    printLabels,
    printSheets,
  }
}