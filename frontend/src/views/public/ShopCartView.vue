<template>
  <section class="public-card shop-cart">
    <h1 class="public-title">{{ t('shopCart.title') }}</h1>

    <div v-if="done.length" class="done" role="status" data-testid="shop-cart-done">
      <p v-for="entry in done" :key="entry.provider">
        <strong>{{ entry.name }}</strong><br>
        {{ t(`shopCart.${entry.provider === 'labels' ? 'ordered' : entry.numbers.length ? 'requested' : 'reserved'}`, { numbers: entry.numbers.join(', '), days: 7 }) }}
        <RouterLink v-if="entry.provider.startsWith('supplier:')" :to="{ path: '/shop', query: { area: 'suppliers', tab: 'orders', department: departmentId } }">{{ t('shopCart.toRequests') }}</RouterLink>
      </p>
    </div>

    <ESelect
      v-if="eligible.length > 1"
      :model-value="departmentId || null"
      :items="departmentItems"
      :label="t('supplierShop.department')"
      hide-details
      data-testid="shop-cart-department"
      @update:model-value="(id: unknown) => choose(String(id))"
    />
    <p v-else-if="departmentId" class="muted">{{ t('shopCart.for', { name: departmentItems[0].title }) }}</p>
    <p v-if="eligible.length > 1 && !departmentId" class="muted">{{ t('supplierShop.departmentHint') }}</p>

    <p v-if="error" class="error" role="alert">{{ error }}</p>
    <p v-else-if="!cart" role="status">{{ t('common.loading') }}</p>
    <p v-else-if="empty" class="muted" data-testid="shop-cart-empty">{{ t('shopCart.empty') }} <RouterLink to="/shop">{{ t('shopCart.toShop') }}</RouterLink></p>

    <template v-if="cart && !empty">
      <section v-if="hasLabels" class="provider" aria-labelledby="cart-labels" data-testid="shop-cart-labels">
        <h2 id="cart-labels">{{ t('supplierShop.tiles.labels') }}</h2>
        <p v-if="failed.labels" class="error" role="alert">{{ failed.labels }}</p>
        <p v-if="labelsOff" class="problem" data-testid="shop-cart-labels-off">{{ t('shopCart.labelsOff') }}</p>
        <LabelCartPanel :cart="cart.labels!" :department-id="departmentId" @changed="load" />
        <dl v-if="!labelsOff" class="total">
          <dt>{{ t('labelShop.price') }}</dt><dd>{{ formatCents(cart.labels!.price_cents) }}</dd>
          <dt>{{ t('labelShop.shipping') }}</dt><dd>{{ formatCents(cart.labels!.shipping_cents) }}</dd>
          <dt><strong>{{ t('shopCart.subtotal') }}</strong></dt><dd><strong>{{ formatCents(labelTotal) }}</strong></dd>
        </dl>
        <p v-if="!labelsOff" class="muted">{{ t('labelShop.paymentNote') }}</p>
      </section>

      <section v-for="shop in cart.shops" :key="shop.id" class="provider" :aria-label="shopName(shop)" :data-testid="`shop-cart-${shop.id}`">
        <h2>{{ shopName(shop) }}</h2>
        <p v-if="failed[shop.id]" class="error" role="alert">{{ failed[shop.id] }}</p>
        <ul class="items">
          <li v-for="item in shop.items" :key="item.id" class="item">
            <div class="item__text">
              <strong><a v-if="item.path" :href="item.path">{{ item.title }}</a><template v-else>{{ item.title || t('shopCart.unknown') }}</template></strong>
              <span v-if="item.price_cents !== null" class="muted">{{ t('shopCart.each', { price: formatCents(item.price_cents) }) }}<template v-if="item.pickup_place"> · {{ item.pickup_place }}</template></span>
              <span v-if="item.problem" class="problem">{{ t(`shopCart.problem.${item.problem}`, { count: item.available }) }}</span>
            </div>
            <ETextField
              v-if="item.problem !== 'gone'"
              :model-value="String(item.quantity)"
              type="number"
              min="1"
              :max="item.available"
              :label="t('shopCart.quantity')"
              :disabled="busy"
              hide-details
              density="compact"
              class="item__quantity"
              @change="(event: Event) => change(shop, item, event)"
            />
            <strong v-if="!item.problem" class="item__price">{{ formatCents((item.price_cents ?? 0) * item.quantity) }}</strong>
            <EButton variant="secondary" size="small" :disabled="busy" :aria-label="t('namedLabels.remove', { name: item.title || t('shopCart.unknown') })" @click="run(() => remove(item.id))">
              <v-icon icon="mdi-close" size="18" />
            </EButton>
          </li>
        </ul>
        <dl class="total"><dt><strong>{{ t('shopCart.subtotal') }}</strong></dt><dd><strong>{{ formatCents(shop.total_cents) }}</strong></dd></dl>
        <p class="muted">{{ t('shopCart.resaleNote') }}</p>
      </section>

      <section v-for="supplier in cart.suppliers" :key="supplier.id" class="provider" :aria-label="supplier.name" :data-testid="`shop-cart-${supplier.id}`">
        <h2>{{ supplier.name }}</h2>
        <p v-if="failed[`supplier:${supplier.id}`]" class="error" role="alert">{{ failed[`supplier:${supplier.id}`] }}</p>
        <p v-if="!supplier.reachable" class="problem" data-testid="shop-cart-unreachable">{{ t('shopCart.unreachable') }}</p>
        <ul class="items">
          <li v-for="item in supplier.items" :key="item.id" class="item">
            <div class="item__text">
              <strong>{{ item.title }}</strong>
              <span v-if="item.problem" class="problem">{{ t('shopCart.problem.gone') }}</span>
              <span v-else class="muted">{{ item.price_cents === null ? t('shopCart.priceOpen') : t('shopCart.each', { price: formatCents(item.price_cents) }) }}<template v-if="item.sku"> · {{ item.sku }}</template></span>
            </div>
            <ETextField
              v-if="!item.problem"
              :model-value="String(item.quantity)"
              type="number"
              min="1"
              :label="t('shopCart.quantity')"
              :disabled="busy"
              hide-details
              density="compact"
              class="item__quantity"
              @change="(event: Event) => changed(event, item.quantity, (quantity) => putArticle(item.article_id, quantity))"
            />
            <strong v-if="!item.problem && item.price_cents !== null" class="item__price">{{ formatCents(item.price_cents * item.quantity) }}</strong>
            <EButton variant="secondary" size="small" :disabled="busy" :aria-label="t('namedLabels.remove', { name: item.title })" @click="run(() => remove(item.id))">
              <v-icon icon="mdi-close" size="18" />
            </EButton>
          </li>
        </ul>
        <dl class="total"><dt><strong>{{ t('shopCart.subtotal') }}</strong></dt><dd><strong>{{ formatCents(supplier.total_cents) }}</strong></dd></dl>
        <p class="muted">{{ t('shopCart.supplierNote') }}<template v-if="supplier.open_prices"> {{ t('shopCart.openPrices') }}</template></p>
      </section>

      <form class="checkout" data-testid="shop-checkout" @submit.prevent="send">
        <h2>{{ t('shopCart.contact') }}</h2>
        <template v-if="needsContact">
          <ETextField v-model="contact.name" :label="t('grossanlass.shop.public.name')" autocomplete="name" maxlength="255" hide-details />
          <ETextField v-model="contact.email" type="email" :label="t('grossanlass.shop.public.email')" autocomplete="email" maxlength="180" hide-details />
          <ETextField v-model="contact.phone" type="tel" :label="t('grossanlass.shop.public.phone')" autocomplete="tel" maxlength="64" hide-details />
        </template>
        <ETextarea v-model="contact.address" :label="t(hasLabels && !labelsOff ? 'labelShop.address' : 'grossanlass.shop.public.address')" rows="4" maxlength="500" hide-details />
        <ETextarea v-if="hasSuppliers" v-model="contact.note" :label="t('shopCart.note')" rows="2" maxlength="1000" hide-details />
        <dl class="total total--all"><dt>{{ t('labelShop.total') }}</dt><dd>{{ formatCents(total) }}</dd></dl>
        <p class="muted">{{ t('shopCart.sendNote', providers) }}</p>
        <p v-if="sendError" class="error" role="alert">{{ sendError }}</p>
        <EButton type="submit" variant="primary" :loading="busy" :disabled="!providers || !complete || tooMany" data-testid="shop-checkout-send">{{ t('shopCart.send') }}</EButton>
      </form>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { formatCents, MAX_NAMED_LABELS } from '@/api/labelShop'
