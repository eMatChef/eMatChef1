<template>
  <div v-if="gate.blocked" class="totp-gate" role="dialog" aria-modal="true" :aria-label="t('layout.totpGateTitle')">
    <div class="totp-gate__card">
      <h2 class="totp-gate__title">{{ t('layout.totpGateTitle') }}</h2>
      <ProfileSecurityTotpSection :open="true" class="!mt-0 !border-t-0 !pt-0" @codes-saved="unlock" />
      <div class="totp-gate__footer">
        <EButton variant="text" size="small" @click="logout">{{ t('layout.userMenu.logout') }}</EButton>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { EButton } from '@/components/form/base'
import ProfileSecurityTotpSection from '@/components/layout/ProfileSecurityTotpSection.vue'
import { useAuthStore } from '@/stores/auth'
import { useTotpGateStore } from '@/stores/totpGate'
import { getPostLogoutPath } from '@/utils/appLoginUrl'

const { t } = useI18n()
const authStore = useAuthStore()
const gate = useTotpGateStore()
const router = useRouter()

watch(
  () => [authStore.isLoggedIn, authStore.profileId, authStore.userRoles.join(',')] as const,
  () => void gate.refresh(),
  { immediate: true },
)

// Erst nach dem Bestätigen der Recovery Codes freigeben; Neuladen holt die vorher gesperrten Daten der Seite.
async function unlock() {
  await gate.refresh()
  if (!gate.blocked) window.location.reload()
}

async function logout() {
  await authStore.logout()
  gate.blocked = false
  void router.replace(getPostLogoutPath())
}
</script>

<style scoped>
.totp-gate {
  position: fixed;
  inset: 0;
  z-index: 2400;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  overflow-y: auto;
  padding: 2rem 1rem;
  background: rgb(15 23 42 / 0.55);
  backdrop-filter: grayscale(1) blur(2px);
}

.totp-gate__card {
  width: 100%;
  max-width: 32rem;
  border-radius: 0.75rem;
  background: #fff;
  padding: 1.25rem;
  box-shadow: 0 10px 30px rgb(0 0 0 / 0.25);
}

.totp-gate__title {
  margin-bottom: 0.5rem;
  font-size: 1.05rem;
  font-weight: 700;
  color: #0f172a;
}

.totp-gate__footer {
  margin-top: 1rem;
  display: flex;
  justify-content: flex-end;
}
</style>
