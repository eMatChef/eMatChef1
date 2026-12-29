/** WebUSB (Chrome/Edge), nur zum Erkennen des Druckermodells. */
interface USBDevice {
  productName?: string
}

interface USB {
  requestDevice(options: { filters: Array<{ vendorId: number }> }): Promise<USBDevice>
}

interface Navigator {
  usb?: USB
}
