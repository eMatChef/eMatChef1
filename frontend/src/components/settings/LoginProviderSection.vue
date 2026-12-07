<template>
  <details class="settings-section midata-section" :data-testid="`${provider}-integration`">
    <summary class="section-header">
      <div class="section-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20">
          <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
          <path d="M10 17l5-5-5-5" />
          <path d="M15 12H3" />
        </svg>
      </div>
      <div>
        <h3>{{ t(`settings.integrations.${textKey}.title`) }}</h3>
        <p>{{ t(`settings.integrations.${textKey}.description`) }}</p>
        <span v-if="status" class="accordion-status" :class="status.configured ? 'is-ok' : 'is-off'">
          {{ status.configured ? t(`settings.integrations.${textKey}.statusActive`) : t(`settings.integrations.${textKey}.statusInactive`) }}
        </span>
      </div>
    </summary>

    <ELoadingState v-if="isLoading" :message="t('settings.integrations.loading')" />

    <template v-else-if="status">
      <div class="midata-status" :class="status.configured ? 'is-ok' : 'is-off'">
        <strong>{{ status.configured ? t(`settings.integrations.${textKey}.statusActive`) : t(`settings.integrations.${textKey}.statusInactive`) }}</strong>
        <span>
          {{ status.source === 'database' ? t('settings.integrations.midata.sourceDatabase') : t(`settings.integrations.${textKey}.sourceEnv`) }}
        </span>
        <span v-if="status.updatedAt" class="field-hint">
          {{ t('settings.integrations.midata.updated', { at: formatDate(status.updatedAt), by: status.updatedBy || '–' }) }}
        </span>
      </div>

      <div class="setting-fields">
        <ESwitch v-model="form.enabled" :label="t(`settings.integrations.${textKey}.enabled`)" hide-details />

        <div v-if="status.usesIssuer" class="field-group field-group--wide">
          <ETextField
            :id="`${provider}-issuer`"
            v-model="form.issuer"
            :label="t('settings.integrations.midata.issuer')"
            placeholder="https://db.scout.ch"
            autocomplete="off"
            hide-details="auto"
          />
          <span class="field-hint">
            <template v-for="(known, index) in status.knownIssuers" :key="known.url">
              <a href="#" @click.prevent="form.issuer = known.url">{{ known.label }}</a>
              <template v-if="index < status.knownIssuers.length - 1"> · </template>
            </template>
          </span>
        </div>

        <div class="field-group field-group--wide">
          <ETextField
            :id="`${provider}-client-id`"
            v-model="form.clientId"
            :label="t(`settings.integrations.${textKey}.clientId`)"
            autocomplete="off"
            hide-details="auto"
          />
        </div>

        <div class="field-group field-group--wide">
          <ETextField
            :id="`${provider}-client-secret`"
            v-model="secretInput"
            :label="t('settings.integrations.midata.clientSecret')"
            type="password"
            autocomplete="new-password"
            :placeholder="t('settings.integrations.midata.clientSecretPlaceholder')"
            hide-details="auto"
          />
          <span class="field-hint" :class="{ 'is-error': status.clientSecretUnreadable }">
            <template v-if="status.clientSecretUnreadable">{{ t('settings.integrations.midata.secretUnreadable') }}</template>
            <template v-else-if="status.clientSecretConfigured">{{ t('settings.integrations.midata.secretStored') }}</template>
            <template v-else>{{ t('settings.integrations.midata.secretMissing') }}</template>
          </span>
        </div>

        <div class="field-group field-group--wide">
          <ETextField
            :id="`${provider}-redirect-uri`"
            v-model="form.redirectUri"
            :label="t('settings.integrations.midata.redirectUri')"
            :placeholder="status.effectiveRedirectUri"
            autocomplete="off"
            hide-details="auto"
          />
          <span class="field-hint">
            {{ t(`settings.integrations.${textKey}.redirectHint`) }}
            <code>{{ status.effectiveRedirectUri }}</code>
          </span>
        </div>

        <div v-if="provider === 'midata'" class="field-group field-group--wide">
          <div class="select-with-add">
            <ESelect
              v-model="form.bundOrganisationId"
              :items="organisationItems"
              :label="t('settings.integrations.midata.bundOrganisation')"
              :hint="t('settings.integrations.midata.bundOrganisationHint')"
              persistent-hint
              data-testid="midata-bund-organisation"
            />
            <EButton
              variant="secondary"
              size="small"
              :aria-label="t('settings.integrations.midata.bundOrganisationCreate')"
              :title="t('settings.integrations.midata.bundOrganisationCreate')"
              data-testid="midata-bund-organisation-create"
              @click="isOrganisationModalOpen = true"
            >
              +
            </EButton>
          </div>
          <span v-if="!status.bundOrganisationId" class="field-hint is-error">
            {{ t('settings.integrations.midata.bundOrganisationMissing') }}
          </span>
        </div>
      </div>

      <div class="midata-test">
        <EButton variant="secondary" size="small" :loading="isTesting" :disabled="isTesting || dirty" @click="runTest">
          {{ t('settings.integrations.midata.test') }}
        </EButton>
        <span v-if="dirty" class="field-hint">{{ t('settings.integrations.midata.testSaveFirst') }}</span>
        <ul v-if="testResult" class="midata-checks" :data-testid="`${provider}-checks`">
          <li v-for="check in testResult.checks" :key="check.key" :class="check.ok ? 'is-ok' : 'is-error'">
            <span>{{ check.ok ? '✓' : '✗' }}</span>
            <span>{{ checkLabel(check.key) }}</span>
            <span v-if="check.detail" class="check-detail">{{ check.detail }}</span>
          </li>
        </ul>
      </div>

      <p class="field-hint">{{ t('settings.integrations.midata.stepUpHint') }}</p>

      <div class="save-bar">
        <EButton
          v-if="status.source === 'database'"
          variant="text"
          size="small"
          class="btn-remove-key"
          :disabled="isSaving"
          @click="removeStored"
        >
          {{ t('settings.integrations.midata.useEnv') }}
        </EButton>
        <div v-if="dirty" class="unsaved-hint">{{ t('settings.integrations.unsavedChanges') }}</div>
        <div class="save-actions">
          <EButton variant="secondary" :disabled="!dirty || isSaving" @click="applyStatus(status)">{{ t('settings.integrations.reset') }}</EButton>
          <EButton variant="primary" :loading="isSaving" :disabled="!dirty || isSaving" @click="save">
            {{ isSaving ? t('settings.integrations.saving') : t('common.save') }}
          </EButton>
        </div>
      </div>
    </template>
    <OrganisationModal
      v-if="provider === 'midata'"
      :is-open="isOrganisationModalOpen"
      @close="isOrganisationModalOpen = false"
      @saved="onOrganisationCreated"
    />
  </details>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import type { LoginProviderKey } from '@/api/adminIntegrations'
