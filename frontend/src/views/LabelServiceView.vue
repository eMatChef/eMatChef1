<template>
  <div class="label-service">
    <header>
      <h1>{{ t('labelService.title') }}</h1>
      <p class="muted">{{ t(authStore.canManageLabelService ? 'labelService.description' : 'labelService.descriptionAssigned') }}</p>
      <EButton v-if="service && isSuperAdmin" variant="secondary" size="small" class="switch" data-testid="label-service-switch" @click="openSwitch">{{ t(service.enabled ? 'labelService.switch.off' : 'labelService.switch.on') }}</EButton>
    </header>
    <p v-if="service && !service.enabled" class="off" role="status">{{ t('labelService.switch.isOff') }} {{ service.note }}</p>

    <ESubTabs :model-value="tab" :items="tabs" :aria-label="t('labelService.title')" @update:model-value="selectTab" />

    <ELoadingState v-if="loading" variant="inline" :message="t('common.loading')" />
    <p v-else-if="loadError" class="error" role="alert">{{ loadError }}</p>
    <template v-else>
      <section v-if="tab !== 'products'" class="orders">
        <div class="filters">
          <ESearchField v-model="search" :label="t('labelService.search')" class="filters__search" />
          <ECheckbox v-if="tab === 'shipped'" v-model="unpaidOnly" :label="t('labelShop.unpaid')" hide-details />
          <ESelect v-if="authStore.canManageLabelService && tab !== 'new'" v-model="assigned" :items="assignedItems" :label="t('labelService.assignment')" hide-details class="filters__assigned" data-testid="label-filter-assigned" />
        </div>
        <p v-if="groups.length === 0" class="muted">{{ t(search ? 'labelService.searchEmpty' : 'labelService.ordersEmpty') }}</p>
        <section v-for="group in groups" :key="group.department_id" class="group" :data-testid="`label-group-${group.department_id}`">
          <div class="summary">
            <button type="button" class="toggle" :aria-expanded="isOpen(group)" @click="openGroups[group.department_id] = !isOpen(group)">
              <v-icon :icon="isOpen(group) ? 'mdi-chevron-down' : 'mdi-chevron-right'" size="22" aria-hidden="true" />
              <span class="toggle__main">
                <strong>{{ group.department_name }}</strong>
                <span class="muted">{{ t('labelService.groupOrders', group.orders.length) }} · {{ t('labelService.groupLabels', { count: group.labels }) }}</span>
              </span>
            </button>
            <EButton
              v-for="action in groupActions(group)"
              :key="action.label"
              variant="primary"
              size="small"
              :loading="busyId === group.department_id"
              @click="action.run()"
            >
              {{ action.label }}
            </EButton>
            <EButton v-if="authStore.canManageLabelService && group.orders.length > 1 && (tab === 'print' || tab === 'ship')" variant="secondary" size="small" @click="openAssign(group.orders)">{{ t('labelService.assignAll') }}</EButton>
          </div>
          <p v-if="tab !== 'done' && addresses(group).length > 1" class="warning" role="note">
            <v-icon icon="mdi-map-marker-alert-outline" size="18" aria-hidden="true" /> {{ t('labelService.mixedAddresses', { count: addresses(group).length }) }}
          </p>
          <ul v-if="isOpen(group)" class="list">
            <li v-for="order in group.orders" :key="order.id" class="card" :data-testid="`label-order-${order.id}`">
              <div class="summary">
                <button type="button" class="toggle" :aria-expanded="openIds.has(order.id)" @click="toggle(order.id)">
                  <v-icon :icon="openIds.has(order.id) ? 'mdi-chevron-down' : 'mdi-chevron-right'" size="20" aria-hidden="true" />
                  <span class="toggle__main">
                    <strong>{{ order.number }}</strong>
                    <span class="muted">{{ amountText(order) }} · {{ order.product_name }} · {{ formatDate(order.created_at) }}</span>
                    <span v-if="order.assigned_to" class="muted">{{ t('labelService.assignedTo', { name: order.assigned_to.name }) }}</span>
                  </span>
                  <span class="status">{{ t(`labelShop.status.${order.status}`) }}</span>
                  <span v-if="authStore.canManageLabelService && order.status !== 'cancelled'" class="status" :class="order.paid_at ? 'status--paid' : 'status--unpaid'">{{ t(order.paid_at ? 'labelShop.paid' : 'labelShop.unpaid') }}</span>
                </button>
                <EButton v-if="mainAction(order)" variant="primary" size="small" :loading="busyId === order.id" @click="mainAction(order)?.run()">{{ mainAction(order)?.label }}</EButton>
              </div>
              <div v-if="openIds.has(order.id)" class="details">
                <div>
                  <h3>{{ t('labelShop.address') }}</h3>
                  <p class="address">{{ order.address }}</p>
                  <h3>{{ t('labelService.product') }}</h3>
                  <p>{{ order.product_name }}<template v-if="order.size">, {{ sizeText(order.size) }}</template></p>
                  <p>{{ amountText(order) }}</p>
                  <p v-if="order.copies > 1"><strong>{{ t('labelService.packSets', { copies: order.copies }) }}</strong></p>
                  <p v-if="authStore.canManageLabelService">{{ t('labelShop.price') }} {{ formatCents(order.price_cents) }}, {{ t('labelShop.shipping') }} {{ formatCents(order.shipping_cents) }}</p>
                </div>
                <div>
                  <h3>{{ t('labelShop.history') }}</h3>
                  <LabelOrderHistory :order="order" :assignee="order.assigned_to?.name" />
                  <LabelOrderCodes :order="order" />
                </div>
                <div class="actions">
                  <EButton v-if="order.status === 'submitted'" variant="secondary" size="small" :loading="busyId === order.id" @click="cancel(order)">{{ t('labelService.cancel') }}</EButton>
                  <EButton v-if="order.named && (order.status === 'shipped' || order.printed_at)" variant="secondary" size="small" :loading="busyId === order.id" @click="printNamed(order.id, [order])">{{ t('publicCodeBlocks.reprint') }}</EButton>
                  <EButton v-if="needsNamedPrint(order)" variant="secondary" size="small" :loading="busyId === order.id" @click="act(order.id, [order.id], 'printed')">{{ t('labelService.markPrinted') }}</EButton>
                  <template v-if="['accepted', 'shipped'].includes(order.status) && order.free > order.unprinted">
                    <EButton variant="secondary" size="small" :loading="busyId === order.id" @click="print(order, true)">{{ t('publicCodeBlocks.reprint') }}</EButton>
                    <EButton v-if="order.status === 'accepted'" variant="secondary" size="small" @click="openMisprint(order)">{{ t('publicCodeBlocks.misprint') }}</EButton>
                  </template>
                  <EButton v-if="authStore.canManageLabelService && order.status === 'accepted'" variant="secondary" size="small" @click="openAssign([order])">{{ t('labelService.assign') }}</EButton>
                  <EButton v-if="authStore.canManageLabelService && order.status !== 'cancelled'" variant="secondary" size="small" :loading="busyId === order.id" @click="togglePaid(order)">
                    {{ t(order.paid_at ? 'labelService.markUnpaid' : 'labelService.markPaid') }}
                  </EButton>
                </div>
              </div>
            </li>
          </ul>
        </section>
        <EButton v-if="more" variant="secondary" :loading="loadingMore" @click="loadMore">{{ t('labelService.more') }}</EButton>
      </section>

      <section v-else>
        <div class="row">
          <h2>{{ t('labelService.products') }}</h2>
          <EButton variant="secondary" size="small" @click="openProduct(null)">{{ t('labelService.productAdd') }}</EButton>
        </div>
        <p v-if="products.length === 0" class="muted">{{ t('labelService.productsEmpty') }}</p>
        <ul class="list">
          <li v-for="product in products" :key="product.id" class="card row">
            <div>
              <strong>{{ product.name }}</strong> · {{ sizeText(product.size) }}
              <span class="status">{{ t(product.active ? 'labelService.active' : 'labelService.inactive') }}</span>
              <span class="muted meta">{{ product.prices.map((p) => `${p.quantity}: ${formatCents(p.price_cents)}`).join(' · ') }}</span>
              <span class="muted meta">{{ t('labelShop.shipping') }}: {{ formatCents(product.shipping_cents) }}</span>
            </div>
            <EButton variant="secondary" size="small" @click="openProduct(product)">{{ t('common.edit') }}</EButton>
          </li>
        </ul>
      </section>
    </template>

    <EDialog v-if="service" v-model="switchOpen" :title="t(service.enabled ? 'labelService.switch.off' : 'labelService.switch.on')" :max-width="520">
      <div class="form">
        <template v-if="service.enabled">
          <p>{{ t('labelService.switch.offText') }}</p>
          <ul class="counts">
            <li>{{ t('labelService.switch.openOrders', service.open_orders) }}</li>
            <li>{{ t('labelService.switch.cartItems', service.cart_items) }}</li>
          </ul>
          <ETextField v-model="switchNote" :label="t('labelService.switch.note')" maxlength="300" hide-details />
        </template>
        <p v-else>{{ t('labelService.switch.onText') }}</p>
      </div>
      <template #actions>
        <EButton variant="secondary" @click="switchOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="busyId === SWITCH_BUSY" data-testid="label-service-switch-confirm" @click="toggleService">{{ t(service.enabled ? 'labelService.switch.off' : 'labelService.switch.on') }}</EButton>
      </template>
    </EDialog>

    <EDialog v-model="assignOpen" :title="t('labelService.assign')" :max-width="480">
      <div class="form">
        <p>{{ assignOrders.map((order) => order.number).join(', ') }}</p>
        <ESelect v-model="assignTo" :items="peopleItems" :label="t('labelService.person')" hide-details data-testid="label-assign-person" />
        <p class="muted">{{ t('labelService.assignHint') }}</p>
      </div>
      <template #actions>
        <EButton variant="secondary" @click="assignOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="busyId === ASSIGN_BUSY" data-testid="label-assign-save" @click="saveAssign">{{ t('common.save') }}</EButton>
      </template>
    </EDialog>

    <MisprintDialog v-model="misprintOpen" :loading="busyId === misprintId" :copies="misprintCopies" @submit="replaceMisprint" />

    <EDialog v-model="productOpen" :title="t('labelService.product')" :max-width="520">
      <div class="form">
        <ETextField v-model="form.name" :label="t('labelService.name')" maxlength="120" hide-details />
        <ESelect v-model="form.design" :items="designItems" :label="t('labelService.design')" hide-details />
        <p v-if="form.design in LABEL_TEMPLATES" class="muted">{{ t('labelService.namedPriceHint') }}</p>
        <div v-for="(price, index) in form.prices" :key="index" class="price-row">
          <ETextField v-model="price.quantity" type="number" min="1" max="1000" :label="t('labelShop.quantity')" hide-details />
          <ETextField v-model="price.francs" type="number" min="0" step="0.05" :label="t('labelService.priceFrancs')" hide-details />
          <EButton variant="secondary" size="small" :disabled="form.prices.length === 1" :aria-label="t('labelService.priceRemove')" @click="form.prices.splice(index, 1)">
            <v-icon icon="mdi-close" size="18" />
          </EButton>
        </div>
        <EButton variant="secondary" size="small" @click="form.prices.push({ quantity: '', francs: '' })">{{ t('labelService.priceAdd') }}</EButton>
        <ETextField v-model="form.shipping" type="number" min="0" step="0.05" :label="t('labelService.shippingFrancs')" hide-details />
        <ECheckbox v-model="form.active" :label="t('labelService.offer')" hide-details />
      </div>
      <template #actions>
        <EButton variant="secondary" @click="productOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="busyId === PRODUCT_BUSY" :disabled="!canSaveProduct" @click="saveProduct">{{ t('common.save') }}</EButton>
      </template>
    </EDialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import {
  assignLabelOrders,
  cancelLabelOrder,
  formatCents,
  getLabelService,
  getNamedLabels,
  LABEL_SERVICE_TABS,
  newLabelOrders,
  printLabelOrders,
  replaceMisprintedOrderCode,
  runLabelOrderAction,
  saveLabelProduct,
  setLabelOrderPaid,
  setLabelServiceEnabled,
  type LabelProduct,
  type LabelServiceGroup,
  type LabelServiceOrder,
  type LabelServicePerson,
  type LabelServiceState,
  type LabelServiceTab,
} from '@/api/labelShop'
import { BLANK_LABEL_SIZES, LABEL_PRINT_BATCH, saveLabelPdf } from '@/api/publicCodeBlocks'
import { EButton, ECheckbox, EDialog, ESearchField, ESelect, ESubTabs, ETextField } from '@/components/form/base'
import MisprintDialog from '@/components/labels/MisprintDialog.vue'
import LabelOrderCodes from '@/components/supplier/LabelOrderCodes.vue'
import LabelOrderHistory from '@/components/supplier/LabelOrderHistory.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'
import { useAuthStore } from '@/stores/auth'
import { buildNamedLabelPdfs, LABEL_TEMPLATES, type LabelTemplate } from '@/print/labelTemplates'