import type { ShopCartOffer, ShopCartShop, ShopCheckoutResult } from '@/api/shopCart'
import { EButton, ESelect, ETextarea, ETextField } from '@/components/form/base'
import LabelCartPanel from '@/components/labels/LabelCartPanel.vue'
import { useShopCart } from '@/composables/useShopCart'
import { useAuthStore } from '@/stores/auth'
import { getAppLoginTarget } from '@/utils/appLoginUrl'

defineOptions({ name: 'ShopCartView' })

// Warenkorb und Checkout des ganzen Shops: gruppiert nach Anbieter, Kontakt einmal, je Anbieter ein Vorgang.
const { t } = useI18n()
const route = useRoute()
const authStore = useAuthStore()
const { cart, eligible, departmentId, choose, load: loadCart, putOffer, putArticle, remove, checkout } = useShopCart()

const error = ref('')
const sendError = ref('')
const busy = ref(false)
const done = ref<{ provider: string; name: string; numbers: string[] }[]>([])
const failed = ref<Record<string, string>>({})
const contact = reactive({ name: '', email: '', phone: '', address: '', note: '' })

const departmentItems = computed(() => eligible.value.map((d) => ({ title: d.department?.name || d.department_id, value: d.department_id })))
const shopName = (shop: Pick<ShopCartShop, 'name'>) => shop.name || t('grossanlass.shop.public.title')
const hasLabels = computed(() => !!cart.value?.labels && cart.value.labels.items.length + cart.value.labels.blanks.length > 0)
/** Etikettenservice ausgeschaltet: Die Positionen bleiben liegen und halten andere Anbieter nicht auf. */
const labelsOff = computed(() => cart.value?.labels?.enabled === false)
const empty = computed(() => !hasLabels.value && !cart.value?.shops.length && !cart.value?.suppliers.length)
const labelTotal = computed(() => (cart.value?.labels?.price_cents ?? 0) + (cart.value?.labels?.shipping_cents ?? 0))
const tooMany = computed(() => !labelsOff.value && (cart.value?.labels?.labels ?? 0) > MAX_NAMED_LABELS)

