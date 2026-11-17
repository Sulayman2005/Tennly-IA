<script setup>
import { computed } from 'vue'

// Barre de probabilité partagée entre deux joueurs : une seule barre, coupée
// à la probabilité du joueur A, avec un repère à 50 %. Le favori est en encre
// pleine, l'autre en filet ; les chiffres sont posés aux deux bouts.
const props = defineProps({
  pctA: { type: Number, required: true }, // 0–100
  nameA: { type: String, default: '' },
  nameB: { type: String, default: '' },
  size: { type: String, default: 'md' }, // 'sm' | 'md' | 'lg'
  showFigures: { type: Boolean, default: true },
})

const a = computed(() => Math.min(100, Math.max(0, Math.round(props.pctA))))
const b = computed(() => 100 - a.value)
const favA = computed(() => a.value >= b.value)
const label = computed(() => `${props.nameA} ${a.value} %, ${props.nameB} ${b.value} %`)
</script>

<template>
  <div class="split" :class="`split--${size}`" role="img" :aria-label="label">
    <span v-if="showFigures" class="fig" :class="{ fav: favA }">{{ a }}<small>%</small></span>
    <span class="track">
      <span class="seg seg-a" :class="{ fav: favA }" :style="{ width: a + '%' }"></span>
      <span class="seg seg-b" :class="{ fav: !favA }"></span>
      <span class="mid" aria-hidden="true"></span>
    </span>
    <span v-if="showFigures" class="fig fig-b" :class="{ fav: !favA }">{{ b }}<small>%</small></span>
  </div>
</template>

<style scoped>
.split {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  gap: 12px;
}
.fig {
  font-stretch: 72%;
  font-weight: 800;
  font-size: var(--fs-xl);
  line-height: 1;
  color: var(--ink-3);
  padding: 3px 5px 2px;
  border-radius: 4px;
  min-width: 3ch;
  text-align: center;
}
.fig small {
  font-size: 0.6em;
  font-weight: 700;
  margin-left: 1px;
}
.fig.fav {
  color: var(--ink);
  background: var(--lime);
}
.track {
  position: relative;
  display: flex;
  height: 10px;
  gap: 2px;
}
.seg {
  display: block;
  height: 100%;
  background: var(--rule);
  transition: width 0.6s var(--ease-out);
}
.seg-a {
  border-radius: 2px 0 0 2px;
}
.seg-b {
  flex: 1;
  border-radius: 0 2px 2px 0;
}
.seg.fav {
  background: var(--ink);
}
.mid {
  position: absolute;
  left: 50%;
  top: -4px;
  bottom: -4px;
  width: 1px;
  background: var(--ink-3);
}
.split--sm {
  gap: 8px;
}
.split--sm .fig {
  font-size: var(--fs-md);
  padding: 2px 4px 1px;
}
.split--sm .track {
  height: 6px;
}
.split--lg {
  gap: 16px;
}
.split--lg .fig {
  font-size: clamp(2rem, 1.2rem + 3vw, 3.5rem);
  padding: 6px 8px 4px;
}
.split--lg .track {
  height: 14px;
}
</style>
