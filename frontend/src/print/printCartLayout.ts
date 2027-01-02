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
}

export async function buildCartLayoutPdfBytes(
  departmentId: string,
  layout: PrintLayout,
  items: LayoutPrintRow[] | LayoutSample[],
  startIndex: number,
  face: PrintFace = defaultPrintFace('label'),
): Promise<Uint8Array> {
  const templateBytes = layout.has_template
    ? await fetchPrintLayoutTemplateBytes(departmentId, layout.id).catch(() => null)
    : null
  return buildLayoutPdf({
    layout,
    startIndex,
    templateBytes,
    face,
    items: items.map((item) => sampleFromUnknown(item)),
  })
}

export async function downloadCartLayoutPdf(
  departmentId: string,
  layout: PrintLayout,
  items: LayoutPrintRow[] | LayoutSample[],
  startIndex: number,
  printAfter = false,
  face: PrintFace = defaultPrintFace('label'),
): Promise<void> {
  const bytes = await buildCartLayoutPdfBytes(departmentId, layout, items, startIndex, face)
  if (printAfter) printPdfBytes(bytes)
  else downloadPdfBytes(bytes, `${layout.name}.pdf`)
}
