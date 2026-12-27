<template>
  <section v-if="rows.length" class="procurement-right">
    <h3>{{ t('grossanlass.meinRessort.procurementRight.title') }}</h3>
    <p class="procurement-right__hint">{{ t('grossanlass.meinRessort.procurementRight.hint') }}</p>
    <div v-for="row in rows" :key="row.group.id" class="procurement-right__group">
      <h4>{{ row.group.name }}</h4>
      <ul>
        <li v-for="member in row.members" :key="member.user_id">
          <ESwitch
            :model-value="!!member.can_procure"
            :label="member.name"
            :disabled="busyKey !== null"
            hide-details
            density="compact"
            @update:model-value="(value: boolean | null) => setRight(row.group.id, member.user_id, !!value)"
          />
        </li>
      </ul>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ESwitch } from '@/components/form/base'
import { updateGrossanlassGroupMember, type GrossanlassGroup } from '@/api/grossanlassGroups'
import { useToast } from '@/composables/useToast'
import { useAuthStore } from '@/stores/auth'

/** Beschaffungsrecht (`can_procure`) an Mitglieder weitergeben. `groups` sind die Gruppen, in denen die Person das darf. */
const props = defineProps<{ departmentId: string; groups: GrossanlassGroup[] }>()
const emit = defineEmits<{ changed: [] }>()

const { t } = useI18n()
const toast = useToast()
const authStore = useAuthStore()
const busyKey = ref<string | null>(null)

/** Ohne sich selbst: wer sich das Recht entzieht, könnte es sich nicht zurückgeben. */
const rows = computed(() =>
  props.groups
    .map((group) => ({ group, members: (group.members ?? []).filter((m) => m.user_id !== authStore.userId) }))
    .filter((row) => row.members.length > 0),
)

async function setRight(groupId: string, userId: string, canProcure: boolean) {
  if (busyKey.value) return
  busyKey.value = `${groupId}:${userId}`
  try {
    await updateGrossanlassGroupMember(props.departmentId, groupId, userId, { can_procure: canProcure })
    toast.success(t('grossanlass.meinRessort.procurementRight.saved'))
  } catch (err: unknown) {
    const e = err as { response?: { data?: { error?: string } } }
    toast.error(e.response?.data?.error || t('grossanlass.planung.ressorts.errorProcureFlag'))
  } finally {
    busyKey.value = null
    emit('changed')
  }
}
</script>

<style scoped>
.procurement-right {
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  padding: 14px 16px;
  background: #fff;
}
.procurement-right h3 {
  margin: 0;
  font-size: 0.95rem;
  font-weight: 700;
  color: #1e293b;
}
.procurement-right__hint {
  margin: 4px 0 0;
  font-size: 0.85rem;
  color: #64748b;
}
.procurement-right__group {
  margin-top: 12px;
}
.procurement-right__group h4 {
  margin: 0;
  font-size: 0.85rem;
  font-weight: 600;
  color: #334155;
}
.procurement-right__group ul {
  list-style: none;
  margin: 0;
  padding: 0;
}
</style>
