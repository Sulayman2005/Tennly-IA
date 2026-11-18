<script setup>
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import { useFreeSampleStore } from '@/stores/freeSample'
import SplitBar from '@/components/ui/SplitBar.vue'
import SurfaceTag from '@/components/ui/SurfaceTag.vue'
import TIcon from '@/components/ui/TIcon.vue'

/*
 * Accueil, refonte « feuille de match » (18/11/2026). Tout vient de l'API :
 * - match mis en avant : le match offert au visiteur (GET /api/free-sample-match
 *   puis /api/predictions/{id}, ouvert par FreeTrialVoter), ou pour un abonné
 *   le premier match à venir dont la prédiction est visible ;
 * - bilan : GET /api/model-reliability (réussite globale, par surface, calibration) ;
 * - matchs à venir et derniers résultats : GET /api/tennis_matches ;
 * - « favori vainqueur » : ids fournis par GET /api/stats (recentWinMatchIds).
 * Un bloc sans donnée est masqué, jamais rempli avec un chiffre inventé.
 */

const auth = useAuthStore()
const freeSample = useFreeSampleStore()

const listOf = (data) => data?.['hydra:member'] ?? data?.member ?? (Array.isArray(data) ? data : [])
const lastName = (name) => (name ?? '').split(' ').at(-1)
const fmtPct = (v) => (v == null ? '—' : `${Number(v).toFixed(1).replace('.', ',')} %`)
const fmtInt = (v) => (v == null ? '—' : new Intl.NumberFormat('fr-FR').format(Math.round(v)))

function whenLabel(iso) {
  const d = new Date(iso)
  const time = d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
  if (d.toDateString() === new Date().toDateString()) return `Auj. ${time}`
  return `${d.toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' })} ${time}`
}

/* --- Matchs à venir et résultats ----------------------------------- */
const upcoming = ref([])
const results = ref([])

async function loadMatches() {
  const nowIso = encodeURIComponent(new Date().toISOString())
  const [live, scheduled, finished] = await Promise.allSettled([
    api.get('/api/tennis_matches?status=live&order[scheduledAt]=asc&itemsPerPage=10'),
    api.get(`/api/tennis_matches?status=scheduled&scheduledAt[strictly_after]=${nowIso}&order[scheduledAt]=asc&order[id]=asc&itemsPerPage=30`),
    api.get('/api/tennis_matches?status[]=finished&order[scheduledAt]=desc&order[id]=desc&itemsPerPage=6'),
  ])
  const ok = (r) => (r.status === 'fulfilled' ? listOf(r.value) : [])
  upcoming.value = [...ok(live), ...ok(scheduled)].filter((m) => m?.playerA && m?.playerB)
  results.value = ok(finished).filter((m) => m?.playerA && m?.playerB)
}

const boardMatches = computed(() => upcoming.value.slice(0, 6))

/* --- Match mis en avant -------------------------------------------- */
const featured = ref(null) // { match, favoriteId, probabilityFavorite, offered }

function toFeatured(match, prediction, offered) {
  if (!prediction?.favoritePlayer || typeof prediction.probabilityFavorite !== 'number') return null
  return { match, favoriteId: prediction.favoritePlayer.id, probabilityFavorite: prediction.probabilityFavorite, offered }
}

async function loadFeatured() {
  // Abonné / admin : la prédiction est déjà dans la liste.
  const visible = upcoming.value.find((m) => m.prediction?.favoritePlayer)
  if (visible) {
    featured.value = toFeatured(visible, visible.prediction, false)
    return
  }
  // Visiteur : son match offert, s'il n'est pas terminé.
  await freeSample.fetchFreeSampleMatch()
  if (!freeSample.match?.id) return
  try {
    const match = await api.get(`/api/tennis_matches/${freeSample.match.id}`)
    if (!match?.prediction?.id || !['scheduled', 'live'].includes(match.status)) return
    const prediction = await api.get(`/api/predictions/${match.prediction.id}`)
    featured.value = toFeatured(match, prediction, true)
  } catch {
    featured.value = null
  }
}

const featuredPctA = computed(() => {
  const f = featured.value
  if (!f) return 50
  const p = f.favoriteId === f.match.playerA.id ? f.probabilityFavorite : 1 - f.probabilityFavorite
  return p * 100
})

/* --- Bilan du modèle ----------------------------------------------- */
const reliability = ref(null)
const recentWinIds = ref(new Set())

