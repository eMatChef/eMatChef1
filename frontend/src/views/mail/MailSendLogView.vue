<template>
  <div class="mail-log">
    <h2 class="section-title">{{ t('mail.log.title') }}</h2>
    <p class="hint">
      {{ t('mail.log.hint') }}
    </p>

    <v-text-field
      v-model="mailIdSearch"
      class="search"
      :label="t('mail.log.searchLabel')"
      density="compact"
      variant="outlined"
      clearable
      hide-details
      prepend-inner-icon="mdi-magnify"
      @keyup.enter="load"
      @click:clear="clearSearch"
    />

    <div v-if="isLoading" class="state">{{ t('mail.log.loading') }}</div>
    <div v-else-if="error" class="state error">{{ error }}</div>

    <div v-else-if="entries.length === 0" class="state">{{ t('mail.log.empty') }}</div>

    <div v-else class="table-wrap">
      <table class="log-table">
        <thead>
          <tr>
            <th>{{ t('mail.log.columns.time') }}</th>
            <th>{{ t('mail.log.columns.id') }}</th>
            <th>{{ t('mail.log.columns.kind') }}</th>
            <th>{{ t('mail.log.columns.to') }}</th>
            <th>{{ t('mail.log.columns.subject') }}</th>
            <th>{{ t('mail.log.columns.error') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in entries" :key="row.id">
            <td class="cell-time">{{ formatAt(row.at) }}</td>
            <td class="cell-id">{{ row.id }}</td>
            <td class="cell-kind">
              <span class="kind-pill" :class="{ 'kind-pill--failed': row.status === 'failed' }" :title="row.kind">{{ kindLabel(row) }}</span>
            </td>
            <td class="cell-to">{{ row.to }}</td>
            <td class="cell-subject">{{ row.subject }}</td>
            <td class="cell-error">{{ row.error || t('mail.log.dash') }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { getMailSendLog, type MailSendLogEntry } from '@/api/mailAdmin'

const route = useRoute()
const { t } = useI18n()

const departmentId = computed(() => {
  const raw = route.params.departmentId
  return typeof raw === 'string' && raw.trim() ? raw : undefined
})

const KIND_LABELS: Record<string, string> = {
  'auth.verify_email': 'mail.log.kinds.authVerifyEmail',
  'auth.pending_email_change': 'mail.log.kinds.authPendingEmailChange',
  'auth.password_reset_code': 'mail.log.kinds.authPasswordReset',
  'department.invite': 'mail.log.kinds.departmentInvite',
  'department.member_added': 'mail.log.kinds.departmentMemberAdded',
  'join_request.manager_notify': 'mail.log.kinds.joinRequestManagerNotify',
  'join_request.midata_manager_joined': 'mail.log.kinds.midataManagerJoined',
  'admin_join_request.manager_notify': 'mail.log.kinds.adminJoinRequestManagerNotify',
  'admin_join_request.midata_department_created': 'mail.log.kinds.midataDepartmentCreated',
  'js_order.coach': 'mail.log.kinds.jsOrderCoach',
  'label_order.notification': 'mail.log.kinds.labelOrder',
  'supplier_order.notification': 'mail.log.kinds.supplierOrder',
  'public.found_item_contact': 'mail.log.kinds.publicFoundItem',
  'mail.outbound': 'mail.log.kinds.mailOutbound',
  'mail.test': 'mail.log.kinds.mailTest',
}

function kindLabel(row: MailSendLogEntry): string {
  const key = KIND_LABELS[row.kind]
  const label = key ? t(key) : row.kind
  return row.status === 'failed' ? `${label} (${t('mail.log.failedSuffix')})` : label
}

function formatAt(iso: string): string {
  if (!iso) return t('mail.log.dash')
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return new Intl.DateTimeFormat('de-CH', {
    dateStyle: 'short',
    timeStyle: 'medium',
  }).format(d)
}

const isLoading = ref(true)
const error = ref('')
const entries = ref<MailSendLogEntry[]>([])
const mailIdSearch = ref<string | null>('')

async function load() {
  isLoading.value = true
  error.value = ''
  try {
    entries.value = await getMailSendLog(150, departmentId.value, mailIdSearch.value?.trim() || undefined)
  } catch (err: any) {
    error.value = err.response?.data?.error || t('mail.log.loadError')
    entries.value = []
  } finally {
    isLoading.value = false
  }
}

function clearSearch() {
  mailIdSearch.value = ''
  load()
}

onMounted(() => {
  load()
})

watch(departmentId, () => {
  load()
})
</script>

<style scoped>
.mail-log {
  width: 100%;
}

.section-title {
  margin: 0 0 8px 0;
  font-size: 18px;
  font-weight: 600;
  color: #0f172a;
}

.hint {
  margin: 0 0 18px 0;
  font-size: 13px;
  color: #64748b;
  line-height: 1.5;
  max-width: 720px;
}

.hint code {
  font-size: 12px;
  background: #f1f5f9;
  padding: 2px 6px;
  border-radius: 4px;
}

.state {
  padding: 16px 0;
  color: #64748b;
}

.state.error {
  color: #b91c1c;
}

.table-wrap {
  overflow-x: auto;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
}

.log-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

.log-table th {
  text-align: left;
  padding: 10px 12px;
  background: #f8fafc;
  color: #475569;
  font-weight: 600;
  border-bottom: 1px solid #e2e8f0;
  white-space: nowrap;
}

.log-table td {
  padding: 10px 12px;
  border-bottom: 1px solid #f1f5f9;
  vertical-align: top;
}

.log-table tr:last-child td {
  border-bottom: none;
}

.cell-time {
  white-space: nowrap;
  color: #64748b;
  font-variant-numeric: tabular-nums;
}

.cell-kind {
  max-width: 220px;
}

.kind-pill {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 6px;
  background: #f1f5f9;
  color: #334155;
  font-size: 12px;
}

.kind-pill--failed {
  background: #fef2f2;
  color: #b91c1c;
}

.search {
  max-width: 360px;
  margin-bottom: 14px;
}

.cell-id {
  white-space: nowrap;
  font-family: ui-monospace, monospace;
  font-size: 12px;
  color: #475569;
}

.cell-error {
  color: #b91c1c;
  word-break: break-word;
  max-width: 260px;
}

.cell-to {
  word-break: break-all;
  max-width: 240px;
}

.cell-subject {
  color: #0f172a;
  word-break: break-word;
}
</style>
