<template>
  <figure class="label-preview">
    <canvas ref="canvas" role="img" :aria-label="[label.title, label.detail].filter(Boolean).join(', ')" />
    <figcaption>
      {{ sizeText }}<template v-if="!label.public_code"> · {{ t('namedLabels.codeLater') }}</template>
      <span v-if="tooSmall" class="label-preview__hint" role="note">{{ t('namedLabels.tooSmall') }}</span>
    </figcaption>
  </figure>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { LABEL_TEMPLATES, renderNamedLabel, titleTooSmall, type LabelTemplate, type LabelText } from '@/print/labelTemplates'

/** Vorschau eines beschrifteten Etiketts mit den echten Texten, gezeichnet wie im Druck. */
const props = defineProps<{ template: LabelTemplate; label: LabelText }>()
const { t } = useI18n()
const canvas = ref<HTMLCanvasElement | null>(null)
const sizeText = computed(() => `${LABEL_TEMPLATES[props.template].size.replace('x', ' × ')} mm`)
const tooSmall = computed(() => titleTooSmall(props.template, props.label))
let request = 0

async function draw(): Promise<void> {
  const current = ++request
  // Ohne Code steht ein gleich dichter Platzhalter; der echte entsteht mit der Bestellung.
  const code = LABEL_TEMPLATES[props.template].style === 'barcode' ? 'X'.repeat(18) : 'XXXXXXXX'
  const label = props.label.public_code ? props.label : { ...props.label, public_code: code, public_url: 'https://qr.ematchef.ch/XXXXXXXX' }
  const image = await renderNamedLabel(props.template, label, 200)
  const target = canvas.value
  if (current !== request || !target) return
  target.width = image.width
  target.height = image.height
  target.getContext('2d')?.drawImage(image, 0, 0)
}

onMounted(draw)
watch(() => [props.template, props.label], draw)
</script>

<style scoped>
.label-preview { margin: 0; display: grid; gap: 6px; justify-items: start; }
.label-preview canvas { max-width: min(320px, 100%); max-height: 320px; border-radius: 4px; box-shadow: 0 1px 4px rgb(0 0 0 / 25%); }
.label-preview figcaption { color: #6b7280; font-size: 13px; }
.label-preview__hint { display: block; color: #92400e; font-weight: 600; }
</style>
