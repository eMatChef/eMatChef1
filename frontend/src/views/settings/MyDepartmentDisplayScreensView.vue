<template>
  <div class="settings-page">
    <div class="header">
      <h1>{{ t('settings.displayScreens.title') }}</h1>
      <p class="description">
        {{ isGrossanlassDept ? t('settings.displayScreens.descriptionGa') : t('settings.displayScreens.description') }}
      </p>
      <p v-if="isGrossanlassDept" class="muted path-hint">
        <router-link :to="{ name: 'GrossanlassDisplaysDemo', params: { departmentId: String(route.params.departmentId || '') } }">
          {{ t('settings.displayScreens.gaDemoLink') }}
        </router-link>
      </p>
    </div>

    <div v-if="!canManage" class="card">
      <p class="muted">{{ t('settings.displayScreens.noPermission') }}</p>
    </div>

    <template v-else>
      <div class="card create-card">
        <h3 class="section-heading">{{ t('settings.displayScreens.createTitle') }}</h3>
        <div class="create-paths">
          <div class="create-path">
            <h4 class="block-title">{{ t('settings.displayScreens.createScreenTitle') }}</h4>
            <p class="muted">{{ t('settings.displayScreens.createScreenHint') }}</p>
            <EButton variant="primary" @click="createDialogOpen = true">{{ t('settings.displayScreens.createScreen') }}</EButton>
          </div>
          <div class="create-path">
            <h4 class="block-title">{{ t('settings.displayScreens.addDeviceTitle') }}</h4>
            <p class="muted">{{ t('settings.displayScreens.addHint') }}</p>
            <EButton variant="secondary" @click="openPairNew">{{ t('settings.displayScreens.add') }}</EButton>
          </div>
        </div>
      </div>

      <ELoadingState v-if="loading" variant="inline" :message="t('settings.displayScreens.loading')" />

      <div
        v-for="screen in activeScreens"
        :key="screen.id"
        class="card screen-card"
        :class="{ 'screen-card--collapsed': useAccordion && !isExpanded(screen.id) }"
      >
        <button
          v-if="useAccordion"
          type="button"
          class="accordion-toggle"
          :aria-expanded="isExpanded(screen.id)"
          @click="toggleExpanded(screen.id)"
        >
          <span class="accordion-title">{{ screen.name }}</span>
          <span v-if="screen.revoked_at" class="badge revoked">{{ t('settings.displayScreens.revoked') }}</span>
          <span class="accordion-chevron" :class="{ open: isExpanded(screen.id) }" aria-hidden="true">▼</span>
        </button>
        <h3 v-else class="screen-head-title">{{ screen.name }}</h3>

        <div v-show="!useAccordion || isExpanded(screen.id)" class="screen-card-body">
          <template v-if="!screen.revoked_at && drafts[screen.id]">
            <div class="screen-columns">
              <section class="settings-block settings-block--content">
                <h4 class="block-title">{{ t('settings.displayScreens.contentSectionTitle') }}</h4>
                <ETextField
                  v-model="drafts[screen.id].name"
                  class="name-field"
                  :label="t('settings.displayScreens.screenNameLabel')"
                  maxlength="120"
                  hide-details
                />
                <ETextarea
                  :id="`subtitle-${screen.id}`"
                  v-model="drafts[screen.id].subtitle_text"
                  :label="t('settings.displayScreens.subtitleLabel')"
                  rows="1"
                  maxlength="500"
                  :placeholder="t('settings.displayScreens.subtitlePlaceholder')"
                  hide-details="auto"
                  class="subtitle-field"
                />
                <p class="muted field-hint">{{ t('settings.displayScreens.subtitleHint') }}</p>

                <section v-if="layoutAvailable" class="layout-block">
                  <p class="label label--tight">{{ t('settings.displayScreens.layoutTitle') }}</p>
                  <p class="layout-status">
                    <span class="badge" :class="screen.layout?.published_number ? 'badge--ok' : 'badge--idle'">
                      {{ screen.layout?.published_number ? t('settings.displayScreens.layoutPublished', { n: screen.layout.published_number }) : t('settings.displayScreens.layoutNotPublished') }}
                    </span>
                    <span v-if="!screen.layout?.has_draft" class="badge badge--idle">{{ t('settings.displayScreens.layoutNone') }}</span>
                  </p>
                  <p class="muted field-hint">{{ isGrossanlassDept ? t('settings.displayScreens.layoutHint') : t('settings.displayScreens.layoutHintDepartment') }}</p>
                  <div class="layout-actions">
                    <EButton variant="primary" size="small" @click="openEditor(screen)">
                      {{ screen.layout?.has_draft ? t('settings.displayScreens.layoutEdit') : t('settings.displayScreens.layoutSetup') }}
                    </EButton>
                    <EButton v-if="screen.layout?.has_draft" variant="secondary" size="small" @click="openPreview(screen, 'draft')">
                      {{ t('settings.displayScreens.layoutPreviewDraft') }}
                    </EButton>
                  </div>
                </section>
                <template v-else>
                <p class="label label--tight content-label">{{ t('settings.displayScreens.showPanelsLabel') }}</p>

                <details class="settings-accordion">
                  <summary>{{ t('settings.displayScreens.accordionActivities') }}</summary>
                  <div class="accordion-body">
                    <ECheckbox
                      v-model="drafts[screen.id].show_activities"
                      :label="t('settings.displayScreens.showActivities')"
                      hide-details
                    />
                    <template v-if="drafts[screen.id].show_activities">
                      <p class="label label--tight">{{ t('settings.displayScreens.activityTypesLabel') }}</p>
                      <div class="checkbox-group checkbox-group--nested">
                        <ECheckbox
                          v-for="activityType in displayActivityTypes"
                          :key="activityType"
                          v-model="drafts[screen.id].activity_types[activityType]"
                          :label="t(`activities.types.${activityType}`)"
                          hide-details
                        />
                      </div>
                      <p class="label label--tight">{{ t('settings.displayScreens.activityStatusesLabel') }}</p>
                      <div class="checkbox-group checkbox-group--nested">
                        <ECheckbox
                          v-for="status in displayActivityStatuses"
                          :key="status"
                          v-model="drafts[screen.id].activity_statuses[status]"
                          :label="t(`activities.status.${status}`)"
                          hide-details
                        />
                      </div>
                      <p class="muted field-hint">{{ t('settings.displayScreens.activityFiltersHint') }}</p>
                    </template>
                  </div>
                </details>

                <details class="settings-accordion">
                  <summary>{{ t('settings.displayScreens.accordionWorkshop') }}</summary>
                  <div class="accordion-body">
                    <ECheckbox
                      v-model="drafts[screen.id].show_workshop"
                      :label="t('settings.displayScreens.showWorkshop')"
                      hide-details
                    />
                    <template v-if="drafts[screen.id].show_workshop">
                      <p class="label label--tight">{{ t('settings.displayScreens.workshopStatusesLabel') }}</p>
                      <div class="checkbox-group checkbox-group--nested">
                        <ECheckbox
                          v-for="status in displayWorkshopStatuses"
                          :key="status"
                          v-model="drafts[screen.id].workshop_statuses[status]"
                          :label="t(`workshop.phase.${status}`)"
                          hide-details
                        />
                      </div>
                    </template>
                  </div>
                </details>

                <details class="settings-accordion">
                  <summary>{{ t('settings.displayScreens.accordionStatistics') }}</summary>
                  <div class="accordion-body">
                    <ECheckbox
                      v-model="drafts[screen.id].show_statistics"
                      :label="t('settings.displayScreens.showStatistics')"
                      hide-details
                    />
                    <p class="muted field-hint">{{ t('settings.displayScreens.statisticsHint') }}</p>
                  </div>
                </details>

                </template>

                <EButton
                  variant="primary"
                  size="small"
                  :disabled="savingSettingsId === screen.id"
                  :loading="savingSettingsId === screen.id"
                  @click="saveSettings(screen)"
                >
                  {{ t('settings.displayScreens.saveSettings') }}
                </EButton>
              </section>

              <section class="settings-block settings-block--access">
                <h4 class="block-title">{{ t('settings.displayScreens.accessSectionTitle') }}</h4>
                <div class="access-actions">
                  <EButton variant="primary" size="small" @click="openPairExisting(screen)">
                    {{ t('settings.displayScreens.connectScreen') }}
                  </EButton>
                  <EButton
                    variant="secondary"
                    size="small"
                    :title="t('settings.displayScreens.previewHint')"
                    @click="openPreview(screen, isGrossanlassDept ? 'published' : undefined)"
                  >
                    {{ t('settings.displayScreens.previewOpen') }}
                  </EButton>
                  <EButton variant="secondary" size="small" @click="manualScreen = screen">
                    {{ t('settings.displayScreens.manualAccess') }}
                  </EButton>
                </div>
                <p class="muted setup-hint">{{ t('settings.displayScreens.connectHint') }}</p>
                <h4 class="block-title devices-title">{{ t('display.devices.title') }}</h4>
                <DisplayDeviceList
                  :department-id="selectedDepartmentId || ''"
                  :devices="devicesByScreen[screen.id] || []"
                  :targets="activeScreens.filter((x) => x.id !== screen.id && !x.revoked_at).map((x) => ({ id: x.id, name: x.name }))"
                  :layout-enabled="isGrossanlassDept"
                  @changed="reloadDevices"
                />
              </section>
            </div>

            <div class="screen-footer">
              <EButton
                variant="danger"
                size="small"
                :disabled="revokingId === screen.id"
                :loading="revokingId === screen.id"
                @click="revokeScreen(screen)"
              >
                {{ t('settings.displayScreens.revoke') }}
              </EButton>
            </div>
          </template>

          <div v-else class="revoked-line">
            <p class="muted revoked-meta">
              <span class="badge revoked">{{ t('settings.displayScreens.revoked') }}</span>
            </p>
            <EButton
              variant="primary"
              size="small"
              :disabled="reactivatingId === screen.id"
              :loading="reactivatingId === screen.id"
              @click="reactivateScreen(screen)"
            >
              {{ t('settings.displayScreens.reactivate') }}
            </EButton>
            <EButton variant="danger" size="small" @click="deleteTarget = screen; deleteConfirmName = ''">
              {{ t('settings.displayScreens.deletePermanently') }}
            </EButton>
          </div>
        </div>
      </div>

      <EEmptyState
        v-if="!loading && activeScreens.length === 0"
        :title="t('settings.displayScreens.empty')"
        compact
      />
    </template>

    <DisplayPairDialog
      v-model="pairDialogOpen"
      :department-id="selectedDepartmentId || ''"
      :screen="pairTarget"
      :known-display-urls="screens.map((x) => x.display_url)"
      @paired="onPaired"
    />

    <DisplayScreenCreateDialog
      v-model="createDialogOpen"
      :department-id="selectedDepartmentId || ''"
      :catalog="layoutCatalog"
      :sources="screens"
      @created="onScreenCreated"
    />

    <EDialog v-model="manualDialogOpen" :max-width="560" :title="t('settings.displayScreens.manualAccess')">
      <template v-if="manualScreen">
        <p class="muted">{{ t('settings.displayScreens.manualHint') }}</p>
        <p class="label label--tight">{{ t('settings.displayScreens.manualEntryLabel') }}</p>
        <code class="inline-code">{{ kioskEntryUrl }}</code>
        <p class="label label--tight mt-3">{{ t('settings.displayScreens.idLabel') }}</p>
        <code class="inline-code">{{ manualScreen.public_id }}</code>
        <p v-if="manualScreen.access_code_hint" class="muted mt-3">
          {{ t('settings.displayScreens.codeHint', { hint: manualScreen.access_code_hint }) }}
        </p>
        <p class="muted">{{ t('settings.displayScreens.manualCodeNote') }}</p>
      </template>
      <template #actions>
        <EButton
          variant="secondary"
          size="small"
          :disabled="!manualScreen || rotatingId === manualScreen.id"
          @click="manualScreen && rotateCode(manualScreen)"
        >
          {{ t('settings.displayScreens.rotateCode') }}
        </EButton>
        <EButton variant="secondary" size="small" @click="manualScreen = null">{{ t('common.close') }}</EButton>
      </template>
    </EDialog>

    <EDialog v-model="deleteDialogOpen" :max-width="480" :title="t('settings.displayScreens.deleteTitle')">
      <template v-if="deleteTarget">
        <p>{{ t('settings.displayScreens.deleteMessage', { name: deleteTarget.name }) }}</p>
        <ETextField
          v-model="deleteConfirmName"
          :label="t('settings.displayScreens.deleteConfirmLabel')"
          autocomplete="off"
          hide-details
        />
      </template>
      <template #actions>
        <EButton variant="secondary" size="small" @click="deleteTarget = null">{{ t('common.cancel') }}</EButton>
        <EButton
          variant="danger"
          size="small"
          :disabled="!deleteTarget || deleteConfirmName.trim() !== deleteTarget.name || deleting"
          :loading="deleting"
          @click="deletePermanently"
        >
          {{ t('settings.displayScreens.deletePermanently') }}
        </EButton>
      </template>
    </EDialog>

    <EDialog
      v-model="setupDialogOpen"
      :max-width="640"
      :title="t('settings.displayScreens.setupModalTitle')"
    >
      <p class="muted">{{ t('settings.displayScreens.setupModalHint') }}</p>

      <p class="label label--tight">{{ t('settings.displayScreens.manualEntryLabel') }}</p>
      <code class="inline-code">{{ kioskEntryUrl }}</code>
      <p v-if="revealedSetup?.publicId" class="label label--tight mt-3">{{ t('settings.displayScreens.idLabel') }}</p>
      <code v-if="revealedSetup?.publicId" class="inline-code">{{ revealedSetup.publicId }}</code>

      <p class="label code-label">{{ t('settings.displayScreens.accessCodeLabel') }}</p>
      <code class="access-code">{{ revealedSetup?.code }}</code>

      <template #actions>
        <EButton variant="primary" size="small" @click="copyCode">{{ t('settings.displayScreens.copyCode') }}</EButton>
        <EButton variant="secondary" size="small" @click="dismissRevealedSetup">{{ t('common.close') }}</EButton>
      </template>
    </EDialog>
  </div>
