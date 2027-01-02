<template>
  <div class="log-history-panel">
    <div v-if="packFilter" class="log-history-filters" role="group">
      <EButton
        v-for="pack in [false, true]"
        :key="String(pack)"
        size="small"
        :variant="packOnly === pack ? 'primary' : 'secondary'"
        :aria-pressed="packOnly === pack"
        :data-testid="pack ? 'log-history-filter-pack' : 'log-history-filter-all'"
        @click="setPackOnly(pack)"
      >
        {{ t(pack ? 'activities.history.filterPack' : 'activities.history.filterAll') }}
      </EButton>
    </div>

    <div v-if="isLoading && entries.length === 0" class="log-history-loading">
      <div class="spinner"></div>
      <p>{{ t('components.logHistoryPanel.loading') }}</p>
    </div>

    <p v-else-if="loadFailed" class="log-history-loading" role="alert">{{ t('components.logHistoryPanel.loadFailed') }}</p>

    <div v-else-if="entries.length === 0" class="empty-history">
      <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#d1d5db" stroke-width="1.5">
        <circle cx="12" cy="12" r="10"/>
        <polyline points="12 6 12 12 16 14"/>
      </svg>
      <p>{{ t('components.logHistoryPanel.empty') }}</p>
    </div>

    <div v-else class="history-layout">
      <!-- Links: Einträge -->
      <div class="history-list">
        <div class="history-list-header">
          <span class="history-list-title">{{ t('components.logHistoryPanel.listSaves') }}</span>
        </div>
        <div class="history-list-content">
          <div class="history-list-table">
            <div class="history-list-th">
              <span class="th-time">{{ t('components.logHistoryPanel.thTime') }}</span>
              <span class="th-user">{{ t('components.logHistoryPanel.thUser') }}</span>
            </div>
            <div
              v-for="group in groups"
              :key="group[0].id"
              class="history-list-row"
              :class="{ selected: selected?.id === group[0].id }"
              data-testid="log-history-row"
              @click="selectedId = group[0].id"
            >
              <span class="row-time">
                <span class="time-date">{{ rowTitle(group) }}</span>
                <span class="time-clock">{{ formatDate(group[0].occurred_at) }}, {{ formatTime(group[0].occurred_at) }}</span>
              </span>
              <span class="row-user">{{ group[0].actor?.name || t(group[0].actor_kind === 'label_service' ? 'labelService.title' : 'components.logHistoryPanel.userSystem') }}</span>
            </div>
            <div v-if="nextCursor" class="log-history-more">
              <EButton variant="secondary" size="small" :loading="isLoading" @click="load(true)">
                {{ t('components.logHistoryPanel.loadMore') }}
              </EButton>
            </div>
          </div>
        </div>
      </div>

      <!-- Rechts: Änderungen -->
      <div class="history-changes">
        <div class="history-changes-header">
          <span class="history-changes-title">{{ t('components.logHistoryPanel.changesTitle') }}</span>
          <div v-if="selected" class="history-action-badge" :class="badgeClass(selected.action)">
            {{ actionLabel(selected.action) }}
          </div>
        </div>

        <div v-if="!selected" class="history-empty-selection">
          <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#d1d5db" stroke-width="1.5">
            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
            <polyline points="14 2 14 8 20 8"/>
            <line x1="16" y1="13" x2="8" y2="13"/>
            <line x1="16" y1="17" x2="8" y2="17"/>
          </svg>
          <p>{{ t('components.logHistoryPanel.selectSaveHint') }}</p>
        </div>

        <template v-else>
          <p v-if="origin" class="log-history-note" data-testid="log-history-origin">
            <strong>{{ origin.label }}:</strong> {{ origin.name }}
          </p>
          <p v-if="batchName" class="log-history-note">
            <strong>{{ t('components.logHistoryPanel.batch') }}:</strong> {{ batchName }}
          </p>
          <p v-if="selected.note" class="log-history-note">
            <strong>{{ t('components.logHistoryPanel.note') }}:</strong> {{ selected.note }}
          </p>

          <ul v-if="selectedLines" class="log-history-lines">
            <li v-for="(line, index) in selectedLines" :key="index">{{ line }}</li>
          </ul>

          <div v-else-if="selected.action === 'material.created'" class="history-created-info">
            <div class="created-badge">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 5v14M5 12h14"/>
              </svg>
              {{ t('components.logHistoryPanel.createdBadge') }}
            </div>
            <p class="created-hint">{{ t('components.logHistoryPanel.createdHint') }}</p>
          </div>

          <div v-else-if="selected.action === 'batch.added'" class="history-created-info batch-action">
            <div class="created-badge batch-badge">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                <line x1="12" y1="22.08" x2="12" y2="12"/>
              </svg>
              {{ t('components.logHistoryPanel.batchAddedBadge') }}
            </div>
            <div v-if="selectedChanges.length > 0" class="history-changes-list">
              <div v-for="[field, change] in selectedChanges" :key="field" class="history-change-item">
                <div class="change-field">{{ fieldLabel(field) }}</div>
                <div class="change-values">
                  <div class="change-new-only">
                    <span class="change-value">{{ formatValue(change.new, field) }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div v-else-if="selectedChanges.length === 0" class="history-no-changes">
            <p>{{ t('components.logHistoryPanel.noFieldChanges') }}</p>
          </div>

          <div v-else class="history-changes-list">
            <div v-for="[field, change] in selectedChanges" :key="field" class="history-change-item" data-testid="log-history-change">
              <div class="change-field">{{ fieldLabel(field) }}</div>
              <div v-if="change.old === undefined" class="change-new-only">
                <span class="change-value">{{ formatValue(change.new, field) }}</span>
              </div>
              <div v-else class="change-values">
                <div class="change-old">
                  <span class="change-label">{{ t('components.logHistoryPanel.labelBefore') }}</span>
                  <span class="change-value">{{ formatValue(change.old, field) }}</span>
                </div>
                <div class="change-arrow">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="5" y1="12" x2="19" y2="12"/>
                    <polyline points="12 5 19 12 12 19"/>
                  </svg>
                </div>
                <div class="change-new">
                  <span class="change-label">{{ t('components.logHistoryPanel.labelAfter') }}</span>
                  <span class="change-value">{{ formatValue(change.new, field) }}</span>
                </div>
              </div>
            </div>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton } from '@/components/form/base'
