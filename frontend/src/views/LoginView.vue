<template>
  <div class="login-page" :class="{ 'login-page--register': mode === 'register' }">
    <div class="login-container">
      <div class="login-header">
        <div class="logo">
          <EmcLogoMark size="lg" />
        </div>
        <h1 class="brand-title">eMatChef</h1>
        <p class="brand-subtitle">{{ t('login.brandSubtitle') }}</p>
      </div>

      <ECard class="login-card" variant="elevated">
        <div class="card-header">
          <h2 class="card-title">{{ cardTitle }}</h2>
          <p class="card-subtitle">
            {{ cardSubtitle }}
          </p>
        </div>

        <v-alert
          v-if="inviteFlowActive"
          type="info"
          variant="tonal"
          density="compact"
          class="login-alert mb-3"
        >
          {{ t('login.inviteDetected') }}<span v-if="inviteJoinCode">{{ t('login.inviteCodeInParens', { code: inviteJoinCode }) }}</span>.
          {{ t('login.inviteHint') }}
        </v-alert>

        <v-alert
          v-if="successMessage"
          type="success"
          variant="tonal"
          density="compact"
          class="login-alert mb-3"
        >
          {{ successMessage }}
        </v-alert>

        <form v-if="authStore.pendingMfa" class="login-form" @submit.prevent="handleMfaSubmit">
          <h2 class="login-mfa-title">{{ t('login.mfa.title') }}</h2>
          <template v-if="mfaPasskeyOptions">
            <EButton variant="primary" type="button" block :loading="isLoading" data-testid="mfa-passkey" @click="handleMfaPasskey">
              {{ t('login.mfa.usePasskey') }}
            </EButton>
            <p class="login-mfa-hint login-mfa-hint--small">{{ t('login.mfa.passkeyOrCode') }}</p>
          </template>
          <p class="login-mfa-hint">
            {{ mfaMethod === 'totp' ? t('login.mfa.totpHint') : t('login.mfa.recoveryHint') }}
          </p>
          <ETextField
            id="mfa-code"
            v-model="mfaCode"
            :label="mfaMethod === 'totp' ? t('login.mfa.codeLabel') : t('login.mfa.recoveryLabel')"
            :inputmode="mfaMethod === 'totp' ? 'numeric' : 'text'"
            autocomplete="one-time-code"
            :disabled="isLoading"
            autofocus
          />
          <ECheckbox
            v-model="mfaTrustDevice"
            :label="t('login.mfa.trustDevice')"
            :disabled="isLoading"
            hide-details
            data-testid="trust-device"
          />
          <p class="login-mfa-hint login-mfa-hint--small">
            {{ t('login.mfa.trustHint', { days: authStore.pendingMfa?.trustDays ?? 90 }) }}
            {{ t('login.mfa.trustNote') }}
          </p>
          <EButton variant="primary" type="submit" block :loading="isLoading" :disabled="!mfaCode.trim()">
            {{ t('login.mfa.submit') }}
          </EButton>
          <div class="login-mfa-links">
            <EButton variant="text" size="small" type="button" :disabled="isLoading" @click="toggleMfaMethod">
              {{ mfaMethod === 'totp' ? t('login.mfa.useRecovery') : t('login.mfa.useTotp') }}
            </EButton>
            <EButton variant="text" size="small" type="button" :disabled="isLoading" @click="cancelMfa">
              {{ t('login.mfa.cancel') }}
            </EButton>
          </div>
        </form>

        <form v-else-if="mode === 'login'" class="login-form" @submit.prevent="handleSubmit">
          <LastUsedLoginMethodCard
            v-if="lastUsedLoginEntry"
            :entry="lastUsedLoginEntry"
            :disabled="isLoading"
            @use="onLastUsedLoginUse"
            @forget="onLastUsedLoginForget"
          />
          <v-alert
            v-if="claimingExistingAccount && inviteEmailLabel"
            type="info"
            variant="tonal"
            density="compact"
            class="login-alert mb-3"
          >
            {{ t('login.inviteClaimHint', { email: inviteEmailLabel }) }}
          </v-alert>
          <v-alert
            v-if="securityAlertLogin"
            type="warning"
            variant="tonal"
            density="compact"
            class="login-alert mb-3"
            data-testid="security-alert-hint"
          >
            {{ t('login.securityAlertHint') }}
          </v-alert>

          <ETextField
            id="email"
            v-model="email"
            type="email"
            :label="t('login.emailLabel')"
            :placeholder="t('login.emailPlaceholder')"
            autocomplete="username"
            :disabled="isLoading"
          />

          <ETextField
            id="password"
            v-model="password"
            class="login-password-field"
            :type="loginPasswordVisible ? 'text' : 'password'"
            :label="t('login.passwordLabel')"
            :placeholder="t('login.passwordPlaceholder')"
            autocomplete="current-password"
            :disabled="isLoading"
          >
            <template #append-inner>
              <div class="password-field-actions">
                <button
                  type="button"
                  class="forgot-inline-btn"
                  :disabled="isLoading"
                  :aria-label="t('login.forgotPassword')"
                  @click.stop.prevent="setMode('forgot')"
                >
                  {{ t('login.forgotPasswordShort') }}
                </button>
                <PasswordRevealToggle :visible="loginPasswordVisible" @toggle="toggleLoginPassword" />
              </div>
            </template>
          </ETextField>

          <v-alert
            v-if="error"
            type="error"
            variant="tonal"
            density="compact"
            class="login-alert mb-3"
          >
            {{ error }}
            <!-- Nach «Das war ich nicht»: bei fehlgeschlagener Anmeldung direkt «Passwort vergessen» anbieten. -->
            <EButton
              v-if="securityAlertLogin"
              variant="text"
              size="small"
              type="button"
              class="mt-1"
              data-testid="security-alert-forgot"
              @click="setMode('forgot')"
            >
              {{ t('login.forgotPassword') }}
            </EButton>
          </v-alert>
          <div v-if="showResendVerification" class="resend-wrap">
            <EButton variant="secondary" :disabled="isLoading" @click="handleResendVerification">
              {{ t('login.resendVerification') }}
            </EButton>
          </div>

          <EButton
            type="submit"
            variant="primary"
            block
            class="btn-submit"
            :disabled="isLoading"
            :loading="isLoading && !isRedirecting"
          >
            {{
              isRedirecting
                ? t('login.redirecting')
                : isLoading
                  ? t('common.loading')
                  : t('login.loginWithEmatchef')
            }}
          </EButton>

          <div class="login-or-divider" role="separator" :aria-label="t('login.orWith')">
            <span class="login-or-divider__line" />
            <span class="login-or-divider__label">{{ t('login.orWith') }}</span>
            <span class="login-or-divider__line" />
          </div>

          <div class="external-provider-grid" :class="{ 'external-provider-grid--five': passkeysAvailable }">
            <button
              v-for="provider in loginProviders"
              :key="provider.key"
              type="button"
              class="external-provider-card"
              :class="[`external-provider-card--${provider.key}`, { 'external-provider-card--disabled': !provider.enabled }]"
              :disabled="isLoading || !provider.enabled"
              :aria-label="providerTitle(provider)"
              :title="providerTitle(provider)"
              @click="onExternalProviderLogin(provider.key)"
            >
              <span class="external-provider-card__logo">
                <img :src="provider.icon" alt="" loading="lazy">
              </span>
              <span class="external-provider-card__label">{{ provider.label }}</span>
              <span class="external-provider-card__organisation">{{ provider.organisation }}</span>
              <span v-if="!provider.enabled" class="external-provider-card__status">
                {{ provider.unavailable ? t('login.providerUnavailable') : t('login.socialSoon', { provider: provider.label }) }}
              </span>
            </button>
            <button
              type="button"
              class="external-provider-card external-provider-card--google"
              :class="{ 'external-provider-card--disabled': googleConfigured === false }"
              :disabled="isLoading || googleConfigured === false"
              :aria-label="googleConfigured === false ? t('login.providerUnavailable') : t('login.socialGoogle')"
              :title="googleConfigured === false ? t('login.providerUnavailable') : t('login.socialGoogle')"
              @click="onSocialLogin"
            >
              <span class="external-provider-card__logo">
                <v-icon icon="mdi-google" size="30" />
              </span>
              <span class="external-provider-card__label">Google</span>
              <span v-if="googleConfigured === false" class="external-provider-card__status">
                {{ t('login.providerUnavailable') }}
              </span>
            </button>
            <button
              v-if="passkeysAvailable"
              type="button"
              class="external-provider-card external-provider-card--passkey"
              :disabled="isLoading || !passkeyLoginOptions"
              :aria-label="t('login.passkeyLogin')"
              :title="t('login.passkeyLogin')"
              data-testid="passkey-login"
              @click="handlePasskeyLogin"
            >
              <span class="external-provider-card__logo">
                <v-icon icon="mdi-fingerprint" size="30" />
              </span>
              <span class="external-provider-card__label">Passkey</span>
            </button>
          </div>

          <div class="form-footer">
            <p class="help-text">
              {{ t('login.noAccount') }}
              <EButton variant="text" size="small" class="link-btn" :disabled="isLoading" @click="setMode('register')">
                {{ t('login.registerNow') }}
              </EButton>
            </p>
          </div>
        </form>

        <form v-else-if="mode === 'forgot'" class="login-form" @submit.prevent="forgotStep === 'request' ? handleForgotRequest() : handleForgotConfirm()">
          <ETextField
            id="forgotEmail"
            v-model="forgotEmail"
            type="email"
            :label="t('login.emailAddressLabel')"
            :placeholder="t('login.emailPlaceholder')"
            autocomplete="email"
            :disabled="isLoading"
          />

          <template v-if="forgotStep === 'confirm'">
            <EOtpInput
              id="resetCode"
              v-model="resetCode"
              :label="t('login.hexCodeLabel')"
              autofocus
              :disabled="isLoading"
            />

            <ETextField
              id="resetPassword"
              v-model="resetPassword"
              type="password"
              :label="t('login.newPasswordLabel')"
              :placeholder="t('login.minPasswordPlaceholder')"
              autocomplete="new-password"
              :disabled="isLoading"
            />

            <ETextField
              id="resetPasswordConfirm"
              v-model="resetPasswordConfirm"
              type="password"
              :label="t('login.confirmNewPasswordLabel')"
              :placeholder="t('login.passwordRepeatPlaceholder')"
              autocomplete="new-password"
              :disabled="isLoading"
              :error-messages="resetPasswordConfirmError"
              :hide-details="!resetPasswordConfirmError"
            />
          </template>

          <v-alert
            v-if="error"
            type="error"
            variant="tonal"
            density="compact"
            class="login-alert mb-3"
          >
            {{ error }}
          </v-alert>

          <EButton
            type="submit"
            variant="primary"
            block
            class="btn-submit"
            :disabled="isLoading"
            :loading="isLoading"
          >
            {{
              forgotStep === 'request'
                ? t('login.sendCode')
                : t('login.resetPassword')
            }}
          </EButton>

          <div class="form-footer">
            <p class="help-text">
              <EButton
                v-if="forgotStep === 'confirm'"
                variant="text"
                size="small"
                class="link-btn"
                :disabled="isLoading"
                @click="forgotStep = 'request'"
              >
                {{ t('login.requestNewCode') }}
              </EButton>
            </p>
            <p v-if="!(openedForgotFromEmailLink && forgotStep === 'confirm')" class="help-text">
              {{ t('login.backToLogin') }}
              <EButton variant="text" size="small" class="link-btn" :disabled="isLoading" @click="setMode('login')">
                {{ t('login.loginButton') }}
              </EButton>
            </p>
          </div>
        </form>

        <form v-else class="login-form" @submit.prevent="handleRegister">
          <ETextField
            id="firstName"
            v-model="firstName"
            :label="t('login.firstNameLabel')"
            :placeholder="t('login.exampleFirstName')"
            :disabled="isLoading"
          />

          <ETextField
            id="lastName"
            v-model="lastName"
            :label="t('login.lastNameLabel')"
            :placeholder="t('login.exampleLastName')"
            :disabled="isLoading"
          />

          <ETextField
            id="nickname"
            v-model="nickname"
            :label="t('login.nicknameLabel')"
            :placeholder="t('login.nicknamePlaceholder')"
            :disabled="isLoading"
          />

          <ESelect
            v-if="!inviteFlowActive && !inviteOrganisationLocked"
            id="requestedOrganisationId"
            v-model="requestedOrganisationId"
            :items="organisationSelectItems"
            :label="t('login.organisationLabel')"
            :disabled="isLoading"
          />
          <ETextField
            v-else-if="inviteFlowActive || inviteOrganisationLocked"
            :label="t('login.organisationLabel')"
            :model-value="inviteOrganisationName || inviteOrganisationId"
            readonly
            disabled
          />
          <p v-if="inviteOrganisationLocked && !inviteFlowActive" class="required-note">{{ t('login.organisationFromInvite') }}</p>

          <RegisterDepartmentPicker
            v-if="!inviteFlowActive"
            :organisation-id="effectiveRequestedOrganisationId"
            :disabled="isLoading"
            :initial-query="registerDepartmentInitialQuery"
            @update:selected="registerSelectedDepartment = $event"
            @update:organisation-id="onRegisterOrganisationFromDepartment"
            @update:manual="registerManualDepartment = $event"
          />
          <p v-else class="required-note">{{ t('login.departmentFromInvite') }}</p>

          <!-- Honeypot: Bots fuellen das oft aus -->
          <div class="form-group" style="position:absolute; left:-10000px; top:auto; width:1px; height:1px; overflow:hidden;">
            <label for="website" class="form-label">{{ t('login.websiteLabel') }}</label>
            <input
              id="website"
              v-model="website"
              type="text"
              class="form-input"
              autocomplete="off"
              tabindex="-1"
              :disabled="isLoading"
            />
          </div>

          <ETextField
            id="registerEmail"
            v-model="registerEmail"
            type="email"
            :label="t('login.emailAddressLabel')"
            :placeholder="t('login.emailPlaceholder')"
            autocomplete="email"
            :disabled="isLoading || inviteEmailLocked"
          />

          <ETextField
            id="registerPassword"
            v-model="registerPassword"
            :type="registerPasswordVisible ? 'text' : 'password'"
            :label="t('login.registerPasswordLabel')"
            :placeholder="t('login.minPasswordPlaceholder')"
            autocomplete="new-password"
            :disabled="isLoading"
          >
            <template #append-inner>
              <PasswordRevealToggle
                :visible="registerPasswordVisible"
                @toggle="toggleRegisterPassword"
              />
            </template>
          </ETextField>

          <ETextField
            id="registerPasswordConfirm"
            v-model="registerPasswordConfirm"
            :type="registerPasswordConfirmVisible ? 'text' : 'password'"
            :label="t('login.registerPasswordConfirmLabel')"
            :placeholder="t('login.registerPasswordConfirmPlaceholder')"
            autocomplete="new-password"
            :disabled="isLoading"
          >
            <template #append-inner>
              <PasswordRevealToggle
                :visible="registerPasswordConfirmVisible"
                @toggle="toggleRegisterPasswordConfirm"
              />
            </template>
          </ETextField>

          <ESelect
            id="language"
            v-model="language"
            :items="languageSelectItems"
            :label="t('login.languageLabel')"
            :hint="isRegisterLanguageRestricted ? t('login.languageRestrictedHint') : undefined"
            :persistent-hint="isRegisterLanguageRestricted"
            :disabled="isLoading"
          />

          <ECheckbox
            v-model="acceptTerms"
            class="terms-group"
            :label="t('login.acceptTerms')"
            :disabled="isLoading"
          />

          <div v-if="turnstileSiteKey" class="form-group turnstile-wrap">
            <div ref="turnstileContainerRef" class="turnstile-box" />
          </div>

          <p class="required-note">{{ t('login.requiredFields') }}</p>

          <v-alert
            v-if="error"
            type="error"
            variant="tonal"
            density="compact"
            class="login-alert mb-3"
          >
            {{ error }}
          </v-alert>

          <EButton
            type="submit"
            variant="primary"
            block
            class="btn-submit"
            :disabled="isLoading"
            :loading="isLoading"
          >
            {{ t('login.registerButton') }}
          </EButton>

          <EButton
            v-if="inviteFlowActive"
            type="button"
            variant="secondary"
            block
            class="btn-submit btn-existing-account"
            :disabled="isLoading"
            @click="useExistingAccountForInvite"
          >
            {{ t('login.useExistingAccount') }}
          </EButton>

          <div v-if="!inviteFlowActive" class="form-footer">
            <p class="help-text">
              {{ t('login.haveAccount') }}
              <EButton variant="text" size="small" class="link-btn" :disabled="isLoading" @click="setMode('login')">
                {{ t('login.loginButton') }}
              </EButton>
            </p>
          </div>
        </form>
      </ECard>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import {
  confirmPasswordReset,
  googleAuthStartUrl,
  midataAuthStartUrl,
  getMiDataLoginStatus,
  getGoogleLoginStatus,
  register as apiRegister,
  requestPasswordReset,
  resendVerification,
  fetchMfaPasskeyOptions,
  fetchPasskeyLoginOptions,
} from '@/api/auth'
import { getPasskeyAssertion, passkeysSupported } from '@/utils/passkey'
import { useAuthStore } from '@/stores/auth'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import { EButton, ECard, ECheckbox, EOtpInput, ESelect, ETextField } from '@/components/form/base'
import { getOrganisations, type Organisation } from '@/api/organisations'
import PasswordRevealToggle from '@/components/auth/PasswordRevealToggle.vue'
import RegisterDepartmentPicker, {
  type RegisterDepartmentManualRequest,
} from '@/components/auth/RegisterDepartmentPicker.vue'
import { useTimedPasswordReveal } from '@/composables/useTimedPasswordReveal'
import type { PublicDepartmentSearchResult } from '@/api/publicDepartments'
import { filterOrganisationsForUserPickers } from '@/utils/organisationUserPicker'
import { setLocale, SUPPORTED_LOCALES } from '@/i18n'
import { consumeDemoLogin } from '@/utils/demoLogins'
import { parseInternalRedirectPath } from '@/utils/appHomeRedirect'
import { externalLoginProviders, type ExternalLoginProviderKey } from '@/config/externalLoginProviders'
import LastUsedLoginMethodCard from '@/components/auth/LastUsedLoginMethodCard.vue'
import {
  clearLastLoginMethod,
  commitPendingLoginMethod,
  discardPendingLoginMethod,
  isLastLoginMethodAvailable,
  readLastLoginMethod,
  recordLoginSuccess,
  stagePendingLoginMethod,
  type LastLoginMethodEntry,
  type LastLoginMethodKey,
} from '@/utils/lastLoginMethodPreference'

