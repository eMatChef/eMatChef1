import { fetchPrintLayoutTemplateBytes, type PrintLayout } from '@/api/printLayouts'
import { defaultPrintFace, type PrintFace } from '@/print/printFace'
import {
  buildLayoutPdf,
  downloadPdfBytes,
  printPdfBytes,
  sampleFromUnknown,
  type LayoutSample,
} from '@/print/renderPrintLayout'

type LayoutPrintRow = {
  label?: string
  name?: string
  public_url?: string
  public_code?: string | null
  event?: string
  place?: string
  drive?: string
  extra?: string
  barcode?: string
  fields?: LayoutSample['fields']
  face?: PrintFace
  dpi?: number
}

export async function downloadCartLayoutPdf(
  departmentId: string,
  layout: PrintLayout,
  items: LayoutPrintRow[] | LayoutSample[],
  startIndex: number,
  printAfter = false,
  face: PrintFace = defaultPrintFace('label'),
): Promise<void> {
  const templateBytes = layout.has_template
    ? await fetchPrintLayoutTemplateBytes(departmentId, layout.id).catch(() => null)
    : null
  const bytes = await buildLayoutPdf({
    layout,
    startIndex,
    templateBytes,
    face,
    items: items.map((item) => sampleFromUnknown(item)),
  })
  if (printAfter) printPdfBytes(bytes)
  else downloadPdfBytes(bytes, `${layout.name}.pdf`)
}
