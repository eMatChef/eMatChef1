<template>
  <div class="label-service">
    <header>
      <h1>{{ t('labelService.title') }}</h1>
      <p class="muted">{{ t('labelService.description') }}</p>
    </header>

    <ELoadingState v-if="loading" variant="inline" :message="t('common.loading')" />
    <p v-else-if="loadError" class="error" role="alert">{{ loadError }}</p>
    <template v-else>
      <section>
        <h2>{{ t('labelService.orders') }}</h2>
        <p v-if="orders.length === 0" class="muted">{{ t('labelService.ordersEmpty') }}</p>
        <ul class="list">
          <li v-for="order in orders" :key="order.id" class="card row">
            <div>
              <strong>{{ order.department_name }}</strong> · {{ order.quantity }} × {{ order.product_name }} ({{ sizeText(order.size) }})
              <span class="status">{{ t(`labelShop.status.${order.status}`) }}</span>
              <span class="muted meta">
                {{ t('labelShop.orderedAt', { date: formatDate(order.created_at) }) }} · {{ formatCents(order.price_cents + order.shipping_cents) }}
                <template v-if="order.status !== 'cancelled'"> · {{ t(order.paid_at ? 'labelShop.paid' : 'labelShop.unpaid') }}</template>
              </span>
              <span class="address">{{ order.address }}</span>
            </div>
            <div class="actions">
              <template v-if="order.status === 'submitted'">
                <EButton variant="primary" size="small" :loading="busyId === order.id" @click="act(order.id, 'accept')">{{ t('labelService.accept') }}</EButton>
                <EButton variant="secondary" size="small" :loading="busyId === order.id" @click="cancel(order)">{{ t('labelService.cancel') }}</EButton>
              </template>
              <template v-if="order.status === 'accepted'">
                <EButton v-if="order.unprinted" variant="primary" size="small" :loading="busyId === order.id" @click="print(order, false)">
                  {{ t('publicCodeBlocks.print', { count: Math.min(order.unprinted, LABEL_PRINT_BATCH) }) }}
                </EButton>
                <EButton v-else variant="primary" size="small" :loading="busyId === order.id" @click="act(order.id, 'ship')">{{ t('labelService.ship') }}</EButton>
                <template v-if="order.free > order.unprinted">
                  <EButton variant="secondary" size="small" :loading="busyId === order.id" @click="print(order, true)">{{ t('publicCodeBlocks.reprint') }}</EButton>
                  <EButton variant="secondary" size="small" @click="openMisprint(order.id)">{{ t('publicCodeBlocks.misprint') }}</EButton>
                </template>
              </template>
              <EButton v-if="order.status !== 'cancelled'" variant="secondary" size="small" :loading="busyId === order.id" @click="togglePaid(order)">
                {{ t(order.paid_at ? 'labelService.markUnpaid' : 'labelService.markPaid') }}
              </EButton>
            </div>
          </li>
        </ul>
      </section>

      <section>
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

    <MisprintDialog v-model="misprintOpen" :loading="busyId === misprintId" @submit="replaceMisprint" />

    <EDialog v-model="productOpen" :title="t('labelService.product')" :max-width="520">
      <div class="form">
        <ETextField v-model="form.name" :label="t('labelService.name')" maxlength="120" hide-details />
        <ESelect v-model="form.size" :items="sizeItems" :label="t('publicCodeBlocks.size')" hide-details />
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
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  formatCents,
  getLabelService,
  newLabelOrders,
  printLabelOrder,
  replaceMisprintedOrderCode,
  runLabelOrderAction,
  saveLabelProduct,
  setLabelOrderPaid,
  type LabelProduct,
  type LabelServiceOrder,
} from '@/api/labelShop'
import { BLANK_LABEL_SIZES, LABEL_PRINT_BATCH, saveLabelPdf, type BlankLabelSize } from '@/api/publicCodeBlocks'
import { EButton, ECheckbox, EDialog, ESelect, ETextField } from '@/components/form/base'
import MisprintDialog from '@/components/labels/MisprintDialog.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'

/** Etikettenservice: Aufträge annehmen, drucken, versenden; Produkte und Preise. Zugang prüft der Router und das Backend. */
const PRODUCT_BUSY = 'product'
const { t } = useI18n()
const toast = useToast()
const { confirm } = useConfirm()

