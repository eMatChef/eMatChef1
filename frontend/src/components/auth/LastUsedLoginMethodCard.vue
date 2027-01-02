<template>
  <div v-if="visible" class="last-login" data-testid="last-used-login">
    <button
      type="button"
      class="last-login__main"
      :disabled="disabled"
      :aria-label="ariaLabel"
      @click="emit('use')"
    >
      <span class="last-login__logo" :class="`last-login__logo--${entry.method}`">
        <img v-if="logoSrc" :src="logoSrc" alt="" loading="lazy">
        <v-icon v-else-if="logoIcon" :icon="logoIcon" size="28" />
        <v-icon v-else icon="mdi-email-outline" size="28" />
      </span>
      <span class="last-login__text">
        <span class="last-login__method">{{ methodLabel }}</span>
        <span class="last-login__email">{{ entry.maskedEmail }}</span>
        <span class="last-login__badge">{{ t('login.lastUsed.badge') }}</span>
      </span>
    </button>
    <EButton variant="text" size="small" type="button" class="last-login__forget" :disabled="disabled" @click="emit('forget')">
      {{ t('login.lastUsed.forgetOnDevice') }}
    </EButton>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { externalLoginProviders } from '@/config/externalLoginProviders'
import { EButton } from '@/components/form/base'
import type { LastLoginMethodEntry } from '@/utils/lastLoginMethodPreference'

const props = defineProps<{
  entry: LastLoginMethodEntry
  disabled?: boolean
}>()

const emit = defineEmits<{
  use: []
  forget: []
}>()

const { t } = useI18n()

const visible = computed(() => !!props.entry?.maskedEmail)

const providerMeta = computed(() =>
  externalLoginProviders.find((p) => p.key === props.entry.method),
)

const methodLabel = computed(() => {
  const key = props.entry.method
  if (key === 'password') return t('login.lastUsed.methodPassword')
  if (key === 'google') return 'Google'
  if (key === 'passkey') return 'Passkey'
  if (providerMeta.value) return providerMeta.value.label
  return key
})

const logoSrc = computed(() => {
  if (props.entry.method === 'google' || props.entry.method === 'passkey' || props.entry.method === 'password') {
    return null
  }
  return providerMeta.value?.icon ?? null
})

const logoIcon = computed(() => {
  if (props.entry.method === 'google') return 'mdi-google'
  if (props.entry.method === 'passkey') return 'mdi-fingerprint'
  if (props.entry.method === 'password') return 'mdi-email-lock-outline'
  return null
})

const ariaLabel = computed(() =>
  t('login.lastUsed.aria', { method: methodLabel.value, email: props.entry.maskedEmail }),
)
</script>

<style scoped>
.last-login {
  margin-bottom: 14px;
  padding-bottom: 14px;
  border-bottom: 1px solid #e5e7eb;
}

.last-login__main {
  display: flex;
  width: 100%;
  align-items: center;
  gap: 12px;
  margin: 0;
  padding: 12px 14px;
  border: 1px solid #d1d5db;
  border-radius: 12px;
  background: #f8fafc;
  color: inherit;
  cursor: pointer;
  text-align: left;
}

.last-login__main:hover:not(:disabled),
.last-login__main:focus-visible {
  border-color: #9ca3af;
  background: #f1f5f9;
}

.last-login__main:focus-visible {
  outline: 2px solid var(--color-primary, #059669);
  outline-offset: 2px;
}

.last-login__main:disabled {
  cursor: not-allowed;
  opacity: 0.65;
}

.last-login__logo {
  display: flex;
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-radius: 10px;
  background: #fff;
  border: 1px solid #e5e7eb;
}

.last-login__logo img {
  max-width: 32px;
  max-height: 32px;
  object-fit: contain;
}

.last-login__text {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  gap: 2px;
}

.last-login__method {
  font-size: 15px;
  font-weight: 600;
  color: #111827;
}

.last-login__email {
  font-size: 13px;
  color: #4b5563;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.last-login__badge {
  font-size: 11px;
  font-weight: 500;
  color: #059669;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.last-login__forget {
  margin-top: 6px;
  padding-inline: 4px;
  min-height: 0;
  height: auto;
  text-transform: none;
  letter-spacing: normal;
}
</style>
