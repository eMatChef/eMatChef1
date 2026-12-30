/** Öffnet ein PDF in einem neuen Tab (dort drucken); blockiert der Browser den Tab, wird es heruntergeladen. */
export function openPdfBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob)
  if (!window.open(url, '_blank')) {
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    link.click()
  }
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}