async function loadRecord() {
  const [rel, stats] = await Promise.allSettled([api.get('/api/model-reliability'), api.get('/api/stats')])
  if (rel.status === 'fulfilled') reliability.value = rel.value
  if (stats.status === 'fulfilled') recentWinIds.value = new Set(stats.value?.recentWinMatchIds ?? [])
}

const SURFACE_ORDER = ['dur', 'terre_battue', 'gazon', 'indoor']
const bySurface = computed(() =>
  [...(reliability.value?.accuracyBySurface ?? [])]
    .filter((s) => s.sampleSize > 0)
    .sort((a, b) => SURFACE_ORDER.indexOf(a.surface) - SURFACE_ORDER.indexOf(b.surface)),
)
const calibration = computed(() =>
  (reliability.value?.calibrationBuckets ?? []).filter((b) => b.sampleSize >= 20 && b.actualWinRate != null),
)
const hasRecord = computed(() => reliability.value?.overallAccuracy != null)

/* --- Questions ----------------------------------------------------- */
const faqs = [
  {
    q: "Qu'est-ce qui est gratuit ?",
    a: "La liste des matchs, les résultats et le bilan du modèle. Tu as aussi un match offert avec son analyse complète. Pour les autres matchs, les probabilités et leurs raisons sont réservées aux abonnés.",
  },
  {
    q: 'Sur quoi repose une probabilité ?',
    a: "Sur l'historique réel des joueurs : Elo par surface, forme récente, service, retour, repos et face-à-face. Quand l'échantillon est trop petit pour un facteur, il n'est pas utilisé.",
  },
  {
    q: 'Est-ce un site de paris ?',
    a: "Non. Tennly aide à comprendre un match. Ce n'est pas un conseil de pari et aucun résultat n'est garanti.",
  },
  {
    q: 'Comment savoir si le modèle est fiable ?',
    a: 'Chaque probabilité publiée est comparée au résultat réel. Le bilan complet, par surface et par niveau de confiance, est public.',
    link: { name: 'model-reliability', label: 'Voir le bilan' },
  },
]

onMounted(async () => {
  loadRecord()
  await loadMatches()
  loadFeatured()
})
</script>

