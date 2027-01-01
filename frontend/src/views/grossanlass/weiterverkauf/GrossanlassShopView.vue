<template>
  <section class="shop-admin" data-testid="ga-shop-admin">
    <p class="muted">{{ t('grossanlass.shop.admin.intro') }}</p>

    <div class="card">
      <h3>{{ t('grossanlass.shop.admin.window') }}</h3>
      <div class="grid">
        <ETextField v-model="shopName" :label="t('grossanlass.shop.admin.name')" hide-details density="compact" />
        <ETextField v-model="opensAt" type="datetime-local" :label="t('grossanlass.shop.admin.opens')" hide-details density="compact" />
        <ETextField v-model="closesAt" type="datetime-local" :label="t('grossanlass.shop.admin.closes')" hide-details density="compact" />
      </div>
      <div class="row">
        <EButton variant="secondary" size="small" :loading="busy" data-testid="ga-shop-save-window" @click="saveWindow">{{ t('common.save') }}</EButton>
        <a :href="shopUrl" target="_blank" rel="noopener" class="link" data-testid="ga-shop-public-link">{{ t('grossanlass.shop.admin.publicLink') }}</a>
        <EButton variant="secondary" size="small" data-testid="ga-shop-preview-toggle" @click="togglePreview">{{ preview ? t('grossanlass.shop.admin.previewHide') : t('grossanlass.shop.admin.preview') }}</EButton>
      </div>
      <div v-if="preview" class="preview" data-testid="ga-shop-preview">
        <p class="muted">{{ t('grossanlass.shop.admin.previewNote') }} {{ preview.live ? t('grossanlass.shop.admin.previewLive') : t('grossanlass.shop.admin.previewNotLive') }}</p>
        <strong>{{ preview.shop_name || t('grossanlass.shop.public.title') }}</strong>
        <p v-if="!preview.offers.length" class="muted">{{ t('grossanlass.shop.public.empty') }}</p>
        <ul class="offers">
          <li v-for="o in preview.offers" :key="o.id">
            <div><strong>{{ o.title }}</strong> <small>{{ chf(o.price_chf) }} · {{ t(`grossanlass.shop.condition.${o.condition}`) }} · {{ t('grossanlass.shop.public.available', { count: o.available }) }}</small></div>
          </li>
        </ul>
      </div>
    </div>

    <div class="card">
      <div class="row row--between">
        <h3>{{ t('grossanlass.shop.admin.offers') }}</h3>
        <EButton variant="primary" size="small" data-testid="ga-shop-new-offer" @click="edit(null)">{{ t('grossanlass.shop.admin.newOffer') }}</EButton>
      </div>
      <p v-if="!offers.length" class="muted">{{ t('grossanlass.shop.admin.noOffers') }}</p>
      <ul class="offers">
        <li v-for="offer in offers" :key="offer.id" :data-testid="`ga-offer-${offer.id}`">
          <div>
            <strong>{{ offer.title }}</strong>
            <span class="chip">{{ t(`grossanlass.shop.status.${offer.status}`) }}</span>
            <small>{{ chf(offer.price_chf) }} · {{ offer.quantity - offer.reserved }}/{{ offer.quantity }} {{ t('grossanlass.shop.admin.free') }}<template v-if="offer.public_code"> · {{ t('grossanlass.shop.admin.code') }} {{ offer.public_code }}</template></small>
          </div>
          <div class="row">
            <EButton variant="text" size="small" :disabled="offer.status === 'closed'" @click="edit(offer)">{{ t('common.edit') }}</EButton>
            <EButton v-if="offer.public_code && offer.status !== 'closed'" variant="text" size="small" :data-testid="`ga-offer-print-${offer.id}`" @click="printCode(offer)">{{ t('grossanlass.shop.admin.printCode') }}</EButton>
            <EButton v-if="offer.status === 'draft'" variant="text" size="small" :data-testid="`ga-offer-publish-${offer.id}`" @click="act(() => publishGaOffer(departmentId, offer.id))">{{ t('grossanlass.shop.admin.publish') }}</EButton>
            <EButton v-if="offer.status !== 'closed'" variant="text" size="small" @click="act(() => closeGaOffer(departmentId, offer.id))">{{ t('grossanlass.shop.admin.close') }}</EButton>
            <EButton variant="text" size="small" @click="toggle(offer.id)">{{ t('grossanlass.shop.admin.reservations') }}</EButton>
          </div>
          <ul v-if="openId === offer.id" class="reservations">
            <li v-if="!reservations.length" class="muted">{{ t('grossanlass.shop.admin.noReservations') }}</li>
            <li v-for="r in reservations" :key="r.id">
              <span>{{ r.quantity }}× {{ r.buyer_name }} · {{ r.buyer_email }} · {{ r.buyer_phone }} · {{ r.buyer_address }}</span>
              <span class="chip">{{ t(`grossanlass.shop.reservation.${r.status}`) }}</span>
              <EButton v-if="r.status === 'confirmed'" variant="text" size="small" :data-testid="`ga-handover-${r.id}`" @click="handOver(r.id)">{{ t('grossanlass.shop.admin.handOver') }}</EButton>
              <template v-if="r.status === 'reserved'">
                <EButton variant="text" size="small" @click="decide(r.id, true)">{{ t('grossanlass.shop.admin.confirm') }}</EButton>
                <EButton variant="text" size="small" @click="decide(r.id, false)">{{ t('grossanlass.shop.admin.reject') }}</EButton>
              </template>
            </li>
          </ul>
        </li>
      </ul>
    </div>

    <EDialog v-model="dialogOpen" :title="editing ? t('grossanlass.shop.admin.editOffer') : t('grossanlass.shop.admin.newOffer')" :max-width="520">
      <form class="form" @submit.prevent="saveOffer">
        <ETextField v-model="form.title" :label="t('grossanlass.shop.admin.title')" hide-details density="compact" data-testid="ga-offer-title" />
        <ETextarea v-model="form.description" :label="t('grossanlass.shop.admin.description')" rows="2" hide-details />
        <ETextField v-model="form.price_chf" type="number" min="0" step="0.05" :label="t('grossanlass.shop.admin.price')" hide-details density="compact" data-testid="ga-offer-price" />
        <ETextField v-model="form.quantity" type="number" min="1" :label="t('grossanlass.shop.admin.quantity')" hide-details density="compact" data-testid="ga-offer-quantity" />
        <ESelect v-model="form.condition" :items="conditionItems" :label="t('grossanlass.shop.admin.condition')" hide-details density="compact" />
        <ETextField v-model="form.pickup_place" :label="t('grossanlass.shop.admin.pickup')" hide-details density="compact" />
        <ESelect v-model="form.commitment_id" :items="commitmentItems" clearable :label="t('grossanlass.shop.admin.commitment')" :hint="t('grossanlass.shop.admin.commitmentHint')" persistent-hint density="compact" />
        <ESelect v-model="form.visibility" :items="visibilityItems" :label="t('grossanlass.shop.admin.visibility')" hide-details density="compact" />
        <ETextField v-model="form.available_until" type="datetime-local" :label="t('grossanlass.shop.admin.until')" hide-details density="compact" />
      </form>
      <template #actions>
        <EButton variant="secondary" @click="dialogOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :loading="busy" data-testid="ga-offer-save" @click="saveOffer">{{ t('common.save') }}</EButton>
      </template>
    </EDialog>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { EButton, EDialog, ESelect, ETextField, ETextarea } from '@/components/form/base'
