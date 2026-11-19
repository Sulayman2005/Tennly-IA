<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import MatchCard from '@/components/MatchCard.vue'

/**
 * État vide du tableau des matchs (19/11/2026, sur demande) : au lieu d'une
 * simple phrase, un bloc explicatif + du contenu RÉEL pour ne jamais laisser
 * la page vide (derniers résultats, prochains tournois, dernières actus).
 *
 * Données : les derniers résultats viennent des matchs déjà chargés par
 * MatchesView (aucune requête en plus) ; tournois et actus ne sont chargés
 * qu'au montage de ce composant, c.-à-d. uniquement quand la liste est vide.
 * Un bloc sans données (ou dont l'API ne répond pas) n'est pas affiché.
 */
const props = defineProps({
  // 'day' | 'search' | 'filters' | 'credit'
  reason: { type: String, default: 'day' },
  dayLabel: { type: String, default: '' }, // ex. "jeudi 19 novembre"
  query: { type: String, default: '' },
  nextDay: { type: Object, default: null }, // { key, label }
  showAllDates: { type: Boolean, default: false },
  recentResults: { type: Array, default: () => [] },
})
const emit = defineEmits(['go-day', 'all-dates', 'clear-search', 'clear-filters', 'credit-off', 'open'])

const head = computed(() => {
  switch (props.reason) {
    case 'credit':
      return { light: 'Les matchs à', bold: 'crédit', end: 'arrivent bientôt', sub: 'En attendant, toutes les analyses restent accessibles depuis le tableau.' }
    case 'search':
      return { light: 'Aucun match pour', bold: `« ${props.query.trim()} »`, end: '', sub: 'Vérifie l’orthographe ou cherche un autre joueur ou tournoi.' }
    case 'filters':
      return { light: 'Aucun match avec', bold: 'ces filtres', end: '', sub: 'Retire un filtre pour voir plus de matchs.' }
    default:
      return { light: 'Pas de match', bold: 'ce jour-là', end: '', sub: props.dayLabel ? `Aucun match n’est prévu le ${props.dayLabel}.` : 'Aucun match n’est prévu pour l’instant.' }
  }
})

/* ---- Prochains tournois ---- */
const tournaments = ref([])
const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
function range(start, end) {
  const a = new Date(start + 'T12:00:00')
  const b = new Date(end + 'T12:00:00')
  return a.getMonth() === b.getMonth()
    ? `${a.getDate()} – ${b.getDate()} ${monthShort.format(b)}`
    : `${a.getDate()} ${monthShort.format(a)} – ${b.getDate()} ${monthShort.format(b)}`
}
const SURFACES = { hard: 'Dur', clay: 'Terre battue', grass: 'Gazon', indoor: 'Indoor', carpet: 'Moquette' }
async function loadTournaments() {
  try {
    const data = await api.get('/api/tournament_calendar_events')
    const rows = data['hydra:member'] ?? data['member'] ?? data
    const today = new Date().toISOString().slice(0, 10)
    tournaments.value = (Array.isArray(rows) ? rows : [])
      .filter((r) => r.name && r.startDate && r.endDate && r.endDate.slice(0, 10) >= today)
      .slice(0, 6)
      .map((r) => ({
        name: r.name,
        place: r.place,
        surface: SURFACES[String(r.surface ?? '').toLowerCase()] ?? r.surface ?? '',
        dates: range(r.startDate.slice(0, 10), r.endDate.slice(0, 10)),
        ongoing: r.startDate.slice(0, 10) <= today,
      }))
  } catch {
    tournaments.value = []
  }
}

/* ---- Dernières actus (avec photo uniquement) ---- */
const news = ref([])
const failedNews = ref(new Set())
async function loadNews() {
  try {
    const data = await api.get('/api/news_articles?itemsPerPage=12')
    const rows = data['hydra:member'] ?? data['member'] ?? data
    const list = (Array.isArray(rows) ? rows : []).filter((a) => a.imageUrl && a.title && a.sourceUrl)
    // Même image pour plusieurs articles = logo du média : écartée (comme sur /actualites).
    const counts = {}
    list.forEach((a) => (counts[a.imageUrl.split('?')[0]] = (counts[a.imageUrl.split('?')[0]] ?? 0) + 1))
    news.value = list.filter((a) => counts[a.imageUrl.split('?')[0]] === 1).slice(0, 3)
  } catch {
    news.value = []
  }
}
const visibleNews = computed(() => news.value.filter((a) => !failedNews.value.has(a.id)))
function onNewsImgError(id) {
  failedNews.value = new Set(failedNews.value).add(id)
}
function ago(iso) {
  const h = (Date.now() - new Date(iso).getTime()) / 3_600_000
  if (h < 1) return 'À l’instant'
  if (h < 24) return `Il y a ${Math.floor(h)} h`
  return `Il y a ${Math.floor(h / 24)} j`
}

