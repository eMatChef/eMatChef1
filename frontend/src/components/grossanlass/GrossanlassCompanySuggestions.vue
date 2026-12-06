<template>
  <section v-if="rows.length" class="company-suggestions" :data-testid="`company-suggestions-${lineId}`">
    <h4>{{ t('grossanlass.beschaffung.offerten.companySuggestions') }}</h4>
    <ul>
      <li v-for="row in rows" :key="row.inquiry.id">
        <strong>{{ row.inquiry.name }}</strong>
        <small v-if="row.inquiry.place">{{ row.inquiry.place }}</small>
        <v-chip v-if="row.asked" size="x-small" variant="tonal" color="success">{{ t('grossanlass.beschaffung.offerten.companyAsked') }}</v-chip>
        <v-chip v-else-if="row.inquiry.already_in_contact" size="x-small" variant="tonal" color="warning">{{ t('grossanlass.beschaffung.anfragen.alreadyInContact') }}</v-chip>
      </li>
    </ul>
  </section>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { suggestGrossanlassInquiries, type GrossanlassInquirySuggestion } from '@/api/grossanlassInquiries'

// Firmen, deren Kategorien zur Kategorie dieser Position passen (Vorschlag, keine Anfrage).
const props = defineProps<{ departmentId: string; lineId: string }>()
const { t } = useI18n()
const rows = ref<GrossanlassInquirySuggestion[]>([])

onMounted(async () => {
  try {
    rows.value = await suggestGrossanlassInquiries(props.departmentId, props.lineId)
  } catch {
    rows.value = []
  }
})
</script>

<style scoped>
.company-suggestions { margin-top: 12px; }
.company-suggestions ul { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px 14px; }
.company-suggestions li { display: flex; align-items: center; gap: 6px; }
.company-suggestions small { color: #64748b; }
h4 { margin: 0 0 6px; font-size: 0.9rem; }
</style>