</template>

<script setup lang="ts">
import { normalizeDeptRole } from '@/utils/departmentMemberRoles'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useToast } from '@/composables/useToast'
import { useConfirm } from '@/composables/useConfirm'
import { copyTextToClipboard } from '@/utils/clipboard'
import { getDisplayOrigin } from '@/utils/displayHost'
import DisplayPairDialog from '@/components/display/DisplayPairDialog.vue'
import DisplayDeviceList from '@/components/display/DisplayDeviceList.vue'
import DisplayScreenCreateDialog from '@/components/display/DisplayScreenCreateDialog.vue'
import { getLayoutCatalog, type LayoutCatalog } from '@/api/displayLayout'
import { listDisplayDevices, type DisplayDeviceRow } from '@/api/displayDevice'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import EEmptyState from '@/components/layout/EEmptyState.vue'
import { EButton, ECheckbox, EDialog, ETextField, ETextarea } from '@/components/form/base'
import {
  deleteDisplayScreen,
  listDisplayScreens,
  reactivateDisplayScreen,
  revokeDisplayScreen,
  rotateDisplayScreenCode,
  updateDisplayScreenSettings,
  type DisplayScreenSettings,
} from '@/api/displayScreens'
import {
  DISPLAY_ACTIVITY_STATUSES,
  DISPLAY_ACTIVITY_TYPES,
  DISPLAY_WORKSHOP_STATUSES,
  listFromRecord,
  normalizeDisplayActivityStatuses,
  normalizeDisplayActivityTypes,
  normalizeDisplayWorkshopStatuses,
  recordFromList,
  type DisplayActivityStatus,
  type DisplayActivityType,
  type DisplayWorkshopStatus,
} from '@/constants/displayScreenConfig'

