<template>
  <div class="inventory-count">
    <header class="inventory-count__header">
      <EButton variant="text" size="small" @click="backToList">{{ t('tasksInventory.backToList') }}</EButton>
      <div v-if="task" class="inventory-count__title">
        <h2>{{ task.title }}</h2>
        <span class="inventory-count__muted">{{ task.status_label }} · {{ t('tasksInventory.progress', { counted: countedTotal, total: task.lines.length }) }}</span>
      </div>
      <div v-if="editable && !activePlace" class="inventory-count__tools">
        <EButton variant="secondary" size="small" @click="cancel">{{ t('tasksInventory.cancelTask') }}</EButton>
        <EButton variant="danger" size="small" @click="remove">{{ t('common.delete') }}</EButton>
      </div>
      <EButton v-else-if="canManage && task?.status === 'cancelled'" variant="danger" size="small" @click="remove">{{ t('common.delete') }}</EButton>
    </header>

    <ELoadingState v-if="!task && !loadError" variant="list" :message="t('tasksInventory.loading')" />
    <v-alert v-else-if="loadError" type="error" variant="tonal" :text="loadError" />

    <InventoryReport v-else-if="task && !isOpen" :task="task" />

    <template v-else-if="task">
      <ESubTabs v-model="step" :items="steps" :aria-label="task.title" />

      <InventoryReview
        v-if="step === 'review'"
        :lines="task.lines"
        :places="allPlaces"
        :busy="busy || !canManage"
        @reason="(line, reason, note) => run((id) => setInventoryReason(id, line.id, reason, note))"
        @recount="recount"
        @relocate="relocate"
        @complete="complete"
      />

      <template v-else>
        <ESearchField v-model="search" :label="t('tasksInventory.search')" :scan="editable ? 'all' : false" @scan="onScan($event.text)" />

        <!-- Ein Lagerort -->
        <section v-if="activePlace">
          <div class="inventory-count__place-head">
            <EButton variant="secondary" size="small" @click="setPlace(null)">{{ t('tasksInventory.allPlaces') }}</EButton>
            <div>
              <h3>{{ activePlace.label }}</h3>
              <MaterialCheckInfo v-if="activePlace.kind === 'container'" :check="checksFor(null, activePlace.key.slice(2))[0]" show-never />
            </div>
          </div>
          <template v-for="group in lineGroups" :key="group.key">
            <h4>{{ group.title }}</h4>
            <ul class="inventory-count__lines">
              <InventoryLineRow
                v-for="line in group.lines"
                :id="`inventory-line-${line.id}`"
                :key="line.id"
                :line="line"
                :department-id="departmentId"
                :editable="editable"
                :highlighted="line.id === highlightedId"
                @count="(qty) => count(line, qty)"
              />
            </ul>
          </template>
          <p v-if="!lineGroups.length" class="inventory-count__muted">{{ t('tasksInventory.placeEmpty') }}</p>

          <template v-if="innerPlaces.length">
            <h4>{{ t('tasksInventory.inside') }}</h4>
            <InventoryPlaceList :items="innerPlaces" @open="setPlace" />
          </template>

          <form v-if="editable" class="inventory-count__add" @submit.prevent="addSelected">
            <EAutocomplete
              v-model="addId"
              :label="t('tasksInventory.addMaterial')"
              :items="materialOptions"
              :loading="loadingMaterials"
              clearable
              hide-details="auto"
              @focusin="loadMaterials"
            />
            <EButton type="submit" variant="secondary" size="small" :disabled="!addId || busy">{{ t('common.add') }}</EButton>
          </form>
          <EButton v-if="nextPlace" class="inventory-count__next" variant="primary" size="small" @click="setPlace(nextPlace.key)">
            {{ t('tasksInventory.nextPlace', { place: nextPlace.name }) }}
          </EButton>
        </section>

        <!-- Alle Lagerorte -->
        <section v-else>
          <p class="inventory-count__muted">{{ t('tasksInventory.pickPlace') }}</p>
          <InventoryPlaceList :items="visiblePlaces" @open="setPlace" />
          <p v-if="!visiblePlaces.length" class="inventory-count__muted">{{ t('tasksInventory.noMatch') }}</p>
        </section>
      </template>
    </template>

    <InventoryMisplacedDialog :found="found" @close="closeFound" @add="addFoundHere" @report="reportFound" />
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  addInventoryLine,
  cancelInventoryTask,
  completeInventoryTask,
  countInventoryLine,
  deleteInventoryTask,
  getInventoryPlaces,
  getInventoryTask,
  locateInventoryMaterial,
  reportMisplaced,
  setInventoryReason,
  type InventoryLine,
  type InventoryPlace,
  type InventoryPosition,
  type InventoryTaskDetail,
} from '@/api/inventoryTasks'
import { getMaterials } from '@/api/materials'
import { transitionWorkshopTicket } from '@/api/workshop'
import { EAutocomplete, EButton, ESearchField, ESubTabs } from '@/components/form/base'
import InventoryLineRow from '@/components/inventory/InventoryLineRow.vue'
import InventoryMisplacedDialog, { type FoundMaterial } from '@/components/inventory/InventoryMisplacedDialog.vue'
import InventoryPlaceList from '@/components/inventory/InventoryPlaceList.vue'
import InventoryReport from '@/components/inventory/InventoryReport.vue'
import InventoryReview from '@/components/inventory/InventoryReview.vue'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import MaterialCheckInfo from '@/components/material/MaterialCheckInfo.vue'
import { resolveScanInput } from '@/composables/scan/useScanResolve'
import { useConfirm } from '@/composables/useConfirm'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { useMaterialChecks } from '@/composables/useMaterialChecks'
import { useToast } from '@/composables/useToast'
import { apiErrorMessage } from '@/utils/apiErrorMessage'
import { isCrateHere, lineDifference, placeProgress, type RelocationSuggestion } from '@/utils/inventoryCount'
import { qrInternalTarget } from '@/utils/qrRoute'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const toast = useToast()
const { confirm } = useConfirm()
const { can } = useDepartmentPermissions()
const { loadChecks, checksFor } = useMaterialChecks()