/** Site-Key nur wenn nicht bewusst per VITE_TURNSTILE_SKIP übersprungen (lokal testen) */
const turnstileSiteKey = computed(() => {
  const skip =
    import.meta.env.VITE_TURNSTILE_SKIP === 'true' || import.meta.env.VITE_TURNSTILE_SKIP === '1'
  if (skip) {
    return ''
  }
  return (import.meta.env.VITE_TURNSTILE_SITE_KEY || '').trim()
})

const router = useRouter()
const route = useRoute()
const securityAlertLogin = computed(() => route.query.security_alert === '1')
const authStore = useAuthStore()
const { t } = useI18n()

type AuthMode = 'login' | 'register' | 'forgot'

const AUTH_MODE_PATHS = {
  login: '/login',
  register: '/register',
  forgot: '/forgot-password',
  reset: '/reset-password',
} as const
const AUTH_PATHS: string[] = Object.values(AUTH_MODE_PATHS)

function modeFromRoutePath(path: string): AuthMode {
  if (path === AUTH_MODE_PATHS.register) return 'register'
  if (path === AUTH_MODE_PATHS.forgot || path === AUTH_MODE_PATHS.reset) return 'forgot'
  return 'login'
}

const mode = ref<AuthMode>(modeFromRoutePath(route.path))
const claimingExistingAccount = ref(false)
const email = ref('')
const password = ref('')
const {
  visible: loginPasswordVisible,
  toggle: toggleLoginPassword,
  hide: hideLoginPassword,
} = useTimedPasswordReveal()
const {
  visible: registerPasswordVisible,
  toggle: toggleRegisterPassword,
  hide: hideRegisterPassword,
} = useTimedPasswordReveal()
const {
  visible: registerPasswordConfirmVisible,
  toggle: toggleRegisterPasswordConfirm,
  hide: hideRegisterPasswordConfirm,
} = useTimedPasswordReveal()

