<template>
  <div class="print-station-block">
    <p class="description">{{ t('printStation.block.description') }}</p>
    <ELoadingState v-if="loading" variant="inline" />
    <template v-else>
      <ul v-if="stations.length" class="station-list">
        <li v-for="station in stations" :key="station.id" class="station-row">
          <span class="station-name">{{ station.name }}</span>
          <span class="station-status" :class="{ online: station.online }">
            {{ station.online ? t('printStation.block.online') : t('printStation.block.offline') }}
          </span>
          <EButton variant="text" size="small" @click="unlink(station.id)">{{ t('printStation.block.unlink') }}</EButton>
        </li>
      </ul>
      <p v-else class="muted">{{ t('printStation.block.empty') }}</p>
      <template v-if="failedJobs.length">
        <p class="station-name">{{ t('printStation.block.failed') }}</p>
        <ul class="station-list">
          <li v-for="job in failedJobs" :key="job.id" class="station-row">
            <span>{{ job.title }}</span>
            <span class="station-status">{{ job.result_message }}</span>
          </li>
        </ul>
      </template>
      <p class="hint">{{ t('printStation.block.hint') }}</p>
    </template>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from '@/composables/useToast'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { EButton } from '@/components/form/base'
import {
  listPrintStationJobs,
  listPrintStations,
  revokePrintStation,
  type PrintStationInfo,
  type PrintStationJob,
} from '@/api/printStation'

const props = defineProps<{ departmentId: string }>()
const { t } = useI18n()
const toast = useToast()
const loading = ref(true)
const stations = ref<PrintStationInfo[]>([])
const failedJobs = ref<PrintStationJob[]>([])

async function load() {
  loading.value = true
  try {
    const [data, jobs] = await Promise.all([
      listPrintStations(props.departmentId),
      listPrintStationJobs(props.departmentId),
    ])
    stations.value = data.stations
    failedJobs.value = jobs.filter((job) => job.status === 'failed').slice(0, 5)
  } catch {
    stations.value = []
    failedJobs.value = []
  } finally {
    loading.value = false
  }
}

async function unlink(stationId: string) {
  if (!window.confirm(t('printStation.block.unlinkConfirm'))) return
  try {
    await revokePrintStation(props.departmentId, stationId)
    toast.success(t('printStation.block.unlinked'))
    await load()
  } catch {
    toast.error(t('printSettings.saveError'))
  }
}

onMounted(load)
watch(() => props.departmentId, load)
</script>

<style scoped>
.print-station-block .description {
  margin-bottom: 0.75rem;
}
.station-list {
  list-style: none;
  padding: 0;
  margin: 0 0 1rem;
}
.station-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 1rem;
  padding: 0.5rem 0;
  border-bottom: 1px solid var(--emc-border-subtle);
}
.station-name {
  font-weight: 600;
}
.station-status {
  font-size: 0.875rem;
  color: var(--emc-text-muted);
}
.station-status.online {
  color: var(--emc-success);
}
.hint {
  font-size: 0.875rem;
  color: var(--emc-text-muted);
}
</style>
