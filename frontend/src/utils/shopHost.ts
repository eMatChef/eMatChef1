/**
 * Shop-Subdomain shop.ematchef.ch (lokal: shop.ematchef.test): dort erscheint ausschliesslich der Shop: öffentliche
 * Weiterverkäufe, angemeldet zusätzlich Etiketten und Lieferanten (`/shop`).
 */
const shopHost = (import.meta.env.VITE_SHOP_HOST || '').trim().toLowerCase()

export function isShopHost(): boolean {
  if (typeof window === 'undefined') return false
  const host = window.location.hostname.toLowerCase()
  if (shopHost && host === shopHost) return true
  return host.startsWith('shop.')
}

function deriveShopHost(hostname: string): string {
  if (isShopHost() || !hostname.includes('.') || /^[\d.]+$/.test(hostname)) return hostname
  // Hauptdomain (ematchef.ch) bekommt die Subdomain vorangestellt, sonst wird sie ersetzt.
  return hostname.split('.').length === 2 ? `shop.${hostname}` : hostname.replace(/^[^.]+\./, 'shop.')
}

/** Adresse auf der Shop-Subdomain, wenn ableitbar, sonst auf dem aktuellen Host. */
export function getShopHostUrl(path: string): string {
  if (typeof window === 'undefined') return path
  const { protocol, port, hostname } = window.location
  const host = shopHost || deriveShopHost(hostname)
  return `${protocol}//${host}${port ? `:${port}` : ''}${path}`
}

/** Öffentlicher Link auf den Shop eines Anlasses. */
export function getShopUrl(departmentId: string): string {
  return getShopHostUrl(`/shop/${departmentId}`)
}

/** Etiketten mit Namen im Shop eines Departments. */
export function getNamedLabelsUrl(departmentId: string): string {
  return getShopHostUrl(`/shop?area=labels&department=${departmentId}&view=named`)
}

/** Bestellung eines Departments im Shop, bei Etiketten und Lieferanten gleich. */
export function getShopOrderUrl(departmentId: string, orderId: string): string {
  return getShopHostUrl(`/shop/orders?department=${departmentId}&order=${orderId}`)
}

/** Warenkorb eines Departments im Shop. */
export function getShopCartUrl(departmentId: string): string {
  return getShopHostUrl(`/shop/cart?department=${departmentId}`)
}