/** Etikettenservice: Aufträge je Arbeitsschritt in einem Reiter, nach Department gruppiert; Produkte und Preise. Zugang prüft der Router und das Backend. */
const PRODUCT_BUSY = 'product'
const SWITCH_BUSY = 'switch'
const ASSIGN_BUSY = 'assign'
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const toast = useToast()
const { confirm } = useConfirm()
const authStore = useAuthStore()

const loading = ref(true)
const loadError = ref('')
const busyId = ref('')
const groups = ref<LabelServiceGroup[]>([])
/** Von Hand auf- oder zugeklappt; sonst ist nur eine Gruppe mit einem einzigen Auftrag offen. */
const openGroups = reactive<Record<string, boolean>>({})
const counts = ref<Record<LabelServiceTab, number> | null>(null)
const more = ref(false)
const loadingMore = ref(false)
const search = ref('')
const unpaidOnly = ref(false)
const assigned = ref<'' | 'me' | 'none'>('')
const people = ref<LabelServicePerson[]>([])
const assignOpen = ref(false)
const assignOrders = ref<LabelServiceOrder[]>([])
/** '' = niemand */
const assignTo = ref('')
const openIds = ref(new Set<string>())
const products = ref<LabelProduct[]>([])
const service = ref<LabelServiceState | null>(null)
const isSuperAdmin = computed(() => authStore.userRoles.includes('ROLE_SUPERADMIN'))
const switchOpen = ref(false)
const switchNote = ref('')
const misprintOpen = ref(false)
const misprintId = ref('')
const misprintCopies = ref(1)
const productOpen = ref(false)
const form = reactive({
  id: null as string | null,
  name: '',
  /** Vorlage oder, bei freien Codes, die Grösse */
  design: '50x25',
  prices: [] as { quantity: string | number; francs: string | number }[],
  shipping: '' as string | number,
  active: false,
})