import { useI18n } from 'vue-i18n'
import {
  deleteMiDataIntegration,
  getMiDataIntegration,
  saveMiDataIntegration,
  testMiDataIntegration,
  type MiDataConnectionTest,
  type MiDataIntegrationStatus,
} from '@/api/adminIntegrations'
import { useToast } from '@/composables/useToast'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton, ESelect, ESwitch, ETextField } from '@/components/form/base'
import { getOrganisations, type Organisation } from '@/api/organisations'
import OrganisationModal from '@/components/OrganisationModal.vue'

const props = withDefaults(defineProps<{ provider?: LoginProviderKey }>(), { provider: 'midata' })
const provider = computed(() => props.provider)
/** Texte: gemeinsame unter «midata», anbieterspezifische unter «google» bzw. «midata». */
const textKey = computed(() => (props.provider === 'google' ? 'google' : 'midata'))

const { t, te, locale } = useI18n()
const toast = useToast()

const isLoading = ref(true)
const isSaving = ref(false)
const isTesting = ref(false)
const status = ref<MiDataIntegrationStatus | null>(null)
const testResult = ref<MiDataConnectionTest | null>(null)
const secretInput = ref('')
const form = reactive({ enabled: false, issuer: '', clientId: '', redirectUri: '', bundOrganisationId: '' })
const organisations = ref<Organisation[]>([])
const isOrganisationModalOpen = ref(false)
const organisationItems = computed(() => organisations.value.map((o) => ({ title: o.name, value: o.id })))

const dirty = computed(() => {
  const current = status.value
  if (!current) return false
  return (
    secretInput.value !== '' ||
    form.enabled !== current.enabled ||
    form.issuer.trim() !== current.issuer ||
    form.clientId.trim() !== current.clientId ||
    form.redirectUri.trim() !== current.redirectUri ||
    form.bundOrganisationId !== (current.bundOrganisationId ?? '')
  )
})

function applyStatus(next: MiDataIntegrationStatus) {
  status.value = next
  form.enabled = next.enabled
  form.issuer = next.issuer
  form.clientId = next.clientId
  form.redirectUri = next.redirectUri
  form.bundOrganisationId = next.bundOrganisationId ?? ''
  secretInput.value = ''
}

/** Neue Organisation direkt auswählen; gespeichert wird die Zuordnung erst mit «Speichern». */
function onOrganisationCreated(organisation: Organisation) {
  organisations.value = [...organisations.value, organisation]
  form.bundOrganisationId = organisation.id
}

function formatDate(value: string): string {
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString(locale.value)
}

function checkLabel(key: string): string {
  const path = `settings.integrations.midata.checks.${key}`
  const own = `settings.integrations.${textKey.value}.checks.${key}`
  if (te(own)) return t(own)
  return te(path) ? t(path) : key
}

function errorMessage(error: unknown): string | null {
  const data = (error as { response?: { data?: { message?: unknown } } })?.response?.data
  return typeof data?.message === 'string' ? data.message : null
}

