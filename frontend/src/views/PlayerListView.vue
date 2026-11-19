<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { api } from '@/api/client'
import TourBadge from '@/components/TourBadge.vue'
import {
  initials,
  avatarGradient,
  flagUrl,
  hasPhoto,
  handLabel,
  surfaceCardVars,
  surfaceLabel,
  GRAND_SLAMS,
} from '@/utils/playerVisuals'

// Liste de joueurs cliquable (demande CEO du 05/10/2026, relayée par
// Meshach : "liste de joueurs / joueuse"). GET /api/players existe déjà
// (ApiResource public sur Player::class, SearchFilter fullName=partial,
// utilisé jusqu'ici uniquement par ComparateurView.vue) — cette page ne
// fait qu'y donner un accès direct et parcourable, sans contexte de
// comparaison ni de match précis.
const players = ref([])
const loading = ref(true)
const error = ref(null)
const searchQuery = ref('')

const photoErrored = reactive(new Set())
function onPhotoError(playerId) {
  photoErrored.add(playerId)
}
function showPhoto(player) {
  return hasPhoto(player) && !photoErrored.has(player.id)
}

async function fetchAllPages(query) {
  let path = `/api/players${query}`
  const all = []
  while (path) {
    const data = await api.get(path)
    all.push(...(data['hydra:member'] ?? data['member'] ?? data))
    path = data['hydra:view']?.['hydra:next'] ?? data['view']?.['next'] ?? null
  }
  return all
}