const loading = ref(true)
const loadError = ref('')
const busyId = ref('')
const orders = ref<LabelServiceOrder[]>([])
const products = ref<LabelProduct[]>([])
const misprintOpen = ref(false)
const misprintId = ref('')
const productOpen = ref(false)
const form = reactive({
  id: null as string | null,
  name: '',
  size: '50x25' as BlankLabelSize,
  prices: [] as { quantity: string | number; francs: string | number }[],
  shipping: '' as string | number,
  active: false,
})

const sizeText = (size: string) => `${size.replace('x', ' × ')} mm`
const sizeItems = BLANK_LABEL_SIZES.map((value) => ({ value, title: sizeText(value) }))
const formatDate = (iso: string) => new Date(iso).toLocaleDateString('de-CH')
const toCents = (francs: string | number) => Math.round(Number(francs) * 100)
const isAmount = (value: string | number) => String(value).trim() !== '' && Number(value) >= 0

const canSaveProduct = computed(() =>
  form.name.trim() !== '' && isAmount(form.shipping) && form.prices.every((p) => Number.isInteger(Number(p.quantity)) && Number(p.quantity) > 0 && isAmount(p.francs)),
)

function errorText(e: unknown): string {
  return (e as { response?: { data?: { error?: string } } }).response?.data?.error || t('labelShop.error')
}

async function load(): Promise<void> {
  try {
    const data = await getLabelService()
    orders.value = data.orders
    newLabelOrders.value = data.orders.filter((order) => order.status === 'submitted').length
    products.value = data.products
    loadError.value = ''
  } catch (e) {
    loadError.value = errorText(e)
  } finally {
    loading.value = false
  }
}

async function run(id: string, action: () => Promise<void>): Promise<void> {
  if (busyId.value) return
  busyId.value = id
  try {
    await action()
    await load()
  } catch (e) {
    toast.error(errorText(e))
  } finally {
    busyId.value = ''
  }
}

const act = (id: string, action: 'accept' | 'ship' | 'cancel') => run(id, () => runLabelOrderAction(id, action))
const togglePaid = (order: LabelServiceOrder) => run(order.id, () => setLabelOrderPaid(order.id, !order.paid_at))

async function cancel(order: LabelServiceOrder): Promise<void> {
  const ok = await confirm({
    title: t('labelService.cancel'),
    message: t('labelService.cancelText', { department: order.department_name ?? '' }),
    confirmText: t('labelService.cancel'),
    variant: 'warning',
  })
  if (ok) await act(order.id, 'cancel')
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
  await run(order.id, async () => saveLabelPdf(await printLabelOrder(order.id, reprint), order.id))
}

function openMisprint(id: string): void {
  misprintId.value = id
  misprintOpen.value = true
}

const replaceMisprint = (code: string) => run(misprintId.value, async () => {
  await replaceMisprintedOrderCode(misprintId.value, code)
  misprintOpen.value = false
  toast.success(t('publicCodeBlocks.misprintDone'))
})

function openProduct(product: LabelProduct | null): void {
  Object.assign(form, {
    id: product?.id ?? null,
    name: product?.name ?? '',
    size: product?.size ?? '50x25',
    prices: product?.prices.map((p) => ({ quantity: p.quantity, francs: (p.price_cents / 100).toFixed(2) })) ?? [{ quantity: 100, francs: '' }],
    shipping: product ? (product.shipping_cents / 100).toFixed(2) : '',
    active: product?.active ?? true,
  })
  productOpen.value = true
}

const saveProduct = () => run(PRODUCT_BUSY, async () => {
  await saveLabelProduct(form.id, {
    name: form.name.trim(),
    size: form.size,
    prices: form.prices.map((p) => ({ quantity: Number(p.quantity), price_cents: toCents(p.francs) })),
    shipping_cents: toCents(form.shipping),
    active: form.active,
  })
  productOpen.value = false
})

onMounted(load)
</script>

<style scoped>
.label-service { display: flex; flex-direction: column; gap: 20px; max-width: 1100px; }
.label-service h1 { margin: 0; font-size: 24px; }
.label-service h2 { margin: 0 0 8px; font-size: 18px; }
.muted { color: #6b7280; margin: 4px 0 0; }
.error { color: #b91c1c; }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; }
.row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; align-items: flex-start; }
.meta { display: block; font-size: 13px; }
.address { display: block; margin-top: 8px; white-space: pre-line; }
.status { margin-left: 8px; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-size: 12px; font-weight: 600; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; }
.form { display: flex; flex-direction: column; gap: 12px; }
.price-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; align-items: center; }
</style>