import { useToast } from '@/composables/useToast'
import { getGrossanlassPlanung, updateGrossanlassPlanung } from '@/api/grossanlassPlanung'
import {
  closeGaOffer,
  handOverGaReservation,
  decideGaReservation,
  listGaOffers,
  getGaShopPreview,
  listGaReservations,
  publishGaOffer,
  saveGaOffer,
  type GaOffer,
  type PublicShop,
  type GaReservation,
} from '@/api/grossanlassShop'
import { getShopUrl } from '@/utils/shopHost'
import { addPrintCartItem } from '@/api/tasks'
import { resolveQrUrl } from '@/utils/publicQrUrl'
import { getGrossanlassCommitments, type GrossanlassCommitment } from '@/api/grossanlassCommitments'

defineOptions({ name: 'GrossanlassShopView' })

// Verwaltung des Weiterverkaufs-Shops: Shop-Fenster, Angebote, Reservierungen (nur ga-mw/ga-cmw; der Server prüft).
const { t, locale } = useI18n()
const route = useRoute()
const toast = useToast()
const departmentId = computed(() => String(route.params.departmentId || ''))
const offers = ref<GaOffer[]>([])
const reservations = ref<GaReservation[]>([])
const openId = ref('')
const busy = ref(false)
const dialogOpen = ref(false)
const editing = ref<GaOffer | null>(null)
const shopName = ref('')
const opensAt = ref('')
const closesAt = ref('')
const form = reactive({ title: '', description: '', price_chf: '', quantity: '1', condition: 'good', pickup_place: '', visibility: 'public', available_until: '', commitment_id: '' as string | null })
const commitments = ref<GrossanlassCommitment[]>([])
const commitmentItems = computed(() => commitments.value.map((c) => ({ title: c.name, value: c.id })))

/** QR des Angebots in den Druckkorb legen (Schema {QR-Host}/{CODE}); gedruckt wird dort wie bei allen Etiketten. */
async function printCode(offer: GaOffer) {
  try {
    const { created } = await addPrintCartItem({
      department_id: departmentId.value,
      entity_type: 'offer',
      entity_id: offer.id,
      label: offer.title,
      public_code: offer.public_code,
      public_url: resolveQrUrl(null, offer.public_code),
    })
    toast.success(t(created ? 'grossanlass.shop.admin.printQueued' : 'grossanlass.shop.admin.printAlready'))
  } catch {
    toast.error(t('grossanlass.shop.admin.error'))
  }
}