const displayActivityTypes = DISPLAY_ACTIVITY_TYPES
const displayActivityStatuses = DISPLAY_ACTIVITY_STATUSES
const displayWorkshopStatuses = DISPLAY_WORKSHOP_STATUSES

interface ScreenDraft {
  name: string
  subtitle_text: string
  show_activities: boolean
  show_workshop: boolean
  show_statistics: boolean
  activity_types: Record<DisplayActivityType, boolean>
  activity_statuses: Record<DisplayActivityStatus, boolean>
  workshop_statuses: Record<DisplayWorkshopStatus, boolean>
}

function draftFromScreen(screen: DisplayScreenSettings): ScreenDraft {
  return {
    name: screen.name,
    subtitle_text: screen.subtitle_text || '',
    show_activities: screen.show_activities !== false,
    show_workshop: screen.show_workshop !== false,
    show_statistics: screen.show_statistics === true,
    activity_types: recordFromList(DISPLAY_ACTIVITY_TYPES, normalizeDisplayActivityTypes(screen.activity_types)),
    activity_statuses: recordFromList(
      DISPLAY_ACTIVITY_STATUSES,
      normalizeDisplayActivityStatuses(screen.activity_statuses),
    ),
    workshop_statuses: recordFromList(
      DISPLAY_WORKSHOP_STATUSES,
      normalizeDisplayWorkshopStatuses(screen.workshop_statuses),
    ),
  }
}

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const toast = useToast()
const confirm = useConfirm()
const { t } = useI18n()