const firstName = ref('')
const lastName = ref('')
const nickname = ref('')
const registerEmail = ref('')
const registerPassword = ref('')
const registerPasswordConfirm = ref('')
const language = ref('de')
const acceptTerms = ref(false)
const requestedOrganisationId = ref('')
const registerSelectedDepartment = ref<PublicDepartmentSearchResult | null>(null)
const registerManualDepartment = ref<RegisterDepartmentManualRequest | null>(null)
const registerDepartmentInitialQuery = ref('')
const inviteOrganisationId = ref('')
const inviteOrganisationName = ref('')
// Honeypot gegen Bots: unsichtbar, muss leer bleiben
const website = ref('')
const organisations = ref<Organisation[]>([])
const turnstileContainerRef = ref<HTMLElement | null>(null)
const turnstileWidgetId = ref<string | null>(null)
const forgotStep = ref<'request' | 'confirm'>('request')
const openedForgotFromEmailLink = ref(false)
const forgotEmail = ref('')
const resetCode = ref('')
const resetPassword = ref('')
const resetPasswordConfirm = ref('')

const registerLoading = ref(false)
const isRedirecting = ref(false) // Verhindert Doppelklick nach erfolgreichem Login
const error = ref<string | null>(null)
const successMessage = ref<string | null>(null)
const INVITE_REDIRECT_STORAGE_KEY = 'pending_invite_redirect'
const isLoading = computed(() => authStore.loadingUser || registerLoading.value || isRedirecting.value)
const RESEND_VERIFICATION_ERROR_MARKERS = ['bestaetig', 'confirm your email', 'verify your email', 'verif']
const showResendVerification = computed(
  () =>
    mode.value === 'login' &&
    !!error.value &&
    RESEND_VERIFICATION_ERROR_MARKERS.some((m) => error.value!.toLowerCase().includes(m))
)
const inviteRedirect = computed(() => {
  const nested = parseInternalRedirectPath(route.query.redirect)
  if (nested && extractJoinCodeFromPath(nested)) {
    return nested
  }
  const join = queryParamFirst(route.query.join_code).trim()
  if (join) {
    const params = new URLSearchParams()
    params.set('join_code', join.toUpperCase())
    for (const key of ['invite_role', 'invite_email', 'invite_id', 'department_id', 'auto_join'] as const) {
      const value = queryParamFirst(route.query[key]).trim()
      if (value) params.set(key, value)
    }
    return `/pending-assignment?${params.toString()}`
  }
  return nested
})
const inviteFlowActive = computed(() => !!extractJoinCodeFromPath(inviteRedirect.value || ''))
const inviteJoinCode = computed(() => extractJoinCodeFromPath(inviteRedirect.value || ''))
const inviteEmailLabel = computed(() => {
  const fromQuery = queryParamFirst(route.query.email).trim().toLowerCase()
  const fromRedirect = extractInviteEmailFromPath(inviteRedirect.value || '')
  return fromQuery || fromRedirect
})
const inviteEmailLocked = computed(() => inviteFlowActive.value && !!inviteEmailLabel.value)
const inviteOrganisationLocked = computed(() => {
  if (mode.value !== 'register' || !inviteFlowActive.value) return false
  const orgId = inviteOrganisationId.value.trim()
  if (!orgId) return false
  return !organisations.value.some((o) => o.id === orgId)
})
const effectiveRequestedOrganisationId = computed(() => {
  const selected = requestedOrganisationId.value.trim()
  if (selected) return selected
  if (mode.value === 'register' && inviteFlowActive.value) {
    return inviteOrganisationId.value.trim()
  }
  return ''
})
const cardTitle = computed(() => {
  if (mode.value === 'register') return t('login.titleRegister')
  if (mode.value === 'forgot') return t('login.titleForgot')
  return t('login.titleLogin')
})
const cardSubtitle = computed(() => {
  if (mode.value === 'register') {
    if (inviteFlowActive.value) {
      return t('login.subtitleRegisterInvite')
    }
    return t('login.subtitleRegister')
  }
  if (mode.value === 'forgot') {
    return forgotStep.value === 'confirm'
      ? t('login.subtitleForgotConfirm')
      : t('login.subtitleForgotRequest')
  }
  if (claimingExistingAccount.value && inviteEmailLabel.value) {
    return t('login.subtitleLoginInviteClaim', { email: inviteEmailLabel.value })
  }
  return t('login.subtitleLogin')
})