const departmentId = String(route.params.departmentId)
const taskId = String(route.params.taskId)

const task = ref<InventoryTaskDetail | null>(null)
const loadError = ref('')
const pending = ref(0)
const step = ref('count')
const search = ref('')
const highlightedId = ref('')
const found = ref<FoundMaterial | null>(null)
/** Alle Lagerorte des Departments: ein gescannter Ort kann ausserhalb der Auswahl liegen. */
const departmentPlaces = ref<InventoryPlace[]>([])
/** Nach dem Entscheid über eine falsch eingelagerte Kiste geht es mit ihrem Inhalt weiter. */
let openAfterFound: string | null = null

const busy = computed(() => pending.value > 0)
const canManage = computed(() => can(DepartmentPermission.INVENTORY_MANAGE, departmentId))
const isOpen = computed(() => task.value?.status === 'open' || task.value?.status === 'in_progress')
const editable = computed(() => isOpen.value && canManage.value)
const countedTotal = computed(() => task.value?.lines.filter((l) => l.counted_qty !== null).length ?? 0)
const steps = computed(() => {
  const differences = task.value?.lines.filter((l) => lineDifference(l) !== 0).length ?? 0
  return [
    { value: 'count', label: t('tasksInventory.stepCount') },
    { value: 'review', label: t('tasksInventory.stepReview', { count: differences }) },
  ]
})

const allPlaces = computed(() => {
  const known = task.value?.places ?? []
  const keys = new Set(known.map((p) => p.key))
  return [...known, ...departmentPlaces.value.filter((p) => !keys.has(p.key))]
})
const progress = computed(() => placeProgress(task.value?.places ?? [], task.value?.lines ?? []))
const visiblePlaces = computed(() => {
  const query = search.value.trim().toLowerCase()
  if (!query) return progress.value
  const matching = new Set(task.value?.lines.filter((l) => `${l.material_name} ${l.serial ?? ''}`.toLowerCase().includes(query)).map((l) => l.place_key))
  return progress.value.filter((p) => p.place.label.toLowerCase().includes(query) || matching.has(p.place.key))
})

