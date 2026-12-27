/** «2× Hering, 1× Innenzelt (IZ-04)» */
export function comboPartsText(parts: { name: string; serial_number: string | null; qty: number }[]): string {
  return parts.map((p) => `${p.qty}× ${p.name}${p.serial_number ? ` (${p.serial_number})` : ''}`).join(', ')
}