/** Das Department kommt ausschliesslich aus der Route (/{departmentId}/dep/… bzw. /{departmentId}/ga/…). */
const selectedDepartmentId = computed<string | null>(() => String(route.params.departmentId || '') || null)
const screens = ref<DisplayScreenSettings[]>([])
const loading = ref(false)
const createDialogOpen = ref(false)
const layoutCatalog = ref<LayoutCatalog | null>(null)
const rotatingId = ref<string | null>(null)
const revokingId = ref<string | null>(null)
const reactivatingId = ref<string | null>(null)
const revealedSetup = ref<{ publicId: string; code: string } | null>(null)
const devices = ref<DisplayDeviceRow[]>([])
let devicePoll: ReturnType<typeof setInterval> | null = null
const expandedIds = ref<Set<string>>(new Set())
const drafts = ref<Record<string, ScreenDraft>>({})
const savingSettingsId = ref<string | null>(null)
const pairDialogOpen = ref(false)
const pairTarget = ref<DisplayScreenSettings | null>(null)
const manualScreen = ref<DisplayScreenSettings | null>(null)
const deleteTarget = ref<DisplayScreenSettings | null>(null)
const deleteConfirmName = ref('')
const deleting = ref(false)

const manualDialogOpen = computed({
  get: () => manualScreen.value !== null,
  set: (open: boolean) => {
    if (!open) manualScreen.value = null
  },
})
const deleteDialogOpen = computed({
  get: () => deleteTarget.value !== null,
  set: (open: boolean) => {
    if (!open) deleteTarget.value = null
  },
})

const kioskEntryUrl = computed(() => {
  const displayOrigin = getDisplayOrigin()
  if (displayOrigin) return displayOrigin
  const origin = (import.meta.env.VITE_APP_ORIGIN || '').trim().replace(/\/$/, '')
  if (origin) return `${origin}/display`
  if (typeof window !== 'undefined') return `${window.location.origin}/display`
  return '/display'
})