async function load() {
  isLoading.value = true
  try {
    const [next, orgs] = await Promise.all([
      getMiDataIntegration(props.provider),
      props.provider === 'midata' ? getOrganisations() : Promise.resolve([]),
    ])
    organisations.value = orgs
    applyStatus(next)
  } catch (e) {
    console.error(e)
    toast.error(t('settings.integrations.toastLoadError'))
  } finally {
    isLoading.value = false
  }
}

async function save() {
  isSaving.value = true
  try {
    applyStatus(
      await saveMiDataIntegration({
        enabled: form.enabled,
        issuer: form.issuer,
        clientId: form.clientId,
        clientSecret: secretInput.value !== '' ? secretInput.value : undefined,
        redirectUri: form.redirectUri,
        bundOrganisationId: form.bundOrganisationId || undefined,
      }, props.provider)
    )
    testResult.value = null
    toast.success(t('settings.integrations.toastSaved'))
  } catch (e) {
    console.error(e)
    toast.error(errorMessage(e) ?? t('settings.integrations.toastSaveError'))
  } finally {
    isSaving.value = false
  }
}

async function removeStored() {
  if (!confirm(t(`settings.integrations.${textKey.value}.confirmUseEnv`))) return
  isSaving.value = true
  try {
    applyStatus(await deleteMiDataIntegration(props.provider))
    testResult.value = null
    toast.success(t('settings.integrations.toastSaved'))
  } catch (e) {
    console.error(e)
    toast.error(errorMessage(e) ?? t('settings.integrations.toastSaveError'))
  } finally {
    isSaving.value = false
  }
}

async function runTest() {
  isTesting.value = true
  try {
    testResult.value = await testMiDataIntegration(props.provider)
  } catch (e) {
    console.error(e)
    toast.error(t('settings.integrations.midata.testFailed'))
  } finally {
    isTesting.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<style scoped>
.settings-section {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 24px;
  margin-bottom: 20px;
}

.section-header {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  margin-bottom: 16px;
}

.section-icon {
  width: 40px;
  height: 40px;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 10px;
  flex-shrink: 0;
  background: #e0e7ff;
  color: #4338ca;
}

.section-header h3 {
  margin: 0 0 6px 0;
  font-size: 16px;
  font-weight: 600;
}

.section-header p {
  margin: 0;
  font-size: 14px;
  color: #4b5563;
  line-height: 1.5;
}

.setting-fields {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.field-group--wide {
  max-width: 520px;
}

.select-with-add {
  display: flex;
  align-items: flex-start;
  gap: 8px;
}

.select-with-add > :first-child {
  flex: 1;
}

.field-hint {
  display: block;
  margin-top: 6px;
  font-size: 12px;
  color: #6b7280;
}

.field-hint a {
  color: var(--emc-brand-accent, #059669);
}

.field-hint.is-error,
.is-error {
  color: #b91c1c;
}

.is-ok {
  color: #047857;
}

.midata-status {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 14px;
  align-items: baseline;
  padding: 10px 14px;
  border-radius: 8px;
  margin-bottom: 18px;
  font-size: 14px;
  background: #f3f4f6;
}

.midata-status.is-ok {
  background: #ecfdf5;
}

.midata-status.is-off {
  background: #fef3c7;
  color: #92400e;
}

.midata-test {
  margin: 20px 0 8px;
}

.midata-checks {
  list-style: none;
  padding: 0;
  margin: 12px 0 0;
  font-size: 13px;
}

.midata-checks li {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  padding: 3px 0;
}

.check-detail {
  color: #6b7280;
  word-break: break-all;
}

.btn-remove-key {
  color: #b91c1c;
}

.save-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding-top: 8px;
}

.unsaved-hint {
  font-size: 13px;
  color: #b45309;
}

.save-actions {
  display: flex;
  gap: 10px;
  margin-left: auto;
}
/* Akkordeon: Abschnitte standardmässig geschlossen (native details/summary) */
.settings-section > summary.section-header {
  cursor: pointer;
  list-style: none;
  margin-bottom: 0;
}

.settings-section > summary.section-header::-webkit-details-marker {
  display: none;
}

.settings-section > summary.section-header::after {
  content: '';
  margin-left: auto;
  align-self: center;
  flex-shrink: 0;
  width: 8px;
  height: 8px;
  border-right: 2px solid #6b7280;
  border-bottom: 2px solid #6b7280;
  transform: rotate(-45deg);
  transition: transform 0.15s;
}

.settings-section > summary.section-header:focus-visible {
  outline: 2px solid #4338ca;
  outline-offset: 4px;
  border-radius: 8px;
}

details.settings-section[open] > summary.section-header {
  margin-bottom: 20px;
}

details.settings-section[open] > summary.section-header::after {
  transform: rotate(45deg);
}

.accordion-status {
  display: inline-block;
  margin-top: 6px;
  font-size: 12px;
  font-weight: 600;
  color: #6b7280;
}

.accordion-status.is-ok {
  color: #15803d;
}
</style>