/** Was gesendet wird: je Anbieter das angezeigte Total. Positionen, die es nicht mehr gibt, bleiben liegen. */
const expected = computed(() => {
  const totals: Record<string, number> = {}
  const labels = cart.value?.labels
  if (labels && !labelsOff.value && (labels.items.length || labels.blanks.some((blank) => blank.price_cents !== null))) totals.labels = labelTotal.value
  for (const shop of cart.value?.shops ?? []) {
    if (shop.items.some((item) => !item.problem)) totals[shop.id] = shop.total_cents
  }
  for (const supplier of cart.value?.suppliers ?? []) {
    if (supplier.reachable && supplier.items.some((item) => !item.problem)) totals[`supplier:${supplier.id}`] = supplier.total_cents
  }
  return totals
})
const providers = computed(() => Object.keys(expected.value).length)
const total = computed(() => Object.values(expected.value).reduce((sum, cents) => sum + cents, 0))
const hasSuppliers = computed(() => Object.keys(expected.value).some((provider) => provider.startsWith('supplier:')))
const needsContact = computed(() => Object.keys(expected.value).some((provider) => provider !== 'labels'))
const complete = computed(() => !!contact.address.trim() && (!needsContact.value || !!(contact.name.trim() && contact.email.trim() && contact.phone.trim())))

const messageOf = (e: unknown) => (e as { response?: { data?: { error?: string } } }).response?.data?.error

