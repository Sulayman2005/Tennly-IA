<script setup>
import { ref, computed, onMounted } from 'vue'
import { api } from '@/api/client'

/**
 * Page "Actualités" (06/11/2026, demande explicite : lien dans le header à
 * côté d'Analyse/Fiabilité, "l'actualité en général sur le tennis", design
 * premium) — agrège les articles importés automatiquement par
 * App\Command\ImportTennisNewsCommand côté backend (vrais flux RSS de
 * médias reconnus, voir NewsArticle côté backend). Chaque carte n'affiche
 * jamais que titre + résumé fourni par l'éditeur + image + date : jamais
 * l'article complet, jamais un article inventé — exactement le même
 * principe que n'importe quel agrégateur d'actualités légitime (Google
 * Actualités, Flipboard…). Cliquer une carte ouvre toujours l'article
 * ORIGINAL dans un nouvel onglet (NewsArticle::$sourceUrl), jamais une page
 * Tennly qui ferait croire que l'article est hébergé ici.
 */

// Liste des sources affichées sous le titre (pilules "Sources") — en dur ici
// côté affichage uniquement ; la vraie liste des flux interrogés reste
// définie une seule fois côté backend (voir FEEDS dans
// ImportTennisNewsCommand). Déclarée en JS plutôt qu'inline dans le template
// pour éviter tout conflit de guillemets avec "L'Équipe".
const articles = ref([])
// Pilules "Sources" : déduites des articles réellement affichés (12/11/2026),
// plutôt qu'une liste en dur — une source ajoutée côté backend apparaît
// toute seule, et une source dont le flux ne répond plus disparaît.
const NEWS_SOURCES = computed(() => [...new Set(articles.value.map((a) => a.sourceName).filter(Boolean))])
const loading = ref(true)
const loadingMore = ref(false)
const error = ref(null)
const nextPagePath = ref(null)

// Images hotlinkées depuis les sites des éditeurs : certaines bloquent le
// chargement cross-origin (hotlink protection) selon le Referer envoyé — on
// envoie `referrerpolicy="no-referrer"` sur chaque <img> pour limiter ça,
// mais une image peut malgré tout échouer. Dans ce cas on bascule sur un
// aplat dégradé + icône plutôt que de laisser une icône de lien cassé.
const failedImages = ref(new Set())
function onImageError(id) {
  failedImages.value = new Set(failedImages.value).add(id)
}

// Thème visuel par source (pastille + dégradé de repli quand l'éditeur ne
// fournit aucune image) — reconnaît les 4 flux actuels sans effort
// particulier ; une source future ajoutée côté backend (voir FEEDS dans
// ImportTennisNewsCommand) retombe simplement sur le gris par défaut plutôt
// que de casser l'affichage.
// Palette Tennly (19/11/2026) : plus de couleur propre à chaque média
// (orange, rouge, jaune...) ; toutes les sources utilisent les couleurs
// Tennly — pastille vert fluo, dégradés bleu nuit / gris acier en alternance
// pour que les cartes sans image ne soient pas toutes identiques.
const TENNLY_FALLBACKS = [
  'linear-gradient(135deg, #07152d, #1d3466)',
  'linear-gradient(135deg, #1d3466, #8290a8)',
  'linear-gradient(135deg, #07152d, #2a4a85)',
  'linear-gradient(135deg, #0c2148, #4a5d80)',
]
const SOURCE_THEMES = {}
;["L'Équipe", 'Le Figaro', 'RFI', 'France Info', 'Le Monde', 'Le Parisien', '20 Minutes', 'RMC Sport'].forEach((name, i) => {
  SOURCE_THEMES[name] = { dot: '#b6ff27', bg: TENNLY_FALLBACKS[i % TENNLY_FALLBACKS.length] }
})
const DEFAULT_SOURCE_THEME = { dot: '#b6ff27', bg: TENNLY_FALLBACKS[0] }
function sourceTheme(name) {
  return SOURCE_THEMES[name] ?? DEFAULT_SOURCE_THEME
}

