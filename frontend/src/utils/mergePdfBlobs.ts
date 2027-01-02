/** Fügt mehrere PDF-Blobs zu einem Dokument zusammen (für Sammeldruck A4-Blätter). */
export async function mergePdfBlobs(blobs: Blob[]): Promise<Uint8Array> {
  const { PDFDocument } = await import('pdf-lib')
  const merged = await PDFDocument.create()
  for (const blob of blobs) {
    const bytes = new Uint8Array(await blob.arrayBuffer())
    const src = await PDFDocument.load(bytes)
    const pages = await merged.copyPages(src, src.getPageIndices())
    for (const page of pages) {
      merged.addPage(page)
    }
  }
  return merged.save()
}