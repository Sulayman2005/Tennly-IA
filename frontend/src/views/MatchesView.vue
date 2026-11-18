<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter, RouterLink } from 'vue-router'
import { api } from '@/api/client'
import MatchCard from '@/components/MatchCard.vue'
import TIcon from '@/components/ui/TIcon.vue'

const router = useRouter()

const matches = ref([])
const loading = ref(true)
const error = ref(null)
let pollTimer = null

async function fetchAllPages(query) {
  let path = `/api/tennis_matches${query}`
  const all = []
  while (path) {
    const data = await api.get(path)
    all.push(...(data['hydra:member'] ?? data['member'] ?? data))
    path = data['hydra:view']?.['hydra:next'] ?? data['view']?.['next'] ?? null
  }
  return all
}

// Corrigé le 10/09/2026 : cette fonction ne récupérait QUE les matchs
// 'scheduled' à venir et les matchs 'finished'/'walkover' — un match
// 'live' (en cours) n'était interrogé nulle part et disparaissait donc
// purement et simplement de la page, alors que c'est justement le plus
// urgent à voir. Ajout d'un troisième appel dédié, mis en tête de liste
// (voir aussi le badge .mc-live sur MatchCard.vue).
async function loadMatches({ silent = false } = {}) {
  if (!silent) {
    loading.value = true
    error.value = null
  }
  try {
    // (17/11/2026) Matchs "à venir" depuis le début de la fenêtre de 7 jours
    // (il y a 3 jours, minuit) et plus seulement à partir de maintenant : un
    // match d'aujourd'hui dont l'heure est passée mais dont le résultat n'est
    // pas encore importé restait sinon invisible (ni "à venir", ni "terminé").
    const since = new Date()
    since.setHours(0, 0, 0, 0)
    since.setDate(since.getDate() - 3)
    const nowIso = since.toISOString()
    const [liveData, upcoming, finishedData] = await Promise.all([
      api.get('/api/tennis_matches?status=live&order[scheduledAt]=asc&itemsPerPage=50'),
      fetchAllPages(`?status=scheduled&scheduledAt[strictly_after]=${encodeURIComponent(nowIso)}&order[scheduledAt]=asc&order[id]=asc&itemsPerPage=50`),
      api.get('/api/tennis_matches?status[]=finished&status[]=walkover&order[scheduledAt]=desc&order[id]=desc&itemsPerPage=50'),
    ])
    const live = liveData['hydra:member'] ?? liveData['member'] ?? liveData
    const rest = finishedData['hydra:member'] ?? finishedData['member'] ?? finishedData
    matches.value = [...live, ...upcoming, ...rest]
    error.value = null
    // (17/11/2026) On reste toujours sur aujourd'hui, même sans match ce jour-là :
    // sauter automatiquement sur un autre jour faisait croire que la date était fausse.
  } catch (e) {
    if (!silent) error.value = e
  } finally {
    if (!silent) loading.value = false
  }
}

onMounted(() => {
  loadMatches()
  pollTimer = setInterval(() => loadMatches({ silent: true }), 60000)
})
onUnmounted(() => clearInterval(pollTimer))

function openMatch(match) {
  router.push({ name: 'match-detail', params: { id: match.id } })
}

