<script setup>
import { ref, computed, onMounted } from 'vue'
import { api } from '@/api/client'
import SurfaceRoseChart from '@/components/admin/SurfaceRoseChart.vue'

// Page publique "Fiabilité du modèle" — accessible sans connexion, contrairement
// à la fiche match détaillée. Le but est de convaincre un visiteur non-abonné
// avec des chiffres vérifiables (voir GET /api/model-reliability, backend
// ModelReliabilityProvider) plutôt qu'avec une promesse marketing. Aucune
// donnée ici n'est inventée : un agrégat non calculable (échantillon nul)
// vaut `null` et s'affiche comme "pas encore assez de données".
//
// Redesign "premium" (10/09/2026) : on ne montre plus le champ technique
// `modelVersion` (ex. "xgboost-v1") — un identifiant de build interne n'aide
// en rien un visiteur à juger la fiabilité, et l'ancienne carte KPI dédiée
// est retirée du template. Le champ reste renvoyé par l'API (aucun changement
// backend nécessaire), il n'est simplement plus affiché ici.
//
// Retour au thème clair du site (09/11/2026, sur demande explicite : "pas
// dans le thème de Tennly") — la refonte sombre/technique façon terminal du
// 15/09/2026 (fond quasi noir, typographie monospace, "> prompt_", libellés
// "# nom_variable") tranchait trop avec le reste du site, entièrement en
// thème clair (voir HomeView.vue/MatchesView.vue/NewsView.vue). Mêmes
// données, mêmes principes, présentation alignée sur les autres pages
// publiques : halo de couleur + eyebrow dans le hero (comme MatchesView.vue/
// NewsView.vue), cartes blanches bordées (comme .feature-card/.block dans
// HomeView.vue), bandeau vert/lime pour les deux chiffres clés (même recette
// que .stats-band dans HomeView.vue) plutôt qu'un cadre "terminal". Toujours
// aucune donnée inventée : seul l'habillage change.
const summary = ref(null)
const loading = ref(true)
const error = ref(null)

// En dessous de ce seuil, on affiche quand même le vrai chiffre calculé mais
// avec une mention explicite "échantillon faible" — jamais en le masquant.
const LOW_SAMPLE_THRESHOLD = 5

// Révélation au scroll — même langage visuel (fondu + léger déplacement vers
// le haut) que HomeView.vue/MatchesView.vue/NewsView.vue, pour que cette page
// reste cohérente avec le reste du site.
const vReveal = {
  mounted(el, binding) {
    el.classList.add('reveal')
    if (typeof binding.value === 'number' && binding.value > 0) {
      el.style.transitionDelay = binding.value + 'ms'
    }
    if (typeof IntersectionObserver === 'undefined') {
      el.classList.add('is-visible')
      return
    }
    const io = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            el.classList.add('is-visible')
            io.unobserve(el)
          }
        })
      },
      { threshold: 0.15, rootMargin: '0px 0px -40px 0px' },
    )
    io.observe(el)
  },
}

function prefersReducedMotion() {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}

// Compteurs animés (même utilitaire que HomeView.vue) : la cible est toujours
// exactement la valeur réelle reçue de l'API — jamais un chiffre inventé, on
// anime seulement l'ARRIVÉE de la vraie donnée.
function animateTo(targetRef, finalValue, duration = 1300) {
  if (finalValue === null || finalValue === undefined) return
  if (prefersReducedMotion()) {
    targetRef.value = finalValue
    return
  }
  const start = performance.now()
  function tick(now) {
    const t = Math.min(1, (now - start) / duration)
    const eased = 1 - Math.pow(1 - t, 3)
    targetRef.value = finalValue * eased
    if (t < 1) requestAnimationFrame(tick)
    else targetRef.value = finalValue
  }
  requestAnimationFrame(tick)
}
const animAccuracy = ref(0)
const animMatchesCount = ref(0)

const heroAccuracy = computed(() => {
  if (!summary.value || summary.value.overallAccuracy === null) return '—'
  return animAccuracy.value.toFixed(1).replace('.', ',') + ' %'
})
const heroMatchesCount = computed(() => {
  if (!summary.value) return '—'
  return new Intl.NumberFormat('fr-FR').format(Math.round(animMatchesCount.value))
})

