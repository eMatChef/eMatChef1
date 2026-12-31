<template>
  <EButton :href="href" :variant="variant" size="small" data-testid="inbox-order-link">{{ label }}</EButton>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { InboxMessageOrder } from '@/api/inboxMessages'
import { EButton } from '@/components/form/base'
import { getShopOrderUrl } from '@/utils/shopHost'

/** Von einer Nachricht direkt zur Bestellung. Das Ziel folgt nur aus der Art der Nachricht, nie aus ihrem Text. */
const props = withDefaults(defineProps<{ order: InboxMessageOrder; variant?: 'primary' | 'secondary' }>(), { variant: 'primary' })
const { t } = useI18n()
const href = computed(() => props.order.type === 'label_print' ? '/etikettenservice?tab=print' : getShopOrderUrl(encodeURIComponent(props.order.department_id), encodeURIComponent(props.order.id)))
const label = computed(() => t(`notificationsCenter.order.${props.order.type === 'label_print' ? 'print' : props.order.event === 'offered' ? 'offer' : 'show'}`))
</script>