/* ---- Animations des cartes de résultats (19/11/2026) : comme la liste
   principale de MatchesView — apparition décalée, puis la carte grossit
   quand elle passe au centre de l'écran (classe is-focus). ---- */
const resultsEl = ref(null)
let observer = null
function observeResults() {
  if (!observer || !resultsEl.value) return
  observer.disconnect()
  resultsEl.value.querySelectorAll('.me-item').forEach((el) => observer.observe(el))
}
onMounted(() => {
  loadTournaments()
  loadNews()
  if ('IntersectionObserver' in window && !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
    observer = new IntersectionObserver(
      (entries) => entries.forEach((e) => e.target.classList.toggle('is-focus', e.isIntersecting)),
      { rootMargin: '-35% 0px -35% 0px', threshold: 0 },
    )
    nextTick(observeResults)
  }
})
watch(() => props.recentResults, () => nextTick(observeResults))
onUnmounted(() => observer?.disconnect())
</script>

<template>
  <div class="me">
    <!-- ===== Bloc principal ===== -->
    <div class="me-hero">
      <!-- Balle = le logo Tennly (même fichier que le header), qui rebondit. -->
      <div class="me-ball" aria-hidden="true">
        <img class="me-ball-dot" src="/logo-mark.png" alt="" />
        <span class="me-ball-shadow"></span>
      </div>
      <h2 class="me-title">{{ head.light }} <b>{{ head.bold }}</b> {{ head.end }}</h2>
      <p class="me-sub">{{ head.sub }}</p>

      <div class="me-actions">
        <template v-if="reason === 'day'">
          <button v-if="nextDay" type="button" class="me-btn" @click="emit('go-day', nextDay.key)">
            Voir les matchs de {{ nextDay.label }} <span aria-hidden="true">→</span>
          </button>
          <button v-if="!nextDay || showAllDates" type="button" :class="nextDay ? 'me-link' : 'me-btn'" @click="emit('all-dates')">
            Voir toutes les dates
          </button>
        </template>
        <button v-else-if="reason === 'search'" type="button" class="me-btn" @click="emit('clear-search')">Effacer la recherche</button>
        <button v-else-if="reason === 'filters'" type="button" class="me-btn" @click="emit('clear-filters')">Retirer les filtres</button>
        <button v-else-if="reason === 'credit'" type="button" class="me-btn" @click="emit('credit-off')">Voir tous les matchs</button>
      </div>
    </div>

    <!-- ===== Derniers résultats ===== -->
    <section v-if="recentResults.length" class="me-block" style="--d: 1">
      <h3 class="me-h">Derniers <b>résultats</b></h3>
      <div ref="resultsEl" class="me-results">
        <div v-for="(m, i) in recentResults" :key="m.id" class="me-item" :style="{ '--i': i }">
          <MatchCard :match="m" @open="emit('open', m)" />
        </div>
      </div>
    </section>

    <!-- ===== Prochains tournois ===== -->
    <section v-if="tournaments.length" class="me-block" style="--d: 2">
      <h3 class="me-h">Prochains <b>tournois</b></h3>
      <div class="me-rail">
        <RouterLink
          v-for="t in tournaments"
          :key="t.name + t.dates"
          class="me-tour"
          :to="{ name: 'tournament-detail', params: { name: t.name } }"
        >
          <span class="me-tour-top">
            <span v-if="t.ongoing" class="me-pill me-pill--live"><i></i>En cours</span>
            <span v-else class="me-pill">{{ t.dates }}</span>
          </span>
          <span class="me-tour-name">{{ t.name }}</span>
          <span class="me-tour-meta">{{ [t.place, t.surface].filter(Boolean).join(' · ') }}</span>
          <span v-if="t.ongoing" class="me-tour-meta">{{ t.dates }}</span>
        </RouterLink>
      </div>
    </section>

    <!-- ===== Dernières actus ===== -->
    <section v-if="visibleNews.length" class="me-block" style="--d: 3">
      <div class="me-h-row">
        <h3 class="me-h">Dernières <b>actus</b></h3>
        <RouterLink to="/actualites" class="me-more">Toute l’actualité →</RouterLink>
      </div>
      <div class="me-news">
        <a v-for="a in visibleNews" :key="a.id" class="me-news-card" :href="a.sourceUrl" target="_blank" rel="noopener noreferrer">
          <img :src="a.imageUrl" alt="" loading="lazy" @error="onNewsImgError(a.id)" />
          <span class="me-news-shade" aria-hidden="true"></span>
          <span class="me-news-body">
            <span class="me-news-meta"><b>{{ a.sourceName }}</b> · {{ ago(a.publishedAt) }}</span>
            <span class="me-news-title">{{ a.title }}</span>
          </span>
        </a>
      </div>
    </section>
  </div>