const activeKey = computed(() => (typeof route.query.place === 'string' ? route.query.place : null))
const activePlace = computed(() => allPlaces.value.find((p) => p.key === activeKey.value) ?? null)
const innerPlaces = computed(() => progress.value.filter((p) => activeKey.value !== null && p.place.parents.includes(activeKey.value)))
const nextPlace = computed(() => {
  const at = progress.value.findIndex((p) => p.place.key === activeKey.value)
  return progress.value.slice(at + 1).find((p) => p.counted < p.total)?.place ?? null
})
const lineGroups = computed(() => {
  const query = search.value.trim().toLowerCase()
  const lines = (task.value?.lines ?? []).filter(
    (l) => l.place_key === activeKey.value && (!query || `${l.material_name} ${l.serial ?? ''}`.toLowerCase().includes(query)),
  )
  return [
    { key: 'serialized', title: t('tasksInventory.groupSerialized'), lines: lines.filter((l) => l.serialized) },
    { key: 'bulk', title: t('tasksInventory.groupBulk'), lines: lines.filter((l) => !l.serialized) },
  ].filter((g) => g.lines.length)
})

// Schreiben und Nachladen nacheinander: sonst überschreibt eine ältere Antwort den neueren Stand
let queue: Promise<unknown> = Promise.resolve()
function run(change: (id: string) => Promise<InventoryTaskDetail>): Promise<boolean> {
  pending.value++
  const result = queue.then(async () => {
    try {
      task.value = await change(taskId)
      return true
    } catch (err) {
      toast.error(apiErrorMessage(err, t('tasksInventory.saveFailed')))
      return false
    } finally {
      pending.value--
    }
  })
  queue = result
  return result
}

/** Was andere zählen, kommt von selbst dazu; Fehler dabei stören nicht. */
function refresh() {
  if (document.hidden || busy.value || !isOpen.value) return
  queue = queue.then(async () => {
    try {
      task.value = await getInventoryTask(taskId)
    } catch {
      // nächster Durchlauf
    }
  })
}
let timer = 0
onMounted(async () => {
  try {
    task.value = await getInventoryTask(taskId)
    if (isOpen.value) {
      departmentPlaces.value = await getInventoryPlaces(departmentId)
      void loadChecks(departmentId)
    }
  } catch (err) {
    loadError.value = apiErrorMessage(err, t('tasksInventory.loadFailed'))
  }
  timer = window.setInterval(refresh, 15000)
})
onUnmounted(() => window.clearInterval(timer))

function setPlace(key: string | null) {
  highlightedId.value = ''
  search.value = ''
  step.value = 'count'
  void router.push({ query: { ...route.query, place: key ?? undefined } })
}

function backToList() {
  void router.push({ name: 'TasksInventory', params: { departmentId } })
}

function count(line: InventoryLine, qty: number | null) {
  return run((id) => countInventoryLine(id, line.id, qty))
}

function recount(line: InventoryLine) {
  void count(line, null)
  setPlace(line.place_key)
  void highlight(line)
}

async function highlight(line: InventoryLine) {
  highlightedId.value = ''
  await nextTick()
  highlightedId.value = line.id
  await nextTick()
  document.getElementById(`inventory-line-${line.id}`)?.scrollIntoView({ block: 'center' })
}

async function relocate(s: RelocationSuggestion) {
  await run((id) => reportMisplaced(id, { action: 'move', material_item_id: s.materialId, batch_id: null, registered_place: s.from, found_place: s.to, qty: s.qty }))
}

