<template>
  <section v-if="shop" class="label-shop" aria-labelledby="label-shop-title">
    <header>
      <h2 id="label-shop-title">{{ t('labelShop.title') }}</h2>
      <p class="muted">{{ t('labelShop.subtitle') }}</p>
      <p v-if="shop.stock.free || shop.stock.assigned || shop.stock.blocked" class="stock">
        {{ t('labelShop.stock', shop.stock) }}
      </p>
    </header>

    <ESubTabs v-if="shop.named" v-model="view" :items="views" :aria-label="t('labelShop.title')" class="views" />

    <template v-if="shop.named && view !== 'blank'">
      <ELoadingState v-if="!cart" variant="inline" :message="t('common.loading')" />
      <template v-else>
        <p class="muted">{{ t('namedLabels.intro') }}</p>
        <LabelObjectPicker filterable :department-id="departmentId" :objects="objects" :products="cart.products" @added="added" @changed="loadNamed" />
      </template>
    </template>
    <p v-else-if="!shop.enabled" class="off" role="note" data-testid="label-shop-off">{{ t('labelShop.off') }} {{ shop.note }}</p>
    <p v-else-if="!shop.products.length" class="muted">{{ t('labelShop.empty') }}</p>
    <ul v-else class="products">
      <li v-for="product in shop.products" :key="product.id" class="product">
        <strong>{{ product.name }}</strong>
        <span class="muted">{{ sizeText(product.size) }} · {{ t('labelShop.from', { quantity: product.prices[0].quantity, price: formatCents(product.prices[0].price_cents) }) }}</span>
        <EButton variant="primary" size="small" @click="openOrder(product)">{{ t('shopCart.add') }}</EButton>
      </li>
    </ul>

    <template v-if="shop.orders.length">
      <h3>{{ t('labelShop.orders') }}</h3>
      <ul class="orders">
        <li v-for="order in shop.orders" :id="`order-${order.id}`" :key="order.id" class="order">
          <div>
            <strong>{{ order.product_name }}</strong>
            <span class="status">{{ t(`labelShop.status.${order.status}`) }}</span>
            <span class="muted meta">
              {{ order.number }} · {{ amountText(order) }} · {{ t('labelShop.orderedAt', { date: formatDate(order.created_at) }) }} · {{ formatCents(order.price_cents + order.shipping_cents) }}
              <template v-if="order.status !== 'cancelled'"> · {{ t(order.paid_at ? 'labelShop.paid' : 'labelShop.unpaid') }}</template>
            </span>
            <LabelOrderCodes :order="order" :department-id="departmentId" />
            <details class="history">
              <summary>{{ t('labelShop.history') }}</summary>
              <LabelOrderHistory :order="order" />
            </details>
          </div>
          <EButton v-if="order.status === 'shipped'" variant="primary" size="small" :loading="busyId === order.id" @click="update(order.id, 'received')">
            {{ t('labelShop.received') }}
          </EButton>
          <EButton v-if="order.status === 'submitted'" variant="secondary" size="small" :loading="busyId === order.id" @click="update(order.id, 'cancel')">
            {{ t('labelShop.cancel') }}
          </EButton>
        </li>
      </ul>
    </template>

    <EDialog v-model="orderOpen" :title="t('labelShop.orderTitle')" :max-width="480">
      <div v-if="selected" class="form">
        <p><strong>{{ selected.name }}</strong> · {{ sizeText(selected.size) }}</p>
        <ESelect v-model="quantity" :items="quantityItems" :label="t('labelShop.quantity')" hide-details />
        <ESelect v-model="copies" :items="copyItems" :label="t('labelShop.copies')" hide-details />
        <p data-testid="label-amount"><strong>{{ amountText({ quantity, copies, codes: quantity / copies }) }}</strong></p>
        <p><strong>{{ t('labelShop.price') }}: {{ formatCents(priceCents) }}</strong></p>
        <p class="muted">{{ t('shopCart.shippingOnce', { price: formatCents(selected.shipping_cents) }) }}</p>
      </div>
      <template #actions>
        <EButton variant="secondary" @click="orderOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="saving" @click="submit">{{ t('shopCart.add') }}</EButton>
      </template>
    </EDialog>
  </section>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { formatCents, getLabelCart, getLabelObjects, getLabelShop, MAX_LABEL_COPIES, updateLabelOrder, type LabelCart, type LabelObject, type LabelOrder, type LabelProduct, type LabelShop } from '@/api/labelShop'
import { EButton, EDialog, ESelect, ESubTabs } from '@/components/form/base'
import LabelObjectPicker from '@/components/labels/LabelObjectPicker.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import LabelOrderCodes from '@/components/supplier/LabelOrderCodes.vue'
import LabelOrderHistory from '@/components/supplier/LabelOrderHistory.vue'
import { useShopCart } from '@/composables/useShopCart'
import { useToast } from '@/composables/useToast'

/** Kachel «eMatChef Etiketten» auf dem Shop-Host: Etiketten bestellen, Stand und Vorrat sehen. */
const props = defineProps<{ departmentId: string }>()
const { t } = useI18n()
const toast = useToast()
const { load: loadCart, put } = useShopCart()