<template>
  <div class="home">
    <!-- 1. Feuille d'ouverture : titre, match mis en avant, bilan -->
    <section class="sheet" aria-labelledby="home-title">
      <h1 id="home-title" class="title">
        Les chances de chaque joueur, <span class="title-soft">match par match.</span>
      </h1>
      <p class="lead">
        Pour chaque match ATP et WTA, Tennly calcule une probabilité de victoire à partir de l'historique réel :
        Elo par surface, forme, service, retour, face-à-face. Et publie son bilan.
      </p>
      <div class="actions">
        <RouterLink to="/matchs" class="t-btn t-btn--lime">
          Voir les matchs du jour <TIcon name="arrow-right" />
        </RouterLink>
        <RouterLink v-if="!auth.isAuthenticated" :to="{ name: 'inscription' }" class="t-btn t-btn--ghost">
          Créer un compte gratuit
        </RouterLink>
      </div>

      <div v-if="featured || hasRecord" class="sheet-grid">
        <article v-if="featured" class="panel featured" :class="{ 'panel--solo': !hasRecord }">
          <header class="panel-head">
            <span>{{ featured.offered ? 'Ton match offert' : 'Prochain match analysé' }}</span>
            <span class="panel-meta">
              {{ featured.match.tournamentName }}
              <template v-if="featured.match.round && featured.match.round !== '?'"> · {{ featured.match.round }}</template>
            </span>
          </header>
          <div class="duel">
            <div class="duel-player">
              <span class="t-cond duel-name">{{ lastName(featured.match.playerA.fullName) }}</span>
              <span class="duel-sub">{{ featured.match.playerA.fullName }}</span>
            </div>
            <div class="duel-player duel-player--b">
              <span class="t-cond duel-name">{{ lastName(featured.match.playerB.fullName) }}</span>
              <span class="duel-sub">{{ featured.match.playerB.fullName }}</span>
            </div>
          </div>
          <SplitBar
            size="lg"
            :pct-a="featuredPctA"
            :name-a="featured.match.playerA.fullName"
            :name-b="featured.match.playerB.fullName"
          />
          <footer class="featured-foot">
            <SurfaceTag :surface="featured.match.surface" />
            <span>{{ featured.match.status === 'live' ? 'En cours' : whenLabel(featured.match.scheduledAt) }}</span>
            <RouterLink :to="{ name: 'match-detail', params: { id: featured.match.id } }" class="more">
              Pourquoi ce favori <TIcon name="arrow-right" :size="14" />
            </RouterLink>
          </footer>
        </article>

        <article v-if="hasRecord" class="panel record" :class="{ 'panel--solo': !featured }">
          <header class="panel-head">
            <span>Bilan du modèle</span>
            <span class="panel-meta">{{ fmtInt(reliability.finishedMatchesWithPredictionCount) }} matchs terminés</span>
          </header>
          <p class="record-figure">
            <span class="t-cond">{{ fmtPct(reliability.overallAccuracy) }}</span>
            <span class="record-caption">des favoris désignés par le modèle ont gagné.</span>
          </p>
          <table v-if="bySurface.length" class="surface-table">
            <caption class="visually-hidden">Réussite du modèle par surface</caption>
            <tbody>
              <tr v-for="s in bySurface" :key="s.surface">
                <th scope="row"><SurfaceTag :surface="s.surface" /></th>
                <td class="bar-cell">
                  <span class="bar" :class="`bar--${s.surface}`" :style="{ width: s.accuracy + '%' }"></span>
                </td>
                <td class="num">{{ fmtPct(s.accuracy) }}</td>
                <td class="num muted">{{ fmtInt(s.sampleSize) }} m.</td>
              </tr>
            </tbody>
          </table>
          <RouterLink :to="{ name: 'model-reliability' }" class="more">
            Le bilan complet <TIcon name="arrow-right" :size="14" />
          </RouterLink>
        </article>
      </div>
    </section>

    <!-- 2. Matchs à venir -->
    <section v-if="boardMatches.length" class="block" aria-labelledby="h-upcoming">
      <div class="block-head">
        <h2 id="h-upcoming">À venir</h2>
        <RouterLink to="/matchs" class="more">Tout le tableau <TIcon name="arrow-right" :size="14" /></RouterLink>
      </div>
      <ol class="rows">
        <li v-for="m in boardMatches" :key="m.id">
          <RouterLink :to="{ name: 'match-detail', params: { id: m.id } }" class="row">
            <span class="row-when">
              <span v-if="m.status === 'live'" class="live">En cours</span>
              <template v-else>{{ whenLabel(m.scheduledAt) }}</template>
            </span>
            <span class="row-players">
              <span :class="{ fav: m.prediction?.favoritePlayer?.id === m.playerA.id }">{{ m.playerA.fullName }}</span>
              <span class="vs" aria-label="contre">–</span>
              <span :class="{ fav: m.prediction?.favoritePlayer?.id === m.playerB.id }">{{ m.playerB.fullName }}</span>
            </span>
            <span class="row-event">
              <SurfaceTag :surface="m.surface" />
              <span class="row-tournament">{{ m.tournamentName }}</span>
            </span>
            <span class="row-end">
              <template v-if="typeof m.prediction?.probabilityFavorite === 'number'">
                <b class="chip">{{ Math.round(m.prediction.probabilityFavorite * 100) }} %</b>
                {{ lastName(m.prediction.favoritePlayer.fullName) }}
              </template>
              <b v-else-if="freeSample.match?.id === m.id" class="chip">Offert</b>
              <span v-else class="locked"><TIcon name="lock" :size="14" /><span class="visually-hidden">Réservé aux abonnés</span></span>
            </span>
          </RouterLink>
        </li>
      </ol>
    </section>

    <!-- 3. Derniers résultats -->
    <section v-if="results.length" class="block" aria-labelledby="h-results">
      <div class="block-head">
        <h2 id="h-results">Derniers résultats</h2>
      </div>
      <ol class="rows">
        <li v-for="m in results" :key="m.id">
          <RouterLink :to="{ name: 'match-detail', params: { id: m.id } }" class="row">
            <span class="row-when">{{ new Date(m.scheduledAt).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) }}</span>
            <span class="row-players">
              <span :class="{ won: m.winner?.id === m.playerA.id }">{{ m.playerA.fullName }}</span>
              <span class="vs" aria-label="contre">–</span>
              <span :class="{ won: m.winner?.id === m.playerB.id }">{{ m.playerB.fullName }}</span>
            </span>
            <span class="row-event">
              <span class="score">{{ m.scoreText || '' }}</span>
            </span>
            <span class="row-end">
              <span v-if="recentWinIds.has(m.id)" class="hit"><TIcon name="check" :size="14" />Favori vainqueur</span>
            </span>
          </RouterLink>
        </li>
      </ol>
    </section>

    <!-- 4. Calibration -->
    <section v-if="calibration.length" class="block" aria-labelledby="h-calib">
      <div class="block-head">
        <h2 id="h-calib">Annoncé, puis vérifié</h2>
      </div>
      <p class="block-lead">
        Pour chaque niveau de probabilité annoncé, la part de matchs que le favori a vraiment gagnés.
        Plus les deux chiffres sont proches, plus les probabilités sont justes.
      </p>
      <table class="calib">
        <thead>
          <tr>
            <th scope="col">Probabilité annoncée</th>
            <th scope="col" class="num">Moyenne annoncée</th>
            <th scope="col" class="num">Favori vainqueur</th>
            <th scope="col" class="num">Matchs</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="b in calibration" :key="b.rangeLabel">
            <th scope="row">{{ b.rangeLabel }}</th>
            <td class="num">{{ fmtPct(b.predictedAvg) }}</td>
            <td class="num"><b>{{ fmtPct(b.actualWinRate) }}</b></td>
            <td class="num muted">{{ fmtInt(b.sampleSize) }}</td>
          </tr>
        </tbody>
      </table>
    </section>

    <!-- 5. Questions -->
    <section class="block faq" aria-labelledby="h-faq">
      <div class="block-head">
        <h2 id="h-faq">Questions courantes</h2>
      </div>
      <details v-for="(f, i) in faqs" :key="f.q" :open="i === 0">
        <summary>{{ f.q }}<TIcon name="chevron-down" /></summary>
        <p>
          {{ f.a }}
          <RouterLink v-if="f.link" :to="{ name: f.link.name }" class="inline-link">{{ f.link.label }}</RouterLink>
        </p>
      </details>
    </section>
  </div>