const registerLanguageCodes = computed(() => {
  const orgId = effectiveRequestedOrganisationId.value
  if (!orgId) return [...SUPPORTED_LOCALES]
  const org = organisations.value.find((o) => o.id === orgId)
  const allowed = Array.isArray(org?.allowed_languages)
    ? org.allowed_languages
        .map((lang) => String(lang).toLowerCase().trim())
        .filter((lang): lang is (typeof SUPPORTED_LOCALES)[number] =>
          SUPPORTED_LOCALES.includes(lang as (typeof SUPPORTED_LOCALES)[number])
        )
    : []
  return allowed.length > 0 ? allowed : [...SUPPORTED_LOCALES]
})
const registerLanguageOptions = computed(() =>
  registerLanguageCodes.value.map((code) => ({
    code,
    label: t(`languageNames.${code}`)
  }))
)
const languageSelectItems = computed(() =>
  registerLanguageOptions.value.map((item) => ({
    title: item.label,
    value: item.code,
  }))
)
const organisationSelectItems = computed(() =>
  organisations.value.map((org) => ({
    title: org.name,
    value: org.id,
  }))
)
const isRegisterLanguageRestricted = computed(() => registerLanguageCodes.value.length < SUPPORTED_LOCALES.length)

const resetPasswordConfirmError = computed(() => {
  if (mode.value !== 'forgot' || forgotStep.value !== 'confirm') return undefined
  if (!resetPasswordConfirm.value) return undefined
  if (resetPassword.value === resetPasswordConfirm.value) return undefined
  return t('login.validationPasswordMismatch')
})

function extractJoinCodeFromPath(path: string): string | null {
  if (!path.startsWith('/')) return null
  try {
    const url = new URL(path, window.location.origin)
    if (url.pathname !== '/pending-assignment') return null
    const code = (url.searchParams.get('join_code') || '').trim()
    return code.length > 0 ? code.toUpperCase() : null
  } catch {
    return null
  }
}

function extractInviteEmailFromPath(path: string): string {
  if (!path.startsWith('/')) return ''
  try {
    const url = new URL(path, window.location.origin)
    return (url.searchParams.get('invite_email') || '').trim().toLowerCase()
  } catch {
    return ''
  }
}

function getStoredInviteRedirect(): string | null {
  const stored = localStorage.getItem(INVITE_REDIRECT_STORAGE_KEY)
  if (!stored) return null
  return parseInternalRedirectPath(stored)
}

function rememberInviteRedirect(redirectPath: string | null) {
  const joinCode = redirectPath ? extractJoinCodeFromPath(redirectPath) : null
  if (redirectPath && joinCode) {
    localStorage.setItem(INVITE_REDIRECT_STORAGE_KEY, redirectPath)
    return
  }
  localStorage.removeItem(INVITE_REDIRECT_STORAGE_KEY)
}

watch(
  inviteRedirect,
  (value) => {
    rememberInviteRedirect(value)
  },
  { immediate: true }
)

function queryParamFirst(v: unknown): string {
  if (typeof v === 'string') return v
  if (Array.isArray(v) && typeof v[0] === 'string') return v[0]
  return ''
}

function applyRegisterPrefillFromQuery() {
  const reg = queryParamFirst(route.query.register)
  const wantsRegister = reg === '1' || reg.toLowerCase() === 'true' || route.path === AUTH_MODE_PATHS.register
  const orgId = queryParamFirst(route.query.org_id).trim()
  const orgName = queryParamFirst(route.query.org_name).trim()
  const deptName = queryParamFirst(route.query.dept_name).trim()
  const emailParam = queryParamFirst(route.query.email).trim().toLowerCase()
  const inviteEmail = extractInviteEmailFromPath(inviteRedirect.value || '')
  const prefillEmail = emailParam || inviteEmail

  if (inviteFlowActive.value || wantsRegister) {
    mode.value = 'register'
  }

  if (prefillEmail) {
    registerEmail.value = prefillEmail
    email.value = prefillEmail
  }

  if (!wantsRegister && !orgId && !deptName && !inviteFlowActive.value) {
    return
  }

  const applyFields = () => {
    if (!wantsRegister && !inviteFlowActive.value) return
    inviteOrganisationId.value = orgId
    inviteOrganisationName.value = orgName
    if (orgId && organisations.value.some((o) => o.id === orgId)) {
      requestedOrganisationId.value = orgId
    }
    if (deptName) {
      registerDepartmentInitialQuery.value = deptName
    }
  }

  if (organisations.value.length > 0) {
    applyFields()
    return
  }
  loadOrganisationsForRegister().then(() => applyFields())
}

function stripForgotQueryFromRoute() {
  if (!route.query.forgot && !route.query.email) return
  const nextQuery = { ...route.query }
  delete nextQuery.forgot
  delete nextQuery.email
  router.replace({ path: route.path, query: nextQuery })
}

function pathForMode(m: AuthMode): string {
  if (m === 'register') return AUTH_MODE_PATHS.register
  if (m === 'forgot') {
    return forgotStep.value === 'confirm' ? AUTH_MODE_PATHS.reset : AUTH_MODE_PATHS.forgot
  }
  return AUTH_MODE_PATHS.login
}

/** Keeps the address bar on the global auth URL that matches the visible form. */
function syncRouteToMode() {
  const target = pathForMode(mode.value)
  if (route.path === target || !AUTH_PATHS.includes(route.path)) return
  const query = { ...route.query }
  delete query.register
  delete query.forgot
  void router.push({ path: target, query, hash: route.hash })
}