</template>

<style scoped>
/* Palette Tennly : bleu nuit #07152D, blanc, vert fluo #B6FF27, gris acier #8290A8. */
.me {
  padding: 6px 0 10px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
}

/* ---- Bloc principal ---- */
.me-hero {
  padding: 30px 20px 26px;
  border-radius: 28px;
  background: #fff;
  text-align: center;
  box-shadow: 0 2px 20px rgba(7, 21, 45, 0.06);
  animation: meUp 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.me-ball {
  position: relative;
  width: 64px;
  height: 78px;
  margin: 0 auto 14px;
}
.me-ball-dot {
  position: absolute;
  left: 12px;
  top: 0;
  width: 40px;
  height: 40px;
  object-fit: contain;
  filter: drop-shadow(0 6px 10px rgba(7, 21, 45, 0.25));
  animation: meBounce 1.3s cubic-bezier(0.5, 0, 0.5, 1) infinite;
}
.me-ball-shadow {
  position: absolute;
  left: 16px;
  bottom: 2px;
  width: 32px;
  height: 7px;
  border-radius: 50%;
  background: rgba(7, 21, 45, 0.18);
  animation: meShadow 1.3s cubic-bezier(0.5, 0, 0.5, 1) infinite;
}
@keyframes meBounce {
  0%, 100% { transform: translateY(0) scale(1.06, 0.94); }
  12% { transform: translateY(-4px) scale(1, 1); }
  50% { transform: translateY(-30px) rotate(160deg); }
}
@keyframes meShadow {
  0%, 100% { transform: scaleX(1); opacity: 1; }
  50% { transform: scaleX(0.55); opacity: 0.45; }
}
.me-title {
  margin: 0;
  font-size: 24px;
  line-height: 1.15;
  font-weight: 400;
  letter-spacing: -0.02em;
  color: #5f6b80;
  text-wrap: balance;
}
.me-title b {
  font-weight: 800;
  color: #07152d;
}
.me-sub {
  max-width: 300px;
  margin: 8px auto 0;
  font-size: 14px;
  line-height: 1.45;
  color: #5f6b80;
}
.me-actions {
  display: grid;
  justify-items: center;
  gap: 10px;
  margin-top: 18px;
}
.me-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  height: 46px;
  padding: 0 22px;
  border: 0;
  border-radius: 999px;
  background: #07152d;
  color: #fff;
  font: inherit;
  font-size: 14.5px;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.15s ease;
}
.me-btn:active { transform: scale(0.97); }
.me-link {
  border: 0;
  background: none;
  color: #07152d;
  font: inherit;
  font-size: 13.5px;
  font-weight: 600;
  text-decoration: underline;
  text-decoration-color: #b6ff27;
  text-decoration-thickness: 2px;
  text-underline-offset: 4px;
  cursor: pointer;
}

/* ---- Blocs de contenu ---- */
.me-block {
  margin-top: 30px;
  animation: meUp 0.55s cubic-bezier(0.2, 0.8, 0.2, 1) both;
  animation-delay: calc(var(--d, 0) * 0.08s + 0.1s);
}
.me-h-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
}
.me-h {
  margin: 0 4px 12px;
  font-size: 21px;
  font-weight: 400;
  letter-spacing: -0.01em;
  color: #5f6b80;
}
.me-h b {
  font-weight: 800;
  color: #07152d;
}
.me-more {
  margin-right: 4px;
  font-size: 13px;
  font-weight: 700;
  color: #07152d;
  white-space: nowrap;
}
.me-results {
  display: grid;
  gap: 0;
}
/* Mêmes animations que la liste principale (MatchesView) : apparition
   décalée, puis agrandissement au centre de l'écran. */
