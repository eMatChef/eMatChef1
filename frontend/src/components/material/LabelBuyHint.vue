<template>
  <p v-if="visible" class="label-buy-hint field-hint">
    <span>{{ t('labelShop.buyHint') }}</span>
    <a :href="getShopHostUrl(`/shop?department=${departmentId}`)" target="_blank" rel="noopener">{{ t('labelShop.buyLink') }}</a>
    <button type="button" class="label-buy-hint__close" :aria-label="t('labelShop.buyHide')" :title="t('labelShop.buyHide')" @click="dismiss">
      <v-icon icon="mdi-close" size="16" />
    </button>
  </p>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getSupplierShopAvailability } from '@/api/supplierShop'
import { getShopHostUrl } from '@/utils/shopHost'
import { DepartmentPermission, useDepartmentPermissions } from '@/composables/useDepartmentPermissions'

/** «Etiketten kaufen» beim Anlegen von Material: nur mit Shop-Recht, nur wenn Etiketten angeboten werden; ausgeblendet bleibt ausgeblendet. */
const props = defineProps<{ departmentId: string }>()
const { t } = useI18n()
const { can } = useDepartmentPermissions()
const STORAGE_KEY = 'ematchef.labelBuyHint.hidden'
const visible = ref(false)

onMounted(async () => {
  if (localStorage.getItem(STORAGE_KEY) || !can(DepartmentPermission.SUPPLIER_SHOP_USE, props.departmentId)) return
  visible.value = await getSupplierShopAvailability(props.departmentId).then((r) => r.has_labels, () => false)
})

function dismiss(): void {
  localStorage.setItem(STORAGE_KEY, '1')
  visible.value = false
}
</script>

<style scoped>
.label-buy-hint {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 16px;
}

.label-buy-hint a {
  color: #047857;
  text-decoration: underline;
}

.label-buy-hint__close {
  display: inline-flex;
  padding: 4px;
  border: 0;
  background: none;
  color: inherit;
  cursor: pointer;
}
</style>