watch([mode, forgotStep], syncRouteToMode)

watch(
  () => route.path,
  (path) => {
    if (!AUTH_PATHS.includes(path)) return
    if (path === AUTH_MODE_PATHS.reset) forgotStep.value = 'confirm'
    const next = modeFromRoutePath(path)
    if (next !== mode.value) mode.value = next
  }
)

function applyForgotPrefillFromQuery() {
  const forgot = queryParamFirst(route.query.forgot)
  const wantsForgot = forgot === '1' || forgot.toLowerCase() === 'true' || route.path === AUTH_MODE_PATHS.reset
  const emailParam = queryParamFirst(route.query.email).trim().toLowerCase()
  if (!wantsForgot) return

  mode.value = 'forgot'
  forgotStep.value = 'confirm'
  openedForgotFromEmailLink.value = true
  if (emailParam) {
    forgotEmail.value = emailParam
  }
  clearMessages()
  stripForgotQueryFromRoute()
}

function applyDemoLoginPrefill() {
  const demo = consumeDemoLogin()
  if (!demo) return
  mode.value = 'login'
  email.value = demo.email
  password.value = demo.password
  clearMessages()
}

onMounted(() => {
  void loadMiDataStatus()
  refreshLastLoginSnapshot()
  applyRegisterPrefillFromQuery()
  applyForgotPrefillFromQuery()
  applyDemoLoginPrefill()
  void completeExternalOAuthReturn()
  window.addEventListener('emc-demo-login', applyDemoLoginPrefill)
})

watch(
  () => ({
    register: route.query.register,
    org_id: route.query.org_id,
    org_name: route.query.org_name,
    dept_name: route.query.dept_name,
    email: route.query.email,
    redirect: route.query.redirect,
  }),
  () => applyRegisterPrefillFromQuery(),
  { deep: true }
)

watch(
  () => ({
    forgot: route.query.forgot,
    email: route.query.email,
  }),
  () => applyForgotPrefillFromQuery(),
  { deep: true }
)

watch(
  () => authStore.error,
  (err) => {
    if (mode.value === 'login') {
      error.value = err
    }
  }
)

function clearMessages() {
  error.value = null
  successMessage.value = null
  authStore.clearError()
}

function onSocialLogin() {
  const redirect =
    inviteRedirect.value || parseInternalRedirectPath(route.query.redirect) || getStoredInviteRedirect()
  isRedirecting.value = true
  window.location.assign(googleAuthStartUrl(redirect))
}

/** MiData nur anbieten, wenn der Server konfiguriert ist; bei unbekanntem Status (Netzwerkfehler) bleibt der Knopf aktiv. */
const midataConfigured = ref<boolean | null>(null)
const googleConfigured = ref<boolean | null>(null)
const loginProviders = computed(() =>
  externalLoginProviders.map((provider) => {
    const unavailable = provider.key === 'midata' && provider.enabled && midataConfigured.value === false
    return { ...provider, enabled: provider.enabled && !unavailable, unavailable }
  })
)

function providerTitle(provider: { label: string; organisation: string; enabled: boolean; unavailable: boolean }): string {
  if (provider.enabled) return `${provider.label} · ${provider.organisation}`
  return provider.unavailable ? t('login.providerUnavailable') : t('login.socialSoon', { provider: provider.label })
}

async function loadMiDataStatus() {
  const [midata, google] = await Promise.allSettled([getMiDataLoginStatus(), getGoogleLoginStatus()])
  midataConfigured.value = midata.status === 'fulfilled' ? midata.value : null
  googleConfigured.value = google.status === 'fulfilled' ? google.value : null
}

function onExternalProviderLogin(provider: ExternalLoginProviderKey) {
  if (provider !== 'midata') return

  const redirect =
    inviteRedirect.value || parseInternalRedirectPath(route.query.redirect) || getStoredInviteRedirect()
  isRedirecting.value = true
  window.location.assign(midataAuthStartUrl(redirect))
}

function oauthErrorMessage(reason: string, provider: string): string {
  const prefix = provider === 'midata' ? 'login.midataOauth' : 'login.oauth'
  const keys: Record<string, string> = {
    not_configured: `${prefix}NotConfigured`,
    denied: `${prefix}Denied`,
    invalid_state: `${prefix}InvalidState`,
    no_email: `${prefix}NoEmail`,
    unverified_email: `${prefix}UnverifiedEmail`,
    email_conflict: `${prefix}EmailConflict`,
    link_conflict: `${prefix}LinkConflict`,
    inactive: `${prefix}Inactive`,
    session_expired: `${prefix}SessionExpired`,
    session_mismatch: `${prefix}SessionMismatch`,
    additional_account: 'login.midataOauthAdditionalAccount',
    failed: `${prefix}Failed`,
  }
  return t(keys[reason] || `${prefix}Failed`)
}