import { getLog, type LogEntry } from '@/api/log'
import { useDepartmentRoleLabelsStore } from '@/stores/departmentRoleLabels'
import { formatForPrint } from '@/utils/publicCodeFormat'
import { groupLogEntries, groupTitle, logEntryLines, logFieldChanges, logFieldValue } from './logEntryDisplay'

/** Gemeinsame Verlaufsanzeige (knowledge/02_core/11_Protokoll-und-Verlauf.md): Liste Zeit/Person, Details alt → neu. */
const props = defineProps<{
  /** `<typ>:<id>`, z. B. `material:mit…`; bei Mitgliedern `member:<user>:<department>` */
  subject: string
  /** Umschalter «Alles / Packen & Buchungen» (Aktivität) */
  packFilter?: boolean
}>()

const { t, te, tm, locale } = useI18n()

/** Farbklassen aus styles/ui/history.css; `<bereich>.created|updated|deleted` tragen den Namen der Aktion. */
const BADGE_CLASS: Record<string, string> = {
  'batch.added': 'batch_added',
  'batch.updated': 'batch_updated',
  'workshop.auto_created_issue': 'created',
  'workshop.auto_created_return': 'created',
  'workshop.completed': 'batch_added',
}

const badgeClass = (action: string) => BADGE_CLASS[action] ?? /\.(created|updated|deleted)$/.exec(action)?.[1]

const entries = ref<LogEntry[]>([])
const selectedId = ref<string | null>(null)
const packOnly = ref(false)
const names = ref<Record<string, string>>({})
const nextCursor = ref<string | null>(null)
const isLoading = ref(false)
const loadFailed = ref(false)

const groups = computed(() => groupLogEntries(entries.value))
const selectedGroup = computed(() => groups.value.find((group) => group[0].id === selectedId.value) ?? null)
const selected = computed(() => selectedGroup.value?.[0] ?? null)
const selectedChanges = computed(() => (selected.value ? logFieldChanges(selected.value, names.value) : []))

/** Ganze Zeilen statt Feldänderungen; bei zusammengefassten Buchungen mit Uhrzeit. */
const selectedLines = computed(() => {
  const group = selectedGroup.value
  if (!group || logEntryLines(group[0], t, names.value) === null) return null
  return group.flatMap((e) => (logEntryLines(e, t, names.value) ?? []).map((line) => (group.length > 1 ? `${formatTime(e.occurred_at)} ${line}` : line)))
})

/** Seriennummer oder Bezeichnung bei Einträgen zum Code einer Charge. */
const batchName = computed(() => {
  const batch = selected.value?.action.startsWith('batch.qr_') ? selected.value.related.find((ref) => ref.type === 'batch') : undefined
  return batch ? names.value[`batch:${batch.id}`] : undefined
})

/** Anderes Objekt, von dem ein Eintrag stammt: Aktivität oder Ticket am Material, Gruppe beim Mitglied, Fach beim Regal. */
const origin = computed(() => {
  const s = selected.value?.subject
  if (!s || !names.value[s.id] || `${props.subject}:`.startsWith(`${s.type}:${s.id}:`) || !te(`components.logHistoryPanel.origin.${s.type}`)) return null
  return { label: t(`components.logHistoryPanel.origin.${s.type}`), name: names.value[s.id] }
})