async function loadPlayers() {
  loading.value = true
  error.value = null
  try {
    players.value = await fetchAllPages('?order[eloOverall]=desc&itemsPerPage=100')
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

/* ------------------------------------------------------------------ */
/* Compétitions                                                        */
/* ------------------------------------------------------------------ */

// 1) « Cette semaine sur Tennly » : tournois qui ont des matchs à venir ou en
//    direct dans la base (vraies données, GET /api/tennis_matches), regroupés
//    par tournoi. Vide = la section n'apparaît pas.
const liveTournaments = ref([])

async function fetchMatches(query) {
  const data = await api.get(`/api/tennis_matches${query}`)
  return data['hydra:member'] ?? data['member'] ?? data
}

async function loadLiveTournaments() {
  try {
    const nowIso = encodeURIComponent(new Date().toISOString())
    const [live, upcoming] = await Promise.all([
      fetchMatches('?status=live&order[scheduledAt]=asc&itemsPerPage=100'),
      fetchMatches(`?status=scheduled&scheduledAt[strictly_after]=${nowIso}&order[scheduledAt]=asc&itemsPerPage=100`),
    ])
    const byName = new Map()
    for (const m of [...live, ...upcoming]) {
      if (!m.tournamentName) continue
      let t = byName.get(m.tournamentName)
      if (!t) {
        t = {
          name: m.tournamentName,
          surface: m.surface,
          tour: m.playerA?.tour ?? m.playerB?.tour ?? null,
          count: 0,
          first: m.scheduledAt,
          last: m.scheduledAt,
          isLive: false,
        }
        byName.set(m.tournamentName, t)
      }
      t.count += 1
      if (m.scheduledAt < t.first) t.first = m.scheduledAt
      if (m.scheduledAt > t.last) t.last = m.scheduledAt
      if (m.status === 'live') t.isLive = true
    }
    liveTournaments.value = [...byName.values()]
  } catch {
    liveTournaments.value = []
  }
}

const dayMonth = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' })
function liveDates(t) {
  const a = dayMonth.format(new Date(t.first))
  const b = dayMonth.format(new Date(t.last))
  return a === b ? a : `${a} – ${b}`
}

// 2) Calendrier des prochaines grandes compétitions : lu depuis l'API
//    (GET /api/tournament_calendar_events, alimentée chaque semaine depuis le
//    calendrier ATP de Wikipédia — voir ImportTournamentCalendarCommand côté
//    backend). Tant que cette table est vide ou injoignable, on retombe sur la
//    liste ci-dessous (dates officielles ATP/Grands Chelems, écrite à la main) :
//    la page n'est donc jamais vide. `start`/`end` servent à trier et à masquer
//    automatiquement une compétition une fois terminée ; seul `label` s'affiche.
const FALLBACK_CALENDAR = [
  { name: 'Nitto ATP Finals', place: 'Turin · Italie', surface: 'indoor', start: '2026-11-15', end: '2026-11-22', label: '15 – 22 nov. 2026', logo: '/logos/atp.png' },
  { name: 'Australian Open', place: 'Melbourne · Australie', surface: 'dur', start: '2027-01-17', end: '2027-01-31', label: 'Dès le 17 janv. 2027', logo: '/logos/ao.png', slam: 'australian open' },
  { name: 'Indian Wells', place: 'Californie · États-Unis', surface: 'dur', start: '2027-03-03', end: '2027-03-14', label: 'Dès le 3 mars 2027', logo: '/logos/m1000.png', tag: 'Masters 1000' },
  { name: 'Miami', place: 'Floride · États-Unis', surface: 'dur', start: '2027-03-17', end: '2027-03-28', label: 'Dès le 17 mars 2027', logo: '/logos/m1000.png', tag: 'Masters 1000' },
  { name: 'Monte-Carlo', place: 'Monaco', surface: 'terre_battue', start: '2027-04-04', end: '2027-04-11', label: 'Dès le 4 avr. 2027', logo: '/logos/m1000.png', tag: 'Masters 1000' },
  { name: 'Madrid', place: 'Espagne', surface: 'terre_battue', start: '2027-04-21', end: '2027-05-02', label: 'Dès le 21 avr. 2027', logo: '/logos/m1000.png', tag: 'Masters 1000' },
  { name: 'Rome', place: 'Italie', surface: 'terre_battue', start: '2027-05-05', end: '2027-05-16', label: 'Dès le 5 mai 2027', logo: '/logos/m1000.png', tag: 'Masters 1000' },
  { name: 'Roland-Garros', place: 'Paris · France', surface: 'terre_battue', start: '2027-05-23', end: '2027-06-06', label: 'Dès le 23 mai 2027', logo: '/logos/rg.png', slam: 'roland-garros' },
  { name: 'Wimbledon', place: 'Londres · Angleterre', surface: 'gazon', start: '2027-06-28', end: '2027-07-11', label: 'Dès le 28 juin 2027', logo: '/logos/wm.png', slam: 'wimbledon' },
  { name: 'US Open', place: 'New York · États-Unis', surface: 'dur', start: '2027-08-29', end: '2027-09-12', label: 'Dès le 29 août 2027', logo: '/logos/us.png', slam: 'us open' },
]

const SLUG_LOGOS = {
  'australian-open': '/logos/ao.png',
  'roland-garros': '/logos/rg.png',
  wimbledon: '/logos/wm.png',
  'us-open': '/logos/us.png',
  'atp-finals': '/logos/atp.png',
}
const SLUG_SLAMS = {
  'australian-open': 'australian open',
  'roland-garros': 'roland-garros',
  wimbledon: 'wimbledon',
  'us-open': 'us open',
}

const apiCalendar = ref([])

const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
function formatRange(start, end) {
  const a = new Date(`${start}T00:00:00`)
  const b = new Date(`${end}T00:00:00`)
  const sameMonth = a.getMonth() === b.getMonth() && a.getFullYear() === b.getFullYear()
  return sameMonth
    ? `${a.getDate()} – ${b.getDate()} ${monthShort.format(b)} ${b.getFullYear()}`
    : `${a.getDate()} ${monthShort.format(a)} – ${b.getDate()} ${monthShort.format(b)} ${b.getFullYear()}`
}

async function loadCalendar() {
  try {
    const data = await api.get('/api/tournament_calendar_events')
    const rows = data['hydra:member'] ?? data['member'] ?? data
    apiCalendar.value = (Array.isArray(rows) ? rows : [])
      .filter((r) => r.startDate && r.endDate)
      .map((r) => {
        const start = r.startDate.slice(0, 10)
        const end = r.endDate.slice(0, 10)
        return {
          name: r.name,
          place: r.place,
          surface: r.surface,
          start,
          end,
          label: formatRange(start, end),
          logo: SLUG_LOGOS[r.slug] ?? '/logos/m1000.png',
          slam: SLUG_SLAMS[r.slug],
          tag: r.category === 'masters_1000' ? 'Masters 1000' : undefined,
        }
      })
  } catch {
    apiCalendar.value = []
  }
}

function calendarCard(c) {
  const slam = c.slam ? GRAND_SLAMS[c.slam] : null
  const vars = slam
    ? { ...surfaceCardVars(c.surface), '--surface-from': slam.from, '--surface-to': slam.to }
    : surfaceCardVars(c.surface)
  if (slam) vars['--comp-img'] = `url(${slam.img})`
  return { ...c, vars, hasImg: !!slam }
}

const upcomingCompetitions = computed(() => {
  const today = new Date().toISOString().slice(0, 10)
  // Les données de l'API priment ; la liste de secours ne comble que les
  // compétitions (même nom, même année) que l'API ne connaît pas encore —
  // ex. l'année suivante tant que sa page source n'est pas publiée.
  const known = new Set(apiCalendar.value.map((c) => `${c.name}|${c.start.slice(0, 4)}`))
  const source = [...apiCalendar.value, ...FALLBACK_CALENDAR.filter((c) => !known.has(`${c.name}|${c.start.slice(0, 4)}`))]
  return source
    .filter((c) => c.end >= today)
    .sort((a, b) => a.start.localeCompare(b.start))
    .slice(0, 6)
    .map(calendarCard)
})

// 3) Les compétitions de référence (présentation, pas de dates).
const FLAGSHIPS = [
  { name: 'Australian Open', place: 'Melbourne', surface: 'dur', logo: '/logos/ao.png', slam: 'australian open', text: 'Le premier Grand Chelem de l\'année, en plein été austral.' },
  { name: 'Roland-Garros', place: 'Paris', surface: 'terre_battue', logo: '/logos/rg.png', slam: 'roland-garros', text: 'Le temple de la terre battue, où se joue le Grand Chelem le plus physique.' },
  { name: 'Wimbledon', place: 'Londres', surface: 'gazon', logo: '/logos/wm.png', slam: 'wimbledon', text: 'Le plus ancien tournoi du monde, seul Grand Chelem sur gazon.' },
  { name: 'US Open', place: 'New York', surface: 'dur', logo: '/logos/us.png', slam: 'us open', text: 'Le dernier Grand Chelem de la saison, sous les lumières de New York.' },
  { name: 'Nitto ATP Finals', place: 'Turin', surface: 'indoor', logo: '/logos/atp.png', text: 'Le Masters de fin de saison : seuls les 8 meilleurs joueurs de l\'année y sont qualifiés.' },
  { name: 'Masters 1000', place: '9 tournois par an', surface: 'dur', logo: '/logos/m1000.png', text: 'Les plus gros tournois après les Grands Chelems : Indian Wells, Miami, Monte-Carlo, Madrid, Rome, Paris…' },
].map(calendarCard)

onMounted(() => {
  loadPlayers()
  loadLiveTournaments()
  loadCalendar()
})

// Recherche purement client (même principe que MatchesView.vue) : la liste
// complète est déjà chargée en mémoire, insensible à la casse/accents.
function normalizeSearch(str) {
  return (str ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
}
const filteredPlayers = computed(() => {
  const q = normalizeSearch(searchQuery.value)
  if (!q) return players.value
  return players.value.filter((p) => normalizeSearch(p.fullName).includes(q))
})
</script>

<template>
  <div class="player-list-page">
    <div class="page-head">
      <p class="kicker">Joueurs et compétitions</p>
      <h1>Le tennis, de joueur en joueur, de tournoi en tournoi</h1>
    </div>

    <!-- Cette semaine sur Tennly : vrais tournois ayant des matchs en base -->
    <section v-if="liveTournaments.length" class="comp-section">
      <h2>Cette semaine sur Tennly</h2>
      <div class="comp-row">
        <RouterLink
          v-for="t in liveTournaments"
          :key="t.name"
          :to="{ name: 'tournament-detail', params: { name: t.name } }"
          class="comp-card"
          :style="surfaceCardVars(t.surface)"
        >
          <div class="comp-top">
            <TourBadge v-if="t.tour" :tour="t.tour" />
            <span v-if="t.isLive" class="comp-live"><i></i>En direct</span>
          </div>
          <div class="comp-name">{{ t.name }}</div>
          <div class="comp-meta">{{ surfaceLabel(t.surface) }} · {{ liveDates(t) }}</div>
          <div class="comp-foot">{{ t.count }} match{{ t.count > 1 ? 's' : '' }} à analyser <span aria-hidden="true">→</span></div>
        </RouterLink>
      </div>
    </section>

    <!-- Prochaines grandes compétitions -->
    <section v-if="upcomingCompetitions.length" class="comp-section">
      <h2>Prochaines compétitions</h2>
      <p class="comp-sub">Les grands rendez-vous à venir, dans l'ordre du calendrier.</p>
      <div class="comp-row">
        <article
          v-for="c in upcomingCompetitions"
          :key="c.name"
          class="comp-card comp-card--calendar"
          :class="{ 'has-img': c.hasImg }"
          :style="c.vars"
        >
          <div class="comp-top">
            <span class="comp-logo"><img :src="c.logo" :alt="c.name" loading="lazy" /></span>
            <span v-if="c.tag" class="comp-tag">{{ c.tag }}</span>
          </div>
          <div class="comp-name">{{ c.name }}</div>
          <div class="comp-meta">{{ c.place }} · {{ surfaceLabel(c.surface) }}</div>
          <div class="comp-date">{{ c.label }}</div>
        </article>
      </div>
    </section>

    <!-- Les compétitions de référence -->
    <section class="comp-section">
      <h2>Les plus grandes compétitions de tennis</h2>
      <p class="comp-sub">Grands Chelems, Masters de fin de saison et Masters 1000 : les tournois qui font l'histoire du tennis.</p>
      <div class="flagship-grid">
        <article
          v-for="c in FLAGSHIPS"
          :key="c.name"
          class="flagship"
          :class="{ 'has-img': c.hasImg }"
          :style="c.vars"
        >
          <span class="comp-logo comp-logo--lg"><img :src="c.logo" :alt="c.name" loading="lazy" /></span>
          <div class="flagship-body">
            <div class="comp-name">{{ c.name }}</div>
            <div class="comp-meta">{{ c.place }} · {{ surfaceLabel(c.surface) }}</div>
            <p class="flagship-text">{{ c.text }}</p>
          </div>
        </article>
      </div>
    </section>

    <div class="header">
      <h2 class="players-title">Joueurs suivis</h2>
      <p class="sub">Classement Elo interne, toutes surfaces confondues. Clique un joueur pour sa fiche complète.</p>
      <input v-model="searchQuery" type="search" class="search-input" placeholder="Rechercher un joueur…" />
    </div>

    <div v-if="loading" class="state">Chargement…</div>
    <div v-else-if="error" class="state error">Impossible de charger la liste des joueurs.</div>
    <div v-else-if="!filteredPlayers.length" class="state">Aucun joueur ne correspond à cette recherche.</div>

    <div v-else class="player-grid">
      <RouterLink
        v-for="p in filteredPlayers"
        :key="p.id"
        :to="{ name: 'player-profile', params: { id: p.id } }"
        class="player-row"
      >
        <div class="avatar" :style="!showPhoto(p) ? avatarGradient(p.fullName) : null">
          <img v-if="showPhoto(p)" :src="p.photoUrl" class="avatar-photo" alt="" loading="lazy" @error="onPhotoError(p.id)" />
          <span v-else class="avatar-initials">{{ initials(p.fullName) }}</span>
          <img
            v-if="flagUrl(p.countryCode)"
            :src="flagUrl(p.countryCode)"
            class="avatar-flag"
            alt=""
            loading="lazy"
            @error="$event.target.style.display = 'none'"
          />
        </div>
        <div class="info">
          <div class="name-row">
            <span class="name">{{ p.fullName }}</span>
            <TourBadge :tour="p.tour" class="tour-badge" />
          </div>
          <div class="meta">
            {{ p.atpWtaRank ? `N°${p.atpWtaRank} mondial` : 'Non classé' }}
            <span v-if="handLabel(p.dominantHand)"> · {{ handLabel(p.dominantHand) }}</span>
          </div>
        </div>
        <div class="elo">
          <span class="elo-value">{{ Math.round(p.eloOverall) }}</span>
          <span class="elo-label">Elo</span>
        </div>
      </RouterLink>
    </div>
  </div>
</template>

<style scoped>
.player-list-page {
  max-width: 1080px;
  margin: 0 auto;
  padding: 40px 20px 80px;
}
.header {
  max-width: 880px;
  margin: 56px auto 0;
}
.player-grid,
.state {
  max-width: 880px;
  margin-left: auto;
  margin-right: auto;
}
.header .players-title {
  font-size: 28px;
  font-weight: 700;
  margin: 0 0 6px;
}

/* ===================== Compétitions ===================== */
.page-head {
  margin-bottom: 36px;
}
.kicker {
  margin: 0 0 10px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: var(--ink);
}
.page-head h1 {
  margin: 0;
  max-width: 22ch;
  font-size: clamp(28px, 5vw, 44px);
  line-height: 1.08;
  letter-spacing: -0.02em;
}
.comp-section {
  margin-top: 40px;
}
.comp-section h2 {
  margin: 0 0 6px;
  font-size: 22px;
  letter-spacing: -0.01em;
}
.comp-sub {
  margin: 0 0 18px;
  color: var(--grey);
  font-size: 14.5px;
}
.comp-row {
  display: flex;
  gap: 14px;
  margin-top: 16px;
  padding: 4px 2px 14px;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  scrollbar-width: thin;
}
.comp-sub + .comp-row {
  margin-top: 0;
}
.comp-card {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  flex: 0 0 min(270px, 78vw);
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-height: 190px;
  padding: 18px 20px;
  border-radius: 20px;
  color: #fff;
  scroll-snap-align: start;
  background:
    radial-gradient(130% 160% at 105% -10%, var(--surface-glow) 0%, transparent 55%),
    linear-gradient(135deg, var(--surface-from), var(--surface-to));
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.16);
  transition:
    transform 0.4s var(--ease-premium, ease),
    box-shadow 0.4s var(--ease-premium, ease);
}
.comp-card::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  opacity: 0.07;
  background-image: repeating-linear-gradient(115deg, #fff 0 1.5px, transparent 1.5px 26px);
}
.comp-card:hover {
  transform: translateY(-5px);
  box-shadow: 0 22px 44px -14px var(--surface-shadow);
}
.comp-card.has-img,
.flagship.has-img {
  background:
    linear-gradient(180deg, rgba(3, 15, 35, 0.35) 0%, rgba(3, 15, 35, 0.88) 100%),
    var(--comp-img) center / cover,
    linear-gradient(135deg, var(--surface-from), var(--surface-to));
}
.comp-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: auto;
}
.comp-name {
  margin-top: 22px;
  font-size: 20px;
  font-weight: 800;
  letter-spacing: -0.01em;
}
.comp-meta {
  font-size: 13px;
  opacity: 0.8;
}
.comp-date {
  margin-top: 8px;
  align-self: flex-start;
  padding: 5px 12px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.16);
  font-size: 12.5px;
  font-weight: 700;
}
.comp-foot {
  margin-top: 10px;
  font-size: 13px;
  font-weight: 700;
  color: var(--lime);
}
.comp-tag {
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.16);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}
.comp-live {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 11.5px;
  font-weight: 700;
}
.comp-live i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--red);
  animation: compPulse 1.6s ease-in-out infinite;
}
@keyframes compPulse {
  50% {
    opacity: 0.4;
  }
}
.comp-logo {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 46px;
  height: 46px;
  border-radius: 50%;
  overflow: hidden;
  background: rgba(255, 255, 255, 0.14);
  box-shadow: inset 0 0 0 1.5px rgba(255, 255, 255, 0.35);
}
.comp-logo img {
  width: 70%;
  height: 70%;
  object-fit: contain;
}
.comp-logo--lg {
  width: 64px;
  height: 64px;
  flex: none;
}