const isGrossanlassRoute = computed(() => route.path.includes('/ga/'))
/** Fachliche Unterscheidung: Grossanlässe haben keine Department-Anzeigebereiche (Vorlagen folgen). */
const isGrossanlassDept = computed(
  () => isGrossanlassRoute.value || authStore.isDepartmentGrossanlass(selectedDepartmentId.value),
)
/** Layout-Editor verfügbar: Grossanlass immer, Department sobald die Layout-Engine dafür freigeschaltet ist (Katalog). */
const layoutAvailable = computed(() => isGrossanlassDept.value || layoutCatalog.value?.enabled === true)
const devicesByScreen = computed(() => {
  const map: Record<string, DisplayDeviceRow[]> = {}
  for (const d of devices.value) (map[d.screen_id] ??= []).push(d)
  return map
})

const userDepartments = computed(() => authStore.departments || [])


const setupDialogOpen = computed({
  get: () => revealedSetup.value !== null,
  set: (open: boolean) => {
    if (!open) dismissRevealedSetup()
  },
})

/** Vorschau im neuen Tab: gleiche Anzeige-Engine, Daten über die normale User-Berechtigung. */
function openPreview(screen: DisplayScreenSettings, source?: 'draft' | 'published') {
  const href = router.resolve({
    name: 'DisplayPreview',
    params: { departmentId: screen.department_id, screenId: screen.id },
    query: { back: route.fullPath, ...(source ? { source } : {}) },
  }).href
  window.open(href, '_blank')
}

/** Das Studio öffnet standardmässig in einem neuen Tab und nutzt dort den ganzen Browserbereich. */
function openEditor(screen: DisplayScreenSettings) {
  const target = {
    name: isGrossanlassDept.value ? 'GrossanlassDisplayLayoutEditor' : 'SettingsDisplayLayoutEditor',
    params: { departmentId: screen.department_id, screenId: screen.id },
  }
  const opened = window.open(router.resolve(target).href, '_blank')
  // Blockiert der Browser das neue Tab, wird das Studio im aktuellen Tab geöffnet.
  if (!opened) void router.push(target)
}

/** Neuer Infoscreen (ohne Gerät): Grossanlass führt direkt in den Layout-Editor. */
function onScreenCreated(created: DisplayScreenSettings) {
  screens.value = [created, ...screens.value]
  initDraftsFromScreens(screens.value)
  syncExpandedFromScreens(screens.value)
  toast.success(t('settings.displayScreens.toastCreated'))
  if (isGrossanlassDept.value) openEditor(created)
}

function openPairNew() {
  pairTarget.value = null
  pairDialogOpen.value = true
}

function openPairExisting(screen: DisplayScreenSettings) {
  pairTarget.value = screen
  pairDialogOpen.value = true
}

async function onPaired() {
  if (selectedDepartmentId.value) await loadScreens(selectedDepartmentId.value)
  toast.success(t('settings.displayScreens.toastPaired'))
  // Das Gerät entsteht erst, wenn der Fernseher die Freigabe abholt (Polling alle 2 s): danach nachladen.
  setTimeout(() => void reloadDevices(), 4000)
}