function setPackOnly(value: boolean) {
  packOnly.value = value
  void load()
}

async function load(more = false) {
  const subject = props.subject
  const action = packOnly.value ? 'activity.pack_' : undefined
  const isStale = () => subject !== props.subject || action !== (packOnly.value ? 'activity.pack_' : undefined)
  isLoading.value = true
  loadFailed.value = false
  if (!more) selectedId.value = null
  try {
    const page = await getLog(subject, more ? nextCursor.value : null, action)
    if (isStale()) return // Antwort zum vorherigen Objekt oder Filter
    entries.value = more ? [...entries.value, ...page.items] : page.items
    names.value = more ? { ...names.value, ...page.names } : page.names
    nextCursor.value = page.next_cursor
  } catch (err) {
    console.error(t('components.logHistoryPanel.logErrorLoad'), err)
    if (!more && !isStale()) {
      entries.value = []
      loadFailed.value = true
    }
  } finally {
    if (!isStale()) isLoading.value = false
  }
}

watch(() => props.subject, () => load(), { immediate: true })

defineExpose({ reload: () => load() })

function actionLabel(action: string): string {
  const key = `components.logHistoryPanel.actions.${action}`
  return te(key) ? t(key) : action
}

function rowTitle(group: LogEntry[]): string {
  return group.length > 1 ? groupTitle(group, t) : actionLabel(group[0].action)
}

function fieldLabel(field: string): string {
  const rows = tm('components.logHistoryPanel.fields') as Record<string, string> | undefined
  return rows && typeof rows[field] === 'string' ? rows[field] : field
}

function intlLocale(): string {
  const s = String(locale.value || 'de').replace('_', '-')
  if (s.toLowerCase().startsWith('de')) return 'de-CH'
  if (s.toLowerCase().startsWith('en')) return 'en-GB'
  return s
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString(intlLocale(), { day: '2-digit', month: '2-digit', year: 'numeric' })
}

function formatTime(iso: string): string {
  return new Date(iso).toLocaleTimeString(intlLocale(), { hour: '2-digit', minute: '2-digit', second: '2-digit' })
}

/** Felder mit festen Werten, die übersetzt werden */
const VALUE_LABELS: Record<string, string> = {
  'batch.origin': 'components.batchOwnership.origins',
  'batch.owner_kind': 'components.batchOwnership.owners',
  'movement.kind': 'components.materialMovements.kinds',
  'check.occasion': 'components.materialCheck.occasions',
  'check.result': 'components.materialCheck.results',
}

function formatValue(val: unknown, field: string): string {
  const text = logFieldValue(selected.value!, field, val, t)
  if (text !== null) return text
  if (val === null || val === undefined || val === '') return t('components.materialDetail.emDash')
  if (typeof val === 'boolean') return val ? t('components.materialDetail.yes') : t('components.materialDetail.no')
  if (typeof val === 'object') return JSON.stringify(val)
  if ((field === 'role' && selected.value!.action.startsWith('member.')) || field === 'assigned_role') {
    return useDepartmentRoleLabelsStore().labelFor(String(val), props.subject.split(':')[2], t)
  }
  if (/^\d{4}-\d{2}-\d{2}(T.+)?$/.test(String(val))) {
    return String(val).includes('T') ? `${formatDate(String(val))}, ${formatTime(String(val))}` : formatDate(`${val}T00:00`)
  }
  if (field === 'public_code') return formatForPrint(String(val))
  const label = `${VALUE_LABELS[field]}.${String(val)}`
  if (field in VALUE_LABELS && te(label)) return t(label)
  return names.value[String(val)] ?? String(val)
}
</script>

<style scoped>
.log-history-loading {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 40px;
}

.log-history-more {
  padding: 12px;
  text-align: center;
}

.log-history-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 12px;
}

.log-history-lines {
  margin: 0;
  padding: 16px 20px;
  list-style: none;
  display: grid;
  gap: 6px;
  font-size: 0.875rem;
}

.log-history-note {
  margin: 0;
  padding: 12px 20px 0;
  font-size: 0.875rem;
  color: #374151;
}

/* Nach der eigenen Breite, nicht der des Fensters: das Panel steht auch in schmalen Dialogen */
.log-history-panel {
  container-type: inline-size;
}

@container (max-width: 700px) {
  .history-layout {
    flex-direction: column;
  }

  .history-list {
    width: 100%;
    border-right: none;
    border-bottom: 1px solid #e5e7eb;
    max-height: 250px;
  }

  .change-values {
    flex-direction: column;
  }

  .change-arrow {
    padding-top: 0;
    transform: rotate(90deg);
  }
}
</style>
