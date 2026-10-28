import { computed, inject, provide, ref, watch, type ComputedRef, type InjectionKey, type Ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  createGrossanlassEinsatz,
  getGrossanlassUebersicht,
  issueGrossanlassEinsatz,
  updateGrossanlassEinsatz,
  updateGrossanlassUebersichtCommitment,
  type GaUebersichtCreatePayload,
  type GaUebersichtPayload,
} from '@/api/grossanlassUebersicht'
import type { GaPlace } from '@/api/grossanlassLogistics'
import { formatGaIsoLabel } from '@/views/grossanlass/grossanlassZusagePreviewData'
import type { GaPreviewEinsatz, GaPreviewWishTemplate } from '@/views/grossanlass/grossanlassEinsatzPreviewData'

export type GaUebersichtStore = {
  loading: Ref<boolean>
  error: Ref<string | null>
  data: Ref<GaUebersichtPayload | null>
  load: (opts?: { silent?: boolean }) => Promise<void>
  apply: (payload: GaUebersichtPayload) => void
  addPlace: (place: GaPlace) => void
  create: (payload: GaUebersichtCreatePayload) => Promise<void>
  createMany: (payloads: GaUebersichtCreatePayload[]) => Promise<void>
  issue: (id: string, userId?: string) => Promise<void>
  updateEinsatz: (
    id: string,
    data: { packed?: boolean; trip_released?: boolean; status?: string; from?: string; to?: string; qty?: number; kind?: 'einsatz' },
  ) => Promise<void>
  togglePacked: (commitmentId: string, packed: boolean) => Promise<void>
  markReturned: (commitmentId: string) => Promise<void>
  bookingRows: () => GaPreviewEinsatz[]
  wishTemplates: ComputedRef<GaPreviewWishTemplate[]>
}

export const gaUebersichtKey: InjectionKey<GaUebersichtStore> = Symbol('gaUebersicht')

const empty = (): GaUebersichtPayload => ({
  einsaetze: [],
  orders: [],
  conflicts: [],
  issues: [],
  pack: [],
  returns: [],
  cards: [],
  wishes: [],
  issued_by_object: {},
  places: [],
})

function toPreview(
  row: GaUebersichtPayload['einsaetze'][number],
  locale: string,
): GaPreviewEinsatz {
  return {
    id: row.id,
    objectId: row.object_id,
    objectName: row.object_name,
    kind: row.einsatz_kind,
    qty: row.qty,
    stock: row.stock,
    fromIso: row.from,
    toIso: row.to,
    fromLabel: formatGaIsoLabel(row.from, locale),
    toLabel: formatGaIsoLabel(row.to, locale),
    ressort: row.ressort,
    groupId: row.group_id,
    status: row.status,
    who: row.who,
    conflictId: row.conflict_id,
    barRole: 'einsatz',
    delivery: row.delivery ?? 'pickup',
    tripReleased: !!row.trip_released,
    canApprove: !!row.can_approve,
    isVehicle: !!row.is_vehicle,
    tour: row.tour ?? null,
    packed: row.packed,
    chauffeurUserId: row.chauffeur_user_id,
    destinationPlaceId: row.destination_place_id,
    place: row.place,
  }
}

