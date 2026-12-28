<template>
  <section class="inventory-report">
    <h3>{{ t('tasksInventory.report.bookings', { count: task.bookings.length }) }}</h3>
    <p v-if="!task.bookings.length" class="inventory-report__muted">{{ t('tasksInventory.report.noBookings') }}</p>
    <ul v-else>
      <li v-for="b in task.bookings" :key="b.id">
        <strong>{{ b.qty > 0 ? `+${b.qty}` : b.qty }}</strong> {{ b.material_name }} <template v-if="b.serial">({{ b.serial }})</template>
        <span class="inventory-report__muted"> {{ b.reason }}</span>
      </li>
    </ul>

    <h3>{{ t('tasksInventory.report.lines') }}</h3>
    <div class="inventory-report__scroll">
      <table>
        <thead>
          <tr>
            <th>{{ t('tasksInventory.report.material') }}</th>
            <th>{{ t('tasksInventory.report.place') }}</th>
            <th>{{ t('tasksInventory.report.expected') }}</th>
            <th>{{ t('tasksInventory.report.counted') }}</th>
            <th>{{ t('tasksInventory.report.reason') }}</th>
            <th>{{ t('tasksInventory.report.who') }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="line in lines" :key="line.id" :class="{ 'inventory-report__diff': lineDifference(line) !== 0 }">
            <td>{{ line.material_name }} <template v-if="line.serial">({{ line.serial }})</template></td>
            <td>{{ placeLabels.get(line.place_key) }}</td>
            <td>{{ line.expected_qty }}<template v-if="line.away_qty"> {{ t('tasksInventory.report.away', { count: line.away_qty }) }}</template></td>
            <td>{{ line.counted_qty ?? t('tasksInventory.notCounted') }}</td>
            <td>{{ line.reason ? t(`tasksInventory.reasons.${line.reason}`) : '' }}<template v-if="line.reason_note">: {{ line.reason_note }}</template></td>
            <td><template v-if="line.counted_at">{{ line.counted_by ?? '–' }}, {{ new Date(line.counted_at).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }) }}</template></td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { InventoryLine, InventoryTaskDetail } from '@/api/inventoryTasks'
import { lineDifference } from '@/utils/inventoryCount'

const props = defineProps<{ task: InventoryTaskDetail }>()
const { t } = useI18n()
const placeLabels = computed(() => new Map(props.task.places.map((p) => [p.key, p.label])))
/** Abweichungen zuerst, nicht Gezähltes zuletzt */
const rank = (l: InventoryLine): number => (lineDifference(l) !== 0 ? 0 : l.counted_qty !== null ? 1 : 2)
const lines = computed(() => [...props.task.lines].sort((a, b) => rank(a) - rank(b)))
</script>

<style scoped>
.inventory-report h3 {
  margin: 16px 0 8px;
  font-size: 1rem;
}

.inventory-report ul {
  margin: 0;
  padding-left: 20px;
}

.inventory-report__muted {
  color: var(--color-text-muted);
}

.inventory-report__scroll {
  overflow-x: auto;
}

.inventory-report table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}

.inventory-report th,
.inventory-report td {
  padding: 8px;
  border-bottom: 1px solid var(--color-border);
  text-align: left;
  vertical-align: top;
}

.inventory-report__diff {
  background: var(--color-warning-bg);
}
</style>