onMounted(async () => {
  try {
    summary.value = await api.get('/api/model-reliability')
    // Léger décalage pour démarrer le compteur pile quand le bandeau de
    // chiffres entre en scène (voir animation-delay côté CSS) plutôt qu'avant,
    // invisible.
    setTimeout(() => {
      animateTo(animAccuracy, summary.value.overallAccuracy)
      animateTo(animMatchesCount, summary.value.finishedMatchesWithPredictionCount, 1600)
    }, 300)
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <section class="reliability">
    <!-- Même halo décoratif que MatchesView.vue/NewsView.vue (taches de
         couleur qui dérivent très lentement derrière le titre) pour rester
         dans la même grammaire visuelle que les autres pages publiques. -->
    <div class="hero-glow" aria-hidden="true">
      <span class="blob blob-a"></span>
      <span class="blob blob-b"></span>
      <span class="blob blob-c"></span>
    </div>

    <div class="page-head">
      <div class="eyebrow"><i></i>TENNIS · FIABILITÉ DU MODÈLE</div>
      <h1>Un modèle qu'on peut <span class="accent">vérifier</span>, pas une boîte noire</h1>
      <p class="sub">
        Chaque chiffre de cette page vient de la comparaison réelle entre ce que notre modèle a annoncé et ce qui
        s'est effectivement passé, sur les matchs déjà terminés. Pas d'exemple choisi, pas de moyenne habillée : soit
        l'échantillon existe et le chiffre est là, soit il n'existe pas encore et on l'affiche tel quel.
      </p>

      <!-- Même recette que .stats-band dans HomeView.vue (bandeau dégradé
           vert/lime, chiffres en grand) plutôt que l'ancien cadre "terminal"
           — pour que les deux chiffres clés de cette page restent dans le
           même langage visuel que ceux déjà mis en avant sur l'accueil. -->
      <div v-if="!loading && !error" class="readout" v-reveal="0">
        <div class="readout-cell">
          <div class="readout-num">{{ heroAccuracy }}</div>
          <div class="readout-label">Taux de réussite global</div>
        </div>
        <div class="readout-sep" aria-hidden="true"></div>
        <div class="readout-cell">
          <div class="readout-num">{{ heroMatchesCount }}</div>
          <div class="readout-label">Matchs terminés analysés</div>
        </div>
      </div>
    </div>

    <!-- Squelette de chargement — même recette shimmer que NewsView.vue/
         MatchesView.vue (imite la forme du contenu réel). -->
    <div v-if="loading" class="skeleton-block" aria-hidden="true">
      <div class="skeleton-tile skeleton-readout"></div>
      <div class="skeleton-row">
        <div class="skeleton-tile"></div>
        <div class="skeleton-tile"></div>
      </div>
    </div>

    <div v-else-if="error" class="state-empty">
      <div class="icon">📡</div>
      <p>Impossible de charger les statistiques de fiabilité pour le moment.</p>
    </div>

    <template v-else>
      <div v-if="summary.finishedMatchesWithPredictionCount === 0" class="state-empty" v-reveal>
        <div class="icon">📊</div>
        <p>
          Aucun match terminé avec une analyse associée pour l'instant — ces statistiques apparaîtront dès les
          premiers résultats enregistrés.
        </p>
      </div>

      <template v-else>
        <section class="block" v-reveal>
          <div class="block-head">
            <div class="eyebrow"><i></i>PRÉCISION PAR SURFACE</div>
            <h2>Le modèle est-il aussi fiable partout ?</h2>
          </div>
          <p class="block-sub">
            Chaque surface a son propre historique, donc sa propre fiabilité mesurée séparément.
          </p>
          <SurfaceRoseChart :by-surface="summary.accuracyBySurface" :overall="summary.overallAccuracy" />
        </section>

        <section class="block" v-reveal="80">
          <div class="block-head">
            <div class="eyebrow"><i></i>CALIBRATION</div>
            <h2>La confiance annoncée correspond-elle au résultat réel ?</h2>
          </div>
          <p class="block-sub">
            Quand le modèle annonce "70 % de confiance" pour un joueur, ce joueur devrait effectivement gagner
            environ 70 % du temps sur un grand nombre de cas. Ce tableau compare, tranche par tranche, la confiance
            moyenne annoncée à la victoire réelle du favori.
          </p>

          <div class="calibration">
            <div class="calibration-head">
              <span>Confiance</span>
              <span>Résultat réel</span>
              <span>Échantillon</span>
            </div>
            <div v-for="bucket in summary.calibrationBuckets" :key="bucket.rangeLabel" class="calibration-row">
              <span class="range-label">{{ bucket.rangeLabel }}</span>
              <div class="bars" v-if="bucket.sampleSize > 0">
                <div class="bar-row">
                  <div class="bar-track">
                    <div class="bar predicted" :style="{ width: bucket.predictedAvg + '%' }"></div>
                  </div>
                  <span class="bar-value">{{ bucket.predictedAvg }}%</span>
                </div>
                <div class="bar-row">
                  <div class="bar-track">
                    <div class="bar actual" :style="{ width: bucket.actualWinRate + '%' }"></div>
                  </div>
                  <span class="bar-value">{{ bucket.actualWinRate }}%</span>
                </div>
              </div>
              <span v-else class="no-data">Pas encore de match</span>
              <span class="sample" :class="{ low: bucket.sampleSize > 0 && bucket.sampleSize < LOW_SAMPLE_THRESHOLD }">
                {{ bucket.sampleSize }}
                <span v-if="bucket.sampleSize > 0 && bucket.sampleSize < LOW_SAMPLE_THRESHOLD" class="warn-tag">faible</span>
              </span>
            </div>
          </div>

          <div class="legend">
            <span><i class="dot predicted"></i>Confiance annoncée par le modèle</span>
            <span><i class="dot actual"></i>Victoire réelle du favori</span>
          </div>
        </section>
      </template>
    </template>

    <section class="method" v-reveal="120">
      <div class="section-head center">
        <div class="eyebrow" style="justify-content: center"><i></i>MÉTHODE</div>
        <h2>Comment ces analyses sont calculées</h2>
        <p>Trois principes, appliqués sans exception, pour que chaque chiffre plus haut reste vérifiable.</p>
      </div>

      <div class="pillar-row">
        <div class="pillar-card" v-reveal="0">
          <div class="fi">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
              <path d="M4 19V10M10 19V5M16 19V13M22 19V8" stroke="#fff" stroke-width="2" stroke-linecap="round" />
            </svg>
          </div>
          <h3>Un Elo réel, par joueur et par surface</h3>
          <p>Recalculé chronologiquement sur l'historique ATP — jamais une estimation générique.</p>
        </div>
        <div class="pillar-card" v-reveal="90">
          <div class="fi">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
              <path d="M3 12h4l2.5 7L13 5l2.5 7H21" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
          <h3>De vraies statistiques de jeu</h3>
          <p>Aces, pourcentage de premier service, balles de break — extraites des scores réels, jamais de moyennes de circuit.</p>
        </div>
        <div class="pillar-card" v-reveal="180">
          <div class="fi">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
              <path d="M3 3l18 18M10.6 10.6a3 3 0 004.24 4.24M9.9 4.24A9.5 9.5 0 0112 4c5 0 9 4 10 8-.3 1.1-.86 2.2-1.6 3.2M6.1 6.1C4.1 7.5 2.6 9.6 2 12c.6 2 2 3.9 3.9 5.3" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
          <h3>Le silence plutôt que l'invention</h3>
          <p>Quand l'échantillon est trop petit pour un signal donné, il n'apparaît simplement pas dans l'analyse.</p>
        </div>
      </div>

      <p class="disclaimer">
        Ces analyses sont un outil d'aide à la compréhension du jeu, pas une garantie de résultat — aucune analyse,
        aussi fiable soit-elle historiquement, ne prédit un match individuel avec certitude.
      </p>
    </section>
  </section>
</template>

<style scoped>
/* ------------------------------------------------------------------
   SurfaceRoseChart.vue (composant partagé) lit ses couleurs de grille via
   --admin-bg/--admin-card : ces deux tokens n'existent pas dans tokens.css
   (ils ne servent qu'au back-office à l'origine), on les redéfinit donc ici,
   en clair, pour que le radar reste lisible sur fond blanc. Tout le reste
   (--ink, --grey, --card, --line, --green, --lime, --blue...) vient
   simplement de tokens.css, comme sur les autres pages publiques — plus de
   thème local à part. */
.reliability {
  --admin-bg: var(--bg);
  --admin-card: var(--card);

  position: relative;
  padding: 48px 0 72px;
}

@keyframes fadeUp {
  from {
    opacity: 0;
    transform: translateY(16px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
@keyframes drift {
  0% {
    transform: translate(0, 0) scale(1);
  }
  50% {
    transform: translate(var(--drift-x, 24px), var(--drift-y, -18px)) scale(1.08);
  }
  100% {
    transform: translate(0, 0) scale(1);
  }
}
@keyframes skeletonShimmer {
  to {
    transform: translateX(100%);
  }
}

/* -- Révélation au scroll (v-reveal) — même recette que HomeView.vue -- */
.reveal {
  opacity: 0;
  transform: translateY(22px);
  transition:
    opacity 0.7s var(--ease-premium),
    transform 0.7s var(--ease-premium);
}
.reveal.is-visible {
  opacity: 1;
  transform: translateY(0);
}

@media (prefers-reduced-motion: reduce) {
  .reveal {
    transition-duration: 0.001ms !important;
    opacity: 1;
    transform: none;
  }
  .blob {
    animation: none !important;
  }
  .skeleton-tile::after {
    animation: none;
  }
}

/* -- En-tête -- */
.hero-glow {
  position: absolute;
  top: -60px;
  left: -10%;
  right: -10%;
  height: 340px;
  z-index: 0;
  overflow: hidden;
  pointer-events: none;
}
.blob {
  position: absolute;
  border-radius: 50%;
  filter: blur(60px);
  opacity: 0.35;
  animation: drift 16s ease-in-out infinite;
}
.blob-a {
  width: 320px;
  height: 320px;
  top: -80px;
  left: 2%;
  background: radial-gradient(circle, var(--lime), transparent 70%);
  --drift-x: 30px;
  --drift-y: 14px;
}
.blob-b {
  width: 280px;
  height: 280px;
  top: -40px;
  left: 32%;
  background: radial-gradient(circle, var(--blue), transparent 70%);
  animation-duration: 20s;
  animation-delay: -4s;
  --drift-x: -26px;
  --drift-y: 20px;
}
.blob-c {
  width: 260px;
  height: 260px;
  top: 10px;
  right: 6%;
  background: radial-gradient(circle, var(--green), transparent 70%);
  animation-duration: 18s;
  animation-delay: -9s;
  --drift-x: -20px;
  --drift-y: -16px;
}

.page-head {
  position: relative;
  z-index: 1;
  max-width: 660px;
  margin: 0 auto 0;
  text-align: center;
}
.eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--green);
  margin: 0 0 14px;
}
.eyebrow i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--lime);
  box-shadow: 0 0 0 3px rgba(130, 144, 168, 0.25);
}

.page-head h1 {
  font-size: 34px;
  font-weight: 700;
  letter-spacing: -0.02em;
  line-height: 1.15;
  margin: 0 0 14px;
  text-wrap: balance;
}
.page-head h1 .accent {
  background: linear-gradient(90deg, var(--green), #3b63b8);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}
.page-head .sub {
  font-size: 16px;
  line-height: 1.6;
  color: var(--grey);
  margin: 0 auto;
}

/* -- Bandeau des deux chiffres clés — même recette que .stats-band dans
   HomeView.vue (dégradé vert profond, chiffres en lime) pour rester dans le
   même langage que l'accueil plutôt qu'un cadre "terminal" isolé. */
.readout {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  background: linear-gradient(120deg, var(--green), var(--green2) 70%, #07152d);
  color: #fff;
  border-radius: 24px;
  padding: 32px 36px;
  margin: 36px auto 0;
  display: inline-flex;
  align-items: center;
  gap: 40px;
  box-shadow: var(--shadow-elevated);
}
.readout::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: radial-gradient(700px 260px at 85% -10%, rgba(130, 144, 168, 0.16), transparent 65%);
}
.readout-cell {
  text-align: center;
}
.readout-num {
  font-size: clamp(30px, 4vw, 42px);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--lime);
  font-variant-numeric: tabular-nums;
  line-height: 1;
}
.readout-label {
  margin-top: 9px;
  font-size: 12.5px;
  color: rgba(255, 255, 255, 0.78);
  line-height: 1.4;
}
.readout-sep {
  width: 1px;
  align-self: stretch;
  background: rgba(255, 255, 255, 0.16);
}

.state-empty {
  position: relative;
  z-index: 1;
  border: 1.5px dashed var(--line);
  border-radius: 22px;
  padding: 52px 20px;
  text-align: center;
  color: var(--grey);
  max-width: 560px;
  margin: 40px auto 0;
}
.state-empty .icon {
  font-size: 26px;
  margin-bottom: 10px;
}
.state-empty p {
  margin: 0;
  font-size: 14px;
  line-height: 1.6;
}

/* -- Squelette de chargement -- */
.skeleton-block {
  position: relative;
  z-index: 1;
  margin-top: 36px;
}
.skeleton-tile {
  position: relative;
  overflow: hidden;
  border-radius: 20px;
  background: var(--card);
  border: 1px solid var(--line);
  animation: fadeUp 0.4s ease both;
}
.skeleton-tile.skeleton-readout {
  height: 110px;
  max-width: 440px;
  margin: 0 auto 20px;
}
.skeleton-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
  margin-top: 20px;
}
.skeleton-row .skeleton-tile {
  height: 240px;
}
.skeleton-tile::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(100deg, transparent 30%, rgba(255, 255, 255, 0.55) 50%, transparent 70%);
  transform: translateX(-100%);
  animation: skeletonShimmer 1.6s ease-in-out infinite;
}

/* -- Cartes "bloc" (précision par surface / calibration) — même recette que
   .feature-card dans HomeView.vue (carte blanche bordée, légère élévation au
   survol) plutôt que l'ancien panneau sombre. */
.block {
  position: relative;
  z-index: 1;
  background: var(--bg);
  border: 1px solid var(--line);
  border-radius: 22px;
  padding: 32px;
  margin: 24px auto 0;
  max-width: 760px;
  transition:
    box-shadow 0.45s var(--ease-premium),
    transform 0.45s var(--ease-premium),
    border-color 0.3s ease;
}
.block:hover {
  box-shadow: var(--shadow-elevated);
  transform: translateY(-4px);
  border-color: transparent;
}

.block-head {
  text-align: left;
}
.block-head .eyebrow {
  margin-bottom: 10px;
}
.block h2 {
  font-size: 20px;
  font-weight: 700;
  letter-spacing: -0.01em;
  margin: 0;
  text-wrap: balance;
}
.block-sub {
  font-size: 14px;
  color: var(--grey);
  line-height: 1.6;
  margin: 10px 0 24px;
  max-width: 560px;
}

.calibration-head {
  display: grid;
  grid-template-columns: 76px 1fr 90px;
  gap: 16px;
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--grey);
  padding-bottom: 10px;
  border-bottom: 1px solid var(--line);
}