export function createGaUebersichtStore(
  departmentId: ComputedRef<string>,
  locale: Ref<string> | ComputedRef<string>,
): GaUebersichtStore {
  const loading = ref(false)
  const error = ref<string | null>(null)
  const data = ref<GaUebersichtPayload | null>(null)

  function apply(payload: GaUebersichtPayload) {
    data.value = payload
  }

  function addPlace(place: GaPlace) {
    const current = data.value ?? empty()
    if ((current.places ?? []).some((row) => row.id === place.id)) return
    data.value = {
      ...current,
      places: [...(current.places ?? []), place],
    }
  }

  async function load(opts?: { silent?: boolean }) {
    if (!departmentId.value) return
    const silent = Boolean(opts?.silent && data.value)
    if (!silent) loading.value = true
    error.value = null
    try {
      data.value = await getGrossanlassUebersicht(departmentId.value)
    } catch (e: unknown) {
      const err = e as { response?: { data?: { error?: string } } }
      error.value = err.response?.data?.error || 'load-error'
      data.value = empty()
    } finally {
      if (!silent) loading.value = false
    }
  }

  async function create(payload: GaUebersichtCreatePayload) {
    if (!departmentId.value) return
    const result = await createGrossanlassEinsatz(departmentId.value, payload)
    if ('einsaetze' in result && Array.isArray(result.einsaetze)) {
      apply(result)
    }
    await load({ silent: true })
  }

  async function createMany(payloads: GaUebersichtCreatePayload[]) {
    if (!departmentId.value || payloads.length === 0) return
    let last: Awaited<ReturnType<typeof createGrossanlassEinsatz>> | null = null
    for (const payload of payloads) {
      last = await createGrossanlassEinsatz(departmentId.value, payload)
    }
    if (last && 'einsaetze' in last && Array.isArray(last.einsaetze)) {
      apply(last)
    }
    await load({ silent: true })
  }

  async function issue(id: string, userId?: string) {
    if (!departmentId.value) return
    apply(await issueGrossanlassEinsatz(departmentId.value, id, { user_id: userId }))
  }

  async function updateEinsatz(
    id: string,
    payload: { packed?: boolean; trip_released?: boolean; status?: string; from?: string; to?: string; qty?: number; kind?: 'einsatz' },
  ) {
    if (!departmentId.value) return
    const result = await updateGrossanlassEinsatz(departmentId.value, id, payload)
    if ('orders' in result) apply(result)
  }

  async function togglePacked(commitmentId: string, packed: boolean) {
    if (!departmentId.value) return
    apply(await updateGrossanlassUebersichtCommitment(departmentId.value, commitmentId, { packed }))
  }

  async function markReturned(commitmentId: string) {
    if (!departmentId.value) return
    apply(await updateGrossanlassUebersichtCommitment(departmentId.value, commitmentId, {
      returned_to_firm: true,
    }))
  }

  function bookingRows(): GaPreviewEinsatz[] {
    const loc = locale.value
    return (data.value?.einsaetze ?? []).map((row) => toPreview(row, loc))
  }

  const wishTemplates = computed<GaPreviewWishTemplate[]>(() =>
    (data.value?.wishes ?? [])
      .filter((wish) => wish.form_purpose !== 'company_tip')
      .map((wish) => ({
        id: wish.id,
        label: wish.label,
        objectId: wish.object_id || '',
        objectName: wish.object_name,
        kind: wish.kind,
        qty: wish.qty,
        stock: wish.stock,
        fromIso: wish.from,
        toIso: wish.to,
        fromLabel: formatGaIsoLabel(wish.from, locale.value),
        toLabel: formatGaIsoLabel(wish.to, locale.value),
        ressort: wish.ressort,
        who: wish.who,
        hasConflict: false,
        groupId: wish.group_id,
        roundId: wish.round_id,
        formPurpose: wish.form_purpose,
        lastStage: wish.last_stage,
        createdAt: wish.created_at,
        enoughOnHand: Boolean(wish.enough_on_hand),
        enoughOnHandSource: wish.enough_on_hand_source ?? null,
        enoughOnHandDetail: wish.enough_on_hand_detail ?? null,
        enoughOnHandRefId: wish.enough_on_hand_ref_id ?? null,
      })),
  )

  watch(departmentId, () => { void load() }, { immediate: true })

  return {
    loading,
    error,
    data,
    load,
    apply,
    addPlace,
    create,
    createMany,
    issue,
    updateEinsatz,
    togglePacked,
    markReturned,
    bookingRows,
    wishTemplates,
  }
}

export function provideGrossanlassUebersicht(): GaUebersichtStore {
  const route = useRoute()
  const { locale } = useI18n()
  const departmentId = computed(() => String(route.params.departmentId || ''))
  const store = createGaUebersichtStore(departmentId, locale)
  provide(gaUebersichtKey, store)
  return store
}

export function useGrossanlassUebersicht(): GaUebersichtStore {
  const injected = inject(gaUebersichtKey, null)
  if (injected) return injected
  return provideGrossanlassUebersicht()
}
