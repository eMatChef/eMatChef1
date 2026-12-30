import { computed, ref } from 'vue'
import {
  checkoutBrowserCart,
  checkoutShopCart,
  getBrowserCart,
  getShopCart,
  putShopCart,
  removeFromShopCart,
  type BrowserCartItem,
  type ShopCart,
  type ShopCartInput,
  type ShopCheckoutResult,
  type ShopContact,
} from '@/api/shopCart'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { useAuthStore } from '@/stores/auth'

/** Wie im Backend (ShopCartService::MAX_BROWSER_ITEMS) */
export const MAX_BROWSER_ITEMS = 15

const ITEMS_KEY = 'shop-cart'
const DEPARTMENT_KEY = 'shop-cart-department'
const CHECKOUT_KEY = 'shop-cart-checkout'

function stored(): BrowserCartItem[] {
  try {
    const items = JSON.parse(localStorage.getItem(ITEMS_KEY) ?? '[]')
    return Array.isArray(items) ? items : []
  } catch {
    return []
  }
}

const browserItems = ref<BrowserCartItem[]>(stored())
/** Link aus der App, sonst die Wahl dieses Besuchs. Ein neuer Besuch beginnt mit dem Primärdepartment. */
const chosen = ref(new URLSearchParams(window.location.search).get('department') ?? sessionStorage.getItem(DEPARTMENT_KEY) ?? '')
/** null = noch nicht geladen */
const cart = ref<ShopCart | null>(null)
let loading: { id: string; done: Promise<void> } | null = null

function store(items: BrowserCartItem[]): void {
  browserItems.value = items
  localStorage.setItem(ITEMS_KEY, JSON.stringify(items))
}

/** Frühere Merkliste der Lieferanten: lag je Department im Browser und wandert einmal in den Warenkorb. */
function oldWatchlist(id: string): ShopCartInput[] {
  try {
    const items: { catalog_item_id: string; qty: number }[] = JSON.parse(localStorage.getItem(`supplierShopWatchlist:${id}`) ?? '[]')
    return items.filter((item) => item.catalog_item_id).slice(0, 100 - MAX_BROWSER_ITEMS).map((item) => ({ kind: 'article', ref_id: item.catalog_item_id, quantity: Math.max(1, Math.trunc(Number(item.qty)) || 1) }))
  } catch {
    return []
  }
}

const statusOf = (e: unknown) => (e as { response?: { status?: number } }).response?.status ?? 0

/**
 * Warenkorb des Shops: für ein Department auf dem Server, sonst (ohne Anmeldung, ohne Shop-Recht oder ohne Wahl des Departments)
 * im Browser, dort nur Weiterverkauf und ohne Kontaktdaten. Sobald das Department feststeht, wandert der Inhalt dorthin.
 */
