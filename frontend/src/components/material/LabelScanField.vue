<template>
  <div class="label-scan-field">
    <label :for="inputId">
      {{ t('components.labelScan.label') }}
      <span class="optional">{{ t('components.materialDetail.optionalShort') }}</span>
    </label>
    <div class="label-scan-field__row">
      <input
        :id="inputId"
        v-model="code"
        type="text"
        class="form-input"
        autocomplete="off"
        autocapitalize="characters"
        spellcheck="false"
        :placeholder="t('components.labelScan.placeholder')"
        :aria-describedby="`${inputId}-state`"
        @change="check()"
        @keydown.enter.prevent="check()"
      />
      <ScanButton mode="all" :aria-label="t('components.labelScan.scan')" @detected="onDetected" />
    </div>
    <p :id="`${inputId}-state`" class="field-hint" :class="`label-scan-field__state--${state}`" role="status">
      {{ state === 'foreign' ? t('components.labelScan.notOwnCode') : t(`components.labelScan.${state}`) }}
    </p>
  </div>
</template>

<script setup lang="ts">
import { ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { resolveQr } from '@/api/qr'
import ScanButton from '@/components/common/scan/ScanButton.vue'
import { formatForPrint, isOwnPublicCode } from '@/utils/publicCodeFormat'
import { parseScanInput } from '@/utils/scanParser'

/** Vorgedrucktes Etikett per Kamera, Hand-Scanner oder Eingabe. Die Prüfung hier ist nur Anzeige; verbraucht wird der Code beim Speichern. */
const props = defineProps<{ departmentId: string }>()
const code = defineModel<string>({ required: true })
const { t } = useI18n()
const inputId = useId()
const state = ref<'hint' | 'checking' | 'available' | 'unavailable' | 'foreign'>('hint')
let checked = ''
/** Letzter Inhalt, der ein eMatChef-Code war; ein Produktbarcode ersetzt ihn nicht. */
let accepted = ''

async function check(): Promise<void> {
  const raw = code.value.trim()
  if (!raw) {
    checked = ''
    accepted = ''
    state.value = 'hint'
    return
  }
  // Hand-Scanner im Feld: EAN, UPC oder GTIN der Packung (allenfalls mit AIM-Kennung) statt des Etiketts.
  if (/^(\][a-z][0-9a-z])?\d{8,14}$/i.test(raw)) {
    rejectForeign()
    return
  }
  const parsed = parseScanInput(raw)
  if (parsed.type !== 'qr') {
    checked = raw
    state.value = 'unavailable'
    return
  }
  const shown = formatForPrint(parsed.code)
  if (checked === shown) return
  checked = shown
  accepted = shown
  code.value = shown
  state.value = 'checking'
  const result = await resolveQr(parsed.code).catch(() => null)
  if (checked !== shown) return
  state.value = result?.state === 'reserved' && result.department?.id === props.departmentId ? 'available' : 'unavailable'
}

function rejectForeign(): void {
  state.value = 'foreign'
  code.value = accepted
}

function onDetected(text: string): void {
  // Die Prüfung startet der Watcher, sobald der Wert im Feld steht.
  if (isOwnPublicCode(text)) code.value = text
  else rejectForeign()
}

// Von aussen gesetzt (Scan hat den Wizard geöffnet) oder geleert: sofort prüfen; beim Tippen erst am Schluss.
watch(code, (value) => {
  if (state.value === 'foreign' && value === accepted) return
  if (!value || parseScanInput(value).type === 'qr') void check()
  else state.value = 'hint'
}, { immediate: true })
</script>

<style scoped>
.label-scan-field__row {
  display: flex;
  gap: 8px;
  align-items: center;
}

.label-scan-field__state--available {
  color: rgb(var(--v-theme-success));
}

.label-scan-field__state--foreign,
.label-scan-field__state--unavailable {
  color: rgb(var(--v-theme-error));
}
</style>
