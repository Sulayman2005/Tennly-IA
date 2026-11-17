<script setup>
import { computed } from 'vue'
import { surfaceLabel } from '@/utils/playerVisuals'

// Étiquette de surface : carré de la couleur fixe de la surface + libellé
// (jamais la couleur seule, pour rester lisible sans distinguer les couleurs).
const props = defineProps({
  surface: { type: String, default: null },
  onDark: { type: Boolean, default: false },
})
const key = computed(() => (['dur', 'terre_battue', 'gazon', 'indoor'].includes(props.surface) ? props.surface : 'dur'))
</script>

<template>
  <span class="surface-tag" :class="[`s-${key}`, { 'on-dark': onDark }]">
    <i aria-hidden="true"></i>{{ surfaceLabel(surface) }}
  </span>
</template>

<style scoped>
.surface-tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--fs-xs);
  font-weight: 600;
  color: var(--ink-2);
  white-space: nowrap;
}
.surface-tag i {
  width: 9px;
  height: 9px;
  border-radius: 2px;
  background: var(--surf-hard);
}
.s-terre_battue i {
  background: var(--surf-clay);
}
.s-gazon i {
  background: var(--surf-grass);
}
.s-indoor i {
  background: var(--surf-indoor);
}
.on-dark {
  color: rgba(251, 250, 246, 0.82);
}
.on-dark i {
  box-shadow: 0 0 0 1px rgba(251, 250, 246, 0.5);
}
</style>
