<template>
  <div class="code-blocks">
    <div class="header">
      <h1>{{ t('publicCodeBlocks.title') }}</h1>
      <p class="muted">{{ t('publicCodeBlocks.description') }}</p>
    </div>

    <form class="card form" @submit.prevent="reserve">
      <EAutocomplete
        v-model="form.departmentId"
        :label="t('publicCodeBlocks.department')"
        :items="departments"
        item-title="name"
        item-value="id"
        :no-filter="false"
        hide-details
      />
      <ETextField v-model="form.label" :label="t('publicCodeBlocks.label')" maxlength="120" hide-details />
      <ETextField v-model="form.quantity" type="number" min="1" max="1000" :label="t('publicCodeBlocks.quantity')" hide-details />
      <EButton type="submit" variant="primary" :loading="saving" :disabled="!canReserve">
        {{ t('publicCodeBlocks.reserve') }}
      </EButton>
    </form>

    <ELoadingState v-if="loading" variant="inline" :message="t('publicCodeBlocks.loading')" />
    <p v-else-if="loadError" class="error" role="alert">{{ loadError }}</p>
    <p v-else-if="blocks.length === 0" class="muted">{{ t('publicCodeBlocks.empty') }}</p>
    <template v-else>
    <ESelect v-model="size" :items="sizeItems" :label="t('publicCodeBlocks.size')" class="size" hide-details />
    <ul class="list">
      <li v-for="block in blocks" :key="block.id" class="card row">
        <div>
          <strong>{{ block.department_name ?? block.department_id }}</strong> · {{ block.label }}
          <span class="muted meta">{{ t('publicCodeBlocks.counts', { quantity: block.quantity, free: block.free, assigned: block.assigned, blocked: block.blocked }) }}</span>
          <span class="muted meta">
            {{ t('publicCodeBlocks.createdAt', { date: formatDate(block.created_at) }) }}
            <template v-if="block.released_at"> · {{ t('publicCodeBlocks.releasedAt', { date: formatDate(block.released_at) }) }}</template>
          </span>
        </div>
        <div class="actions">
          <EButton v-if="block.unprinted" variant="primary" size="small" :loading="busyId === block.id" @click="print(block, false)">
            {{ t('publicCodeBlocks.print', { count: Math.min(block.unprinted, PRINT_BATCH) }) }}
          </EButton>
          <EButton v-if="block.free > block.unprinted" variant="secondary" size="small" :loading="busyId === block.id" @click="print(block, true)">
            {{ t('publicCodeBlocks.reprint') }}
          </EButton>
          <EButton v-if="block.free > block.unprinted" variant="secondary" size="small" @click="openMisprint(block.id)">
            {{ t('publicCodeBlocks.misprint') }}
          </EButton>
          <EButton v-if="!block.released_at" variant="secondary" size="small" :loading="busyId === block.id" @click="release(block.id)">
            {{ t('publicCodeBlocks.release') }}
          </EButton>
        </div>
      </li>
    </ul>
    </template>

    <EDialog v-model="misprintOpen" :title="t('publicCodeBlocks.misprint')" :max-width="460">
      <p>{{ t('publicCodeBlocks.misprintText') }}</p>
      <form class="misprint" @submit.prevent="replaceMisprint">
        <ETextField v-model="misprintCode" :label="t('publicCodeBlocks.misprintCode')" hide-details />
        <ScanButton mode="qr" @detected="misprintCode = $event" />
      </form>
      <template #actions>
        <EButton variant="secondary" @click="misprintOpen = false">{{ t('common.cancel') }}</EButton>
        <EButton variant="primary" :disabled="!misprintCode.trim()" :loading="busyId === misprintBlockId" @click="replaceMisprint">
          {{ t('publicCodeBlocks.misprintOk') }}
        </EButton>
      </template>
    </EDialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { getDepartments, type Department } from '@/api/departments'
import {
  BLANK_LABEL_SIZES,
  getPublicCodeBlocks,
  printPublicCodeBlock,
  releasePublicCodeBlock,
  replaceMisprintedCode,
  reservePublicCodeBlock,
  type BlankLabelSize,
  type PublicCodeBlock,
} from '@/api/publicCodeBlocks'
import ScanButton from '@/components/common/scan/ScanButton.vue'
import { EAutocomplete, EButton, EDialog, ESelect, ETextField } from '@/components/form/base'
import ELoadingState from '@/components/layout/ELoadingState.vue'
import { useConfirm } from '@/composables/useConfirm'
import { useToast } from '@/composables/useToast'

