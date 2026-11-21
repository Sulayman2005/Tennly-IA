<script setup>
// Page 404 (21/11/2026) : même style que la carte « à la une » du tableau des
// matchs — photo premium en haut (zoom lent), texte sur fond bleu nuit en
// dessous, Montserrat avec contraste fin / gras, bouton blanc.
import { RouterLink } from 'vue-router'
</script>

<template>
  <div class="nf">
    <article class="nf-card">
      <div class="nf-media" aria-hidden="true">
        <img class="nf-photo" src="/images/courts-aerial.jpg" alt="" />
        <div class="nf-shade"></div>
        <span class="nf-404">404</span>
        <span class="nf-out"><i></i>Out</span>
      </div>

      <div class="nf-body">
        <p class="nf-kicker">Erreur 404</p>
        <h1>La balle est <b>sortie</b> du court.</h1>
        <p class="nf-lead">
          Cette page n'existe pas ou a été déplacée. Retrouve les matchs du moment ou repars de l'accueil.
        </p>
        <RouterLink class="nf-cta" :to="{ name: 'matches' }">
          <span>Voir les matchs</span>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8" /></svg>
        </RouterLink>
        <RouterLink class="nf-back" :to="{ name: 'home' }">Retour à l'accueil</RouterLink>
      </div>
    </article>
  </div>
</template>

<style scoped>
.nf {
  display: grid;
  place-items: center;
  min-height: calc(100vh - 160px);
  padding: 20px 14px 56px;
}
.nf-card {
  width: 100%;
  max-width: 520px;
  overflow: hidden;
  isolation: isolate;
  border-radius: 28px;
  background: #0e2247;
  color: #fff;
  box-shadow: 0 24px 50px -28px rgba(7, 21, 45, 0.6);
  animation: nfIn 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes nfIn {
  from { opacity: 0; transform: translateY(14px) scale(0.98); }
  to { opacity: 1; transform: none; }
}

/* ----- Photo ----- */
.nf-media {
  position: relative;
  height: 240px;
  overflow: hidden;
}
.nf-photo {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  animation: nfKenBurns 16s ease-in-out infinite alternate;
}
@keyframes nfKenBurns {
  from { transform: scale(1.04); }
  to { transform: scale(1.16) translate(-2%, -2%); }
}
.nf-shade {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(180deg, rgba(7, 21, 45, 0.15) 0%, rgba(7, 21, 45, 0.35) 55%, #0e2247 100%);
}
.nf-404 {
  position: absolute;
  left: 50%;
  bottom: 18px;
  transform: translateX(-50%);
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(84px, 30vw, 132px);
  font-weight: 800;
  line-height: 1;
  letter-spacing: -0.04em;
  color: rgba(255, 255, 255, 0.94);
  text-shadow: 0 14px 40px rgba(7, 21, 45, 0.55);
  animation: nfFloat 4s ease-in-out infinite;
}
@keyframes nfFloat {
  0%, 100% { transform: translate(-50%, 0); }
  50% { transform: translate(-50%, -6px); }
}
.nf-out {
  position: absolute;
  top: 16px;
  right: 16px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 14px;
  border-radius: 999px;
  background: rgba(7, 21, 45, 0.45);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.2);
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.16em;
  text-transform: uppercase;
}
.nf-out i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #ff453a;
  box-shadow: 0 0 0 0 rgba(255, 69, 58, 0.6);
  animation: nfPulse 1.6s ease-out infinite;
}
@keyframes nfPulse {
  to { box-shadow: 0 0 0 8px rgba(255, 69, 58, 0); }
}

/* ----- Texte ----- */
.nf-body {
  padding: 6px 24px 28px;
  text-align: center;
}
.nf-body > * {
  animation: nfUp 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.nf-body > :nth-child(2) { animation-delay: 0.06s; }
.nf-body > :nth-child(3) { animation-delay: 0.12s; }
.nf-body > :nth-child(4) { animation-delay: 0.18s; }
.nf-body > :nth-child(5) { animation-delay: 0.24s; }
@keyframes nfUp {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: none; }
}
.nf-kicker {
  margin: 0 0 10px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.16em;
  text-transform: uppercase;
  color: #8290a8;
}
.nf-body h1 {
  margin: 0;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(26px, 7.4vw, 34px);
  font-weight: 300;
  line-height: 1.15;
  letter-spacing: -0.02em;
}
.nf-body h1 b {
  font-weight: 800;
}
.nf-lead {
  max-width: 24em;
  margin: 14px auto 0;
  font-size: 14.5px;
  line-height: 1.55;
  color: rgba(255, 255, 255, 0.7);
}
.nf-cta {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 58px;
  margin: 24px 0 0;
  border-radius: 999px;
  background: #fff;
  color: #07152d;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 15px;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  text-decoration: none;
  transition: transform 0.2s ease;
}
.nf-cta:active {
  transform: scale(0.98);
}
.nf-cta svg {
  position: absolute;
  right: 24px;
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.4;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.nf-back {
  display: inline-block;
  margin-top: 16px;
  font-size: 14px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.75);
  text-decoration: none;
}
.nf-back:hover {
  color: #fff;
}

@media (prefers-reduced-motion: reduce) {
  .nf-card,
  .nf-photo,
  .nf-404,
  .nf-out i,
  .nf-body > * {
    animation: none;
  }
}
</style>