</template>

<style scoped>
.home {
  padding-top: 56px;
}

/* --- Feuille d'ouverture --- */
.title {
  margin: 0;
  max-width: 16ch;
  font-stretch: 70%;
  font-weight: 850;
  font-size: clamp(2.75rem, 1.6rem + 5vw, 5.5rem);
  line-height: 0.92;
  letter-spacing: -0.02em;
  text-transform: uppercase;
}
.title-soft {
  color: var(--ink-3);
}
.lead {
  max-width: 58ch;
  margin: 24px 0 0;
  font-size: var(--fs-lg);
  color: var(--ink-2);
}
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  margin-top: 28px;
}

.sheet-grid {
  display: grid;
  grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
  margin-top: 48px;
  border-top: 2px solid var(--ink);
}
.panel {
  padding: 22px 0 26px;
}
.featured {
  padding-right: 32px;
  border-right: 1px solid var(--rule);
}
.record {
  padding-left: 32px;
}
.panel--solo {
  grid-column: 1 / -1;
  padding-left: 0;
  padding-right: 0;
  border-right: none;
}
.panel-head {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 18px;
  font-size: var(--fs-sm);
  font-weight: 700;
}
.panel-meta {
  font-weight: 500;
  color: var(--ink-3);
  text-align: right;
}

.duel {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 14px;
}
.duel-player {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.duel-player--b {
  text-align: right;
  align-items: flex-end;
}
.duel-name {
  font-size: clamp(2rem, 1.2rem + 3vw, 3.25rem);
  text-transform: uppercase;
  overflow-wrap: anywhere;
}
.duel-sub {
  font-size: var(--fs-sm);
  color: var(--ink-3);
}
.featured-foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 18px;
  margin-top: 18px;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.featured-foot .more {
  margin-left: auto;
}

.record-figure {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 0 0 18px;
}
.record-figure .t-cond {
  font-size: clamp(2.5rem, 1.6rem + 3vw, 3.75rem);
}
.record-caption {
  max-width: 22ch;
  color: var(--ink-2);
}
.surface-table {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 16px;
  font-size: var(--fs-sm);
}
.surface-table th,
.surface-table td {
  padding: 7px 0;
  border-top: 1px solid var(--rule);
  text-align: left;
  font-weight: inherit;
}
.surface-table th {
  width: 1%;
  padding-right: 14px;
  white-space: nowrap;
}
.bar-cell {
  width: 100%;
}
.bar {
  display: block;
  height: 6px;
  border-radius: 1px;
  background: var(--surf-hard);
}
.bar--terre_battue {
  background: var(--surf-clay);
}
.bar--gazon {
  background: var(--surf-grass);
}
.bar--indoor {
  background: var(--surf-indoor);
}
.num {
  text-align: right;
  white-space: nowrap;
  padding-left: 12px;
}
.surface-table .num,
.calib .num {
  text-align: right;
  padding-left: 12px;
}
.muted {
  color: var(--ink-3);
}

.more {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--fs-sm);
  font-weight: 650;
  text-decoration: underline;
  text-decoration-color: var(--rule-strong);
  text-underline-offset: 4px;
}
.more:hover {
  text-decoration-color: var(--ink);
}

