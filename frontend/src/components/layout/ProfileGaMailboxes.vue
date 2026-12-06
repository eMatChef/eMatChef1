<template>
  <section v-if="gaDepartments.length" class="mb-4" data-testid="profile-ga-mailboxes">
    <h4 class="mb-1 text-[0.82rem] font-bold text-slate-700">{{ t('profile.mailboxes.title') }}</h4>
    <p class="mb-3 text-[0.82rem] text-slate-500">{{ t('profile.mailboxes.hint') }}</p>
    <ul class="flex flex-col gap-2">
      <li
        v-for="dept in gaDepartments"
        :key="dept.id"
        class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-slate-200 px-3 py-2 text-[0.85rem]"
        :data-testid="`profile-mailbox-${dept.id}`"
      >
        <span class="min-w-0 flex-1 basis-40 font-medium text-slate-800">{{ dept.name }}</span>
        <span class="text-[0.78rem] text-slate-500">
          {{ status[dept.id]?.connected ? status[dept.id]?.email : t('profile.mailboxes.notConnected') }}
        </span>
        <EButton v-if="status[dept.id]?.connected" size="small" variant="text" :loading="busy === dept.id" @click="disconnect(dept.id)">
          {{ t('profile.mailboxes.disconnect') }}
        </EButton>
        <EButton v-else size="small" variant="secondary" data-testid="profile-mailbox-connect" @click="connect(dept.id)">
          {{ t('profile.mailboxes.connect') }}
        </EButton>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { EButton } from '@/components/form/base'
import { useAuthStore } from '@/stores/auth'
import { disconnectGrossanlassGmail, getGrossanlassGmailStatus, grossanlassGmailConnectUrl, type GrossanlassGmailStatus } from '@/api/grossanlassGmail'

// Jede Person verbindet ihr eigenes Postfach freiwillig, in jedem Grossanlass, in dem sie Mitglied ist (jede Rolle).
const { t } = useI18n()
const authStore = useAuthStore()
const status = reactive<Record<string, GrossanlassGmailStatus | undefined>>({})
const busy = ref('')

const gaDepartments = computed(() =>
  authStore.departments
    .filter((d) => d.department?.is_grossanlass)
    .map((d) => ({ id: d.department_id, name: d.department?.name || d.department_id })),
)

async function load() {
  await Promise.all(gaDepartments.value.map(async (dept) => {
    try {
      status[dept.id] = await getGrossanlassGmailStatus(dept.id)
    } catch {
      status[dept.id] = undefined
    }
  }))
}

function connect(departmentId: string) {
  window.location.assign(grossanlassGmailConnectUrl(departmentId))
}

async function disconnect(departmentId: string) {
  busy.value = departmentId
  try {
    status[departmentId] = await disconnectGrossanlassGmail(departmentId)
  } finally {
    busy.value = ''
  }
}

onMounted(load)
</script>