const { t } = useI18n()
const toast = useToast()
const { confirm } = useConfirm()

const loading = ref(true)
const loadError = ref('')
const saving = ref(false)
/** Etiketten je PDF, wie im Backend; der nächste Klick druckt die folgenden. */
const PRINT_BATCH = 250
const busyId = ref('')
const size = ref<BlankLabelSize>('50x25')
const sizeItems = BLANK_LABEL_SIZES.map((value) => ({ value, title: `${value.replace('x', ' × ')} mm` }))
const misprintOpen = ref(false)
const misprintBlockId = ref('')
const misprintCode = ref('')
const blocks = ref<PublicCodeBlock[]>([])
const departments = ref<Department[]>([])
const form = reactive({ departmentId: null as string | null, label: '', quantity: '100' })

const canReserve = computed(() => {
  const quantity = Number(form.quantity)
  return !!form.departmentId && form.label.trim() !== '' && Number.isInteger(quantity) && quantity >= 1 && quantity <= 1000
})

function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString('de-CH')
}

function errorText(e: unknown, fallbackKey: string): string {
  return (e as { response?: { data?: { error?: string } } }).response?.data?.error || t(fallbackKey)
}

async function load(): Promise<void> {
  try {
    blocks.value = await getPublicCodeBlocks()
    loadError.value = ''
  } catch (e) {
    loadError.value = errorText(e, 'publicCodeBlocks.loadError')
  } finally {
    loading.value = false
  }
}

async function reserve(): Promise<void> {
  if (!canReserve.value || saving.value) return
  saving.value = true
  try {
    await reservePublicCodeBlock({ department_id: form.departmentId!, label: form.label.trim(), quantity: Number(form.quantity) })
    form.label = ''
    toast.success(t('publicCodeBlocks.reserved'))
    await load()
  } catch (e) {
    toast.error(errorText(e, 'publicCodeBlocks.saveError'))
  } finally {
    saving.value = false
  }
}

async function run(id: string, action: () => Promise<void>): Promise<void> {
  if (busyId.value) return
  busyId.value = id
  try {
    await action()
    await load()
  } catch (e) {
    toast.error(errorText(e, 'publicCodeBlocks.saveError'))
  } finally {
    busyId.value = ''
  }
}

const release = (id: string) => run(id, async () => {
  await releasePublicCodeBlock(id)
  toast.success(t('publicCodeBlocks.released'))
})

async function print(block: PublicCodeBlock, reprint: boolean): Promise<void> {
  if (reprint) {
    const ok = await confirm({
      title: t('publicCodeBlocks.reprint'),
      message: t('publicCodeBlocks.reprintText', { count: block.free }),
      confirmText: t('publicCodeBlocks.reprint'),
      variant: 'warning',
    })
    if (!ok) return
  }
  await run(block.id, async () => {
    const url = URL.createObjectURL(await printPublicCodeBlock(block.id, { size: size.value, reprint }))
    const link = document.createElement('a')
    link.href = url
    link.download = `etiketten-${block.id}.pdf`
    link.click()
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  })
}

function openMisprint(id: string): void {
  misprintBlockId.value = id
  misprintCode.value = ''
  misprintOpen.value = true
}

const replaceMisprint = () => run(misprintBlockId.value, async () => {
  await replaceMisprintedCode(misprintBlockId.value, misprintCode.value)
  misprintOpen.value = false
  toast.success(t('publicCodeBlocks.misprintDone'))
})

onMounted(async () => {
  void load()
  try {
    departments.value = (await getDepartments()).filter((d) => !d.is_grossanlass && !d.is_archived)
  } catch (e) {
    toast.error(errorText(e, 'publicCodeBlocks.loadError'))
  }
})
</script>

<style scoped>
.code-blocks { display: flex; flex-direction: column; gap: 16px; }
.header h1 { margin: 0; font-size: 24px; }
.muted { color: #6b7280; margin: 4px 0 0; }
.error { color: #b91c1c; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; }
.form { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; align-items: center; }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.row { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
.meta { display: block; font-size: 13px; }
.actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; }
.size { max-width: 220px; }
.misprint { display: flex; gap: 8px; align-items: center; margin-top: 12px; }
</style>
