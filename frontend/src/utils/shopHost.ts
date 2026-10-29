/**
 * Shop-Subdomain shop.ematchef.ch (lokal: shop.ematchef.test): dort erscheint ausschliesslich der öffentliche
 * Weiterverkaufs-Shop (`/shop/{Anlass}`).
 */
const shopHost = (import.meta.env.VITE_SHOP_HOST || '').trim().toLowerCase()

export function isShopHost(): boolean {
  if (typeof window === 'undefined') return false
  const host = window.location.hostname.toLowerCase()
  if (shopHost && host === shopHost) return true
  return host.startsWith('shop.')
}

/** Öffentlicher Link auf den Shop eines Anlasses (auf der Shop-Subdomain, wenn ableitbar, sonst auf dem aktuellen Host). */
export function getShopUrl(departmentId: string): string {
  if (typeof window === 'undefined') return `/shop/${departmentId}`
  const { protocol, port, hostname } = window.location
  const host = shopHost || (isShopHost() ? hostname : hostname.replace(/^[^.]+\./, 'shop.'))
  return `${protocol}//${host}${port ? `:${port}` : ''}/shop/${departmentId}`
}
