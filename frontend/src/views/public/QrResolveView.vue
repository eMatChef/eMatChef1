<template>
  <PublicMaterialView v-if="shown === 'material'" :lookup="legacyLookup as PublicLookupBatchResponse" />
  <PublicActivityView v-else-if="shown === 'activity'" :lookup="legacyLookup as PublicLookupActivityResponse" />
  <PublicWorkshopView v-else-if="shown === 'workshop'" :lookup="legacyLookup as PublicLookupWorkshopResponse" />
  <main v-else class="qr-page">
    <section class="qr-card" aria-live="polite">
      <EmcLogoMark size="sm" />

      <p v-if="shown === 'loading'" class="qr-text">{{ t('public.qr.loading') }}</p>

      <template v-else-if="shown === 'invalid'">
        <h1 class="qr-title">{{ t('public.qr.invalidTitle') }}</h1>
        <p class="qr-text">{{ invalidHint }}</p>
        <div v-if="result?.suggestions?.length" class="qr-suggestions">
          <p class="qr-text">{{ t('public.qr.suggestionsTitle') }}</p>
          <button
            v-for="s in result.suggestions"
            :key="s.code"
            type="button"
            class="qr-button qr-button--outline"
            @click="openCode(s.code)"
          >
            {{ formatForPrint(s.code) }}
          </button>
        </div>
        <form class="qr-retry" @submit.prevent="submitManual">
          <label for="qr-code-input" class="qr-label">{{ t('public.qr.codeLabel') }}</label>
          <input
            id="qr-code-input"
            v-model="manualInput"
            class="qr-input"
            type="text"
            autocomplete="off"
            autocapitalize="characters"
            spellcheck="false"
            :placeholder="t('public.qr.codePlaceholder')"
          />
          <button type="submit" class="qr-button">{{ t('public.qr.check') }}</button>
        </form>
      </template>

      <template v-else-if="shown === 'login_required'">
        <h1 class="qr-title">{{ t('public.qr.loginRequiredTitle') }}</h1>
        <p class="qr-text">{{ loginRequiredText }}</p>
        <a class="qr-button" :href="loginHref">{{ t('public.qr.login') }}</a>
      </template>

      <template v-else-if="shown === 'info'">
        <h1 class="qr-title">{{ infoTitle }}</h1>
        <p class="qr-text">{{ infoText }}</p>
        <a v-if="result?.view === 'internal'" class="qr-button" :href="dashboardHref">{{ t('public.qr.toDashboard') }}</a>
      </template>

      <template v-else-if="shown === 'opening'">
        <p class="qr-text">{{ t('public.qr.internalOpening') }}</p>
      </template>

      <template v-else>
        <h1 class="qr-title">{{ messageTitle }}</h1>
        <p class="qr-text">{{ messageText }}</p>
        <a v-if="result?.state === 'reserved' && !authStore.isLoggedIn" class="qr-button" :href="loginHref">{{ t('public.qr.login') }}</a>
      </template>
    </section>
  </main>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { resolveQr, type QrResolveResponse } from '@/api/qr'
import type {
  PublicLookupActivityResponse,
  PublicLookupBatchResponse,
  PublicLookupWorkshopResponse,
} from '@/api/public/publicLookup'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import { useAuthStore } from '@/stores/auth'
import { getAppLoginTarget } from '@/utils/appLoginUrl'
import {
  navigateToAppActivityDetail,
  navigateToAppGaCharge,
  navigateToAppMaterialDetail,
  navigateToAppNewMaterialWithLabel,
  navigateToAppWorkshopTicket,
} from '@/utils/qrAppNavigation'
import { faultyBlock, formatForPrint, normalizePublicCode } from '@/utils/publicCodeFormat'
import { qrInternalTarget } from '@/utils/qrRoute'
import PublicActivityView from './PublicActivityView.vue'
import PublicMaterialView from './PublicMaterialView.vue'
import PublicWorkshopView from './PublicWorkshopView.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const loading = ref(true)
const result = ref<QrResolveResponse | null>(null)
const manualInput = ref('')

type Shown =
  | 'loading'
  | 'opening'
  | 'material'
  | 'activity'
  | 'workshop'
  | 'login_required'
  | 'info'
  | 'invalid'
  | 'message'

const shown = computed<Shown>(() => {
  const r = result.value
  if (loading.value || !r) return 'loading'
  if (r.state === 'invalid') return 'invalid'
  if (r.state === 'reserved' && r.department) return 'opening'
  if (r.state !== 'ok') return 'message'
  if (r.view === 'login_required') return 'login_required'
  if (r.view === 'internal') return qrInternalTarget(r) ? 'opening' : 'info'
  if (r.type === 'batch' || r.type === 'material') return 'material'
  if (r.type === 'activity') return 'activity'
  if (r.type === 'workshop') return 'workshop'
  return 'info'
})

/** Antwort im Format der bestehenden öffentlichen Seiten (Angaben des Objekts, Department, Kontaktfelder). */
const legacyLookup = computed(() => ({
  code: result.value?.code ?? '',
  entity_type: result.value?.type,
  department: result.value?.department,
  ...(result.value?.data ?? {}),
}))

const invalidHint = computed(() => {
  const block = result.value?.faulty_block
  if (!block) return t('public.qr.invalidGeneric')
  return t('public.qr.invalidHint', { block, range: block === 1 ? '1–9' : '10–18' })
})