const preview = ref<PublicShop | null>(null)
async function togglePreview() {
  if (preview.value) {
    preview.value = null
    return
  }
  try {
    preview.value = await getGaShopPreview(departmentId.value)
  } catch {
    toast.error(t('grossanlass.shop.admin.error'))
  }
}
const shopUrl = computed(() => getShopUrl(departmentId.value))
const chf = (value: number) => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'CHF' }).format(value)
const toLocal = (iso: string | null | undefined) => (iso ? iso.slice(0, 16) : '')
const conditionItems = computed(() => ['new', 'good', 'used'].map((v) => ({ title: t(`grossanlass.shop.condition.${v}`), value: v })))
const visibilityItems = computed(() => ['public', 'ematchef', 'organisation'].map((v) => ({ title: t(`grossanlass.shop.visibility.${v}`), value: v })))

function fail(e: unknown) {
  toast.error((e as { response?: { data?: { error?: string } } })?.response?.data?.error || t('grossanlass.shop.admin.error'))
}

async function load() {
  try {
    const overview = await getGrossanlassPlanung(departmentId.value)
    const config = overview.config
    shopName.value = config.shop_name ?? ''
    opensAt.value = toLocal(config.shop_opens_at)
    closesAt.value = toLocal(config.shop_closes_at)
    offers.value = await listGaOffers(departmentId.value)
    commitments.value = await getGrossanlassCommitments(departmentId.value).catch(() => [])
  } catch (e) {
    fail(e)
  }
}

async function act(action: () => Promise<unknown>) {
  busy.value = true
  try {
    await action()
    await load()
  } catch (e) {
    fail(e)
  } finally {
    busy.value = false
  }
}

const saveWindow = () => act(() => updateGrossanlassPlanung(departmentId.value, {
  shop_name: shopName.value,
  shop_opens_at: opensAt.value ? `${opensAt.value}:00` : null,
  shop_closes_at: closesAt.value ? `${closesAt.value}:00` : null,
}))

/** Aus dem Rückbau: neues Angebot mit Material und Menge vorbereiten. */
function prefillFromTeardown() {
  const commitment = commitments.value.find((row) => row.id === route.query.commitment)
  if (!commitment) return
  edit(null)
  Object.assign(form, { title: commitment.name, commitment_id: commitment.id, quantity: String(Number(route.query.quantity) || 1) })
}

function edit(offer: GaOffer | null) {
  editing.value = offer
  Object.assign(form, {
    title: offer?.title ?? '', description: offer?.description ?? '', price_chf: offer ? String(offer.price_chf) : '',
    quantity: offer ? String(offer.quantity) : '1', condition: offer?.condition ?? 'good', pickup_place: offer?.pickup_place ?? '',
    visibility: offer?.visibility ?? 'public', available_until: toLocal(offer?.available_until), commitment_id: offer?.commitment_id ?? null,
  })
  dialogOpen.value = true
}

async function saveOffer() {
  await act(async () => {
    await saveGaOffer(departmentId.value, editing.value?.id ?? null, {
      title: form.title, description: form.description, price_chf: Number(form.price_chf), quantity: Number(form.quantity),
      condition: form.condition as GaOffer['condition'], pickup_place: form.pickup_place, visibility: form.visibility as GaOffer['visibility'],
      available_until: form.available_until ? `${form.available_until}:00` : null,
      commitment_id: form.commitment_id || null,
    })
    dialogOpen.value = false
  })
}

async function toggle(id: string) {
  if (openId.value === id) {
    openId.value = ''
    return
  }
  openId.value = id
  try {
    reservations.value = await listGaReservations(departmentId.value, id)
  } catch (e) {
    fail(e)
  }
}

async function handOver(reservationId: string) {
  await act(async () => {
    const result = await handOverGaReservation(departmentId.value, reservationId)
    toast.success(t(result.booked ? 'grossanlass.shop.admin.handedOverBooked' : 'grossanlass.shop.admin.handedOver', { amount: result.revenue_chf }))
    reservations.value = await listGaReservations(departmentId.value, openId.value)
  })
}

async function decide(reservationId: string, confirm: boolean) {
  await act(async () => {
    await decideGaReservation(departmentId.value, reservationId, confirm)
    reservations.value = await listGaReservations(departmentId.value, openId.value)
  })
}

onMounted(async () => {
  await load()
  prefillFromTeardown()
})
</script>

<style scoped>
.shop-admin { display: grid; gap: 16px; }
.card { border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; background: #fff; }
.card h3 { margin: 0 0 8px; font-size: 1rem; }
.grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 8px; }
.row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 8px; }
.row--between { justify-content: space-between; margin-top: 0; }
.offers, .reservations { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
.offers > li { display: grid; gap: 4px; border-top: 1px solid #f1f5f9; padding-top: 8px; }
.reservations { margin: 6px 0 0 12px; font-size: 0.88rem; }
.chip { margin: 0 8px; padding: 1px 8px; border-radius: 999px; background: #f1f5f9; font-size: 0.75rem; }
.form { display: grid; gap: 10px; }
.muted { color: #64748b; font-size: 0.88rem; }
.preview { margin-top: 10px; padding: 10px 12px; border: 1px dashed #94a3b8; border-radius: 10px; }
.link { color: #0284c7; font-size: 0.88rem; }
small { color: #64748b; }
</style>