/** Annehmen und Produkte gibt es nur mit der vollen Freigabe. */
const allTabs = computed<(LabelServiceTab | 'products')[]>(() => (
  authStore.canManageLabelService ? [...LABEL_SERVICE_TABS, 'products'] : LABEL_SERVICE_TABS.filter((value) => value !== 'new')
))
const tab = computed<LabelServiceTab | 'products'>(() => (
  allTabs.value.find((value) => value === route.query.tab) ?? allTabs.value[0]
))
const tabs = computed(() => allTabs.value.map((value) => ({
  value,
  label: value === 'products' ? t('labelService.products') : t(`labelService.tabs.${value}`, { count: counts.value?.[value] ?? 0 }),
  testid: `label-tab-${value}`,
})))
const assignedItems = computed(() => (['', 'me', 'none'] as const).map((value) => ({ value, title: t(`labelService.assigned.${value || 'all'}`) })))
const peopleItems = computed(() => [{ value: '', title: t('labelService.nobody') }, ...people.value.map(({ id, name }) => ({ value: id, title: name }))])
const selectTab = (value: string) => router.replace({ query: { ...route.query, tab: value } })

function toggle(id: string): void {
  if (!openIds.value.delete(id)) openIds.value.add(id)
}

const isOpen = (group: LabelServiceGroup) => openGroups[group.department_id] ?? group.orders.length === 1
const addresses = (group: LabelServiceGroup) => [...new Set(group.orders.map((order) => order.address))]
const amountText = (order: LabelServiceOrder) => t(order.named ? 'namedLabels.sum' : order.copies > 1 ? 'labelShop.amountCopies' : 'labelShop.amount', { labels: order.quantity, copies: order.copies, codes: order.codes })