// Filtres (10/09/2026, passe "rendu premium") : purement client — tout est
// déjà chargé en mémoire (voir matches ci-dessus), donc filtrer ne relance
// aucun appel réseau. "Tous" en premier et sélectionné par défaut pour ne
// rien cacher au premier affichage.
// ------------------------------------------------------------------
// Refonte 17/11/2026 (maquette "Scores & Schedules") : jours en pastilles,
// tournois en puces, bouton "En direct", recherche dans une loupe.
// ------------------------------------------------------------------
// Bandeau des compétitions couvertes (17/11/2026) : logos en gris qui défilent.
const COMPETITIONS = [
  { label: 'Circuit ATP', logo: '/logos/mono/atp.png', slug: 'atp' },
  { label: 'Circuit WTA', logo: '/logos/mono/wta.png', slug: 'wta' },
  { label: 'Australian Open', logo: '/logos/mono/ao.png', slug: 'ao' },
  { label: 'Roland-Garros', logo: '/logos/mono/rg.png', slug: 'rg' },
  { label: 'Wimbledon', logo: '/logos/mono/wm.png', slug: 'wm' },
  { label: 'US Open', logo: '/logos/mono/us.png', slug: 'us' },
]
const searchQuery = ref('')
const searchOpen = ref(false)
function normalizeSearch(str) {
  return (str ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
}
function dayKey(date) {
  const d = new Date(date)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
// 7 jours autour d'aujourd'hui (3 avant, 3 après).
const days = computed(() => {
  const list = []
  const today = new Date()
  for (let offset = -3; offset <= 3; offset++) {
    const d = new Date(today.getFullYear(), today.getMonth(), today.getDate() + offset)
    list.push({
      key: dayKey(d),
      weekday: d.toLocaleDateString('fr-FR', { weekday: 'short' }).replace('.', ''),
      num: d.getDate(),
      isToday: offset === 0,
      date: d,
    })
  }
  return list
})
const countByDay = computed(() => {
  const counts = {}
  for (const m of matches.value) {
    const k = dayKey(m.scheduledAt)
    counts[k] = (counts[k] ?? 0) + 1
  }
  return counts
})
// null = toutes les dates (bouton calendrier).
const selectedDay = ref(dayKey(new Date()))
const dayAutoPicked = ref(false)
// Si aujourd'hui n'a aucun match, on se place sur le jour le plus proche qui en a.
function autoPickDay() {
  if (dayAutoPicked.value || !matches.value.length) return
  dayAutoPicked.value = true
  if (countByDay.value[selectedDay.value]) return
  const sorted = [...days.value].sort((x, y) => Math.abs(x.date - new Date()) - Math.abs(y.date - new Date()))
  const withMatches = sorted.find((d) => countByDay.value[d.key])
  selectedDay.value = withMatches ? withMatches.key : null
}
const monthLabel = computed(() => {
  const base = selectedDay.value ? new Date(selectedDay.value + 'T12:00:00') : new Date()
  const label = base.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
  return label.charAt(0).toUpperCase() + label.slice(1)
})
function toggleAllDates() {
  selectedDay.value = selectedDay.value ? null : dayKey(new Date())
}

const selectedTournament = ref(null)
const liveOnly = ref(false)
function matchesSearch(m) {
  const q = normalizeSearch(searchQuery.value.trim())
  if (!q) return true
  return normalizeSearch(`${m.playerA?.fullName ?? ''} ${m.playerB?.fullName ?? ''} ${m.tournamentName ?? ''}`).includes(q)
}
// Matchs du jour choisi (+ recherche), avant le filtre tournoi.
const dayMatches = computed(() =>
  matches.value.filter((m) => (!selectedDay.value || dayKey(m.scheduledAt) === selectedDay.value) && matchesSearch(m)),
)
const tournaments = computed(() => {
  const names = []
  for (const m of dayMatches.value) {
    if (m.tournamentName && !names.includes(m.tournamentName)) names.push(m.tournamentName)
  }
  return names
})
const liveCount = computed(() => dayMatches.value.filter((m) => m.status === 'live').length)
const filteredMatches = computed(() =>
  dayMatches.value.filter(
    (m) =>
      (!selectedTournament.value || m.tournamentName === selectedTournament.value) &&
      (!liveOnly.value || m.status === 'live'),
  ),
)
const listTitle = computed(() => (liveOnly.value ? 'En direct' : (selectedTournament.value ?? 'Tous les tournois')))
const listSub = computed(() => {
  const n = filteredMatches.value.length
  const when = selectedDay.value
    ? new Date(selectedDay.value + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
    : 'toutes les dates'
  return `${n} match${n > 1 ? 's' : ''} · ${when}`
})
// Groupes par tournoi (refonte 18/11/2026) : la liste se lit comme une
// feuille de tournoi, un en-tête par compétition.
const groups = computed(() => {
  const map = new Map()
  for (const m of filteredMatches.value) {
    const key = m.tournamentName ?? 'Autres matchs'
    if (!map.has(key)) map.set(key, { name: key, matches: [] })
    map.get(key).matches.push(m)
  }
  return [...map.values()]
})
</script>

<template>
  <section class="board">
    <header class="board-head">
      <div>
        <h1>Matchs</h1>
        <p class="board-sub">{{ listSub }}</p>
      </div>
      <label class="search">
        <TIcon name="search" />
        <span class="visually-hidden">Rechercher un joueur ou un tournoi</span>
        <input v-model="searchQuery" type="search" placeholder="Joueur ou tournoi" />
      </label>
    </header>

    <div class="days" role="tablist" aria-label="Choisir un jour">
      <button
        v-for="d in days"
        :key="d.key"
        type="button"
        role="tab"
        class="day"
        :class="{ active: selectedDay === d.key, empty: !countByDay[d.key], today: d.isToday }"
        :aria-selected="selectedDay === d.key"
        @click="selectedDay = d.key; selectedTournament = null"
      >
        <span class="day-name">{{ d.isToday ? 'Auj.' : d.weekday }}</span>
        <b>{{ d.num }}</b>
        <span class="day-count">{{ countByDay[d.key] ? `${countByDay[d.key]} m.` : '–' }}</span>
      </button>
      <button type="button" role="tab" class="day day--all" :class="{ active: !selectedDay }" :aria-selected="!selectedDay" @click="toggleAllDates">
        <span class="day-name">Toutes</span>
        <b>±3 j</b>
        <span class="day-count">{{ matches.length ? `${matches.length} m.` : '–' }}</span>
      </button>
    </div>

    <div class="filters">
      <button v-if="liveCount" type="button" class="filter filter--live" :class="{ on: liveOnly }" :aria-pressed="liveOnly" @click="liveOnly = !liveOnly">
        En cours · {{ liveCount }}
      </button>
      <button type="button" class="filter" :class="{ on: !selectedTournament }" :aria-pressed="!selectedTournament" @click="selectedTournament = null">
        Tous les tournois
      </button>
      <button
        v-for="t in tournaments"
        :key="t"
        type="button"
        class="filter"
        :class="{ on: selectedTournament === t }"
        :aria-pressed="selectedTournament === t"
        @click="selectedTournament = selectedTournament === t ? null : t"
      >
        {{ t }}
      </button>
    </div>

    <div class="sheet">
      <div v-if="loading" aria-label="Chargement des matchs">
        <div v-for="n in 5" :key="n" class="skeleton"></div>
      </div>
      <div v-else-if="error" class="state">
        <p>Les matchs n'ont pas pu être chargés. Vérifie ta connexion puis réessaie.</p>
        <button type="button" class="t-btn t-btn--ghost" @click="loadMatches()">Réessayer</button>
      </div>
      <div v-else-if="!filteredMatches.length" class="state">
        <p>{{ searchQuery.trim() ? `Aucun match pour « ${searchQuery.trim()} ».` : 'Aucun match prévu ce jour-là.' }}</p>
        <button v-if="selectedDay" type="button" class="t-btn t-btn--ghost" @click="selectedDay = null">Voir toutes les dates</button>
      </div>
      <template v-else>
        <section v-for="g in groups" :key="g.name" class="group">
          <h2 class="group-head">
            <span>{{ g.name }}</span>
            <span class="group-count">{{ g.matches.length }} match{{ g.matches.length > 1 ? 's' : '' }}</span>
          </h2>
          <MatchCard v-for="match in g.matches" :key="match.id" :match="match" @open="openMatch" />
        </section>
      </template>
    </div>

    <nav class="comps" aria-label="Compétitions">
      <span>Compétitions</span>
      <RouterLink v-for="c in COMPETITIONS" :key="c.slug" :to="{ name: 'competition', params: { slug: c.slug } }">{{ c.label }}</RouterLink>
    </nav>
  </section>
</template>

<style scoped>
.board {
  padding-top: 40px;
}
.board-head {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 20px;
  flex-wrap: wrap;
}
h1 {
  margin: 0;
  font-stretch: 70%;
  font-weight: 850;
  font-size: var(--fs-4xl);
  line-height: 0.95;
  text-transform: uppercase;
}
.board-sub {
  margin: 8px 0 0;
  color: var(--ink-3);
  font-size: var(--fs-sm);
}
.board-sub::first-letter {
  text-transform: uppercase;
}
.search {
  display: flex;
  align-items: center;
  gap: 8px;
  width: min(320px, 100%);
  min-height: 44px;
  padding: 0 12px;
  border: 1px solid var(--rule-strong);
  border-radius: var(--r-control);
  background: var(--sheet);
  color: var(--ink-3);
}
.search:focus-within {
  outline: 2px solid var(--ink);
  border-color: var(--ink);
}
.search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: none;
  outline: none;
  color: var(--ink);
}
.search input::placeholder {
  color: var(--ink-3);
}

.days {
  display: grid;
  grid-template-columns: repeat(8, minmax(0, 1fr));
  margin-top: 28px;
  border: 1px solid var(--rule-strong);
  border-radius: var(--r-panel);
  overflow: hidden;
}
.day {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1px;
  padding: 10px 4px;
  border: none;
  border-right: 1px solid var(--rule);
  background: var(--sheet);
  cursor: pointer;
  transition: background-color 0.15s ease;
}
.day:last-child {
  border-right: none;
}
.day:hover {
  background: var(--sunk);
}
.day-name {
  font-size: var(--fs-xs);
  color: var(--ink-3);
  text-transform: capitalize;
}
.day b {
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-xl);
  line-height: 1.1;
}
.day-count {
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
.day.today .day-name {
  color: var(--ink);
  font-weight: 700;
}
.day.empty b {
  color: var(--ink-3);
}
.day.active {
  background: var(--ink);
  color: var(--paper);
}
.day.active .day-name,
.day.active .day-count {
  color: rgba(251, 250, 246, 0.75);
}
.day.active b {
  color: var(--lime);
}

.filters {
  display: flex;
  gap: 6px;
  margin-top: 16px;
  overflow-x: auto;
  scrollbar-width: none;
}
.filter {
  flex: none;
  min-height: 34px;
  padding: 0 12px;
  border: 1px solid var(--rule-strong);
  border-radius: var(--r-control);
  background: transparent;
  font-size: var(--fs-sm);
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
}
.filter:hover {
  background: var(--sunk);
}
.filter.on {
  background: var(--ink);
  border-color: var(--ink);
  color: var(--paper);
}
.filter--live {
  border-color: var(--ink);
}
.filter--live.on {
  background: var(--lime);
  color: var(--ink);
}

.sheet {
  margin-top: 28px;
}
.group + .group {
  margin-top: 36px;
}
.group-head {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 12px;
  margin: 0;
  padding-bottom: 8px;
  border-bottom: 2px solid var(--ink);
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-xl);
  text-transform: uppercase;
}
.group-count {
  font-stretch: 100%;
  font-weight: 500;
  font-size: var(--fs-sm);
  text-transform: none;
  color: var(--ink-3);
}

.skeleton {
  height: 72px;
  border-bottom: 1px solid var(--rule);
  background: var(--sunk);
  animation: pulse 1.4s ease-in-out infinite;
}
@keyframes pulse {
  50% {
    opacity: 0.45;
  }
}
.state {
  padding: 40px 0;
  border-top: 2px solid var(--ink);
}
.state p {
  margin: 0 0 16px;
  font-size: var(--fs-lg);
}

.comps {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 20px;
  margin-top: 56px;
  padding-top: 16px;
  border-top: 1px solid var(--rule);
  font-size: var(--fs-sm);
}
.comps span {
  color: var(--ink-3);
}
.comps a {
  font-weight: 600;
  text-decoration: underline;
  text-decoration-color: var(--rule-strong);
  text-underline-offset: 4px;
}
.comps a:hover {
  text-decoration-color: var(--ink);
}

@media (max-width: 760px) {
  .board {
    padding-top: 28px;
  }
  .days {
    grid-template-columns: none;
    grid-auto-flow: column;
    grid-auto-columns: minmax(58px, 1fr);
    overflow-x: auto;
    scrollbar-width: none;
  }
}
</style>
