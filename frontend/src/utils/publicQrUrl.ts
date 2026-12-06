import { isQrCodePath } from '@/utils/qrRoute'

/** Basis der gedruckten Codes: QR-Host (`VITE_QR_PUBLIC_HOST`), sonst die aktuelle Origin. */
function resolvePublicQrOrigin(): string {
  const configured = (import.meta.env.VITE_QR_PUBLIC_HOST || '').trim()
  if (configured) {
    if (typeof window !== 'undefined') {
      const protocol = window.location.protocol || 'https:'
      return `${protocol}//${configured}`.replace(/\/$/, '')
    }
    return `https://${configured}`.replace(/\/$/, '')
  }
  if (typeof window !== 'undefined') {
    return window.location.origin.replace(/\/$/, '')
  }
  return ''
}

/** Gedruckte URL eines Codes: `{QR-Host}/{CODE}` für alle Typen. */
export function buildQrUrl(code: string | null | undefined): string {
  const trimmed = String(code || '').trim()
  if (!trimmed) return ''
  return `${resolvePublicQrOrigin()}/${encodeURIComponent(trimmed)}`
}

/** URL aus der API oder aus dem Code aufbauen (z. B. wenn `public_url` in der Antwort fehlt). */
export function resolveQrUrl(publicUrl: string | null | undefined, publicCode: string | null | undefined): string {
  const fromApi = String(publicUrl || '').trim()
  if (fromApi) return fromApi
  return buildQrUrl(publicCode)
}

/** Für Druck/Druckkorb: URL im Schema `{QR-Host}/{CODE}`. */
export function isPrintableQrUrl(url: string | null | undefined): boolean {
  const raw = (url || '').trim()
  if (!raw) return false
  try {
    return isQrCodePath(new URL(raw).pathname)
  } catch {
    return false
  }
}