.calibration-row {
  display: grid;
  grid-template-columns: 76px 1fr 90px;
  gap: 16px;
  align-items: center;
  padding: 14px 10px;
  margin: 0 -10px;
  border-radius: 12px;
  border-bottom: 1px solid var(--line);
  transition: background 0.25s ease;
}
.calibration-row:hover {
  background: var(--card);
}
.calibration-row:last-child {
  border-bottom: none;
}

.range-label {
  font-weight: 700;
  font-size: 13.5px;
  color: var(--ink);
  font-variant-numeric: tabular-nums;
}

.bars {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.bar-row {
  display: flex;
  align-items: center;
  gap: 10px;
}
.bar-track {
  position: relative;
  flex: 1;
  height: 8px;
  background: var(--card);
  border-radius: 999px;
  overflow: hidden;
}
.bar {
  height: 100%;
  border-radius: 999px;
  transition: width 1s var(--ease-premium);
}
.bar.predicted {
  background: var(--blue);
}
.bar.actual {
  background: var(--green);
}
.bar-value {
  flex: none;
  width: 38px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--ink);
  font-variant-numeric: tabular-nums;
  text-align: right;
}

.no-data {
  font-size: 12.5px;
  color: var(--grey);
  font-style: italic;
}

.sample {
  font-size: 13px;
  color: var(--grey);
  text-align: right;
  font-variant-numeric: tabular-nums;
}

