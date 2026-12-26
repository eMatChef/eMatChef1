<template>
  <div data-onboarding="profile-security">
    <ProfileSecuritySessionsSection :open="true" class="!mt-0 !border-t-0 !pt-0" />
    <ProfileSecurityNotificationsSection />
    <ProfileSecurityActivitySection :open="true" />
  </div>
</template>

<script setup lang="ts">
import ProfileSecuritySessionsSection from '@/components/layout/ProfileSecuritySessionsSection.vue'
import ProfileSecurityActivitySection from '@/components/layout/ProfileSecurityActivitySection.vue'
import ProfileSecurityNotificationsSection from '@/components/layout/ProfileSecurityNotificationsSection.vue'
</script>