async function load(): Promise<void> {
  error.value = ''
  try {
    await loadCart()
  } catch (e) {
    error.value = messageOf(e) || t('shopCart.error')
  }
}

async function run(action: () => Promise<unknown>): Promise<void> {
  if (busy.value) return
  busy.value = true
  sendError.value = ''
  try {
    await action()
  } catch (e) {
    sendError.value = messageOf(e) || t('shopCart.error')
  } finally {
    busy.value = false
  }
}

function changed(event: Event, before: number, save: (quantity: number) => Promise<unknown>): void {
  const input = event.target as HTMLInputElement
  const quantity = Number(input.value)
  if (!Number.isInteger(quantity) || quantity < 1) input.value = String(before)
  else void run(() => save(quantity))
}

function change(shop: ShopCartShop, item: ShopCartOffer, event: Event): void {
  changed(event, item.quantity, async (quantity) => {
    await putOffer({ shop_id: shop.id, shop_name: shop.name ?? '', offer_id: item.offer_id, title: item.title ?? '', quantity })
    if (!departmentId.value) await loadCart()
  })
}

function show(results: ShopCheckoutResult[], names: Record<string, string>): void {
  done.value = results.filter((result) => result.ok).map((result) => ({ provider: result.provider, name: names[result.provider], numbers: result.numbers }))
  failed.value = Object.fromEntries(results.filter((result) => !result.ok).map((result) => [result.provider, result.message ?? t('shopCart.error')]))
  window.scrollTo({ top: 0 })
}

const send = () => run(async () => {
  if (!providers.value || !complete.value) return
  const names = Object.fromEntries([['labels', t('supplierShop.tiles.labels')], ...(cart.value?.shops ?? []).map((shop) => [shop.id, shopName(shop)]), ...(cart.value?.suppliers ?? []).map((supplier) => [`supplier:${supplier.id}`, supplier.name])])
  try {
    show(await checkout({ ...contact }, { ...expected.value }), names)
  } finally {
    // Zeigt auch nach einer Absage den heutigen Stand.
    if (!departmentId.value) await load()
  }
})

function prefill(): void {
  const profile = authStore.profile
  contact.name ||= [profile?.firstName || profile?.first_name, profile?.lastName || profile?.last_name].filter(Boolean).join(' ')
  contact.email ||= profile?.email ?? ''
}

onMounted(async () => {
  const linked = String(route.query.department ?? '')
  if (linked) choose(linked)
  // Aus der App verlinkt der Warenkorb eines Departments: ohne Sitzung zuerst anmelden.
  if (!(await authStore.loadUserSessionFromCookie()) && linked) {
    window.location.assign(getAppLoginTarget(route.fullPath))
    return
  }
  prefill()
  watch(departmentId, () => {
    cart.value = null
    contact.address = ''
    void load()
  }, { immediate: true })
  watch(() => cart.value?.labels?.address, (address) => { contact.address ||= address ?? '' }, { immediate: true })
})
</script>

<style scoped>
.shop-cart { width: min(860px, 100%); display: grid; gap: 16px; }
.shop-cart > * { min-width: 0; }
.shop-cart p { margin: 0; }
.shop-cart h2 { margin: 0; font-size: 1.1rem; }
.provider, .checkout { display: grid; gap: 12px; padding: 16px; border: 1px solid #e2e8f0; border-radius: 12px; }
.items { list-style: none; margin: 0; padding: 0; }
.item { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 8px 0; border-top: 1px solid #e5e7eb; }
.item__text { flex: 1 1 200px; display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.item__text a { color: inherit; }
.item__quantity { flex: 0 0 90px; }
.item__price { min-width: 90px; text-align: right; }
.muted { color: #64748b; font-size: 0.88rem; }
.problem { color: #92400e; font-weight: 600; }
.error { color: #b3261e; }
.done { display: grid; gap: 8px; padding: 12px 16px; border-radius: 10px; background: #ecfdf5; color: #065f46; }
.total { display: grid; grid-template-columns: 1fr auto; gap: 4px 12px; margin: 0; }
.total dd { margin: 0; text-align: right; }
.total--all { font-size: 1.15rem; font-weight: 700; }
</style>