async function complete() {
  const uncounted = (task.value?.lines.length ?? 0) - countedTotal.value
  const ok = await confirm({
    title: t('tasksInventory.completeTitle'),
    message: uncounted ? t('tasksInventory.completeUncounted', { count: uncounted }) : t('tasksInventory.completeText'),
    confirmText: t('tasksInventory.complete'),
  })
  if (!ok || !(await run(completeInventoryTask)) || !task.value) return
  toast.success(t('tasksInventory.completedTask'))
  if (task.value.workshop_ticket_id) {
    try {
      await transitionWorkshopTicket(task.value.workshop_ticket_id, { status: 'completed', resolution_action: 'ok', inventory_task_id: taskId })
    } catch (err) {
      toast.error(apiErrorMessage(err, t('tasksInventory.completeFailed')))
    }
  }
}

async function cancel() {
  if (await confirm({ title: t('tasksInventory.cancelTask'), message: t('tasksInventory.cancelText') }) && (await run(cancelInventoryTask))) backToList()
}

async function remove() {
  if (!(await confirm({ title: t('common.delete'), message: t('tasksInventory.deleteText') }))) return
  try {
    await deleteInventoryTask(taskId)
    backToList()
  } catch (err) {
    toast.error(apiErrorMessage(err, t('tasksInventory.saveFailed')))
  }
}

// ── Material ergänzen ──
const addId = ref<string | null>(null)
const materialOptions = ref<{ title: string; value: string }[]>([])
const loadingMaterials = ref(false)

async function loadMaterials() {
  if (materialOptions.value.length || loadingMaterials.value) return
  loadingMaterials.value = true
  try {
    materialOptions.value = (await getMaterials(departmentId, { material_source: 'internal' }))
      .filter((m) => m.material_type !== 'virtual_combo')
      .map((m) => ({ title: m.name, value: m.id }))
  } catch (err) {
    toast.error(apiErrorMessage(err, t('tasksInventory.loadFailed')))
  } finally {
    loadingMaterials.value = false
  }
}

async function addSelected() {
  if (!addId.value) return
  const id = addId.value
  addId.value = null
  try {
    await handleMaterial(id, null, materialOptions.value.find((m) => m.value === id)?.title ?? '')
  } catch (err) {
    toast.error(apiErrorMessage(err, t('tasksInventory.loadFailed')))
  }
}

// ── Scannen ──
async function onScan(text: string) {
  search.value = ''
  try {
    const result = await resolveScanInput(text, departmentId)
    if (result.kind === 'material_code') {
      await handleMaterial(result.lookup.material.id, result.lookup.batch.id, result.lookup.material.name)
    } else if (result.kind === 'material') {
      await handleMaterial(result.material.id, null, result.material.name)
    } else if (result.kind === 'material_code_ambiguous') {
      toast.error(t('tasksInventory.scanAmbiguous'))
    } else if (result.kind === 'text') {
      const line = task.value?.lines.find((l) => l.serial?.toLowerCase() === result.text.toLowerCase())
      if (line?.material_item_id) await handleMaterial(line.material_item_id, line.batch_id, line.material_name)
      else toast.error(t('tasksInventory.scanUnknown'))
    } else if (result.kind === 'qr') {
      const internal = qrInternalTarget(result.response)
      if (result.response.state === 'reserved') {
        toast.info(t('public.qr.reservedText'))
      } else if (result.target.kind === 'storage') {
        const key = `${{ l: 'a', r: 'r', s: 's' }[result.target.level]}:${String(result.target.data.entity_id ?? '')}`
        if (allPlaces.value.some((p) => p.key === key)) setPlace(key)
        else toast.error(t('tasksInventory.scanUnknown'))
      } else if (internal?.kind === 'material' && internal.departmentId === departmentId) {
        await handleMaterial(internal.materialId, internal.batchId, String(result.response.data?.material_name ?? result.response.data?.name ?? ''))
      } else {
        toast.error(t('tasksInventory.scanUnknown'))
      }
    }
  } catch (err) {
    toast.error(apiErrorMessage(err, t('tasksInventory.scanUnknown')))
  }
}