async function completeExternalOAuthReturn() {
  const oauth = typeof route.query.oauth === 'string' ? route.query.oauth : ''
  if (!oauth) return
  const provider = typeof route.query.provider === 'string' ? route.query.provider : 'google'
  if (oauth === 'error') {
    discardPendingLoginMethod()
    const reason = typeof route.query.reason === 'string' ? route.query.reason : 'failed'
    error.value = oauthErrorMessage(reason, provider)
    return
  }
  if (oauth === 'mfa') {
    // Challenge steht im URL-Fragment (nicht in Logs/Referer); sofort aus der Adresszeile entfernen.
    const hashParams = new URLSearchParams(window.location.hash.replace(/^#/, ''))
    const challenge = hashParams.get('challenge') || ''
    const trustDays = Number.parseInt(hashParams.get('trust_days') || '', 10)
    window.history.replaceState(null, '', window.location.pathname + window.location.search)
    if (challenge) {
      pendingLoginMethodForMfa.value = provider === 'midata' ? 'midata' : 'google'
      authStore.beginMfa(challenge, trustDays === 30 || trustDays === 90 ? trustDays : 90)
    } else {
      discardPendingLoginMethod()
      error.value = t('login.mfa.failed')
    }
    return
  }
  if (oauth !== 'ok') return
  isRedirecting.value = true
  const ok = await authStore.loadUserSessionFromCookie(true)
  if (!ok) {
    discardPendingLoginMethod()
    isRedirecting.value = false
    error.value = t('login.oauthFailed')
    return
  }
  rememberLastLoginAfterAuth(pendingLoginMethodForMfa.value || (provider === 'midata' ? 'midata' : 'google'))
  setLocale(authStore.profile?.language || 'de')
  await redirectAfterSuccessfulLogin()
}

async function redirectAfterSuccessfulLogin() {
  const routeRedirect = parseInternalRedirectPath(route.query.redirect) || parseInternalRedirectPath(route.query.next)
  const storedInviteRedirect = getStoredInviteRedirect()
  const redirectTarget = inviteRedirect.value || routeRedirect || storedInviteRedirect
  if (redirectTarget) {
    localStorage.removeItem(INVITE_REDIRECT_STORAGE_KEY)
    await router.replace(redirectTarget)
    return
  }

  if (authStore.userRoles.includes('ROLE_SUPERADMIN')) {
    await router.replace('/dashboard')
    return
  }

  if (authStore.activeDepartmentId) {
    await router.replace(`/${authStore.activeDepartmentId}`)
    return
  }

  await router.replace('/pending-assignment')
}

function resetRegisterForm() {
  firstName.value = ''
  lastName.value = ''
  nickname.value = ''
  registerEmail.value = ''
  registerPassword.value = ''
  registerPasswordConfirm.value = ''
  language.value = 'de'
  acceptTerms.value = false
  requestedOrganisationId.value = ''
  registerSelectedDepartment.value = null
  registerManualDepartment.value = null
  registerDepartmentInitialQuery.value = ''
  inviteOrganisationId.value = ''
  inviteOrganisationName.value = ''
  website.value = ''
}

function onRegisterOrganisationFromDepartment(orgId: string) {
  requestedOrganisationId.value = orgId
}

async function loadOrganisationsForRegister() {
  try {
    organisations.value = filterOrganisationsForUserPickers(await getOrganisations())
  } catch (e) {
    console.error(e)
    organisations.value = []
  }
}

const TURNSTILE_SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js'

function loadTurnstileScript(): Promise<void> {
  if (window.turnstile) {
    return Promise.resolve()
  }
  return new Promise((resolve, reject) => {
    const existing = document.querySelector(`script[src="${TURNSTILE_SCRIPT_SRC}"]`)
    if (existing) {
      existing.addEventListener('load', () => resolve(), { once: true })
      existing.addEventListener('error', () => reject(new Error('Turnstile')), { once: true })
      return
    }
    const s = document.createElement('script')
    s.src = TURNSTILE_SCRIPT_SRC
    s.async = true
    s.defer = true
    s.onload = () => resolve()
    s.onerror = () => reject(new Error('Turnstile script failed'))
    document.head.appendChild(s)
  })
}

function cleanupTurnstile(): void {
  if (turnstileWidgetId.value && window.turnstile?.remove) {
    try {
      window.turnstile.remove(turnstileWidgetId.value)
    } catch {
      // ignore
    }
  }
  turnstileWidgetId.value = null
  if (turnstileContainerRef.value) {
    turnstileContainerRef.value.innerHTML = ''
  }
}

function resetTurnstileWidget(): void {
  if (turnstileWidgetId.value && window.turnstile?.reset) {
    window.turnstile.reset(turnstileWidgetId.value)
  }
}

async function initTurnstile(): Promise<void> {
  if (!turnstileSiteKey.value) {
    return
  }
  await nextTick()
  if (!turnstileContainerRef.value) {
    return
  }
  cleanupTurnstile()
  try {
    await loadTurnstileScript()
  } catch (e) {
    console.error(e)
    return
  }
  await nextTick()
  if (!turnstileContainerRef.value || !window.turnstile) {
    return
  }
  turnstileWidgetId.value = window.turnstile.render(turnstileContainerRef.value, {
    sitekey: turnstileSiteKey.value,
    theme: 'light'
  })
}

watch(mode, async (m, prev) => {
  if (prev === 'register' && m !== 'register') {
    cleanupTurnstile()
  }
  if (m === 'register' && turnstileSiteKey.value) {
    await initTurnstile()
  }
})

onUnmounted(() => {
  window.removeEventListener('emc-demo-login', applyDemoLoginPrefill)
  cleanupTurnstile()
})

function resetForgotForm() {
  forgotStep.value = 'request'
  openedForgotFromEmailLink.value = false
  forgotEmail.value = ''
  resetCode.value = ''
  resetPassword.value = ''
  resetPasswordConfirm.value = ''
}

function hideRevealedPasswords() {
  hideLoginPassword()
  hideRegisterPassword()
  hideRegisterPasswordConfirm()
}

function useExistingAccountForInvite() {
  claimingExistingAccount.value = true
  email.value = ''
  password.value = ''
  setMode('login')
}

function setMode(nextMode: 'login' | 'register' | 'forgot') {
  if (nextMode === 'register') {
    claimingExistingAccount.value = false
  }
  const previousMode = mode.value
  mode.value = nextMode
  hideRevealedPasswords()
  if (previousMode === 'forgot' && nextMode !== 'forgot') {
    resetForgotForm()
  }
  if (nextMode === 'register') {
    language.value = 'de'
    loadOrganisationsForRegister().then(() => {
      applyRegisterPrefillFromQuery()
    })
  }
  clearMessages()
}

const mfaMethod = ref<'totp' | 'recovery_code'>('totp')
const mfaCode = ref('')
const mfaTrustDevice = ref(false)

// Login ohne Passwort: Optionen vorab laden, damit der Passkey-Aufruf direkt aus dem Klick kommt (Safari).
const passkeyLoginOptions = ref<Record<string, unknown> | null>(null)
const passkeysAvailable = passkeysSupported()

async function loadPasskeyLoginOptions() {
  passkeyLoginOptions.value = null
  if (!passkeysSupported()) return
  try {
    passkeyLoginOptions.value = await fetchPasskeyLoginOptions()
  } catch {
    passkeyLoginOptions.value = null
  }
}
void loadPasskeyLoginOptions()

const lastLoginSnapshot = ref(0)
const pendingLoginMethodForMfa = ref<LastLoginMethodKey | null>(null)

const lastLoginAvailability = computed(() => ({
  googleConfigured: googleConfigured.value,
  midataConfigured: midataConfigured.value,
  passkeysAvailable,
  passkeyLoginReady: passkeyLoginOptions.value !== null,
  providerEnabled: (key: ExternalLoginProviderKey) =>
    loginProviders.value.find((p) => p.key === key)?.enabled ?? false,
}))

const lastUsedLoginEntry = computed((): LastLoginMethodEntry | null => {
  void lastLoginSnapshot.value
  const entry = readLastLoginMethod()
  if (!entry) return null
  return isLastLoginMethodAvailable(entry.method, lastLoginAvailability.value) ? entry : null
})

function refreshLastLoginSnapshot() {
  lastLoginSnapshot.value += 1
}

function profileEmailForLastLogin(): string {
  return authStore.profile?.email || email.value.trim() || registerEmail.value.trim()
}

function rememberLastLoginAfterAuth(method: LastLoginMethodKey) {
  if (commitPendingLoginMethod(profileEmailForLastLogin())) {
    refreshLastLoginSnapshot()
    pendingLoginMethodForMfa.value = null
    return
  }
  recordLoginSuccess(method, profileEmailForLastLogin())
  refreshLastLoginSnapshot()
  pendingLoginMethodForMfa.value = null
}

function onLastUsedLoginForget() {
  clearLastLoginMethod()
  refreshLastLoginSnapshot()
}

function onLastUsedLoginUse() {
  const entry = lastUsedLoginEntry.value
  if (!entry || isLoading.value) return
  if (entry.method === 'password') {
    void nextTick(() => document.getElementById('email')?.focus())
    return
  }
  if (entry.method === 'google') {
    onSocialLogin()
    return
  }
  if (entry.method === 'midata') {
    onExternalProviderLogin('midata')
    return
  }
  if (entry.method === 'passkey') {
    void handlePasskeyLogin()
  }
}

async function handlePasskeyLogin() {
  const options = passkeyLoginOptions.value
  if (!options) return
  clearMessages()
  let credential: Record<string, unknown>
  try {
    credential = await getPasskeyAssertion(options)
  } catch {
    error.value = t('login.mfa.passkeyFailed')
    void loadPasskeyLoginOptions()
    return
  }
  const ok = await authStore.loginWithPasskey(credential)
  if (!ok) {
    error.value = authStore.error || t('login.passkeyLoginFailed')
    void loadPasskeyLoginOptions()
    return
  }
  rememberLastLoginAfterAuth('passkey')
  setLocale(authStore.profile?.language || 'de')
  isRedirecting.value = true
  await redirectAfterSuccessfulLogin()
}

const mfaPasskeyOptions = ref<Record<string, unknown> | null>(null)

// Passkey-Optionen zur offenen Challenge laden (nur wenn der Browser Passkeys kann und das Konto einen hat).
watch(
  () => authStore.pendingMfa?.challenge,
  async (challenge) => {
    mfaPasskeyOptions.value = null
    if (!challenge || !passkeysSupported()) return
    try {
      mfaPasskeyOptions.value = await fetchMfaPasskeyOptions(challenge)
    } catch {
      mfaPasskeyOptions.value = null
    }
  },
  { immediate: true },
)

async function handleMfaPasskey() {
  if (!mfaPasskeyOptions.value) return
  clearMessages()
  let credential: Record<string, unknown>
  try {
    credential = await getPasskeyAssertion(mfaPasskeyOptions.value)
  } catch {
    error.value = t('login.mfa.passkeyFailed')
    return
  }
  const ok = await authStore.completeMfa('passkey', credential, mfaTrustDevice.value)
  if (!ok) {
    error.value = authStore.error || t('login.mfa.failed')
    return
  }
  rememberLastLoginAfterAuth(pendingLoginMethodForMfa.value || 'password')
  setLocale(authStore.profile?.language || 'de')
  isRedirecting.value = true
  await redirectAfterSuccessfulLogin()
}

function toggleMfaMethod() {
  mfaMethod.value = mfaMethod.value === 'totp' ? 'recovery_code' : 'totp'
  mfaCode.value = ''
  clearMessages()
}

function cancelMfa() {
  authStore.cancelMfa()
  discardPendingLoginMethod()
  pendingLoginMethodForMfa.value = null
  mfaMethod.value = 'totp'
  mfaCode.value = ''
  mfaTrustDevice.value = false
  clearMessages()
}

async function handleMfaSubmit() {
  clearMessages()
  const ok = await authStore.completeMfa(mfaMethod.value, mfaCode.value, mfaTrustDevice.value)
  mfaCode.value = ''
  if (!ok) {
    error.value = authStore.error || t('login.mfa.failed')
    return
  }
  rememberLastLoginAfterAuth(pendingLoginMethodForMfa.value || 'password')
  setLocale(authStore.profile?.language || 'de')
  isRedirecting.value = true
  await redirectAfterSuccessfulLogin()
}

async function handleSubmit() {
  clearMessages()

  if (!email.value || !password.value) {
    error.value = t('login.validationEmailPassword')
    return
  }

  const success = await authStore.login(email.value.trim(), password.value)
  if (!success) {
    if (authStore.pendingMfa) {
      pendingLoginMethodForMfa.value = 'password'
    }
    return
  }
  rememberLastLoginAfterAuth('password')
  setLocale(authStore.profile?.language || 'de')

  isRedirecting.value = true
  await redirectAfterSuccessfulLogin()
}

async function handleRegister() {
  clearMessages()

  if (!firstName.value.trim() || !lastName.value.trim()) {
    error.value = t('login.validationNameRequired')
    return
  }

  if (!inviteFlowActive.value) {
    if (!effectiveRequestedOrganisationId.value) {
      error.value = t('login.validationOrganisationRequired')
      return
    }
    if (!registerSelectedDepartment.value && !registerManualDepartment.value) {
      error.value = t('login.validationDepartmentRequired')
      return
    }
  }

  if (!registerEmail.value.trim() || !registerPassword.value) {
    error.value = t('login.validationEmailPassword')
    return
  }

  if (registerPassword.value.length < 8) {
    error.value = t('login.validationPasswordMin')
    return
  }

  if (registerPassword.value !== registerPasswordConfirm.value) {
    error.value = t('login.validationPasswordMismatch')
    return
  }

  if (!acceptTerms.value) {
    error.value = t('login.validationAcceptTerms')
    return
  }

  let turnstileToken: string | undefined
  if (turnstileSiteKey.value) {
    const wid = turnstileWidgetId.value
    const captchaToken = wid && window.turnstile ? window.turnstile.getResponse(wid) : undefined
    if (!captchaToken) {
      error.value = t('login.validationCaptcha')
      return
    }
    turnstileToken = captchaToken
  }

  try {
    registerLoading.value = true
    const response = await apiRegister({
      firstName: firstName.value.trim(),
      lastName: lastName.value.trim(),
      nickname: nickname.value.trim() || undefined,
      email: registerEmail.value.trim(),
      password: registerPassword.value,
      language: language.value,
      acceptTerms: acceptTerms.value,
      requestedOrganisationId: effectiveRequestedOrganisationId.value,
      requestedDepartmentName: (
        registerSelectedDepartment.value?.name || registerManualDepartment.value?.departmentName || ''
      ).trim(),
      requestedDepartmentId: registerSelectedDepartment.value?.id,
      requestedParentDepartmentId: registerManualDepartment.value?.parentDepartmentId || undefined,
      requestedParentDepartmentName: registerManualDepartment.value?.parentDepartmentName || undefined,
      website: website.value,
      turnstileToken,
      inviteJoinCode: inviteJoinCode.value || undefined,
    })

    if (response.invite_ready && inviteFlowActive.value) {
      const success = await authStore.login(registerEmail.value.trim(), registerPassword.value)
      if (success) {
        rememberLastLoginAfterAuth('password')
        isRedirecting.value = true
        await redirectAfterSuccessfulLogin()
        return
      }
    }

    successMessage.value = response.message || t('login.registerSuccessFallback')
    mode.value = 'login'
    email.value = registerEmail.value.trim()
    password.value = ''
    resetRegisterForm()
  } catch (err: any) {
    if (err?.response?.status === 409 && inviteFlowActive.value) {
      claimingExistingAccount.value = false
      mode.value = 'login'
      email.value = registerEmail.value.trim()
      error.value = t('login.inviteEmailAlreadyRegistered')
      return
    }
    error.value = err?.response?.data?.error || t('login.registerFailedFallback')
    resetTurnstileWidget()
  } finally {
    registerLoading.value = false
  }
}

async function handleResendVerification() {
  if (!email.value.trim()) {
    error.value = t('login.validationEmailRequiredForResend')
    return
  }
  try {
    const result = await resendVerification(email.value.trim())
    successMessage.value = result.message || t('login.resendSuccessFallback')
    error.value = null
  } catch (err: any) {
    error.value = err?.response?.data?.error || t('login.resendFailedFallback')
  }
}

async function handleForgotRequest() {
  clearMessages()

  const normalizedEmail = forgotEmail.value.trim().toLowerCase()
  if (!normalizedEmail) {
    error.value = t('login.validationEmailRequired')
    return
  }

  try {
    registerLoading.value = true
    const result = await requestPasswordReset(normalizedEmail)
    resetForgotForm()
    mode.value = 'login'
    email.value = normalizedEmail
    successMessage.value = result.message
    stripForgotQueryFromRoute()
  } catch (err: any) {
    error.value = err?.response?.data?.error || t('login.forgotRequestFailedFallback')
  } finally {
    registerLoading.value = false
  }
}

async function handleForgotConfirm() {
  clearMessages()

  const normalizedEmail = forgotEmail.value.trim().toLowerCase()
  const normalizedCode = resetCode.value.trim().toUpperCase()
  if (!normalizedEmail) {
    error.value = t('login.validationEmailRequired')
    return
  }
  if (!/^[0-9A-F]{6}$/.test(normalizedCode)) {
    error.value = t('login.validationHexCode')
    return
  }
  if (resetPassword.value.length < 8) {
    error.value = t('login.validationPasswordMin')
    return
  }
  if (resetPassword.value !== resetPasswordConfirm.value) {
    error.value = t('login.validationPasswordMismatch')
    return
  }

  try {
    registerLoading.value = true
    const result = await confirmPasswordReset(normalizedEmail, normalizedCode, resetPassword.value)
    successMessage.value = result.message || t('login.forgotConfirmSuccessFallback')
    email.value = normalizedEmail
    password.value = ''
    resetForgotForm()
    mode.value = 'login'
  } catch (err: any) {
    error.value = err?.response?.data?.error || t('login.forgotConfirmFailedFallback')
  } finally {
    registerLoading.value = false
  }
}

watch([email, password], () => {
  if (mode.value === 'login' && error.value) {
    error.value = null
    authStore.clearError()
  }
})

watch([firstName, lastName, nickname, registerEmail, registerPassword, registerPasswordConfirm, language, acceptTerms, requestedOrganisationId, registerSelectedDepartment, registerManualDepartment], () => {
  if (mode.value === 'register' && error.value) {
    error.value = null
  }
})

watch([forgotEmail, resetCode, resetPassword, resetPasswordConfirm], () => {
  if (mode.value === 'forgot' && error.value) {
    error.value = null
  }
})

watch(
  registerLanguageCodes,
  (codes) => {
    if (codes.length === 0) return
    if (!codes.includes(language.value as (typeof SUPPORTED_LOCALES)[number])) {
      language.value = codes[0]
    }
  },
  { immediate: true }
)

</script>

<style scoped>
.login-mfa-title {
  margin: 0 0 0.25rem;
  font-size: 1.1rem;
  font-weight: 700;
}

.login-mfa-hint {
  margin: 0 0 0.75rem;
  font-size: 0.875rem;
  opacity: 0.8;
}

.login-mfa-hint--small {
  margin: 0.25rem 0 0.75rem;
  font-size: 0.78rem;
}

.login-mfa-links {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 0.5rem;
  margin-top: 0.5rem;
}

.login-page {
  min-height: calc(100dvh - var(--emc-dev-system-bar-height, 0px));
  display: flex;
  flex-direction: column;
  align-items: center;
  background: linear-gradient(160deg, #f1f5f9 0%, #e2e8f0 100%);
  padding: 24px;
  overflow-y: auto;
  box-sizing: border-box;
}

.login-page--register {
  padding-top: 16px;
  padding-bottom: 24px;
}

.login-container {
  width: 100%;
  max-width: 560px;
  margin-top: auto;
  margin-bottom: auto;
  flex-shrink: 0;
}

.login-page--register .login-container {
  margin-top: 0;
}

.login-header {
  text-align: center;
  margin-bottom: 28px;
}

.logo {
  display: flex;
  justify-content: center;
  margin-bottom: 14px;
}

.brand-title {
  font-size: 30px;
  font-weight: 700;
  color: #0f172a;
  margin: 0 0 8px;
}

.brand-subtitle {
  color: #64748b;
  font-size: 15px;
  margin: 0;
}

.login-card {
  border-radius: 16px;
  padding: 32px;
}

.login-card.e-card {
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.28);
}

.card-header {
  text-align: center;
  margin-bottom: 24px;
}

.card-title {
  font-size: 42px;
  line-height: 1.1;
  font-weight: 500;
  color: #111827;
  margin: 0 0 8px;
}

.card-subtitle {
  color: #6b7280;
  font-size: 14px;
  margin: 0;
}

.login-form {
  margin-bottom: 6px;
}

.login-form :deep(.e-form-field) {
  margin-bottom: 14px;
}

.login-form :deep(.e-button.btn-submit) {
  margin-top: 8px;
}

.login-alert {
  font-size: 14px;
}

.link-btn {
  text-transform: none;
  letter-spacing: normal;
  font-size: inherit;
  min-width: 0;
  padding: 0 0 0 4px;
  height: auto;
  vertical-align: baseline;
}

.link-btn :deep(.v-btn__content) {
  text-decoration: underline;
}

.required-note {
  color: #b91c1c;
  font-size: 14px;
  margin: 0 0 12px;
}

.turnstile-wrap {
  margin-top: 4px;
}

.turnstile-box {
  min-height: 65px;
}

.terms-group {
  margin-top: 6px;
}

.resend-wrap {
  margin-bottom: 10px;
}

.password-field-actions {
  display: inline-flex;
  align-items: center;
  gap: 2px;
}

.forgot-inline-btn {
  margin: 0;
  padding: 0 4px;
  border: 0;
  background: transparent;
  color: #2563eb;
  cursor: pointer;
  font-size: 11px;
  font-weight: 500;
  line-height: 1.2;
  text-decoration: underline;
  text-underline-offset: 2px;
  white-space: nowrap;
}

.forgot-inline-btn:hover,
.forgot-inline-btn:focus-visible {
  color: #1d4ed8;
}

.forgot-inline-btn:focus-visible {
  outline: 2px solid var(--color-primary, #059669);
  outline-offset: 2px;
  border-radius: 4px;
}

.forgot-inline-btn:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.login-form :deep(.login-password-field.e-form-field:has(.password-reveal-toggle) .v-field__input) {
  padding-inline-end: 118px;
}

.btn-submit {
  font-size: 18px;
}

.btn-existing-account {
  margin-top: 10px;
}

.login-or-divider {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 18px 0 14px;
}

.login-or-divider__line {
  flex: 1;
  height: 1px;
  background: #d1d5db;
}

.login-or-divider__label {
  flex: none;
  color: #6b7280;
  font-size: 13px;
  line-height: 1;
}

.external-provider-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 10px;
  margin-bottom: 12px;
}

.external-provider-grid--five {
  grid-template-columns: repeat(5, minmax(0, 1fr));
}

.external-provider-card {
  display: flex;
  min-width: 0;
  height: 144px;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  padding: 10px 6px;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  background: #fff;
  color: #111827;
  cursor: pointer;
  text-align: center;
}

.external-provider-card:hover:not(:disabled),
.external-provider-card:focus-visible {
  border-color: #9ca3af;
  background: #f9fafb;
}

.external-provider-card:focus-visible {
  outline: 2px solid var(--color-primary, #059669);
  outline-offset: 2px;
}

.external-provider-card:disabled {
  cursor: not-allowed;
}

.external-provider-card--disabled {
  color: #6b7280;
  background: #f9fafb;
}

.external-provider-card--google .external-provider-card__logo {
  color: #111827;
}

.external-provider-card__logo {
  display: flex;
  width: 100%;
  height: 42px;
  align-items: center;
  justify-content: center;
  margin-bottom: 2px;
  border-radius: 6px;
  background: #fff;
}

.external-provider-card--midata .external-provider-card__logo {
  background: #fff;
}

.external-provider-card--cevidb .external-provider-card__logo {
  background: #fff;
}

.external-provider-card--cevidb .external-provider-card__logo img {
  filter: grayscale(1);
}

.external-provider-card--jubladb .external-provider-card__logo {
  background: #fff;
}

.external-provider-card__logo img {
  display: block;
  max-width: 92%;
  max-height: 38px;
  object-fit: contain;
}

.external-provider-card--jubladb .external-provider-card__logo img {
  filter: grayscale(1);
}

.external-provider-card__label {
  font-size: 14px;
  font-weight: 600;
  line-height: 1.2;
}

.external-provider-card__organisation {
  font-size: 12px;
  line-height: 1.2;
}

.external-provider-card__status {
  margin-top: 2px;
  font-size: 9px;
  line-height: 1.2;
}

.form-footer {
  text-align: center;
  margin-top: 8px;
}

.help-text {
  color: #4b5563;
  font-size: 17px;
}

@media (max-width: 640px) {
  .login-card {
    padding: 22px;
  }

  .card-title {
    font-size: 36px;
  }

  .external-provider-grid {
    gap: 6px;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .external-provider-card {
    height: 144px;
    padding-inline: 4px;
  }
}
</style>