.flagship-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 14px;
}
.flagship {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  display: flex;
  align-items: center;
  gap: 18px;
  min-height: 150px;
  padding: 22px;
  border-radius: 22px;
  color: #fff;
  background:
    radial-gradient(130% 160% at 105% -10%, var(--surface-glow) 0%, transparent 55%),
    linear-gradient(135deg, var(--surface-from), var(--surface-to));
}
.flagship .comp-name {
  margin-top: 0;
}
.flagship-text {
  margin: 8px 0 0;
  font-size: 13.5px;
  line-height: 1.5;
  opacity: 0.88;
}
@media (min-width: 760px) {
  .flagship-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (min-width: 1020px) {
  /* Sur grand écran, les cartes de compétitions se rangent en grille (pas de défilement latéral). */
  .comp-row {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    overflow: visible;
  }
  .comp-card {
    flex: none;
  }
  .flagship-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  .flagship {
    flex-direction: column;
    align-items: flex-start;
    min-height: 230px;
    justify-content: flex-end;
  }
}
@media (prefers-reduced-motion: reduce) {
  .comp-card,
  .comp-live i {
    transition: none;
    animation: none;
  }
}
.header .sub {
  color: var(--grey);
  font-size: 14.5px;
  margin: 0 0 18px;
}
.search-input {
  width: 100%;
  padding: 12px 16px;
  border: 1px solid var(--line);
  border-radius: var(--radius-pill);
  font-size: 14.5px;
  background: var(--card);
}
.search-input:focus {
  outline: 2px solid var(--blue);
}

.state {
  text-align: center;
  color: var(--grey);
  padding: 60px 0;
  font-size: 14.5px;
}
.state.error {
  color: var(--red);
}

.player-grid {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 24px;
}
.player-row {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 12px 16px;
  background: var(--card);
  border-radius: var(--radius-card);
  transition: transform 0.15s var(--ease-premium, ease);
}
.player-row:hover {
  transform: translateY(-1px);
  box-shadow: var(--shadow-soft);
}

.avatar {
  position: relative;
  width: 48px;
  height: 48px;
  border-radius: 50%;
  flex: none;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}
.avatar-photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.avatar-initials {
  color: #fff;
  font-weight: 700;
  font-size: 15px;
}
.avatar-flag {
  position: absolute;
  bottom: -2px;
  right: -2px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2px solid var(--card);
}

.info {
  flex: 1;
  min-width: 0;
}
.name-row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.name {
  font-weight: 600;
  font-size: 15px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tour-badge {
  flex: none;
}
.meta {
  color: var(--grey);
  font-size: 13px;
  margin-top: 2px;
}

.elo {
  flex: none;
  text-align: right;
}
.elo-value {
  display: block;
  font-weight: 700;
  font-size: 16px;
}
.elo-label {
  display: block;
  font-size: 10.5px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--grey);
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .comp-card {
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
}
</style>