// Date relative courte (fr) — jamais plus précis que "il y a Xj" passé une
// semaine, où la date complète devient plus lisible qu'un compteur de jours.
function formatDate(iso) {
  const date = new Date(iso)
  const diffHours = (Date.now() - date.getTime()) / 3_600_000
  if (diffHours < 1) return 'À l’instant'
  if (diffHours < 24) return `Il y a ${Math.floor(diffHours)} h`
  const diffDays = diffHours / 24
  if (diffDays < 7) return `Il y a ${Math.floor(diffDays)} j`
  const sameYear = date.getFullYear() === new Date().getFullYear()
  return date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: sameYear ? undefined : 'numeric' })
}

async function loadInitial() {
  loading.value = true
  error.value = null
  try {
    const data = await api.get('/api/news_articles?itemsPerPage=24')
    articles.value = data['hydra:member'] ?? data['member'] ?? data
    nextPagePath.value = data['hydra:view']?.['hydra:next'] ?? data['view']?.['next'] ?? null
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

async function loadMore() {
  if (!nextPagePath.value || loadingMore.value) return
  loadingMore.value = true
  try {
    const data = await api.get(nextPagePath.value)
    articles.value = [...articles.value, ...(data['hydra:member'] ?? data['member'] ?? data)]
    nextPagePath.value = data['hydra:view']?.['hydra:next'] ?? data['view']?.['next'] ?? null
  } catch {
    // Une page suivante qui échoue n'invalide pas ce qui est déjà affiché —
    // on laisse simplement le bouton "Voir plus" réapparaître pour réessayer.
  } finally {
    loadingMore.value = false
  }
}

onMounted(loadInitial)

// Révélation au scroll — même langage visuel (fondu + léger déplacement vers
// le haut) que HomeView.vue/MatchesView.vue/ModelReliabilityView.vue, pour
// que cette nouvelle page s'inscrive dans la même passe "rendu premium".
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
</script>

<template>
  <section class="news">
    <!-- Même halo décoratif que MatchesView.vue (taches de couleur qui
         dérivent très lentement derrière le titre) pour rester dans la même
         grammaire visuelle que les autres pages publiques du site. -->
    <div class="hero-glow" aria-hidden="true">
      <span class="blob blob-a"></span>
      <span class="blob blob-b"></span>
      <span class="blob blob-c"></span>
    </div>

    <div class="page-head">
      <div class="eyebrow"><i></i>TENNIS · REVUE DE PRESSE</div>
      <h1>Toute l’<span class="accent">actualité</span> du tennis, au même endroit.</h1>
      <p class="sub">
        Les derniers articles ATP et WTA, sélectionnés automatiquement chez de vrais médias sportifs — aperçu ici,
        article complet toujours chez l’éditeur, en un clic.
      </p>
      <div class="sources-row" aria-label="Sources agrégées">
        <span class="sources-label">Sources</span>
        <span v-for="name in NEWS_SOURCES" :key="name" class="source-chip">
          <i :style="{ background: sourceTheme(name).dot }"></i>{{ name }}
        </span>
      </div>
    </div>

    <!-- Squelette de chargement (même recette shimmer que MatchesView.vue) :
         imite la forme d'une vraie carte plutôt qu'un simple "Chargement…". -->
    <div v-if="loading" class="news-grid" aria-hidden="true">
      <div v-for="n in 6" :key="n" class="news-skeleton" :style="{ animationDelay: n * 0.05 + 's' }">
        <div class="skeleton-media"></div>
        <div class="skeleton-line w-40"></div>
        <div class="skeleton-line w-90"></div>
        <div class="skeleton-line w-70"></div>
      </div>
    </div>

    <div v-else-if="error" class="state-empty">
      <div class="icon">📡</div>
      <p>Impossible de charger les actualités pour le moment.</p>
      <button type="button" class="retry-btn" @click="loadInitial">Réessayer</button>
    </div>

    <div v-else-if="!articles.length" class="state-empty">
      <div class="icon">🎾</div>
      <p>Les premières actualités arrivent très bientôt — reviens un peu plus tard.</p>
    </div>

    <template v-else>
      <div class="news-grid">
        <article
          v-for="(article, i) in articles"
          :key="article.id"
          class="news-card"
          v-reveal="(i % 6) * 70"
        >
          <a
            class="news-card-media"
            :href="article.sourceUrl"
            target="_blank"
            rel="noopener noreferrer"
            :aria-label="`Lire « ${article.title} » sur ${article.sourceName}`"
          >
            <img
              v-if="article.imageUrl && !failedImages.has(article.id)"
              :src="article.imageUrl"
              :alt="article.title"
              loading="lazy"
              referrerpolicy="no-referrer"
              @error="onImageError(article.id)"
            />
            <div v-else class="news-card-fallback" :style="{ background: sourceTheme(article.sourceName).bg }">
              <svg width="30" height="30" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <rect x="3" y="4" width="18" height="16" rx="2" stroke="#fff" stroke-width="1.6" opacity="0.85" />
                <path d="M7 8h10M7 12h10M7 16h6" stroke="#fff" stroke-width="1.6" stroke-linecap="round" opacity="0.85" />
              </svg>
            </div>
            <span class="news-source-badge">
              <i :style="{ background: sourceTheme(article.sourceName).dot }"></i>{{ article.sourceName }}
            </span>
          </a>

          <div class="news-card-body">
            <time class="news-date" :datetime="article.publishedAt">{{ formatDate(article.publishedAt) }}</time>
            <h3>{{ article.title }}</h3>
            <p v-if="article.excerpt" class="news-excerpt">{{ article.excerpt }}</p>
            <a class="news-read-link" :href="article.sourceUrl" target="_blank" rel="noopener noreferrer">
              Lire l’article complet
              <svg width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M7 17 17 7M9 7h8v8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </a>
          </div>
        </article>
      </div>

      <div v-if="nextPagePath" class="load-more-row">
        <button type="button" class="load-more-btn" :disabled="loadingMore" @click="loadMore">
          {{ loadingMore ? 'Chargement…' : 'Voir plus d’actualités' }}
        </button>
      </div>
    </template>
  </section>
</template>

<style scoped>
.news {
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
@keyframes pulse {
  0%,
  100% {
    box-shadow: 0 0 0 3px rgba(130, 144, 168, 0.25);
  }
  50% {
    box-shadow: 0 0 0 6px rgba(130, 144, 168, 0.12);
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
  .news-skeleton::after {
    animation: none;
  }
}

/* -- En-tête (même langage que MatchesView.vue) -- */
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
  background: radial-gradient(circle, var(--amber), transparent 70%);
  animation-duration: 18s;
  animation-delay: -9s;
  --drift-x: -20px;
  --drift-y: -16px;
}

.page-head {
  position: relative;
  z-index: 1;
  max-width: 660px;
  margin: 0 0 34px;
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
  animation: pulse 2.4s ease-in-out infinite;
}
.page-head h1 {
  font-size: 34px;
  font-weight: 700;
  letter-spacing: -0.02em;
  line-height: 1.1;
  margin: 0 0 12px;
  text-wrap: balance;
}
.page-head h1 .accent {
  background: linear-gradient(90deg, var(--green), #3b63b8);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}
.sub {
  font-size: 16px;
  line-height: 1.55;
  color: var(--grey);
  margin: 0 0 18px;
}

/* -- Pilules "Sources" -- */
.sources-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 8px;
}
.sources-label {
  font-size: 12px;
  font-weight: 700;
  color: var(--grey);
  text-transform: uppercase;
  letter-spacing: 0.06em;
  margin-right: 2px;
}
.source-chip {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 6px 13px;
  border-radius: 999px;
  background: var(--card);
  border: 1px solid var(--line);
  font-size: 12.5px;
  font-weight: 600;
  color: var(--ink);
}
.source-chip i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex: none;
}

/* -- États vides / erreur (même grammaire que MatchesView.vue) -- */
.state-empty {
  position: relative;
  z-index: 1;
  border: 1.5px dashed var(--line);
  border-radius: 22px;
  padding: 52px 20px;
  text-align: center;
  color: var(--grey);
}
.state-empty .icon {
  font-size: 26px;
  margin-bottom: 10px;
}
.state-empty p {
  margin: 0 0 4px;
  font-size: 14px;
}
.retry-btn {
  margin-top: 14px;
  background: var(--green);
  color: #fff;
  border: none;
  border-radius: 999px;
  padding: 10px 22px;
  font-weight: 600;
  font-size: 13.5px;
  cursor: pointer;
}

/* -- Grille d'articles -- */
.news-grid {
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 20px;
}

.news-card {
  display: flex;
  flex-direction: column;
  background: var(--bg);
  border: 1px solid var(--line);
  border-radius: 18px;
  overflow: hidden;
  transition:
    transform 0.45s var(--ease-premium),
    box-shadow 0.45s var(--ease-premium),
    border-color 0.3s ease;
}
.news-card:hover {
  transform: translateY(-7px);
  box-shadow: var(--shadow-elevated);
  border-color: transparent;
}

.news-card-media {
  position: relative;
  display: block;
  aspect-ratio: 16 / 9;
  overflow: hidden;
  background: var(--card);
}
.news-card-media img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.6s var(--ease-premium);
}
.news-card:hover .news-card-media img {
  transform: scale(1.05);
}
.news-card-fallback {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.news-source-badge {
  position: absolute;
  top: 12px;
  left: 12px;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 6px 12px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.92);
  backdrop-filter: blur(6px);
  font-size: 11.5px;
  font-weight: 700;
  color: #0d1f3d;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
}
.news-source-badge i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex: none;
}

.news-card-body {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 9px;
  padding: 18px 20px 20px;
}
.news-date {
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--grey);
}
.news-card-body h3 {
  margin: 0;
  font-size: 16px;
  line-height: 1.35;
  font-weight: 700;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.news-excerpt {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.55;
  color: var(--grey);
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.news-read-link {
  margin-top: auto;
  padding-top: 6px;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 700;
  color: var(--green);
}
.news-read-link svg {
  transition: transform 0.25s var(--ease-premium);
}
.news-card:hover .news-read-link svg {
  transform: translate(2px, -2px);
}

/* -- Squelette de chargement -- */
.news-skeleton {
  position: relative;
  overflow: hidden;
  border-radius: 18px;
  border: 1px solid var(--line);
  padding: 18px 20px 20px;
  animation: fadeUp 0.4s ease both;
}
.skeleton-media {
  aspect-ratio: 16 / 9;
  border-radius: 12px;
  background: var(--card);
  margin: -18px -20px 16px;
}
.skeleton-line {
  height: 11px;
  border-radius: 6px;
  background: var(--card);
  margin-top: 10px;
}
.skeleton-line.w-40 {
  width: 40%;
}
.skeleton-line.w-90 {
  width: 90%;
}
.skeleton-line.w-70 {
  width: 70%;
}
.news-skeleton::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(100deg, transparent 30%, rgba(255, 255, 255, 0.55) 50%, transparent 70%);
  transform: translateX(-100%);
  animation: skeletonShimmer 1.6s ease-in-out infinite;
}

/* -- Pagination -- */
.load-more-row {
  display: flex;
  justify-content: center;
  margin-top: 36px;
}
.load-more-btn {
  background: none;
  border: 1.5px solid var(--line);
  color: var(--ink);
  border-radius: 999px;
  padding: 12px 28px;
  font-weight: 600;
  font-size: 14px;
  cursor: pointer;
  transition:
    background 0.25s ease,
    border-color 0.25s ease,
    color 0.25s ease;
}
.load-more-btn:hover:not(:disabled) {
  background: var(--green);
  border-color: var(--green);
  color: #fff;
}
.load-more-btn:disabled {
  cursor: default;
  opacity: 0.6;
}

@media (max-width: 860px) {
  .news-grid {
    grid-template-columns: repeat(2, 1fr);
  }
  .page-head h1 {
    font-size: 27px;
  }
}

@media (max-width: 480px) {
  .news {
    padding: 36px 0 56px;
  }
  .news-grid {
    grid-template-columns: 1fr;
    gap: 16px;
  }
  .page-head h1 {
    font-size: 23px;
  }
  .sub {
    font-size: 14.5px;
  }
}
</style>

<style scoped>
/* ===== Palette Tennly (19/11/2026) =====
   La page gardait les anciennes couleurs (halos orange/bleu, titre en
   dégradé bleu, une couleur par média). Tout passe sur la palette :
   bleu nuit #07152D, blanc #FFFFFF, vert fluo #B6FF27, gris acier #8290A8.
   Thème clair ici ; le thème bleu nuit (téléphone en mode sombre) est
   juste en dessous, préfixé html.theme-night .news pour passer avant le
   bloc généré automatiquement. */
.blob-a {
  background: radial-gradient(circle, rgba(182, 255, 39, 0.55), transparent 70%);
}
.blob-b {
  background: radial-gradient(circle, #8290a8, transparent 70%);
}
.blob-c {
  background: radial-gradient(circle, rgba(29, 52, 102, 0.6), transparent 70%);
}
.eyebrow {
  color: #07152d;
}
.eyebrow i {
  background: #b6ff27;
  box-shadow: 0 0 0 3px rgba(182, 255, 39, 0.3);
}
/* Mot "actualité" : surligné vert fluo (effet marqueur) au lieu du dégradé bleu. */
.page-head h1 .accent {
  background: linear-gradient(transparent 58%, #b6ff27 58%, #b6ff27 92%, transparent 92%);
  -webkit-background-clip: border-box;
  background-clip: border-box;
  color: #07152d;
  padding: 0 0.06em;
}
.source-chip i {
  background: #b6ff27;
}
.news-source-badge {
  background: rgba(7, 21, 45, 0.88);
  color: #fff;
}
.news-source-badge i {
  background: #b6ff27;
}
.news-read-link {
  color: #07152d;
}
.news-card:hover {
  border-color: rgba(130, 144, 168, 0.45);
}
.retry-btn {
  background: #07152d;
  color: #fff;
}
.load-more-btn:hover:not(:disabled) {
  background: #07152d;
  border-color: #07152d;
  color: #fff;
}

/* --- Thème bleu nuit --- */
html.theme-night .news .eyebrow {
  color: #8290a8;
}
html.theme-night .news .page-head h1 .accent {
  background: none;
  color: #b6ff27;
  padding: 0;
}
html.theme-night .news .blob-c {
  background: radial-gradient(circle, rgba(130, 144, 168, 0.5), transparent 70%);
}
html.theme-night .news .news-source-badge {
  background: rgba(7, 21, 45, 0.88);
  color: #fff;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
}
html.theme-night .news .news-read-link {
  color: #b6ff27;
}
html.theme-night .news .news-card:hover {
  border-color: rgba(182, 255, 39, 0.35);
}
html.theme-night .news .retry-btn,
html.theme-night .news .load-more-btn:hover:not(:disabled) {
  background: #b6ff27;
  border-color: #b6ff27;
  color: #07152d;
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
html.theme-night .news-source-badge {
  background: rgba(14, 34, 71, 0.92);
  color: #ffffff;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.22);
}
html.theme-night .news-read-link {
  color: #fff;
}
html.theme-night .news-skeleton::after {
  background: linear-gradient(100deg, transparent 30%, rgba(14, 34, 71, 0.55) 50%, transparent 70%);
}
html.theme-night .eyebrow {
  color: #ffffff;
}
html.theme-night .news-source-badge {
  background: rgba(31, 58, 110, 0.88);
}
html.theme-night .news-read-link {
  color: #ffffff;
}
html.theme-night .retry-btn {
  background: #1f3a6e;
}
html.theme-night .load-more-btn:hover:not(:disabled) {
  background: #1f3a6e;
  border-color: rgba(255, 255, 255, 0.85);
}
</style>
