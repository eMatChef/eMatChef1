<template>
  <EButton v-if="labels" variant="secondary" :href="getLabelCartUrl(departmentId)" target="_blank" rel="noopener">
    <v-icon icon="mdi-cart-outline" start size="20" />
    {{ t('namedLabels.cartButton', { count: labels }) }}
  </EButton>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { getLabelCart, labelCartCount } from '@/api/labelShop'
import { EButton } from '@/components/form/base'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'
import { getLabelCartUrl } from '@/utils/shopHost'

/** «Etiketten-Warenkorb (n)»: nur mit Shop-Recht und Inhalt; öffnet den Warenkorb im Shop. */
const props = defineProps<{ departmentId: string }>()
const { t } = useI18n()
const { can } = useDepartmentPermissions()
const allowed = computed(() => can(DepartmentPermission.SUPPLIER_SHOP_USE, props.departmentId))
const labels = computed(() => (allowed.value && labelCartCount.value.departmentId === props.departmentId ? labelCartCount.value.labels : 0))

// Ohne Antwort bleibt der Knopf weg; die Materialliste stört das nicht.
const load = () => { if (allowed.value) void getLabelCart(props.departmentId).catch(() => undefined) }
// Bestellt wird in einem anderen Tab: beim Zurückkommen neu zählen.
const onVisible = () => { if (document.visibilityState === 'visible') load() }

watch([allowed, () => props.departmentId], load, { immediate: true })
onMounted(() => document.addEventListener('visibilitychange', onVisible))
onBeforeUnmount(() => document.removeEventListener('visibilitychange', onVisible))
</script>
