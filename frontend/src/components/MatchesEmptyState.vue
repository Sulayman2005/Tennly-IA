<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import MatchCard from '@/components/MatchCard.vue'

/**
 * État vide du tableau des matchs (19/11/2026, sur demande) : au lieu d'une
 * simple phrase, du contenu RÉEL (derniers matchs, prochains tournois) pour ne jamais laisser
 * la page vide (derniers résultats, prochains tournois).
 *
 * Données : les derniers résultats viennent des matchs déjà chargés par
 * MatchesView (aucune requête en plus) ; les tournois ne sont chargés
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

/* 20/11/2026 : plus de grand bloc « Pas de match ce jour-là ». Pour un jour
   sans match, la page montre directement « Derniers matchs ». Pour une
   recherche, des filtres ou le filtre Crédit, une ligne discrète explique
   pourquoi la liste est vide, avec son bouton. */
const note = computed(() => {
  switch (props.reason) {
    case 'search':
      return { text: `Aucun match pour « ${props.query.trim()} ».`, cta: 'Effacer la recherche', event: 'clear-search' }
    case 'filters':
      return { text: 'Aucun match avec ces filtres.', cta: 'Retirer les filtres', event: 'clear-filters' }
    case 'credit':
      return { text: 'Les matchs à crédit arrivent bientôt.', cta: 'Voir tous les matchs', event: 'credit-off' }
    default:
      // Filet de sécurité : jour vide ET rien d'autre à montrer.
      return tournamentsLoaded.value && !props.recentResults.length && !tournaments.value.length
        ? { text: 'Aucun match prévu ce jour-là.', cta: 'Voir toutes les dates', event: 'all-dates' }
        : null
  }
})

/* ---- Prochains tournois ---- */
const tournaments = ref([])
const tournamentsLoaded = ref(false)
const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
function range(start, end) {
  const a = new Date(start + 'T12:00:00')
  const b = new Date(end + 'T12:00:00')
  return a.getMonth() === b.getMonth()
    ? `${a.getDate()} – ${b.getDate()} ${monthShort.format(b)}`
    : `${a.getDate()} ${monthShort.format(a)} – ${b.getDate()} ${monthShort.format(b)}`
}
const SURFACES = { hard: 'Dur', dur: 'Dur', clay: 'Terre battue', terre_battue: 'Terre battue', grass: 'Gazon', gazon: 'Gazon', indoor: 'Indoor', carpet: 'Moquette' }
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
  } finally {
    tournamentsLoaded.value = true
  }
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
    <!-- ===== Ligne discrète (recherche / filtres / crédit) ===== -->
    <div v-if="note" class="me-note">
      <p class="me-note-txt">{{ note.text }}</p>
      <button type="button" class="me-note-btn" @click="emit(note.event)">{{ note.cta }}</button>
    </div>

    <!-- ===== Derniers matchs ===== -->
    <section v-if="recentResults.length" class="me-block" style="--d: 1">
      <h3 class="me-h">Derniers <b>matchs</b></h3>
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

  </div>
</template>

<style scoped>
/* Palette Tennly : bleu nuit #07152D, blanc, vert fluo #B6FF27, gris acier #8290A8. */
.me {
  padding: 6px 0 10px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
}

/* ---- Ligne discrète ---- */
.me-note {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 4px 4px 0;
  padding: 10px 6px 10px 16px;
  border-radius: 999px;
  background: rgba(7, 21, 45, 0.05);
  animation: meUp 0.4s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.me-note-txt {
  min-width: 0;
  margin: 0;
  font-size: 13.5px;
  line-height: 1.3;
  color: #5f6b80;
  overflow: hidden;
  text-overflow: ellipsis;
}
.me-note-btn {
  flex: none;
  height: 34px;
  padding: 0 14px;
  border: 0;
  border-radius: 999px;
  background: #07152d;
  color: #fff;
  font: inherit;
  font-size: 12.5px;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.15s ease;
}
.me-note-btn:active { transform: scale(0.97); }

/* ---- Blocs de contenu ---- */
.me-block {
  margin-top: 30px;
}
.me > .me-block:first-child { margin-top: 8px; }
.me-note + .me-block { margin-top: 22px; }
.me-block {
  animation: meUp 0.55s cubic-bezier(0.2, 0.8, 0.2, 1) both;
  animation-delay: calc(var(--d, 0) * 0.08s + 0.1s);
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
/* Première carte : contour bleu + "respiration", comme la première carte du
   tableau des matchs (MatchesView). */
.me-item:first-child :deep(.match-card),
.me-item.is-focus:first-child :deep(.match-card) {
  transform: none;
  box-shadow: 0 0 0 3px #4f8ef7, 0 18px 40px -18px rgba(79, 142, 247, 0.7);
  animation: meBreathe 2.2s ease-in-out infinite;
}
.me-item:first-child {
  padding-top: 8px;
}
@keyframes meBreathe {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.05); }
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


@keyframes meUp {
  from { opacity: 0; transform: translateY(14px); }
  to { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .me-note,
  .me-block,
  .me-item { animation: none; }
  .me-item :deep(.match-card),
  .me-item.is-focus :deep(.match-card) { transform: none; }
  .me-item:first-child :deep(.match-card) { animation: none; }
}
@media (min-width: 900px) {
  .me-rail { margin: 0; padding: 2px 0 8px; }
}

/* ===== Thème bleu nuit ===== */
html.theme-night .me-note {
  background: rgba(130, 144, 168, 0.12);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.06);
}
html.theme-night .me-note-txt { color: #9aa6bb; }
html.theme-night .me-note-btn { background: #b6ff27; color: #07152d; }
html.theme-night .me-item :deep(.match-card) { box-shadow: 0 0 0 1px rgba(130, 144, 168, 0.22); }
html.theme-night .me-item.is-focus :deep(.match-card) { box-shadow: 0 0 0 1px rgba(130, 144, 168, 0.35); }
html.theme-night .me-item:first-child :deep(.match-card) { box-shadow: 0 0 0 3px #4f8ef7, 0 18px 40px -18px rgba(79, 142, 247, 0.7); }
html.theme-night .me-h { color: #9aa6bb; }
html.theme-night .me-h b { color: #fff; }
html.theme-night .me-tour {
  background: linear-gradient(145deg, rgba(130, 144, 168, 0.16), rgba(130, 144, 168, 0.06));
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.08);
}
</style>