.warn-tag {
  display: inline-block;
  margin-left: 4px;
  font-size: 9.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--amber);
  background: rgba(255, 159, 10, 0.14);
  border: 1px solid rgba(255, 159, 10, 0.3);
  border-radius: 6px;
  padding: 1px 6px;
}

.legend {
  display: flex;
  gap: 20px;
  margin-top: 18px;
  font-size: 12.5px;
  color: var(--grey);
  flex-wrap: wrap;
}
.legend span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}
.dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  display: inline-block;
  flex: none;
}
.dot.predicted {
  background: var(--blue);
}
.dot.actual {
  background: var(--green);
}

/* -- Méthode -- */
.method {
  position: relative;
  z-index: 1;
  padding: 56px 0 0;
}
.section-head {
  max-width: 600px;
  margin: 0 0 40px;
}
.section-head.center {
  margin-left: auto;
  margin-right: auto;
  text-align: center;
}
.section-head h2 {
  font-size: 28px;
  line-height: 1.15;
  font-weight: 700;
  letter-spacing: -0.015em;
  margin: 0 0 12px;
  text-wrap: balance;
}
.section-head p {
  font-size: 15px;
  color: var(--grey);
  margin: 0;
  line-height: 1.55;
}

.pillar-row {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
  margin-bottom: 28px;
}
.pillar-card {
  background: var(--bg);
  border: 1px solid var(--line);
  border-radius: 18px;
  padding: 24px;
  transition:
    transform 0.45s var(--ease-premium),
    box-shadow 0.45s var(--ease-premium),
    border-color 0.3s ease;
}
.pillar-card:hover {
  transform: translateY(-7px);
  box-shadow: var(--shadow-elevated);
  border-color: transparent;
}
.pillar-card .fi {
  width: 38px;
  height: 38px;
  border-radius: 11px;
  background: linear-gradient(135deg, var(--green), #2e4ea0);
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 16px;
  transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.pillar-card:hover .fi {
  transform: scale(1.1) rotate(-6deg);
}
.pillar-card h3 {
  font-size: 15px;
  margin: 0 0 8px;
  text-wrap: balance;
}
.pillar-card p {
  font-size: 13.5px;
  color: var(--grey);
  line-height: 1.55;
  margin: 0;
}

.disclaimer {
  font-size: 13px;
  color: var(--grey);
  text-align: center;
  max-width: 620px;
  margin: 0 auto;
  line-height: 1.6;
}

@media (max-width: 860px) {
  .reliability {
    padding: 40px 0 60px;
  }
}

@media (max-width: 720px) {
  .page-head h1 {
    font-size: 27px;
  }
  .readout {
    width: 100%;
    padding: 26px 20px;
  }
  .block {
    padding: 24px 20px;
  }
  .calibration-head {
    display: none;
  }
  .calibration-row {
    grid-template-columns: 1fr;
    gap: 10px;
    padding: 16px 10px;
  }
  .sample {
    text-align: left;
  }
  .pillar-row {
    grid-template-columns: 1fr;
  }
  .skeleton-row {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 480px) {
  .readout {
    flex-direction: column;
    gap: 18px;
    padding: 24px;
  }
  .readout-sep {
    display: none;
  }
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .eyebrow {
  color: #fff;
}
html.theme-night .skeleton-tile::after {
  background: linear-gradient(100deg, transparent 30%, rgba(14, 34, 71, 0.55) 50%, transparent 70%);
}
</style>