export function useShopCart() {
  const auth = useAuthStore()
  const { can } = useDepartmentPermissions()

  /** Departments, für die man bestellen darf */
  const eligible = computed(() => auth.departments.filter(
    (d) => !d.department?.is_grossanlass && can(DepartmentPermission.SUPPLIER_SHOP_USE, d.department_id),
  ))
  const departmentId = computed(() => (
    eligible.value.find((d) => d.department_id === chosen.value)
    ?? eligible.value.find((d) => d.is_primary)
    ?? (eligible.value.length === 1 ? eligible.value[0] : undefined)
  )?.department_id ?? '')
  const count = computed(() => {
    if (!departmentId.value) return browserItems.value.length
    const labels = cart.value?.labels
    return (labels?.items.length ?? 0) + (labels?.blanks.length ?? 0) + [...(cart.value?.shops ?? []), ...(cart.value?.suppliers ?? [])].reduce((sum, provider) => sum + provider.items.length, 0)
  })

  function choose(id: string): void {
    chosen.value = id
    sessionStorage.setItem(DEPARTMENT_KEY, id)
  }

  async function read(id: string): Promise<void> {
    let next: ShopCart
    const takeOver: ShopCartInput[] = id ? [...browserItems.value.map((item) => ({ kind: 'offer' as const, ref_id: item.offer_id, quantity: item.quantity })), ...oldWatchlist(id)] : []
    if (takeOver.length) {
      try {
        next = await putShopCart(id, takeOver)
      } catch (e) {
        // Keines der Angebote gibt es noch.
        if (statusOf(e) !== 409) throw e
        next = await getShopCart(id)
      }
      store([])
      localStorage.removeItem(`supplierShopWatchlist:${id}`)
    } else if (id) {
      next = await getShopCart(id)
    } else {
      next = { labels: null, shops: browserItems.value.length ? await getBrowserCart(browserItems.value, auth.isLoggedIn) : [], suppliers: [] }
      for (const shop of next.shops) {
        for (const item of shop.items) item.title ??= browserItems.value.find((own) => own.offer_id === item.offer_id)?.title ?? null
        shop.name ??= browserItems.value.find((own) => own.shop_id === shop.id)?.shop_name ?? null
      }
    }
    if (id === departmentId.value) cart.value = next
  }

  /** Kopf und Seite laden gleichzeitig: eine Anfrage genügt. */
  function load(): Promise<void> {
    const id = departmentId.value
    if (loading?.id !== id) {
      const run = { id, done: read(id).finally(() => { if (loading === run) loading = null }) }
      loading = run
    }
    return loading!.done
  }

  async function put(items: ShopCartInput[]): Promise<void> {
    cart.value = await putShopCart(departmentId.value, items)
  }

  /** Dasselbe Angebot ein zweites Mal ändert nur die Menge. `false` = Warenkorb des Browsers ist voll. */
  async function putOffer(item: BrowserCartItem): Promise<boolean> {
    if (departmentId.value) {
      await put([{ kind: 'offer', ref_id: item.offer_id, quantity: item.quantity }])
      return true
    }
    const index = browserItems.value.findIndex((own) => own.offer_id === item.offer_id)
    if (index < 0 && browserItems.value.length >= MAX_BROWSER_ITEMS) return false
    store(index < 0 ? [...browserItems.value, item] : browserItems.value.map((own, i) => (i === index ? item : own)))
    return true
  }

  async function remove(id: string): Promise<void> {
    if (departmentId.value) cart.value = await removeFromShopCart(departmentId.value, [id])
    else {
      store(browserItems.value.filter((item) => item.offer_id !== id))
      await read('')
    }
  }

  /** Artikel einer Firma, immer im Warenkorb eines Departments; ein zweites Mal ändert nur die Menge. */
  const putArticle = (id: string, quantity: number) => put([{ kind: 'article', ref_id: id, quantity }])

  const articleQuantity = (id: string) => cart.value?.suppliers.flatMap((supplier) => supplier.items).find((item) => item.article_id === id)?.quantity ?? 0

  const quantityOf = (offerId: string) => (departmentId.value
    ? cart.value?.shops.flatMap((shop) => shop.items).find((item) => item.offer_id === offerId)?.quantity
    : browserItems.value.find((item) => item.offer_id === offerId)?.quantity) ?? 0

  /** Kommt keine klare Antwort, bleibt der Schlüssel: Erneutes Senden bestellt dann nichts doppelt. */
  async function checkout(contact: ShopContact, expected: Record<string, number>): Promise<ShopCheckoutResult[]> {
    const key = localStorage.getItem(CHECKOUT_KEY) || crypto.randomUUID()
    localStorage.setItem(CHECKOUT_KEY, key)
    try {
      let results: ShopCheckoutResult[]
      if (departmentId.value) {
        const answer = await checkoutShopCart(departmentId.value, { key, contact, expected })
        results = answer.results
        cart.value = { labels: answer.labels, shops: answer.shops, suppliers: answer.suppliers }
      } else {
        results = await checkoutBrowserCart(browserItems.value, { key, contact, expected }, auth.isLoggedIn)
        const sent = new Set(results.flatMap((result) => result.offers))
        store(browserItems.value.filter((item) => !sent.has(item.offer_id)))
      }
      localStorage.removeItem(CHECKOUT_KEY)
      return results
    } catch (e) {
      const status = statusOf(e)
      if (status >= 400 && status < 500) localStorage.removeItem(CHECKOUT_KEY)
      throw e
    }
  }

  return { cart, count, eligible, departmentId, choose, load, put, putOffer, putArticle, articleQuantity, remove, quantityOf, checkout }
}