const sizeText = (size: string) => `${size.replace('x', ' × ')} mm`
const designItems = [
  ...BLANK_LABEL_SIZES.map((value) => ({ value: value as string, title: t('labelService.designBlank', { size: sizeText(value) }) })),
  ...Object.entries(LABEL_TEMPLATES).map(([value, { size }]) => ({ value, title: t('labelService.designNamed', { name: t(`namedLabels.templates.${value}`), size: sizeText(size) }) })),
]
const formatDate = (iso: string) => new Date(iso).toLocaleDateString('de-CH')
const toCents = (francs: string | number) => Math.round(Number(francs) * 100)
const isAmount = (value: string | number) => String(value).trim() !== '' && Number(value) >= 0

const canSaveProduct = computed(() =>
  form.name.trim() !== '' && isAmount(form.shipping) && form.prices.every((p) => Number.isInteger(Number(p.quantity)) && Number(p.quantity) > 0 && isAmount(p.francs)),
)

function errorText(e: unknown): string {
  return (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error')
}

let request = 0
/** Lädt den Reiter neu; `limit` hält nach einer Aktion die schon geladenen Departments. */
async function load(limit?: number): Promise<void> {
  const current = ++request
  try {
    const data = await getLabelService(params({ limit }))
    if (current !== request) return
    groups.value = data.groups
    counts.value = data.counts
    more.value = data.more
    // Die Zahl am Menüpunkt zählt alles, nicht nur die gefilterten.
    if (!search.value && !filterAssigned.value) newLabelOrders.value = authStore.canManageLabelService ? data.counts.new : data.counts.print + data.counts.ship
    products.value = data.products
    service.value = data.service
    people.value = data.people
    loadError.value = ''
  } catch (e) {
    if (current === request) loadError.value = errorText(e)
  } finally {
    if (current === request) loading.value = false
  }
}

/** Neue Bestellungen sind noch niemandem zugewiesen. */
const filterAssigned = computed(() => (tab.value === 'new' || tab.value === 'products' ? '' : assigned.value))
const params = (page: { offset?: number; limit?: number }) => ({
  tab: tab.value === 'products' ? 'new' as const : tab.value,
  q: search.value || undefined,
  unpaid: tab.value === 'shipped' && unpaidOnly.value ? 1 as const : undefined,
  assigned: filterAssigned.value || undefined,
  ...page,
})

async function loadMore(): Promise<void> {
  const current = request
  loadingMore.value = true
  try {
    const data = await getLabelService(params({ offset: groups.value.length }))
    if (current !== request) return
    groups.value.push(...data.groups.filter((group) => !groups.value.some((known) => known.department_id === group.department_id)))
    more.value = data.more
  } catch (e) {
    toast.error(errorText(e))
  } finally {
    loadingMore.value = false
  }
}

async function run(id: string, action: () => Promise<void>): Promise<void> {
  if (busyId.value) return
  busyId.value = id
  try {
    await action()
    await load(Math.max(25, groups.value.length))
  } catch (e) {
    toast.error(errorText(e))
  } finally {
    busyId.value = ''
  }
}

type Action = { label: string; run: () => unknown }

const act = (busy: string, ids: string[], action: 'accept' | 'printed' | 'ship', mixedAddresses = false) => run(busy, async () => {
  await runLabelOrderAction(ids, action, mixedAddresses)
  toast.success(t(`labelService.done.${action}`))
})

const printLabel = (labels: number, total: number) => (labels > LABEL_PRINT_BATCH || labels < total
  ? t('labelService.printPart', { count: labels })
  : t('labelService.print'))

/** Schon heruntergeladen: danach steht «Als gedruckt markieren» in der Zeile. */
const downloaded = ref(new Set<string>())
const needsNamedPrint = (order: LabelServiceOrder) => order.named && order.status === 'accepted' && !order.printed_at && !downloaded.value.has(order.id)

/** Beschriftete Etiketten zeichnet der Browser wie die Vorschau im Shop; je Grösse entsteht ein PDF. */
const printNamed = (busy: string, orders: LabelServiceOrder[]) => run(busy, async () => {
  const pdfs = await buildNamedLabelPdfs(await getNamedLabels(orders.map((order) => order.id)))
  const name = orders.map((order) => order.number).slice(0, 3).join('_')
  for (const { size, bytes } of pdfs) saveLabelPdf(new Blob([bytes as BlobPart], { type: 'application/pdf' }), `${name}-${size}`)
  for (const order of orders) downloaded.value.add(order.id)
})

/** Der nächste Arbeitsschritt steht direkt in der Zeile. */
function mainAction(order: LabelServiceOrder): Action | null {
  const ids = [order.id]
  if (order.status === 'submitted') return { label: t('labelService.accept'), run: () => act(order.id, ids, 'accept') }
  if (order.unprinted > 0) return { label: printLabel(order.unprinted * order.copies, order.quantity), run: () => print(order, false) }
  if (order.status !== 'accepted') return null
  if (needsNamedPrint(order)) return { label: t('labelService.print'), run: () => printNamed(order.id, [order]) }
  return order.printed_at
    ? { label: t('labelService.ship'), run: () => act(order.id, ids, 'ship') }
    : { label: t('labelService.markPrinted'), run: () => act(order.id, ids, 'printed') }
}

/** Derselbe Schritt für alle Aufträge der Gruppe; ein PDF je Etikettengrösse. */
function groupActions(group: LabelServiceGroup): Action[] {
  if (group.orders.length < 2) return []
  const busy = group.department_id
  const ids = group.orders.map((order) => order.id)
  if (tab.value === 'new') return [{ label: t('labelService.acceptAll'), run: () => act(busy, ids, 'accept') }]
  if (tab.value !== 'print' && tab.value !== 'ship') return []
  const open = group.orders.filter((order) => order.unprinted > 0)
  const named = group.orders.filter(needsNamedPrint)
  if (open.length || named.length) {
    const sizes = [...new Set(open.map((order) => order.size))]
    const all: Action[] = named.length
      ? [{ label: t('labelService.printNamed', { count: named.reduce((sum, order) => sum + order.quantity, 0) }), run: () => printNamed(busy, named) }]
      : []
    return all.concat(sizes.map((size) => {
      const same = open.filter((order) => order.size === size)
      const labels = same.reduce((sum, order) => sum + order.unprinted * order.copies, 0)
      return {
        label: t('labelService.printAll', { size: sizeText(size), count: labels }),
        run: () => run(busy, async () => saveLabelPdf(await printLabelOrders(same.map((order) => order.id), false), same.map((order) => order.number).slice(0, 3).join('_'))),
      }
    }))
  }
  return tab.value === 'print'
    ? [{ label: t('labelService.markAllPrinted'), run: () => act(busy, ids, 'printed') }]
    : [{ label: t('labelService.shipAll'), run: () => shipAll(group) }]
}

async function shipAll(group: LabelServiceGroup): Promise<void> {
  const different = addresses(group)
  if (different.length > 1) {
    const ok = await confirm({
      title: t('labelService.shipAll'),
      message: t('labelService.shipMixedText', { count: different.length, addresses: different.map((address) => address.replace(/\n/g, ', ')).join(' / ') }),
      confirmText: t('labelService.shipAll'),
      variant: 'warning',
    })
    if (!ok) return
  }
  await act(group.department_id, group.orders.map((order) => order.id), 'ship', different.length > 1)
}
const togglePaid = (order: LabelServiceOrder) => run(order.id, () => setLabelOrderPaid(order.id, !order.paid_at))

async function cancel(order: LabelServiceOrder): Promise<void> {
  const ok = await confirm({
    title: t('labelService.cancel'),
    message: t('labelService.cancelText', { number: order.number }),
    confirmText: t('labelService.cancel'),
    variant: 'warning',
  })
  if (!ok) return
  await run(order.id, async () => {
    await cancelLabelOrder(order.id)
    toast.success(t('labelService.done.cancel'))
  })
}

async function print(order: LabelServiceOrder, reprint: boolean): Promise<void> {
  if (reprint) {
    const ok = await confirm({
      title: t('publicCodeBlocks.reprint'),
      message: t('publicCodeBlocks.reprintText', { count: order.free }),
      confirmText: t('publicCodeBlocks.reprint'),
      variant: 'warning',
    })
    if (!ok) return
  }
  await run(order.id, async () => saveLabelPdf(await printLabelOrders([order.id], reprint), order.number))
}

function openMisprint(order: LabelServiceOrder): void {
  misprintId.value = order.id
  misprintCopies.value = order.copies
  misprintOpen.value = true
}

const replaceMisprint = (code: string) => run(misprintId.value, async () => {
  await replaceMisprintedOrderCode(misprintId.value, code)
  misprintOpen.value = false
  toast.success(t('publicCodeBlocks.misprintDone'))
})

function openAssign(orders: LabelServiceOrder[]): void {
  assignOrders.value = orders
  assignTo.value = orders.every((order) => order.assigned_to?.id === orders[0].assigned_to?.id) ? orders[0].assigned_to?.id ?? '' : ''
  assignOpen.value = true
}

const saveAssign = () => run(ASSIGN_BUSY, async () => {
  await assignLabelOrders(assignOrders.value.map((order) => order.id), assignTo.value || null)
  assignOpen.value = false
  toast.success(t(assignTo.value ? 'labelService.done.assign' : 'labelService.done.unassign'))
})

function openSwitch(): void {
  switchNote.value = service.value?.note ?? ''
  switchOpen.value = true
}

const toggleService = () => run(SWITCH_BUSY, async () => {
  const enabled = !service.value?.enabled
  service.value = await setLabelServiceEnabled(enabled, enabled ? '' : switchNote.value)
  switchOpen.value = false
})

function openProduct(product: LabelProduct | null): void {
  Object.assign(form, {
    id: product?.id ?? null,
    name: product?.name ?? '',
    design: product?.template ?? product?.size ?? '50x25',
    prices: product?.prices.map((p) => ({ quantity: p.quantity, francs: (p.price_cents / 100).toFixed(2) })) ?? [{ quantity: 100, francs: '' }],
    shipping: product ? (product.shipping_cents / 100).toFixed(2) : '',
    active: product?.active ?? true,
  })
  productOpen.value = true
}

const saveProduct = () => run(PRODUCT_BUSY, async () => {
  await saveLabelProduct(form.id, {
    name: form.name.trim(),
    ...(form.design in LABEL_TEMPLATES ? { template: form.design as LabelTemplate } : { template: null, size: form.design }),
    prices: form.prices.map((p) => ({ quantity: Number(p.quantity), price_cents: toCents(p.francs) })),
    shipping_cents: toCents(form.shipping),
    active: form.active,
  })
  productOpen.value = false
})

watch([tab, unpaidOnly, assigned], () => {
  if (tab.value === 'products' && counts.value) return
  loading.value = true
  void load()
}, { immediate: true })
let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => void load(), 300)
})
onBeforeUnmount(() => clearTimeout(searchTimer))
</script>

