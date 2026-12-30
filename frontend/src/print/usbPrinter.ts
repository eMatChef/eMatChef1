import type { PrintDeviceModel } from '@/api/printCatalog'

/** USB-Herstellernummern von Brother und TSC. */
const LABEL_PRINTER_VENDORS = [0x04f9, 0x1203]

export function webUsbSupported(): boolean {
  return typeof navigator !== 'undefined' && !!navigator.usb
}

/** Fragt den Browser nach einem angeschlossenen Drucker und gibt seinen Namen zurück; null bei Abbruch. Druckt nie. */
export async function pickUsbPrinterName(): Promise<string | null> {
  if (!navigator.usb) return null
  try {
    const device = await navigator.usb.requestDevice({
      filters: LABEL_PRINTER_VENDORS.map((vendorId) => ({ vendorId })),
    })
    return device.productName || ''
  } catch (e: unknown) {
    if ((e as DOMException).name === 'NotFoundError') return null
    throw e
  }
}

const plain = (value: string) => value.toLowerCase().replace(/[^a-z0-9]/g, '')

/** Längster Name zuerst, damit «QL-820NWB» vor einem kürzeren «QL-820» gewinnt. */
export function modelFromUsbName(usbName: string, models: PrintDeviceModel[]): PrintDeviceModel | null {
  const name = plain(usbName)
  return [...models]
    .sort((a, b) => b.name.length - a.name.length)
    .find((model) => plain(model.name) !== '' && name.includes(plain(model.name))) || null
}