/* --- Blocs --- */
.block {
  margin-top: 72px;
}
.block-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 16px;
  padding-bottom: 10px;
  border-bottom: 2px solid var(--ink);
}
.block-head h2 {
  margin: 0;
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-2xl);
  text-transform: uppercase;
}
.block-lead {
  max-width: 62ch;
  margin: 14px 0 6px;
  color: var(--ink-2);
}

.rows {
  list-style: none;
  margin: 0;
  padding: 0;
}
.row {
  display: grid;
  grid-template-columns: 9.5rem minmax(0, 1.6fr) minmax(0, 1fr) 9rem;
  align-items: center;
  gap: 16px;
  padding: 13px 4px;
  border-bottom: 1px solid var(--rule);
  transition: background-color 0.15s ease;
}
.row:hover {
  background: var(--sheet);
}
.row-when {
  font-size: var(--fs-sm);
  color: var(--ink-3);
  white-space: nowrap;
}
.live {
  display: inline-block;
  padding: 1px 6px;
  border-radius: 3px;
  background: var(--lime);
  color: var(--ink);
  font-weight: 700;
}
.row-players {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 8px;
  font-weight: 500;
}
.row-players .fav,
.row-players .won {
  font-weight: 800;
}
.vs {
  color: var(--ink-3);
}
.row-event {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.row-tournament {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.score {
  font-weight: 600;
  color: var(--ink);
}
.row-end {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.locked {
  color: var(--ink-3);
}
.chip {
  padding: 2px 6px;
  border-radius: 3px;
  background: var(--lime);
  color: var(--ink);
  font-weight: 750;
}
.hit {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: var(--good);
  font-weight: 650;
}

.calib {
  width: 100%;
  border-collapse: collapse;
}
.calib th,
.calib td {
  padding: 11px 4px;
  border-bottom: 1px solid var(--rule);
  text-align: left;
}
.calib thead th {
  font-size: var(--fs-xs);
  font-weight: 650;
  color: var(--ink-3);
  border-bottom-color: var(--rule-strong);
}
.calib tbody th {
  font-weight: 600;
}

.faq details {
  border-bottom: 1px solid var(--rule);
}
.faq summary {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 16px 4px;
  font-size: var(--fs-lg);
  font-weight: 650;
  cursor: pointer;
  list-style: none;
}
.faq summary::-webkit-details-marker {
  display: none;
}
.faq summary .t-icon {
  transition: transform 0.2s var(--ease-out);
}
.faq details[open] summary .t-icon {
  transform: rotate(180deg);
}
.faq p {
  max-width: 68ch;
  margin: 0;
  padding: 0 4px 18px;
  color: var(--ink-2);
}
.inline-link {
  font-weight: 650;
  color: var(--ink);
  text-decoration: underline;
  text-underline-offset: 3px;
}

@media (max-width: 900px) {
  .sheet-grid {
    grid-template-columns: 1fr;
  }
  .featured {
    padding-right: 0;
    border-right: none;
    border-bottom: 1px solid var(--rule);
  }
  .record {
    padding-left: 0;
  }
  .row {
    grid-template-columns: 1fr auto;
    grid-template-areas:
      'when end'
      'players players'
      'event event';
    gap: 4px 12px;
  }
  .row-when {
    grid-area: when;
  }
  .row-players {
    grid-area: players;
  }
  .row-event {
    grid-area: event;
  }
  .row-end {
    grid-area: end;
  }
}

@media (max-width: 480px) {
  .home {
    padding-top: 32px;
  }
  .calib thead th:nth-child(2),
  .calib tbody td:nth-child(2) {
    display: none;
  }
}
</style>