const messageTitle = computed(() => {
  switch (result.value?.state) {
    case 'reserved':
      return t('public.qr.reservedTitle')
    case 'revoked':
      return t('public.qr.revokedTitle')
    case 'inactive':
      return t('public.qr.inactiveTitle')
    case 'rate_limited':
      return t('public.qr.rateLimitedTitle')
    default:
      return t('public.qr.unknownTitle')
  }
})
const messageText = computed(() => {
  switch (result.value?.state) {
    case 'reserved':
      return t('public.qr.reservedText')
    case 'revoked':
      return t('public.qr.revokedText')
    case 'inactive':
      return t('public.qr.inactiveText')
    case 'rate_limited':
      return t('public.qr.rateLimitedText')
    default:
      return t('public.qr.unknownText')
  }
})

const eventName = computed(() => String(result.value?.data?.event_name ?? result.value?.department?.name ?? ''))
const loginRequiredText = computed(() =>
  result.value?.type === 'ga_pack'
    ? t('public.qr.gaPackText', { event: eventName.value })
    : t('public.qr.loginRequiredText'),
)

const infoTitle = computed(() => {
  switch (result.value?.type) {
    case 'ga_place':
      return t('public.qr.gaPlaceTitle')
    case 'ga_pack':
      return t('public.qr.gaPackTitle')
    case 'ga_user_card':
      return t('public.qr.gaCardTitle')
    case 'offer':
      return t('public.qr.offerTitle')
    case 'storage_address':
    case 'storage_rack':
    case 'storage_slot':
      return t(`public.qr.type${result.value.type.charAt(0).toUpperCase()}${result.value.type.slice(1)}`)
    default:
      return t('public.qr.materialTitle')
  }
})
const infoText = computed(() => {
  const r = result.value
  if (r?.type === 'ga_place') {
    return t('public.qr.gaPlaceText', { place: String(r.data?.place_name ?? r.data?.name ?? ''), event: eventName.value })
  }
  if (r?.type === 'ga_pack') return eventName.value
  if (r?.type === 'ga_user_card') return t('public.qr.gaCardText', { event: eventName.value })
  if (r?.type === 'offer') {
    if (r.data?.state === 'closed') return t('public.qr.offerClosedText', { event: eventName.value })
    return t('public.qr.offerText', { title: String(r.data?.offer_title ?? ''), price: String(r.data?.price_chf ?? ''), event: eventName.value })
  }
  return String(r?.data?.label ?? r?.data?.name ?? '')
})

const dashboardHref = computed(() => (result.value?.department ? `/${result.value.department.id}/dep/dashboard` : '/'))
/** Nach dem Anmelden geht es mit demselben Code weiter. */
const loginHref = computed(() => {
  const code = result.value?.code
  return code ? `${getAppLoginTarget()}?redirect=${encodeURIComponent(`/${code}`)}` : getAppLoginTarget()
})

function openCode(code: string): void {
  void router.push(`/${code}`)
}

function submitManual(): void {
  const code = normalizePublicCode(manualInput.value)
  if (code) openCode(code)
}

function openInternal(r: QrResolveResponse): boolean {
  const target = qrInternalTarget(r)
  if (!target) return false
  if (target.kind === 'material') navigateToAppMaterialDetail(router, target.departmentId, target.materialId, target.batchId)
  else if (target.kind === 'ga_charge') navigateToAppGaCharge(router, target.departmentId, target.commitmentId)
  else if (target.kind === 'activity') navigateToAppActivityDetail(router, target.departmentId, target.activityId)
  else navigateToAppWorkshopTicket(router, target.departmentId, target.ticketId)
  return true
}

async function load(): Promise<void> {
  loading.value = true
  result.value = null
  const raw = String(route.params.code ?? '')
  const code = normalizePublicCode(raw)
  const block = code ? faultyBlock(code) : null
  // Tippfehler ohne Anmeldung erkennt schon die Prüfung im Browser; angemeldet fragt die Auflösung nach Vorschlägen.
  if (code === null || (block !== null && !authStore.isLoggedIn)) {
    result.value = { state: 'invalid', faulty_block: block ?? undefined }
    loading.value = false
    return
  }
  const resolved = await resolveQr(code)
  result.value = resolved
  loading.value = false
  if (resolved.state === 'ok' && resolved.view === 'internal') openInternal(resolved)
  // Department nur für Personen mit `material.manage`: Etikett gleich erfassen.
  if (resolved.state === 'reserved' && resolved.department) navigateToAppNewMaterialWithLabel(router, resolved.department.id, code)
}

onMounted(async () => {
  await authStore.loadUserSessionFromCookie(true)
  await load()
})
watch(() => route.params.code, () => void load())
</script>

<style scoped>
.qr-page {
  min-height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px 16px;
  background: var(--public-page-bg, #f8fafc);
}

.qr-card {
  width: 100%;
  max-width: 420px;
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 24px;
  border-radius: 16px;
  background: var(--public-card-bg, #fff);
  border: 1px solid var(--public-card-border, #e5e7eb);
  text-align: center;
  align-items: center;
}

.qr-title {
  margin: 0;
  font-size: 1.25rem;
}

.qr-text {
  margin: 0;
  color: var(--public-text-muted, #4b5563);
}

.qr-suggestions,
.qr-retry {
  display: flex;
  flex-direction: column;
  gap: 8px;
  width: 100%;
}

.qr-label {
  font-size: 0.85rem;
  text-align: left;
}

.qr-input {
  padding: 10px 12px;
  border-radius: 8px;
  border: 1px solid var(--public-card-border, #d1d5db);
  font: inherit;
  font-family: ui-monospace, monospace;
  text-transform: uppercase;
}

.qr-button {
  display: inline-block;
  padding: 10px 16px;
  border-radius: 8px;
  border: 1px solid transparent;
  background: var(--public-btn-bg, #111827);
  color: var(--public-btn-fg, #fff);
  font: inherit;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
}

.qr-button--outline {
  background: transparent;
  color: inherit;
  border-color: var(--public-card-border, #d1d5db);
  font-family: ui-monospace, monospace;
}
</style>
