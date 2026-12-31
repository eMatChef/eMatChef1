<template>
  <div class="public-layout">
    <header class="public-header" role="banner">
      <RouterLink to="/shop" class="public-brand" :title="t('public.lookup.brandTitle')">
        <EmcLogoMark size="sm" />
        <span class="public-brand-text">eMatChef</span>
      </RouterLink>
      <div class="public-header-actions">
        <ShopOrdersLink />
        <ShopCartLink />
        <a v-if="authStore.isLoggedIn" :href="appEntryHref" class="public-user-link" :title="t('public.lookup.toApp')">
          <PublicUserIdentityChip
            :display-name="authStore.userDisplayName || t('public.lookup.userFallback')"
            :initials="authStore.userInitials || '??'"
            :background-color="authStore.userColors.background"
            :text-color="authStore.userColors.text"
          />
        </a>
        <EButton v-else :href="loginHref" variant="secondary" size="small" class="public-header-btn" data-testid="shop-login">
          {{ t('publicNav.login') }}
        </EButton>
      </div>
    </header>

    <main class="public-page shop-page">
      <RouterView />
    </main>

    <PublicSiteFooter />
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import EmcLogoMark from '@/components/brand/EmcLogoMark.vue'
import { EButton } from '@/components/form/base'
import PublicSiteFooter from '@/components/public/PublicSiteFooter.vue'
import PublicUserIdentityChip from '@/components/public/PublicUserIdentityChip.vue'
import ShopCartLink from '@/components/shop/ShopCartLink.vue'
import ShopOrdersLink from '@/components/shop/ShopOrdersLink.vue'
import { useAuthStore } from '@/stores/auth'
import { getAppEntryTarget, getAppLoginTarget } from '@/utils/appLoginUrl'

// Rahmen des Shops: derselbe schlanke Kopf wie die QR-Seiten (Logo, Login bzw. Benutzer-Chip).
const { t } = useI18n()
const authStore = useAuthStore()
const route = useRoute()
// Nach der Anmeldung zurück auf dieselbe Shop-Seite.
const loginHref = computed(() => getAppLoginTarget(route.fullPath))
const appEntryHref = getAppEntryTarget()

onMounted(() => {
  void authStore.loadUserSessionFromCookie()
})
</script>

<style scoped>
/* Angebotslisten wachsen nach unten: oben statt mittig ausrichten. */
.shop-page { place-items: start center; }
.shop-page :deep(.public-title) { margin: 0 0 12px; font-size: 1.4rem; }
.public-user-link { display: inline-flex; align-items: center; text-decoration: none; color: inherit; }
</style>