<style scoped>
.label-service { display: flex; flex-direction: column; gap: 20px; max-width: 1100px; }
.label-service h1 { margin: 0; font-size: 24px; }
.label-service h2 { margin: 0 0 8px; font-size: 18px; }
.switch { margin-top: 8px; }
.off { margin: 0; padding: 10px 12px; border-radius: 8px; background: #fef3c7; color: #92400e; font-weight: 600; }
.counts { margin: 0; padding-left: 20px; }
.muted { color: #6b7280; margin: 4px 0 0; }
.error { color: #b91c1c; }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 10px 14px; }
.row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; align-items: flex-start; }
.filters { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; }
.filters__search { flex: 1 1 260px; max-width: 420px; }
.filters__assigned { flex: 0 1 240px; }
.orders { display: flex; flex-direction: column; align-items: stretch; gap: 14px; }
.group { display: flex; flex-direction: column; gap: 10px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 12px; background: #f9fafb; }
.warning { margin: 0; color: #92400e; font-weight: 600; font-size: 14px; }
.summary { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.toggle { flex: 1 1 280px; display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; min-width: 0; padding: 4px; border: 0; border-radius: 6px; background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.toggle:focus-visible { outline: 2px solid var(--color-primary); outline-offset: 2px; }
.toggle__main { flex: 1 1 200px; display: flex; flex-direction: column; min-width: 0; }
.toggle__main .muted { margin: 0; font-size: 13px; }
.status--paid { background: #dcfce7; color: #15803d; }
.status--unpaid { background: #fef3c7; color: #92400e; }
.details { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 12px; padding-top: 12px; border-top: 1px solid #e5e7eb; }
.details h3 { margin: 0 0 4px; font-size: 14px; }
.details p { margin: 0 0 8px; }
.meta { display: block; font-size: 13px; }
.address { white-space: pre-line; }
.status { padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-size: 12px; font-weight: 600; }
.actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
.form { display: flex; flex-direction: column; gap: 12px; }
.price-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; align-items: center; }
</style>
