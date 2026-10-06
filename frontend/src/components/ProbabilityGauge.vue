<script setup>
import { computed } from 'vue'

const props = defineProps({
  /** Probabilité entre 0 et 1. */
  probability: { type: Number, required: true },
  label: { type: String, default: '' },
})

const circumference = 2 * Math.PI * 54
const dashOffset = computed(() => circumference * (1 - props.probability))
const percent = computed(() => Math.round(props.probability * 100))
</script>

<template>
  <!-- Centré par le composant lui-même (margin: 0 auto sur .gauge, voir
       plus bas) plutôt que de compter sur un text-align du parent — c'est
       ce qui manquait avant (06/10/2026) : .gauge est un bloc de largeur
       fixe, qu'un text-align:center sur .mid (MatchDetailView.vue) ne
       recentre jamais, d'où le rond décalé à gauche en format mobile une
       fois .face-off repassé en une seule colonne. -->
  <div class="gauge">
    <svg viewBox="0 0 120 120" width="156" height="156">
      <circle cx="60" cy="60" r="54" fill="none" stroke="var(--card)" stroke-width="11" />
      <circle
        cx="60"
        cy="60"
        r="54"
        fill="none"
        stroke="var(--green)"
        stroke-width="11"
        stroke-linecap="round"
        :stroke-dasharray="circumference"
        :stroke-dashoffset="dashOffset"
        transform="rotate(-90 60 60)"
        class="gauge-arc"
      />
    </svg>
    <div class="gauge-center">
      <div class="gauge-pct">{{ percent }}<span>%</span></div>
      <div class="gauge-label">{{ label }}</div>
    </div>
  </div>
</template>

<style scoped>
.gauge {
  position: relative;
  width: 156px;
  height: 156px;
  max-width: 100%;
  margin: 0 auto;
  /* Léger halo sous l'anneau pour détacher la jauge du fond (dégradé coloré
     ou blanc selon le contexte, voir --surface-shadow/--green côté appelant)
     plutôt qu'un cercle qui flotte à plat. */
  filter: drop-shadow(0 6px 16px rgba(0, 0, 0, 0.14));
}
.gauge svg {
  max-width: 100%;
  height: auto;
  display: block;
}
.gauge-arc {
  transition: stroke-dashoffset 0.8s var(--ease-premium, ease);
}
.gauge-center {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
}
.gauge-pct {
  font-size: 27px;
  font-weight: 800;
  letter-spacing: -0.01em;
  font-variant-numeric: tabular-nums;
}
.gauge-pct span {
  font-size: 16px;
  font-weight: 700;
  margin-left: 1px;
}
.gauge-label {
  font-size: 11.5px;
  font-weight: 600;
  color: var(--grey);
  text-align: center;
  padding: 0 8px;
}
</style>