/** Gescanntes oder ausgewähltes Material: abhaken, zur Position springen oder als falsch eingelagert melden. */
async function handleMaterial(materialId: string, batchId: string | null, name: string) {
  const crate = allPlaces.value.find((p) => p.kind === 'container' && (p.key === `c:${batchId}` || p.combo_id === materialId))
  const lines = (task.value?.lines ?? []).filter((l) => l.material_item_id === materialId && (!l.serialized || !batchId || l.batch_id === batchId))
  const place = activePlace.value

  if (!place) {
    if (crate) setPlace(crate.key)
    else if (lines.length === 1) {
      setPlace(lines[0].place_key)
      await highlight(lines[0])
    } else if (lines.length) search.value = lines[0].material_name
    else toast.error(t('tasksInventory.scanPickPlace'))
    return
  }

  const here = lines.filter((l) => l.place_key === place.key || (crate && isCrateHere(l.place_key, place.key, allPlaces.value)))
  if (here.length) {
    const [line] = here
    // Mehrere Stücke und kein bestimmtes gescannt: nur hinspringen
    if (line.serialized && here.length === 1 && (batchId || crate) && line.counted_qty !== 1) await count(line, 1)
    if (crate) setPlace(crate.key)
    else await highlight(line)
    return
  }

  const positions = (await locateInventoryMaterial(taskId, materialId)).filter((p) => p.place !== place.key && (!p.batch_id || !batchId || p.batch_id === batchId))
  if (crate && positions.some((p) => isCrateHere(p.place, place.key, allPlaces.value))) {
    setPlace(crate.key)
    return
  }
  openAfterFound = crate?.key ?? null
  const serialized = positions.some((p) => p.batch_id !== null)
  if (!positions.length && batchId) {
    // Nirgends eingetragen: das Stück (oder die Menge) hier ergänzen
    if (await addLine(materialId, batchId)) return
  }
  found.value = { materialId, name: name || positions[0]?.material_name || '', serialized, place: place.key, placeLabel: place.label, positions }
}

async function addLine(materialId: string, batchId: string | null): Promise<boolean> {
  const place = activeKey.value
  if (!place || !(await run((id) => addInventoryLine(id, { material_item_id: materialId, batch_id: batchId, place_key: place })))) return false
  const line = task.value?.lines.find((l) => l.material_item_id === materialId && l.place_key === place && (!l.serialized || l.batch_id === batchId))
  if (line) await highlight(line)
  return true
}

function closeFound() {
  found.value = null
  if (openAfterFound) setPlace(openAfterFound)
  openAfterFound = null
}

async function addFoundHere() {
  if (found.value && (await addLine(found.value.materialId, null))) found.value = null
}

async function reportFound(action: 'put_back' | 'move', position: InventoryPosition, qty: number) {
  const material = found.value
  if (!material) return
  const ok = await run((id) => reportMisplaced(id, {
    action,
    material_item_id: material.materialId,
    batch_id: position.batch_id,
    registered_place: position.place,
    found_place: material.place,
    qty,
  }))
  if (!ok) return
  toast.success(t(action === 'move' ? 'tasksInventory.misplaced.moved' : 'tasksInventory.misplaced.puttingBack', { place: position.place_label }))
  closeFound()
}
</script>

<style scoped>
.inventory-count {
  display: flex;
  flex-direction: column;
  gap: 12px;
  /* Platz für den schwebenden Hilfe-Knopf: er liegt sonst auf dem Handy über «Abschliessen» */
  padding-bottom: 88px;
}

.inventory-count__header,
.inventory-count__place-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}

.inventory-count__title {
  flex: 1 1 200px;
}

.inventory-count__tools,
.inventory-count__add {
  display: flex;
  align-items: center;
  gap: 8px;
}

.inventory-count__add > :first-child {
  flex: 1 1 auto;
}

.inventory-count__add {
  margin-top: 16px;
}

.inventory-count__next {
  margin-top: 16px;
}

.inventory-count h2,
.inventory-count h3 {
  margin: 0;
  font-size: 1.1rem;
}

.inventory-count h4 {
  margin: 16px 0 8px;
  font-size: 0.95rem;
}

.inventory-count__lines {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.inventory-count__muted {
  font-size: 14px;
  color: var(--color-text-muted);
}
</style>