.me-item {
  animation: meUp 0.45s ease both;
  animation-delay: calc(var(--i, 0) * 0.06s + 0.15s);
}
.me-item :deep(.match-card) {
  box-sizing: border-box;
  min-height: 200px;
  display: flex;
  flex-direction: column;
  justify-content: center;
  padding: 26px;
  border-radius: 24px;
  transform: scale(0.94);
  will-change: transform;
  transition: transform 0.5s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.me-item.is-focus :deep(.match-card) {
  transform: scale(1.06);
}

/* Tournois : cartes horizontales qui défilent au doigt. */
.me-rail {
  display: flex;
  gap: 10px;
  margin: 0 -14px;
  padding: 2px 14px 8px;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  scroll-padding: 0 14px;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}
.me-rail::-webkit-scrollbar { display: none; }
.me-tour {
  display: flex;
  flex: none;
  flex-direction: column;
  gap: 6px;
  width: 210px;
  padding: 16px;
  border-radius: 20px;
  background: linear-gradient(145deg, #07152d, #1d3466);
  color: #fff;
  scroll-snap-align: start;
  transition: transform 0.2s ease;
}
.me-tour:active { transform: scale(0.98); }
.me-tour-top { margin-bottom: 6px; }
.me-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 10px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.12);
  font-size: 11.5px;
  font-weight: 700;
}
.me-pill--live {
  background: #b6ff27;
  color: #07152d;
}
.me-pill--live i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #07152d;
}
.me-tour-name {
  font-size: 16px;
  font-weight: 800;
  line-height: 1.2;
}
.me-tour-meta {
  font-size: 12.5px;
  color: rgba(255, 255, 255, 0.7);
}

/* Actus */
.me-news {
  display: grid;
  gap: 10px;
}
.me-news-card {
  position: relative;
  display: block;
  height: 170px;
  overflow: hidden;
  border-radius: 20px;
  background: #07152d;
  color: #fff;
  isolation: isolate;
}
.me-news-card img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 30%;
  transition: transform 0.6s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.me-news-card:active img,
.me-news-card:hover img { transform: scale(1.05); }
.me-news-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0) 30%, rgba(7, 21, 45, 0.94) 100%);
}
.me-news-body {
  position: absolute;
  left: 14px;
  right: 14px;
  bottom: 12px;
}
.me-news-meta {
  display: block;
  margin-bottom: 4px;
  font-size: 11.5px;
  color: rgba(255, 255, 255, 0.75);
}
.me-news-meta b { color: #b6ff27; font-weight: 700; }
.me-news-title {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 15px;
  font-weight: 700;
  line-height: 1.25;
}

@keyframes meUp {
  from { opacity: 0; transform: translateY(14px); }
  to { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .me-hero,
  .me-block,
  .me-ball-dot,
  .me-ball-shadow,
  .me-item { animation: none; }
  .me-item :deep(.match-card),
  .me-item.is-focus :deep(.match-card) { transform: none; }
}
@media (min-width: 900px) {
  .me-news { grid-template-columns: repeat(3, 1fr); }
  .me-rail { margin: 0; padding: 2px 0 8px; }
}

/* ===== Thème bleu nuit ===== */
html.theme-night .me-hero {
  background: rgba(130, 144, 168, 0.1);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.06);
}
html.theme-night .me-ball-shadow { background: rgba(0, 0, 0, 0.45); }
html.theme-night .me-item :deep(.match-card) { box-shadow: 0 0 0 1px rgba(130, 144, 168, 0.22); }
html.theme-night .me-item.is-focus :deep(.match-card) { box-shadow: 0 0 0 1px rgba(130, 144, 168, 0.35); }
html.theme-night .me-title,
html.theme-night .me-h { color: #9aa6bb; }
html.theme-night .me-title b,
html.theme-night .me-h b { color: #fff; }
html.theme-night .me-sub { color: #9aa6bb; }
html.theme-night .me-btn { background: #b6ff27; color: #07152d; }
html.theme-night .me-link,
html.theme-night .me-more { color: #fff; }
html.theme-night .me-more { color: #b6ff27; }
html.theme-night .me-tour {
  background: linear-gradient(145deg, rgba(130, 144, 168, 0.16), rgba(130, 144, 168, 0.06));
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.08);
}
</style>