const shop = ref<LabelShop | null>(null)
/** Vorgedruckte Codes oder beschriftete Etiketten */
const { query } = useRoute()
const view = ref<string>(query.view === 'named' ? 'named' : 'blank')
const cart = ref<LabelCart | null>(null)
const objects = ref<LabelObject[]>([])
const views = computed(() => [
  { value: 'blank', label: t('namedLabels.tabs.blank') },
  { value: 'named', label: t('namedLabels.tabs.named') },
])
const busyId = ref('')
const saving = ref(false)
const orderOpen = ref(false)
const selected = ref<LabelProduct | null>(null)
const quantity = ref(0)
const copies = ref(1)

const priceCents = computed(() => selected.value?.prices.find((p) => p.quantity === quantity.value)?.price_cents ?? 0)
const quantityItems = computed(() => (selected.value?.prices ?? []).map((p) => ({
  value: p.quantity,
  title: t('labelShop.quantityOption', { quantity: p.quantity, price: formatCents(p.price_cents) }),
})))

const copyItems = computed(() => Array.from({ length: MAX_LABEL_COPIES }, (_, i) => i + 1)
  .filter((value) => quantity.value % value === 0)
  .map((value) => ({ value, title: value === 1 ? t('labelShop.copiesOne') : t('labelShop.copiesMany', { copies: value }) })))
watch(copyItems, (items) => {
  if (!items.some((item) => item.value === copies.value)) copies.value = 1
})

const amountText = (order: Pick<LabelOrder, 'quantity' | 'copies' | 'codes'> & { named?: boolean }) => t(order.named ? 'namedLabels.sum' : order.copies > 1 ? 'labelShop.amountCopies' : 'labelShop.amount', { labels: order.quantity, copies: order.copies, codes: order.codes })
const sizeText = (size: string) => `${size.replace('x', ' × ')} mm`
const formatDate = (iso: string) => new Date(iso).toLocaleDateString('de-CH')

function showError(e: unknown): void {
  toast.error((e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error'))
}

async function load(): Promise<void> {
  try {
    shop.value = await getLabelShop(props.departmentId)
  } catch (e) {
    showError(e)
  }
}

function openOrder(product: LabelProduct): void {
  selected.value = product
  quantity.value = product.prices[0].quantity
  copies.value = 1
  orderOpen.value = true
}

async function submit(): Promise<void> {
  if (!selected.value || saving.value) return
  saving.value = true
  try {
    await put([{ kind: 'label', ref_id: selected.value.id, quantity: quantity.value, copies: copies.value }])
    orderOpen.value = false
    toast.push(t('shopCart.added'), { type: 'success', link: { href: '/shop/cart', label: t('shopCart.toCart') } })
  } catch (e) {
    showError(e)
    await load()
    // Hat sich das Angebot geändert, zeigt der offene Dialog das neue.
    selected.value = shop.value?.products.find((p) => p.id === selected.value?.id) ?? selected.value
  } finally {
    saving.value = false
  }
}

async function update(orderId: string, action: 'received' | 'cancel'): Promise<void> {
  if (busyId.value) return
  busyId.value = orderId
  try {
    await updateLabelOrder(props.departmentId, orderId, action)
    if (shop.value?.named) void loadNamed()
  } catch (e) {
    showError(e)
  } finally {
    busyId.value = ''
    await load()
  }
}

async function loadNamed(): Promise<void> {
  const id = props.departmentId
  try {
    const [loaded, current] = await Promise.all([getLabelObjects(id), getLabelCart(id)])
    if (id !== props.departmentId) return
    objects.value = loaded
    cart.value = current
  } catch (e) {
    showError(e)
  }
}

function added(current: LabelCart): void {
  cart.value = current
  // Zahl im Kopf nachführen; ein Fehler zeigt sich im Warenkorb.
  void loadCart().catch(() => undefined)
}

watch(() => props.departmentId, async () => {
  cart.value = null
  await load()
  if (shop.value?.named) await loadNamed()
  // Link aus dem QR-Dialog: zur Bestellung blättern.
  if (query.order) {
    await nextTick()
    document.getElementById(`order-${String(query.order)}`)?.scrollIntoView({ block: 'center' })
  }
}, { immediate: true })
</script>

<style scoped>
.label-shop { margin: 16px 0 24px; padding: 16px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; }
.label-shop h2 { margin: 0; font-size: 20px; }
.label-shop h3 { margin: 16px 0 8px; font-size: 16px; }
.muted { color: #6b7280; margin: 4px 0 0; }
.off { margin: 12px 0 0; padding: 10px 12px; border-radius: 8px; background: #fef3c7; color: #92400e; }
.meta { display: block; font-size: 13px; }
.stock { margin: 8px 0 0; font-weight: 600; }
.products, .orders { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
.views { margin: 12px 0; }
.products { margin-top: 12px; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); }
.product { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 8px; }
.order { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; padding: 10px 0; border-top: 1px solid #e5e7eb; }
.history { margin-top: 6px; font-size: 14px; }
.history summary { cursor: pointer; }
.status { margin-left: 8px; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-size: 12px; font-weight: 600; }
.form { display: flex; flex-direction: column; gap: 12px; }
</style>
