<script setup>
import { RouterLink } from 'vue-router'
</script>

<template>
  <div class="notfound-wrap">
    <div class="notfound-card">
      <!-- Scène "balle sortie du court" : illustration purement décorative
           (aria-hidden), reprend la palette terre battue déjà utilisée pour
           le hero de l'accueil (--clay/--clay2/--chalk, voir tokens.css et
           HomeView.vue .clay-hero) plutôt que d'introduire une nouvelle
           palette pour une seule page. -->
      <div class="court" aria-hidden="true">
        <svg class="court-lines" viewBox="0 0 400 200" preserveAspectRatio="none">
          <line x1="0" y1="178" x2="400" y2="178" />
          <line x1="300" y1="0" x2="300" y2="200" />
          <line x1="258" y1="0" x2="258" y2="178" />
          <line x1="258" y1="118" x2="300" y2="118" />
        </svg>

        <div class="out-badge">OUT</div>

        <div class="ball-shadow"></div>
        <div class="ball">
          <svg viewBox="0 0 32 32">
            <circle cx="16" cy="16" r="15" />
            <path d="M3 9c6 3 10 9 10 16" />
            <path d="M29 9c-6 3-10 9-10 16" />
          </svg>
        </div>
      </div>

      <div class="content">
        <p class="eyebrow">Erreur 404</p>
        <h1>La balle est sortie du court</h1>
        <p class="lead">
          Cette page n'existe pas, ou a été déplacée. Le lien est peut-être incorrect — retrouve
          les matchs du moment ou repars de l'accueil.
        </p>
        <div class="actions">
          <RouterLink class="btn-primary" :to="{ name: 'matches' }">Voir les matchs</RouterLink>
          <RouterLink class="back-link" :to="{ name: 'home' }">← Retour à l'accueil</RouterLink>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.notfound-wrap {
  display: flex;
  justify-content: center;
  padding: 64px 16px 80px;
}

.notfound-card {
  width: 100%;
  max-width: 460px;
  background: var(--bg);
  border-radius: var(--radius-card);
  box-shadow: var(--shadow-soft);
  overflow: hidden;
  animation: fadeUp 0.5s var(--ease-premium) both;
}

/* -- Scène du court -- */
.court {
  position: relative;
  height: 180px;
  background: linear-gradient(160deg, var(--clay), var(--clay2));
  overflow: hidden;
}

.court-lines {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

.court-lines line {
  stroke: var(--chalk);
  stroke-width: 2.5;
  opacity: 0.85;
}

.out-badge {
  position: absolute;
  top: 72px;
  right: 32px;
  width: 54px;
  height: 54px;
  border: 2px dashed var(--chalk);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--chalk);
  font-size: 13px;
  font-weight: 800;
  letter-spacing: 0.06em;
  transform: rotate(-10deg);
  animation: stampIn 0.5s var(--ease-premium) 0.35s both;
}

.ball-shadow {
  position: absolute;
  left: 232px;
  bottom: 14px;
  width: 30px;
  height: 10px;
  border-radius: 50%;
  background: rgba(0, 0, 0, 0.22);
  filter: blur(1px);
  animation: ballShadow 1.8s ease-in-out infinite;
}

.ball {
  position: absolute;
  left: 220px;
  bottom: 26px;
  width: 30px;
  height: 30px;
  animation: ballBounce 1.8s ease-in-out infinite;
}

.ball svg {
  width: 100%;
  height: 100%;
}

.ball circle {
  fill: var(--lime);
  stroke: var(--clay2);
  stroke-width: 1.2;
}

.ball path {
  fill: none;
  stroke: var(--clay2);
  stroke-width: 1.4;
  opacity: 0.8;
}

@keyframes ballBounce {
  0%,
  100% {
    transform: translateY(0) scale(1, 1);
  }
  38% {
    transform: translateY(-64px) scale(1, 1);
  }
  68% {
    transform: translateY(0) scale(1.22, 0.74);
  }
  82% {
    transform: translateY(-18px) scale(1, 1);
  }
  92% {
    transform: translateY(0) scale(1.1, 0.88);
  }
}

@keyframes ballShadow {
  0%,
  100% {
    transform: scale(1);
    opacity: 0.22;
  }
  38% {
    transform: scale(0.55);
    opacity: 0.12;
  }
  68% {
    transform: scale(1);
    opacity: 0.24;
  }
  82% {
    transform: scale(0.8);
    opacity: 0.16;
  }
}

@keyframes stampIn {
  from {
    opacity: 0;
    transform: rotate(-10deg) scale(1.5);
  }
  to {
    opacity: 1;
    transform: rotate(-10deg) scale(1);
  }
}

@keyframes fadeUp {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@media (prefers-reduced-motion: reduce) {
  .notfound-card,
  .out-badge,
  .ball,
  .ball-shadow {
    animation: none !important;
  }
}

/* -- Contenu -- */
.content {
  padding: 28px 32px 36px;
  text-align: center;
}

.eyebrow {
  margin: 0 0 10px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--grey);
}

.content h1 {
  margin: 0 0 12px;
  font-size: 23px;
  line-height: 1.3;
  color: var(--green);
}

.lead {
  margin: 0 0 28px;
  font-size: 14px;
  line-height: 1.6;
  color: var(--grey);
}

.actions {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
}

.actions .btn-primary {
  display: inline-flex;
}

.back-link {
  font-size: 13px;
  font-weight: 600;
  color: var(--green);
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .ball-shadow {
  background: rgba(255, 255, 255, 0.29);
}
html.theme-night .content h1 {
  color: #fff;
}
html.theme-night .back-link {
  color: #fff;
}
</style>
