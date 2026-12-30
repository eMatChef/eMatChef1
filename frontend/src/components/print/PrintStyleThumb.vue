<template>
  <svg class="style-thumb" :viewBox="`0 0 ${width} ${height}`" aria-hidden="true">
    <rect class="style-thumb__paper" x="0" y="0" :width="width" :height="height" />
    <rect
      v-for="field in fields"
      :key="field.id"
      :class="`style-thumb__${field.id}`"
      v-bind="box(field)"
    />
  </svg>
</template>

<script setup lang="ts">
import type { PrintLayoutField } from '@/api/printLayouts'

const props = defineProps<{ width: number; height: number; fields: PrintLayoutField[] }>()

function box(field: PrintLayoutField) {
  const w = (field.w / 100) * props.width
  const h = (field.h / 100) * props.height
  const x = (field.x / 100) * props.width
  const y = (field.y / 100) * props.height
  if (field.type !== 'qr') return { x, y: y + h * 0.15, width: w, height: h * 0.7 }
  const size = Math.min(w, h)
  return { x, y: y + (h - size) / 2, width: size, height: size }
}
</script>

<style scoped>
.style-thumb { display: block; width: 100%; height: 44px; }
.style-thumb__paper { fill: #fff; stroke: #cbd5e1; stroke-width: 1; vector-effect: non-scaling-stroke; }
.style-thumb__qr { fill: #334155; }
.style-thumb__title { fill: #94a3b8; }
.style-thumb__code { fill: #dbe2ea; }
</style>