async function deletePermanently() {
  const target = deleteTarget.value
  if (!target || !selectedDepartmentId.value || deleteConfirmName.value.trim() !== target.name) return
  deleting.value = true
  try {
    await deleteDisplayScreen(selectedDepartmentId.value, target.id)
    screens.value = screens.value.filter((s) => s.id !== target.id)
    deleteTarget.value = null
    toast.success(t('settings.displayScreens.toastDeleted'))
  } catch (err: unknown) {
    const msg = (err as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(msg || t('settings.displayScreens.toastDeleteError'))
  } finally {
    deleting.value = false
  }
}

const currentRole = computed(() => {
  if (!selectedDepartmentId.value) return 'user'
  const dept = userDepartments.value.find((d) => d.department_id === selectedDepartmentId.value)
  return dept?.role ? normalizeDeptRole(dept.role) : 'user'
})
const canManage = computed(() => {
  if ((authStore.userRoles || []).includes('ROLE_SUPERADMIN')) return true
  const normalizedRole = String(currentRole.value || '').toLowerCase().trim()
  return ['dc', 'depchef', 'mw', 'matwart', 'sa', 'superadmin', 'org', 'organisationschef', 'sub', 'suborgchef'].includes(
    normalizedRole,
  )
})
const activeScreens = computed(() => screens.value)
const useAccordion = computed(() => activeScreens.value.length >= 1)

function isExpanded(screenId: string): boolean {
  return expandedIds.value.has(screenId)
}

function toggleExpanded(screenId: string) {
  const next = new Set(expandedIds.value)
  if (next.has(screenId)) {
    next.delete(screenId)
  } else {
    next.add(screenId)
  }
  expandedIds.value = next
}

function syncExpandedFromScreens(list: DisplayScreenSettings[]) {
  expandedIds.value = new Set([...expandedIds.value].filter((id) => list.some((s) => s.id === id)))
}

function initDraftsFromScreens(list: DisplayScreenSettings[]) {
  const next: Record<string, ScreenDraft> = {}
  for (const s of list) {
    next[s.id] = draftFromScreen(s)
  }
  drafts.value = next
}

async function saveSettings(screen: DisplayScreenSettings) {
  if (!selectedDepartmentId.value || screen.revoked_at) return
  const draft = drafts.value[screen.id]
  if (!draft) return
  if (!draft.name.trim()) return
  if (!isGrossanlassDept.value && !draft.show_activities && !draft.show_workshop && !draft.show_statistics) {
    toast.error(t('settings.displayScreens.errorNoPanel'))
    return
  }
  if (!isGrossanlassDept.value && draft.show_activities && listFromRecord(DISPLAY_ACTIVITY_TYPES, draft.activity_types).length === 0) {
    toast.error(t('settings.displayScreens.errorNoActivityType'))
    return
  }
  if (!isGrossanlassDept.value && draft.show_activities && listFromRecord(DISPLAY_ACTIVITY_STATUSES, draft.activity_statuses).length === 0) {
    toast.error(t('settings.displayScreens.errorNoActivityStatus'))
    return
  }
  if (!isGrossanlassDept.value && draft.show_workshop && listFromRecord(DISPLAY_WORKSHOP_STATUSES, draft.workshop_statuses).length === 0) {
    toast.error(t('settings.displayScreens.errorNoWorkshopStatus'))
    return
  }

  savingSettingsId.value = screen.id
  try {
    const updated = await updateDisplayScreenSettings(selectedDepartmentId.value, screen.id, isGrossanlassDept.value ? {
      name: draft.name.trim(),
      subtitle_text: draft.subtitle_text.trim() || null,
    } : {
      name: draft.name.trim(),
      subtitle_text: draft.subtitle_text.trim() || null,
      show_activities: draft.show_activities,
      show_workshop: draft.show_workshop,
      show_statistics: draft.show_statistics,
      activity_types: listFromRecord(DISPLAY_ACTIVITY_TYPES, draft.activity_types),
      activity_statuses: listFromRecord(DISPLAY_ACTIVITY_STATUSES, draft.activity_statuses),
      workshop_statuses: listFromRecord(DISPLAY_WORKSHOP_STATUSES, draft.workshop_statuses),
    })
    screens.value = screens.value.map((s) => (s.id === screen.id ? updated : s))
    initDraftsFromScreens(screens.value)
    toast.success(t('settings.displayScreens.toastSettingsSaved'))
  } catch (err: unknown) {
    const msg = (err as { response?: { data?: { error?: string } } })?.response?.data?.error
    toast.error(msg || t('settings.displayScreens.toastSettingsError'))
  } finally {
    savingSettingsId.value = null
  }
}

function showRevealedSetup(publicId: string, code: string) {
  revealedSetup.value = { publicId, code }
}

function dismissRevealedSetup() {
  revealedSetup.value = null
}

async function reloadDevices() {
  if (!selectedDepartmentId.value || !canManage.value) return
  try {
    devices.value = await listDisplayDevices(selectedDepartmentId.value)
  } catch {
    devices.value = []
  }
}

async function loadScreens(deptId: string) {
  if (!canManage.value) {
    screens.value = []
    return
  }
  loading.value = true
  try {
    screens.value = await listDisplayScreens(deptId)
    layoutCatalog.value = await getLayoutCatalog(deptId).catch(() => null)
    await reloadDevices()
    initDraftsFromScreens(screens.value)
    syncExpandedFromScreens(screens.value)
  } catch {
    screens.value = []
    toast.error(t('settings.displayScreens.toastLoadError'))
  } finally {
    loading.value = false
  }
}

async function rotateCode(screen: DisplayScreenSettings) {
  if (!selectedDepartmentId.value || screen.revoked_at) return
  const ok = await confirm.confirm({
    title: t('settings.displayScreens.confirmRotateTitle'),
    message: t('settings.displayScreens.confirmRotateMessage'),
    confirmText: t('settings.displayScreens.rotateCode'),
    cancelText: t('common.cancel'),
    variant: 'warning',
  })
  if (!ok) return

  rotatingId.value = screen.id
  try {
    const updated = await rotateDisplayScreenCode(selectedDepartmentId.value, screen.id)
    screens.value = screens.value.map((s) => (s.id === screen.id ? updated : s))
    if (updated.access_code) showRevealedSetup(updated.public_id, updated.access_code)
    toast.success(t('settings.displayScreens.toastRotated'))
  } catch {
    toast.error(t('settings.displayScreens.toastRotateError'))
  } finally {
    rotatingId.value = null
  }
}

async function revokeScreen(screen: DisplayScreenSettings) {
  if (!selectedDepartmentId.value || screen.revoked_at) return
  const ok = await confirm.confirm({
    title: t('settings.displayScreens.confirmRevokeTitle'),
    message: t('settings.displayScreens.confirmRevokeMessage'),
    confirmText: t('settings.displayScreens.revoke'),
    cancelText: t('common.cancel'),
    variant: 'danger',
  })
  if (!ok) return

  revokingId.value = screen.id
  try {
    const updated = await revokeDisplayScreen(selectedDepartmentId.value, screen.id)
    screens.value = screens.value.map((s) => (s.id === screen.id ? updated : s))
    toast.success(t('settings.displayScreens.toastRevoked'))
  } catch {
    toast.error(t('settings.displayScreens.toastRevokeError'))
  } finally {
    revokingId.value = null
  }
}

async function reactivateScreen(screen: DisplayScreenSettings) {
  if (!selectedDepartmentId.value || !screen.revoked_at) return
  const ok = await confirm.confirm({
    title: t('settings.displayScreens.confirmReactivateTitle'),
    message: t('settings.displayScreens.confirmReactivateMessage'),
    confirmText: t('settings.displayScreens.reactivate'),
    cancelText: t('common.cancel'),
    variant: 'warning',
  })
  if (!ok) return

  reactivatingId.value = screen.id
  try {
    const updated = await reactivateDisplayScreen(selectedDepartmentId.value, screen.id)
    screens.value = screens.value.map((s) => (s.id === screen.id ? updated : s))
    initDraftsFromScreens(screens.value)
    syncExpandedFromScreens(screens.value)
    if (updated.access_code) showRevealedSetup(updated.public_id, updated.access_code)
    toast.success(t('settings.displayScreens.toastReactivated'))
  } catch {
    toast.error(t('settings.displayScreens.toastReactivateError'))
  } finally {
    reactivatingId.value = null
  }
}

async function copyCode() {
  if (!revealedSetup.value?.code) return
  const ok = await copyTextToClipboard(revealedSetup.value.code)
  if (ok) toast.success(t('settings.displayScreens.toastCopiedCode'))
  else toast.error(t('settings.addressModal.clipboardDenied'))
}

onMounted(async () => {
  if (selectedDepartmentId.value) await loadScreens(selectedDepartmentId.value)
  // Online-Status der Geräte laufend aktualisieren.
  devicePoll = setInterval(() => void reloadDevices(), 30_000)
})

onBeforeUnmount(() => {
  if (devicePoll) clearInterval(devicePoll)
})

watch(selectedDepartmentId, async (deptId) => {
  if (deptId) await loadScreens(deptId)
})
</script>

<style scoped>
.devices-title {
  margin-top: 16px;
}
.create-card .muted {
  font-size: 14px;
  margin: 4px 0 10px;
}
.create-actions {
  margin-bottom: 8px;
}
.access-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.settings-page {
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.header h1 {
  margin: 0;
  font-size: 22px;
}
.description,
.muted {
  color: #6b7280;
}
.description {
  margin: 4px 0 0;
  font-size: 14px;
  line-height: 1.4;
}
.path-hint {
  margin: 4px 0 0;
  font-size: 12px;
  line-height: 1.4;
}
.card {
  background: #f9fafb;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  padding: 12px 14px;
}
.label {
  display: block;
  margin-bottom: 6px;
  font-size: 12px;
  color: #6b7280;
  font-weight: 600;
}
.label--tight {
  margin-bottom: 4px;
}
.code-label {
  margin-top: 12px;
}
.input {
  width: 100%;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  padding: 8px 10px;
  background: #fff;
  font: inherit;
}
.input--sm {
  padding: 6px 8px;
  font-size: 13px;
}
.url-input {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 12px;
}
.create-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 12px;
  align-items: end;
  width: 100%;
  max-width: 720px;
}

@media (min-width: 960px) {
  .create-row {
    max-width: none;
  }
}

@media (max-width: 520px) {
  .create-row {
    grid-template-columns: 1fr;
    align-items: stretch;
  }
}

.create-row__name {
  width: 100%;
  min-width: 0;
  margin-bottom: 0;
}

.create-row__name :deep(.e-form-field),
.create-row__name :deep(.autosave-control),
.create-row__name :deep(.autosave-field-frame),
.create-row__name :deep(.v-input) {
  width: 100%;
}

.card--narrow-select {
  max-width: 480px;
}

.subtitle-field {
  width: 100%;
  max-width: 100%;
}

.subtitle-field :deep(.e-form-field),
.subtitle-field :deep(.v-input) {
  width: 100%;
}

.url-input-field {
  width: 100%;
}

.url-input-field :deep(.e-form-field),
.url-input-field :deep(.v-input) {
  width: 100%;
}

.url-input-field :deep(input) {
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 12px;
}
.create-card .section-heading,
.section-heading {
  margin: 0 0 8px;
  font-size: 15px;
}
.url-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: stretch;
}
.url-row .url-input {
  flex: 1;
  min-width: 180px;
}
.url-row--compact {
  flex-direction: column;
  align-items: stretch;
}
.url-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.screen-head {
  display: flex;
  align-items: center;
  gap: 10px;
}
.screen-head-title {
  margin: 0 0 8px;
  font-size: 16px;
}
.accordion-toggle {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  margin: 0 0 0;
  padding: 0 0 8px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: 17px;
  font-weight: 700;
  text-align: left;
  cursor: pointer;
  color: inherit;
}
.accordion-title {
  flex: 1;
}
.accordion-chevron {
  font-size: 12px;
  transition: transform 0.2s ease;
  color: #64748b;
}
.accordion-chevron.open {
  transform: rotate(180deg);
}
.screen-card--collapsed {
  padding-bottom: 12px;
}
.screen-card-body {
  padding-top: 2px;
}
.screen-columns {
  display: grid;
  grid-template-columns: 1fr;
  gap: 12px 20px;
}
@media (min-width: 900px) {
  .screen-columns {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr);
  }
}
.settings-block {
  margin: 0;
  min-width: 0;
}
.settings-block--content {
  padding-right: 0;
}
@media (min-width: 900px) {
  .settings-block--content {
    padding-right: 16px;
    border-right: 1px dashed #e2e8f0;
  }
}
.block-title {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 700;
  color: #334155;
}
.textarea {
  resize: vertical;
  min-height: 40px;
  font: inherit;
  line-height: 1.4;
}
.field-hint {
  margin: 4px 0 8px;
  font-size: 11px;
  line-height: 1.35;
}
.content-label {
  margin: 6px 0 4px;
}
.checkbox-group {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin-bottom: 10px;
}
.checkbox-group--nested {
  margin-left: 12px;
  padding-left: 10px;
  border-left: 2px solid #e5e7eb;
}
.settings-accordion {
  margin: 8px 0;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  background: #fafafa;
}
.settings-accordion > summary {
  cursor: pointer;
  padding: 10px 12px;
  font-weight: 600;
  font-size: 14px;
  list-style: none;
}
.settings-accordion > summary::-webkit-details-marker {
  display: none;
}
.settings-accordion > summary::before {
  content: '▸ ';
  display: inline-block;
  transition: transform 0.15s ease;
}
.settings-accordion[open] > summary::before {
  transform: rotate(90deg);
}
.accordion-body {
  padding: 0 12px 12px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
@media (min-width: 520px) {
  .checkbox-group {
    flex-direction: row;
    flex-wrap: wrap;
    gap: 10px 16px;
  }
  .checkbox-group--nested {
    flex-direction: column;
    gap: 4px;
  }
}
.checkbox-row {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  cursor: pointer;
}
.checkbox-row input {
  width: 15px;
  height: 15px;
  flex-shrink: 0;
}
.access-layout {
  display: flex;
  gap: 12px;
  align-items: flex-start;
}
.access-main {
  flex: 1;
  min-width: 0;
}
.setup-hint {
  margin: 6px 0 0;
  font-size: 12px;
  line-height: 1.4;
}
.meta-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin-top: 8px;
  font-size: 12px;
}
.meta-item {
  line-height: 1.35;
}
.screen-footer {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 10px;
  padding-top: 10px;
  border-top: 1px solid #e5e7eb;
}
.revoked-line {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
  margin-top: 8px;
}
.revoked-meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
}
.revoked-url {
  word-break: break-all;
  font-size: 12px;
}
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 10px;
}
.badge.revoked {
  font-size: 12px;
  padding: 2px 8px;
  border-radius: 999px;
  background: #fee2e2;
  color: #b91c1c;
}
.empty {
  padding: 8px 0;
}
.inline-code {
  display: inline-block;
  margin-left: 4px;
  padding: 2px 6px;
  background: #e2e8f0;
  border-radius: 4px;
  font-size: 12px;
}
.qr-block img {
  display: block;
  width: 108px;
  height: 108px;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  padding: 3px;
  background: #fff;
}
.qr-block--side {
  flex-shrink: 0;
  text-align: center;
}
.qr-caption {
  margin: 4px 0 0;
  font-size: 10px;
  line-height: 1.3;
  max-width: 108px;
}
@media (max-width: 599px) {
  .access-layout {
    flex-direction: column;
  }
  .qr-block--side {
    display: flex;
    align-items: center;
    gap: 10px;
    text-align: left;
  }
  .qr-block--side .qr-caption {
    max-width: none;
    margin: 0;
  }
}
.access-code {
  display: block;
  margin: 8px 0 0;
  padding: 14px;
  text-align: center;
  font-size: 1.6rem;
  font-weight: 800;
  letter-spacing: 0.3em;
  background: #111827;
  color: #fff;
  border-radius: 10px;
}
.modal-qr {
  text-align: center;
}
.code-label {
  margin-top: 12px;
}

.create-paths {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 16px;
}

.create-path {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
}

.create-path .block-title,
.create-path p {
  margin: 0;
}

.layout-block {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 8px 0 12px;
  padding: 10px 12px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
}

.layout-status {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
}

.layout-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.badge--ok {
  background: #dcfce7;
  color: #166534;
}

.badge--idle {
  background: #f3f4f6;
  color: #374151;
}
</style>
