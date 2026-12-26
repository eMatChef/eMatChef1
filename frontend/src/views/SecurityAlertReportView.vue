<template>
  <div class="alert-page">
    <div class="alert-container">
      <ECard class="alert-card" variant="elevated">
        <div class="alert-header">
          <div class="alert-logo">
            <EmcLogoMark size="lg" />
          </div>
          <h1 class="alert-title">{{ t('securityAlert.title') }}</h1>
        </div>

        <template v-if="state === 'confirm'">
          <p class="alert-text">{{ t('securityAlert.confirmText') }}</p>
          <EButton variant="danger" :loading="busy" class="alert-action" data-testid="security-alert-confirm" @click="report">
            {{ t('securityAlert.confirm') }}
          </EButton>
        </template>

        <template v-else-if="state === 'done'">
          <v-alert type="success" variant="tonal" density="compact" class="alert-box">
            {{ t('securityAlert.done') }}
          </v-alert>
          <div class="alert-actions">
            <EButton variant="primary" :to="loginTarget" data-testid="security-alert-login">{{ t('securityAlert.login') }}</EButton>
            <EButton variant="secondary" to="/forgot-password">{{ t('securityAlert.forgotPassword') }}</EButton>
          </div>
        </template>

        <template v-else>
          <v-alert type="error" variant="tonal" density="compact" class="alert-box">
            {{ t('securityAlert.invalid') }}
          </v-alert>
          <div class="alert-actions">
            <EButton variant="primary" :to="loginTarget">{{ t('securityAlert.login') }}</EButton>
            <EButton variant="secondary" to="/forgot-password">{{ t('securityAlert.forgotPassword') }}</EButton>
          </div>
        </template>
      </ECard>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { reportSecurityAlert } from '@/api/auth'
import { useAuthStore } from '@/stores/auth'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import { EButton, ECard } from '@/components/form/base'

defineOptions({ name: 'SecurityAlertReportView' })

const route = useRoute()
const { t } = useI18n()
const authStore = useAuthStore()

const token = String(route.query.token || '')
// Bestätigung per Klick: Mail-Scanner, die Links vorab öffnen, lösen so nichts aus.
const state = ref<'confirm' | 'done' | 'invalid'>(token ? 'confirm' : 'invalid')
const busy = ref(false)
// Nach der Anmeldung direkt zu Profil → Anmeldung (Passwort ändern).
const loginTarget = { path: '/login', query: { redirect: '/profile/login', security_alert: '1' } }

async function report() {
  busy.value = true
  try {
    await reportSecurityAlert(token)
    // Die Sitzung in diesem Browser ist serverseitig beendet; lokale Anmeldedaten ebenfalls verwerfen.
    if (authStore.isLoggedIn) await authStore.logout()
    state.value = 'done'
  } catch {
    state.value = 'invalid'
  } finally {
    busy.value = false
  }
}
</script>

<style scoped>
.alert-page {
  min-height: calc(100dvh - 36px);
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(160deg, #f1f5f9 0%, #e2e8f0 100%);
  padding: 24px;
}

.alert-container {
  width: 100%;
  max-width: 560px;
}

.alert-card {
  border-radius: 16px;
  padding: 32px;
  text-align: center;
}

.alert-card.e-card {
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.28);
}

.alert-header {
  margin-bottom: 20px;
}

.alert-logo {
  display: flex;
  justify-content: center;
  margin-bottom: 14px;
}

.alert-title {
  font-size: 26px;
  line-height: 1.2;
  font-weight: 600;
  color: #111827;
  margin: 0;
}

.alert-text {
  margin: 0 0 20px 0;
  font-size: 15px;
  line-height: 1.55;
  color: #334155;
  text-align: left;
}

.alert-box {
  text-align: left;
  font-size: 14px;
}

.alert-actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
  margin-top: 20px;
}

@media (max-width: 640px) {
  .alert-card {
    padding: 22px;
  }
}
</style>
