<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute, RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import PaywallModal from '@/components/PaywallModal.vue'
import { api } from '@/api/client'
import MatchCard from '@/components/MatchCard.vue'
import MatchesEmptyState from '@/components/MatchesEmptyState.vue'
import MatchesHeroSlides from '@/components/MatchesHeroSlides.vue'
import { useCreditFilter } from '@/composables/useCreditFilter'
import { consumeWelcome } from '@/composables/useWelcome'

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
    // 20/11/2026 : seulement les matchs prévus à partir d'il y a 6 h. Avant,
    // on remontait 3 jours en arrière : un match passé dont le résultat
    // n'était pas encore importé restait affiché « À venir » avec une date
    // dépassée.
    const since = new Date(Date.now() - 6 * 3600 * 1000)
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

// 21/11/2026 : sans être connecté, un clic sur un match ouvre la popup de
// connexion (Apple / Google / mail) par-dessus le tableau ; une fois connecté
// on reste ici, et en recliquant sur le match on voit le versus puis la
// fenêtre « Débloque l'analyse complète ».
const auth = useAuthStore()
const route = useRoute()
const loginOpen = ref(false)
function openMatch(match) {
  if (!auth.isAuthenticated) {
    loginOpen.value = true
    return
  }
  router.push({ name: 'match-detail', params: { id: match.id } })
}
// Arrivée redirigée par le routeur (lien direct vers un match sans être
// connecté, ou clic depuis l'accueil / une compétition) : ?login=1.
watch(
  () => route.query.login,
  (v) => {
    if (v === '1' && !auth.isAuthenticated) loginOpen.value = true
    if (v) router.replace({ query: { ...route.query, login: undefined } })
  },
  { immediate: true },
)
function onLoggedIn() {
  showWelcome.value = true
  clearTimeout(welcomeTimer)
  welcomeTimer = setTimeout(() => (showWelcome.value = false), 5000)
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
// Défilement des logos (17/11/2026) : automatique, mais on peut aussi le faire
// défiler soi-même au doigt (ou à la molette) ; il repart tout seul ensuite.
const compsEl = ref(null)
let compsPos = 0
let compsHeld = false
let compsResumeTimer = null
let compsRaf = null
let compsLast = 0
const COMPS_LOOP_SECONDS = 24
// Largeur exacte d'un tour de boucle : distance entre le 1er logo et sa copie.
function compsHalf(el) {
  const items = el.querySelectorAll('.ml-comp')
  const n = items.length / 2
  return n >= 1 ? items[n].offsetLeft - items[0].offsetLeft : 0
}
// Fluidité (19/11/2026) : la largeur d'un tour est mise en cache (avant, elle
// était remesurée à chaque image, ce qui forçait un recalcul de mise en page
// 60 fois par seconde), et la boucle s'arrête quand le bandeau n'est pas à
// l'écran ou pendant que la page défile.
let compsHalfCache = 0
let compsVisible = true
let pageScrolling = false
let pageScrollTimer = null
function refreshCompsHalf() {
  compsHalfCache = compsEl.value ? compsHalf(compsEl.value) : 0
}
function onPageScroll() {
  pageScrolling = true
  clearTimeout(pageScrollTimer)
  pageScrollTimer = setTimeout(() => {
    pageScrolling = false
    compsLast = 0
  }, 180)
}
function compsTick(t) {
  const el = compsEl.value
  if (el && compsVisible && !pageScrolling) {
    if (!compsHalfCache) refreshCompsHalf()
    const half = compsHalfCache
    if (!compsHeld && half > 0) {
      const dt = compsLast ? Math.min(64, t - compsLast) : 16
      compsPos += (half / COMPS_LOOP_SECONDS) * (dt / 1000)
      if (compsPos >= half) compsPos -= half
      el.scrollLeft = compsPos
    } else if (half > 0) {
      // Pendant que l'utilisateur fait défiler : boucle sans fin dans les deux sens.
      if (el.scrollLeft >= half) el.scrollLeft -= half
      else if (el.scrollLeft <= 0) el.scrollLeft += half
      compsPos = el.scrollLeft
    }
  }
  compsLast = t
  compsRaf = requestAnimationFrame(compsTick)
}
function compsHold() {
  compsHeld = true
  clearTimeout(compsResumeTimer)
}
function compsRelease() {
  clearTimeout(compsResumeTimer)
  // Laisse finir l'élan du doigt, puis reprend le défilement automatique.
  compsResumeTimer = setTimeout(() => {
    compsHeld = false
    compsPos = compsEl.value?.scrollLeft ?? compsPos
  }, 1400)
}
function compsNudge() {
  compsHold()
  compsRelease()
}
let compsObserver = null
onMounted(() => {
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return
  window.addEventListener('scroll', onPageScroll, { passive: true })
  window.addEventListener('resize', refreshCompsHalf, { passive: true })
  if ('IntersectionObserver' in window && compsEl.value) {
    compsObserver = new IntersectionObserver((entries) => {
      compsVisible = entries[0]?.isIntersecting ?? true
      compsLast = 0
    })
    compsObserver.observe(compsEl.value)
  }
  compsRaf = requestAnimationFrame(compsTick)
})

// Effet au défilement (19/11/2026) : chaque carte (sauf la première, qui garde
// sa propre animation) grossit légèrement quand elle passe au centre de
// l'écran, puis reprend sa taille en sortant. La classe est posée à la main
// sur l'élément (pas de :class, pour ne rien re-rendre pendant le scroll).
const listEl = ref(null)
let focusObserver = null
function observeCards() {
  if (!focusObserver || !listEl.value) return
  focusObserver.disconnect()
  listEl.value.querySelectorAll('.ml-item').forEach((el) => focusObserver.observe(el))
}
onMounted(() => {
  if (!('IntersectionObserver' in window)) return
  if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return
  focusObserver = new IntersectionObserver(
    (entries) => {
      for (const e of entries) e.target.classList.toggle('is-focus', e.isIntersecting)
    },
    // Bande au milieu de l'écran (30 % de la hauteur) : la carte qui la traverse est "au centre".
    { rootMargin: '-35% 0px -35% 0px', threshold: 0 },
  )
  observeCards()
})
onUnmounted(() => {
  window.removeEventListener('scroll', onPageScroll)
  window.removeEventListener('resize', refreshCompsHalf)
  compsObserver?.disconnect()
  clearTimeout(pageScrollTimer)
  creditOnly.value = false
  focusObserver?.disconnect()
  cancelAnimationFrame(compsRaf)
  clearTimeout(compsResumeTimer)
})
const searchQuery = ref('')
const searchOpen = ref(false)
// Recherche (28/11/2026) : suggestions de joueurs (tous ceux suivis par
// Tennly, via /api/players) et de tournois, en plus du filtre des matchs.
const playerHits = ref([])
let playerSearchTimer = null
let playerSearchSeq = 0
watch(searchQuery, (value) => {
  clearTimeout(playerSearchTimer)
  const term = value.trim()
  if (term.length < 2) {
    playerHits.value = []
    return
  }
  playerSearchTimer = setTimeout(async () => {
    const seq = ++playerSearchSeq
    try {
      const data = await api.get(`/api/players?fullName=${encodeURIComponent(term)}&order[eloOverall]=desc&itemsPerPage=5`)
      if (seq === playerSearchSeq) playerHits.value = data['hydra:member'] ?? data['member'] ?? []
    } catch {
      if (seq === playerSearchSeq) playerHits.value = []
    }
  }, 220)
})
const tournamentHits = computed(() => {
  const q = normalizeSearch(searchQuery.value.trim())
  if (q.length < 2) return []
  const names = []
  for (const m of matches.value) {
    const name = m.tournamentName
    if (name && !names.includes(name) && normalizeSearch(name).includes(q)) names.push(name)
    if (names.length >= 3) break
  }
  return names
})
function toggleSearch() {
  searchOpen.value = !searchOpen.value
  if (!searchOpen.value) searchQuery.value = ''
}
function goToPlayer(p) {
  searchOpen.value = false
  searchQuery.value = ''
  router.push({ name: 'player-profile', params: { id: p.id } })
}
function goToTournament(name) {
  searchOpen.value = false
  searchQuery.value = ''
  router.push({ name: 'tournament-detail', params: { name } })
}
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
// 20/11/2026 : sélecteur de jours et bouton calendrier retirés à la demande —
// le tableau montre toujours toutes les dates (en direct, à venir, puis
// terminés). selectedDay reste à null.
const selectedDay = ref(null)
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
// Hommes / Femmes (18/11/2026) : ATP = hommes, WTA = femmes (Player::$tour).
const gender = ref('all')
const GENDERS = [
  { key: 'all', label: 'Tous' },
  { key: 'atp', label: 'Hommes' },
  { key: 'wta', label: 'Femmes' },
]
// Filtre "Crédit" (18/11/2026) : le système de crédits n'existe pas encore,
// le filtre affiche donc honnêtement "bientôt" au lieu d'une liste.
// 19/11/2026 : le bouton est passé dans le header (App.vue), état partagé.
const { creditOnly } = useCreditFilter()

// Panneau de filtres qui glisse depuis le bas (18/11/2026), ouvert par le
// bouton bleu à côté de "Crédit".
// 20/11/2026 : filtres repliés à l'arrivée, seul le bouton « Filtrer » est visible.
const filtersOpen = ref(false)
function resetFilters() {
  gender.value = 'all'
  creditOnly.value = false
  selectedTournament.value = null
  liveOnly.value = false
}
function matchesSearch(m) {
  const q = normalizeSearch(searchQuery.value.trim())
  if (!q) return true
  return normalizeSearch(`${m.playerA?.fullName ?? ''} ${m.playerB?.fullName ?? ''} ${m.tournamentName ?? ''}`).includes(q)
}
// Matchs du jour choisi (+ recherche), avant le filtre tournoi.
const dayMatches = computed(() =>
  matches.value.filter(
    (m) =>
      // Pendant une recherche, tous les jours sont pris en compte.
      (!selectedDay.value || searchQuery.value.trim() || dayKey(m.scheduledAt) === selectedDay.value) &&
      (gender.value === 'all' || (m.playerA?.tour || 'atp') === gender.value) &&
      matchesSearch(m),
  ),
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

// Liste filtrée / rechargée : on (ré)observe les nouvelles cartes.
watch(
  [filteredMatches, loading],
  () => nextTick(observeCards),
)

// Message de bienvenue (19/11/2026) : une seule fois, juste après une
// connexion / inscription lancée depuis une analyse verrouillée.
const showWelcome = ref(false)
let welcomeTimer = null
onMounted(() => {
  if (consumeWelcome()) {
    showWelcome.value = true
    welcomeTimer = setTimeout(() => (showWelcome.value = false), 5000)
  }
})
onUnmounted(() => clearTimeout(welcomeTimer))

/* ---- État vide (19/11/2026) ---- */
// Pourquoi la liste est vide : sert au titre et au bouton de MatchesEmptyState.
const emptyReason = computed(() => {
  if (creditOnly.value) return 'credit'
  if (searchQuery.value.trim()) return 'search'
  if (gender.value !== 'all' || selectedTournament.value || liveOnly.value) return 'filters'
  return 'day'
})
function clearFiltersOnly() {
  gender.value = 'all'
  selectedTournament.value = null
  liveOnly.value = false
}
const selectedDayLabel = computed(() =>
  selectedDay.value
    ? new Date(selectedDay.value + 'T12:00:00').toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
    : '',
)
// Prochain jour (de la semaine affichée) qui a des matchs : d'abord après le
// jour choisi, sinon le plus proche avant. Calculé sur les données chargées.
const nextDayWithMatches = computed(() => {
  const ref0 = selectedDay.value ?? dayKey(new Date())
  const withMatches = days.value.filter((d) => d.key !== ref0 && countByDay.value[d.key])
  const after = withMatches.filter((d) => d.key > ref0)
  const target = after[0] ?? withMatches.filter((d) => d.key < ref0).pop()
  if (!target) return null
  const label = target.date.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric' })
  return { key: target.key, label }
})
// Derniers résultats : matchs terminés déjà chargés (aucune requête en plus).
const recentResults = computed(() =>
  matches.value
    .filter((m) => m.status === 'finished' || m.status === 'walkover')
    .sort((a, b) => new Date(b.scheduledAt) - new Date(a.scheduledAt))
    .slice(0, 4),
)

/* ---- Diaporama du bloc du haut : balayage au doigt (19/11/2026) ---- */
const heroSlides = ref(null)
let touchX = 0
let touchY = 0
function onHeroTouchStart(e) {
  const t = e.touches?.[0]
  if (!t) return
  touchX = t.clientX
  touchY = t.clientY
  heroSlides.value?.hold()
}
function onHeroTouchEnd(e) {
  const t = e.changedTouches?.[0]
  if (t) {
    const dx = t.clientX - touchX
    const dy = t.clientY - touchY
    // Geste horizontal net, en dehors de la recherche : diapositive suivante / précédente.
    const inSearch = e.target?.closest?.('.ml-search')
    if (!inSearch && Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.4) {
      if (dx < 0) heroSlides.value?.next()
      else heroSlides.value?.prev()
    }
  }
  heroSlides.value?.release()
}
</script>

<template>
  <section class="ml">
    <div class="ml-inner">
      <Transition name="ml-welcome">
        <div v-if="showWelcome" class="ml-welcome" role="status" @click="showWelcome = false">
          <i aria-hidden="true"></i>
          <span><b>Bienvenue !</b> Choisis un match pour voir son analyse.</span>
        </div>
      </Transition>
      <!-- En-tête photo : loupe, titre -->
      <!-- Fond en diaporama (19/11/2026) : terrain, actus, compétitions —
           voir MatchesHeroSlides.vue. Balayage au doigt sur tout le bloc. -->
      <header
        class="ml-hero ml-hero--slides"
        :class="{ 'is-searching': searchOpen }"
        @touchstart.passive="onHeroTouchStart"
        @touchend.passive="onHeroTouchEnd"
        @touchcancel.passive="onHeroTouchEnd"
      >
        <MatchesHeroSlides ref="heroSlides" />

        <div class="ml-hero-top">
          <button type="button" class="ml-round" :class="{ on: searchOpen }" aria-label="Rechercher un match" @click="toggleSearch">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M21 21l-4.3-4.3" /></svg>
          </button>
        </div>

        <div v-if="searchOpen" class="ml-search">
          <svg class="ml-search-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M21 21l-4.3-4.3" /></svg>
          <input
            v-model="searchQuery"
            type="search"
            enterkeyhint="search"
            autocomplete="off"
            autocorrect="off"
            spellcheck="false"
            placeholder="Joueur ou tournoi…"
            aria-label="Rechercher un joueur ou un tournoi"
            autofocus
          />
          <button v-if="searchQuery" type="button" class="ml-search-clear" aria-label="Effacer la recherche" @click="searchQuery = ''">✕</button>
          <!-- Suggestions : joueurs et tournois, chacun mène à sa page. -->
          <div v-if="playerHits.length || tournamentHits.length" class="ml-suggest" role="listbox">
            <p v-if="playerHits.length" class="ml-suggest-label">Joueurs</p>
            <button v-for="p in playerHits" :key="'p' + p.id" type="button" class="ml-suggest-item" @click="goToPlayer(p)">
              <span class="ml-suggest-name">{{ p.fullName }}</span>
              <span class="ml-suggest-meta">{{ (p.tour || 'atp').toUpperCase() }}{{ p.atpWtaRank ? ` · N°${p.atpWtaRank}` : '' }}</span>
            </button>
            <p v-if="tournamentHits.length" class="ml-suggest-label">Tournois</p>
            <button v-for="t in tournamentHits" :key="'t' + t" type="button" class="ml-suggest-item" @click="goToTournament(t)">
              <span class="ml-suggest-name">{{ t }}</span>
              <span class="ml-suggest-meta">Voir le tournoi</span>
            </button>
          </div>
        </div>

        <!-- Titre de la page pour Google et les lecteurs d'écran ; à l'écran,
             il apparaît dans la carte (diapositive terrain). -->
        <h1 class="ml-sr">Tableau des matchs</h1>

      </header>

      <!-- Compétitions couvertes : logos monochromes qui défilent lentement -->
      <div
        ref="compsEl"
        class="ml-comps"
        aria-label="Compétitions analysées par Tennly"
        @touchstart.passive="compsHold"
        @touchend="compsRelease"
        @touchcancel="compsRelease"
        @mouseenter="compsHold"
        @mouseleave="compsRelease"
        @wheel.passive="compsNudge"
      >
        <div class="ml-comps-track">
          <RouterLink
            v-for="(c, i) in [...COMPETITIONS, ...COMPETITIONS]"
            :key="c.label + i"
            :to="{ name: 'competition', params: { slug: c.slug } }"
            class="ml-comp"
            :aria-label="c.label"
            :aria-hidden="i >= COMPETITIONS.length ? 'true' : null"
            :tabindex="i >= COMPETITIONS.length ? -1 : null"
          >
            <img :src="c.logo" alt="" loading="lazy" />
          </RouterLink>
        </div>
      </div>

      <!-- Puces tournois -->
      <div class="ml-chips" role="tablist" aria-label="Filtrer par tournoi">
        <button
          type="button"
          class="ml-chip ml-chip--icon ml-chip--filter"
          :class="{ active: filtersOpen }"
          :aria-label="filtersOpen ? 'Masquer les filtres' : 'Afficher les filtres'"
          :aria-expanded="filtersOpen"
          @click="filtersOpen = !filtersOpen"
        >
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h10M18 7h2M4 17h2M10 17h10" /><circle cx="16" cy="7" r="2" /><circle cx="8" cy="17" r="2" /></svg>
          <span>Filtrer</span>
        </button>
        <!-- Filtres masqués par défaut (18/11/2026) : le bouton les fait
             apparaître / disparaître en glissant depuis la gauche. -->
        <TransitionGroup name="ml-reveal">
        <!-- Hommes / Femmes au même endroit que Crédit (18/11/2026) -->
        <button
          v-for="(g, gi) in filtersOpen ? GENDERS.filter((x) => x.key !== 'all') : []"
          :key="g.key"
          :style="{ '--d': gi + 1 }"
          type="button"
          class="ml-chip"
          :class="{ active: gender === g.key }"
          @click="gender = gender === g.key ? 'all' : g.key; selectedTournament = null"
        >
          {{ g.label }}
        </button>
        <button
          v-for="(t, ti) in filtersOpen ? tournaments : []"
          :key="'t-' + t"
          type="button"
          class="ml-chip"
          :style="{ '--d': ti + 3 }"
          :class="{ active: selectedTournament === t }"
          @click="selectedTournament = selectedTournament === t ? null : t"
        >
          {{ t }}
        </button>
        </TransitionGroup>
      </div>

      <!-- Titre "Tous les tournois" + nombre de matchs retirés (17/11/2026, sur
           demande) ; seul le bouton "En direct" reste, s'il y a des matchs en cours. -->
      <div v-if="liveCount" class="ml-head ml-head--live">
        <button v-if="liveCount" type="button" class="ml-live" :class="{ on: liveOnly }" @click="liveOnly = !liveOnly">
          <i aria-hidden="true"></i>En direct · {{ liveCount }}
        </button>
      </div>

      <div class="ml-panel">
        <div v-if="loading" aria-hidden="true">
          <div v-for="n in 4" :key="n" class="ml-skeleton"></div>
        </div>
        <p v-else-if="error && !creditOnly" class="ml-state">Impossible de charger les matchs pour le moment.</p>
        <!-- État vide riche (19/11/2026) : voir MatchesEmptyState.vue. -->
        <MatchesEmptyState
          v-else-if="creditOnly || !filteredMatches.length"
          :reason="emptyReason"
          :day-label="selectedDayLabel"
          :query="searchQuery"
          :next-day="nextDayWithMatches"
          :show-all-dates="Boolean(selectedDay)"
          :recent-results="recentResults"
          @go-day="(k) => (selectedDay = k)"
          @all-dates="selectedDay = null"
          @clear-search="searchQuery = ''; searchOpen = false"
          @clear-filters="clearFiltersOnly"
          @credit-off="creditOnly = false"
          @open="openMatch"
        />
        <div v-else ref="listEl">
          <div v-for="(match, i) in filteredMatches" :key="match.id" class="ml-item" :style="{ animationDelay: Math.min(i, 10) * 0.05 + 's', '--i': i % 6 }">
            <MatchCard :match="match" @open="openMatch" />
          </div>
        </div>
      </div>
    </div>
    <PaywallModal :open="loginOpen" closable @close="loginOpen = false" @logged-in="onLoggedIn" />
</section>
</template>

<style scoped>
/* Refonte 17/11/2026 — palette : bleu nuit #07152D, blanc, vert fluo #8290a8, gris acier #8290A8 */
.ml {
  --navy: #07152d;
  --lime: #8290a8;
  --steel: #8290a8;
  position: relative;
  width: 100vw;
  left: 50%;
  margin-left: -50vw;
  margin-top: -1px;
  padding: 18px 0 64px;
  background: var(--navy);
  color: #fff;
  min-height: 100vh;
}
.ml-inner {
  max-width: 760px;
  margin: 0 auto;
  padding: 0 14px;
}
.ml-hero {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  border-radius: 34px;
  padding: 18px 18px 20px;
  min-height: 330px;
  display: flex;
  flex-direction: column;
}
/* Recherche ouverte : les suggestions peuvent dépasser du bloc (le
   diaporama garde ses coins arrondis, il a son propre cadre). */
.ml-hero.is-searching {
  overflow: visible;
  z-index: 20;
}
.ml-hero-img {
  position: absolute;
  inset: 0;
  z-index: -2;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 30%;
}
.ml-hero-shade {
  position: absolute;
  inset: 0;
  z-index: -1;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.05) 30%, rgba(7, 21, 45, 0.55) 100%);
}
.ml-hero-top {
  display: flex;
  justify-content: space-between;
}
.ml-round {
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  border: 1px solid rgba(255, 255, 255, 0.18);
  background: rgba(7, 21, 45, 0.35);
  backdrop-filter: blur(10px);
  color: #fff;
  cursor: pointer;
  transition: background 0.2s ease, transform 0.2s ease;
}
.ml-round:hover {
  transform: scale(1.05);
}
.ml-round.on {
  background: #fff;
  color: var(--navy);
}
.ml-round svg,
.ml-chip--icon svg {
  width: 22px;
  height: 22px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.ml-search {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 12px;
  padding: 0 16px;
  height: 48px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.92);
}
.ml-search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  font: inherit;
  /* 16 px minimum : en dessous, l'iPhone zoome sur le champ et décale la page. */
  font-size: 16px;
  color: var(--navy);
  outline: none;
  -webkit-appearance: none;
  appearance: none;
}
.ml-search input::-webkit-search-cancel-button {
  display: none;
}
.ml-search-icon {
  width: 18px;
  height: 18px;
  flex: none;
  fill: none;
  stroke: var(--steel);
  stroke-width: 2;
  stroke-linecap: round;
}
.ml-search-clear {
  font-size: 14px;
  padding: 6px;
}
.ml-suggest {
  position: absolute;
  top: calc(100% + 8px);
  left: 0;
  right: 0;
  max-height: 320px;
  overflow-y: auto;
  padding: 8px;
  border-radius: 20px;
  background: #0e2247;
  border: 1px solid rgba(255, 255, 255, 0.1);
  box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.7);
  text-align: left;
}
.ml-suggest-label {
  margin: 6px 10px 4px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #8290a8;
}
.ml-search .ml-suggest-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  width: 100%;
  padding: 11px 12px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  color: #fff;
  font: inherit;
  font-size: 15px;
  text-align: left;
  cursor: pointer;
}
.ml-search .ml-suggest-item:active,
.ml-search .ml-suggest-item:hover {
  background: rgba(255, 255, 255, 0.07);
}
.ml-suggest-name {
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ml-suggest-meta {
  flex: none;
  font-size: 12px;
  color: #8290a8;
}
.ml-search button {
  border: 0;
  background: none;
  color: var(--steel);
  cursor: pointer;
}
.ml-hero-title {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  margin-top: auto;
  padding: 0 4px 14px;
}
.ml-hero-title h1 {
  margin: 0;
  font-size: clamp(24px, 6.4vw, 34px);
  font-weight: 700;
  letter-spacing: -0.02em;
}
.ml-hero-title span {
  font-size: 14px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.85);
  white-space: nowrap;
}
.ml-days {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 6px;
}
.ml-day {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 14px 0 16px;
  border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, 0.22);
  background: rgba(255, 255, 255, 0.16);
  backdrop-filter: blur(10px);
  color: #fff;
  font: inherit;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease;
}
.ml-day span {
  font-size: 12.5px;
  font-weight: 600;
  text-transform: capitalize;
}
.ml-day b {
  font-size: 16px;
  font-weight: 700;
}
.ml-day i {
  position: absolute;
  bottom: 6px;
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--lime);
}
.ml-day.empty {
  opacity: 0.6;
}
.ml-day.active {
  background: #fff;
  color: var(--navy);
  opacity: 1;
}
.ml-day.active i {
  background: var(--navy);
}
.ml-chips {
  display: flex;
  gap: 10px;
  margin: 22px -14px 0;
  padding: 0 14px 4px;
  overflow-x: auto;
  scrollbar-width: none;
}
.ml-chips::-webkit-scrollbar {
  display: none;
}
.ml-chip {
  flex: none;
  height: 52px;
  padding: 0 22px;
  border-radius: 999px;
  border: 0;
  background: rgba(255, 255, 255, 0.08);
  color: rgba(255, 255, 255, 0.85);
  font: inherit;
  font-size: 15px;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease;
}
.ml-chip:hover {
  background: rgba(255, 255, 255, 0.14);
}
.ml-chip.active {
  background: #fff;
  color: var(--navy);
}
.ml-chip--icon {
  display: grid;
  place-items: center;
  width: 52px;
  padding: 0;
}
.ml-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 26px 4px 16px;
}
.ml-head h2 {
  margin: 0;
  font-size: 22px;
  font-weight: 700;
  letter-spacing: -0.01em;
}
.ml-head p {
  margin: 4px 0 0;
  font-size: 14px;
  color: var(--steel);
  text-transform: none;
}
.ml-live {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  height: 48px;
  padding: 0 22px;
  border-radius: 999px;
  border: 0;
  background: var(--lime);
  color: var(--navy);
  font: inherit;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 10px 26px -10px rgba(130, 144, 168, 0.6);
}
.ml-live i {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #e5484d;
  animation: mlPulse 1.4s ease-in-out infinite;
}
.ml-live.on {
  outline: 3px solid #fff;
  outline-offset: 2px;
}
.ml-panel {
  padding: 14px 12px 2px;
  border-radius: 30px;
  background: #fff;
  color: var(--navy);
}
.ml-item {
  animation: mlUp 0.45s ease both;
}
.ml-skeleton {
  height: 170px;
  margin-bottom: 14px;
  border-radius: 20px;
  background: linear-gradient(90deg, #eef1f6, #f7f9fc, #eef1f6) 0 0 / 200% 100%;
  animation: mlShimmer 1.4s linear infinite;
}
.ml-state {
  margin: 0;
  padding: 30px 12px 40px;
  text-align: center;
  color: var(--steel);
  font-size: 15px;
}
.ml-link {
  display: block;
  margin: 12px auto 0;
  border: 0;
  background: none;
  color: var(--navy);
  font: inherit;
  font-weight: 700;
  text-decoration: underline;
  text-decoration-color: var(--lime);
  text-decoration-thickness: 3px;
  text-underline-offset: 4px;
  cursor: pointer;
}
.ml-round:focus-visible,
.ml-day:focus-visible,
.ml-chip:focus-visible,
.ml-live:focus-visible {
  outline: 3px solid var(--lime);
  outline-offset: 2px;
}
@keyframes mlUp {
  from { opacity: 0; transform: translateY(14px); }
  to { opacity: 1; transform: none; }
}
@keyframes mlShimmer {
  to { background-position: -200% 0; }
}
@keyframes mlPulse {
  0%, 100% { opacity: 1; }
  50% { opacity: 0.35; }
}
@media (min-width: 900px) {
  .ml {
    padding-top: 32px;
  }
  .ml-hero {
    min-height: 380px;
    padding: 24px 26px 26px;
  }
}
@media (prefers-reduced-motion: reduce) {
  .ml-item,
  .ml-skeleton,
  .ml-live i {
    animation: none;
  }
}

/* Style Apple clair (17/11/2026) : fond gris très clair, puces blanches,
   panneau de matchs blanc ; seule la carte photo du haut reste foncée. */
.ml {
  background: var(--bg);
  color: var(--ink);
}
.ml-chip {
  background: #fff;
  color: var(--ink);
  box-shadow: 0 1px 2px rgba(7, 21, 45, 0.06), inset 0 0 0 1px rgba(7, 21, 45, 0.07);
}
.ml-chip:hover {
  background: #fff;
  box-shadow: 0 1px 2px rgba(7, 21, 45, 0.06), inset 0 0 0 1px rgba(7, 21, 45, 0.18);
}
.ml-chip.active {
  background: var(--navy);
  color: #fff;
  box-shadow: none;
}
.ml-head h2 {
  color: var(--ink);
}
.ml-head p {
  color: var(--grey);
}
.ml-live.on {
  outline-color: var(--navy);
}
.ml-panel {
  background: transparent;
  padding: 0;
}
.ml-hero {
  color: #fff;
}

/* Photo de courts vue du ciel (17/11/2026) : image claire, donc voile bleu nuit
   un peu plus marqué en bas pour garder le titre et les jours lisibles. */
.ml-hero-img {
  object-position: 50% 40%;
}
.ml-hero-shade {
  background:
    linear-gradient(180deg, rgba(7, 21, 45, 0.25) 0%, rgba(7, 21, 45, 0.05) 30%, rgba(7, 21, 45, 0.55) 70%, rgba(7, 21, 45, 0.85) 100%);
}

/* En-tête photo plus compact (17/11/2026) : il prenait trop de place. */
.ml-hero {
  min-height: 0;
  padding: 12px 12px 14px;
  border-radius: 28px;
}
.ml-round {
  width: 40px;
  height: 40px;
}
.ml-round svg {
  width: 18px;
  height: 18px;
}
.ml-hero-title {
  margin-top: 26px;
  padding: 0 4px 10px;
}
.ml-hero-title h1 {
  font-size: 22px;
}
.ml-hero-title span {
  font-size: 13px;
}
.ml-days {
  gap: 5px;
}
.ml-day {
  gap: 4px;
  padding: 8px 0 12px;
}
.ml-day span {
  font-size: 11px;
}
.ml-day b {
  font-size: 15px;
}
.ml-day i {
  bottom: 4px;
  width: 4px;
  height: 4px;
}
@media (min-width: 900px) {
  .ml-hero {
    min-height: 0;
    padding: 16px 18px 18px;
  }
  .ml-hero-title {
    margin-top: 40px;
  }
}

/* En-tête un peu plus haut (17/11/2026) : plus de photo AU-DESSUS du titre,
   le bas (jours) ne bouge pas — place gardée sous la carte pour des sponsors. */
.ml-hero-title {
  margin-top: 70px;
}
@media (min-width: 900px) {
  .ml-hero-title {
    margin-top: 90px;
  }
}

.ml-head--live {
  justify-content: flex-end;
  margin: 18px 4px 4px;
}
.ml-panel {
  margin-top: 18px;
}

/* Bandeau des compétitions (17/11/2026) : logos gris sur pastilles blanches,
   défilement lent et continu, pause au survol. */
.ml-comps {
  position: relative;
  overflow: hidden;
  margin: 16px -14px 0;
  padding: 4px 0;
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 12%, #000 88%, transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0, #000 12%, #000 88%, transparent 100%);
}
.ml-comps-track {
  display: flex;
  gap: 12px;
  width: max-content;
  animation: mlComps 24s linear infinite;
}
.ml-comps:hover .ml-comps-track {
  animation-play-state: paused;
}
.ml-comp {
  flex: none;
  display: grid;
  place-items: center;
  width: 96px;
  height: 52px;
  overflow: hidden;
  padding: 0 12px;
  border-radius: 16px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(7, 21, 45, 0.05), inset 0 0 0 1px rgba(7, 21, 45, 0.06);
}
.ml-comp img {
  display: block;
  width: auto;
  height: 30px;
  max-width: 66px;
  object-fit: contain;
  opacity: 0.55;
  transition: opacity 0.2s ease;
}
.ml-comp:hover img {
  opacity: 0.9;
}
@keyframes mlComps {
  to { transform: translateX(calc(-50% - 6px)); }
}
@media (prefers-reduced-motion: reduce) {
  .ml-comps-track {
    animation: none;
  }
}

/* Logos seuls, sans pastille blanche (17/11/2026). */
.ml-comps-track {
  gap: 34px;
  align-items: center;
}
.ml-comp {
  width: auto;
  height: 44px;
  padding: 0;
  border-radius: 0;
  background: none;
  box-shadow: none;
}
.ml-comp img {
  height: 30px;
  max-width: 80px;
}
.ml-comp {
  cursor: pointer;
}
.ml-comp:focus-visible {
  outline: 2px solid var(--navy);
  outline-offset: 4px;
  border-radius: 8px;
}

/* Bandeau de logos défilable à la main (17/11/2026) : le mouvement automatique
   est fait en JavaScript (voir compsTick), plus par l'animation CSS. */
.ml-comps {
  overflow-x: auto;
  overscroll-behavior-x: contain;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}
.ml-comps::-webkit-scrollbar {
  display: none;
}
.ml-comps-track,
.ml-comps:hover .ml-comps-track {
  animation: none;
}

/* Hommes / Femmes : sélecteur segmenté façon iOS (18/11/2026) */
.ml-seg {
  display: flex;
  gap: 4px;
  margin: 20px 0 0;
  padding: 4px;
  border-radius: 999px;
  background: #e6e9ef;
}
.ml-seg-btn {
  flex: 1;
  height: 42px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #5f6b80;
  font: inherit;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
}
.ml-seg-btn.active {
  background: #fff;
  color: #07152d;
  box-shadow: 0 4px 12px -6px rgba(7, 21, 45, 0.35);
}
.ml-seg-btn:focus-visible {
  outline: 3px solid rgba(7, 21, 45, 0.25);
  outline-offset: 2px;
}
.ml-chip--credit {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}
.ml-chip--credit svg {
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
}

/* Filtres plus compacts (18/11/2026) */
.ml-chips {
  gap: 8px;
  margin-top: 16px;
}
.ml-chip {
  height: 38px;
  padding: 0 15px;
  font-size: 13.5px;
}
.ml-chip--icon {
  width: 38px;
  padding: 0;
}
.ml-chip--icon svg {
  width: 18px;
  height: 18px;
}
.ml-chip--credit {
  gap: 6px;
}
.ml-chip--credit svg {
  width: 16px;
  height: 16px;
}

/* Panneau de filtres façon "store" iOS (18/11/2026) */
.ml-sheet-wrap {
  position: fixed;
  inset: 0;
  z-index: 200;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(7, 21, 45, 0.35);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
}
.ml-sheet {
  width: 100%;
  max-width: 520px;
  max-height: 82vh;
  overflow-y: auto;
  box-sizing: border-box;
  padding: 10px 20px calc(20px + env(safe-area-inset-bottom));
  border-radius: 26px 26px 0 0;
  background: #fff;
  color: #07152d;
  box-shadow: 0 -20px 50px -20px rgba(7, 21, 45, 0.4);
}
.ml-sheet-grab {
  width: 40px;
  height: 5px;
  margin: 0 auto 10px;
  border-radius: 999px;
  background: #d7dbe3;
}
.ml-sheet-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.ml-sheet-head h3 {
  margin: 0;
  font-size: 22px;
  font-weight: 800;
  letter-spacing: -0.02em;
}
.ml-sheet-close {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 50%;
  background: #f0f2f6;
  color: #07152d;
  cursor: pointer;
}
.ml-sheet-close svg,
.ml-sheet-opt svg {
  width: 16px;
  height: 16px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
}
.ml-sheet-label {
  margin: 20px 0 8px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: #8290a8;
}
.ml-sheet-seg {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 999px;
  background: #eef0f4;
}
.ml-sheet-seg button {
  flex: 1;
  height: 38px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #5f6b80;
  font: inherit;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
}
.ml-sheet-seg button.active {
  background: #fff;
  color: #07152d;
  box-shadow: 0 4px 12px -6px rgba(7, 21, 45, 0.35);
}
.ml-sheet-opts {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.ml-sheet-opt {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 36px;
  padding: 0 14px;
  border: 1.5px solid #e3e6ec;
  border-radius: 999px;
  background: #fff;
  color: #07152d;
  font: inherit;
  font-size: 13.5px;
  font-weight: 600;
  cursor: pointer;
}
.ml-sheet-opt.active {
  border-color: #07152d;
  background: #07152d;
  color: #fff;
}
.ml-sheet-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #e5484d;
}
.ml-sheet-foot {
  display: flex;
  gap: 10px;
  margin-top: 26px;
}
.ml-sheet-reset,
.ml-sheet-apply {
  height: 50px;
  border-radius: 14px;
  font: inherit;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
}
.ml-sheet-reset {
  flex: none;
  padding: 0 18px;
  border: 1.5px solid #e3e6ec;
  background: #fff;
  color: #07152d;
}
.ml-sheet-apply {
  flex: 1;
  border: 0;
  background: #07152d;
  color: #fff;
}
.ml-sheet-enter-active,
.ml-sheet-leave-active {
  transition: opacity 0.25s ease;
}
.ml-sheet-enter-active .ml-sheet,
.ml-sheet-leave-active .ml-sheet {
  transition: transform 0.32s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.ml-sheet-enter-from,
.ml-sheet-leave-to {
  opacity: 0;
}
.ml-sheet-enter-from .ml-sheet,
.ml-sheet-leave-to .ml-sheet {
  transform: translateY(100%);
}

/* Logos des compétitions en bleu marine plein (18/11/2026) : les fichiers
   sont déjà en #07152D, seule l'opacité les rendait gris. */
/* Ajusté : entre gris et bleu marine, sans être trop foncé. */
.ml-comp img {
  opacity: 0.72;
  filter: none;
}
.ml-comp:hover img {
  opacity: 1;
}

/* Apparition / disparition des filtres (18/11/2026) : chaque pastille
   glisse depuis le bouton, l'une après l'autre. */
.ml-reveal-enter-active {
  transition: opacity 0.28s ease, transform 0.36s cubic-bezier(0.2, 0.8, 0.2, 1);
  transition-delay: calc(var(--d, 0) * 0.05s);
}
.ml-reveal-leave-active {
  transition: opacity 0.18s ease, transform 0.2s ease;
}
.ml-reveal-enter-from,
.ml-reveal-leave-to {
  opacity: 0;
  transform: translateX(-16px) scale(0.92);
}
.ml-reveal-leave-active {
  position: absolute;
}
.ml-chips {
  position: relative;
}
.ml-chip--icon {
  transition: background 0.2s ease, color 0.2s ease, transform 0.3s ease;
}
.ml-chip--icon.active svg {
  transform: rotate(90deg);
}
.ml-chip--icon svg {
  transition: transform 0.3s ease;
}

/* Filtres : apparition / disparition instantanée, sans glissement (18/11/2026). */
.ml-reveal-enter-active,
.ml-reveal-leave-active {
  transition: none !important;
}
.ml-reveal-enter-from,
.ml-reveal-leave-to {
  opacity: 1;
  transform: none;
}
</style>

<style scoped>
/* Message de bienvenue après connexion (19/11/2026). */
.ml-welcome {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0 0 12px;
  padding: 12px 16px;
  border-radius: 16px;
  background: #07152d;
  color: #fff;
  font-size: 14px;
  line-height: 1.35;
  cursor: pointer;
  box-shadow: 0 14px 30px -18px rgba(7, 21, 45, 0.7);
}
.ml-welcome i {
  flex: none;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.22);
}
.ml-welcome b {
  color: #fff;
}
.ml-welcome-enter-active,
.ml-welcome-leave-active {
  transition: opacity 0.35s ease, transform 0.35s ease;
}
.ml-welcome-enter-from,
.ml-welcome-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}
html.theme-night .ml-welcome {
  background: rgba(130, 144, 168, 0.16);
  box-shadow: none;
}
</style>

<style scoped>
/* Diaporama du bloc du haut (19/11/2026) : boutons, recherche, titre et
   jours passent au-dessus des diapositives ; un peu plus de place entre les
   boutons et le titre pour la légende (actu / compétition). */
.ml-hero--slides .ml-hero-top,
.ml-hero--slides .ml-search,
.ml-hero--slides .ml-hero-title,
.ml-hero--slides .ml-days {
  position: relative;
  z-index: 2;
}
.ml-hero--slides .ml-hero-title {
  margin-top: 108px;
}
@media (min-width: 900px) {
  .ml-hero--slides .ml-hero-title {
    margin-top: 120px;
  }
}
</style>

<style>
/* Page des matchs en thème bleu nuit (19/11/2026) : thème par défaut,
   quand le téléphone est en mode sombre (classe
   html.is-matches-night posée par App.vue, voir composables/useTheme.js). Non scopé car il dépend d'une classe sur <html> ; tous les
   sélecteurs restent préfixés .ml pour ne toucher aucune autre page.
   Palette Tennly : bleu nuit #07152D, blanc #FFFFFF, vert fluo #B6FF27,
   gris acier #8290A8. Fond = dégradé bleu nuit (haut = #07152D pile, pour
   se raccorder sans couture au header et à la barre Safari), éclairé par un
   halo gris acier en haut et une lueur vert fluo très légère en bas. */
/* Sans démarcation sous le header (19/11/2026) : le haut de la page reste
   #07152D pur sur ~220px (même couleur que le header et la barre Safari),
   le dégradé et les halos ne commencent qu'en dessous. */
/* Sans démarcation avec le footer (19/11/2026) : la page n'a plus son propre
   fond, elle laisse voir le dégradé de <body> (tokens.css), qui couvre toute
   la hauteur, footer compris. */
html.is-matches-night .ml {
  background: transparent;
  color: #fff;
}
html.is-matches-night .ml-chip {
  background: rgba(130, 144, 168, 0.16);
  color: #fff;
}
html.is-matches-night .ml-chip:hover {
  background: rgba(130, 144, 168, 0.26);
}
html.is-matches-night .ml-chip.active {
  background: #fff;
  color: #07152d;
}
html.is-matches-night .ml-head h2 {
  color: #fff;
}
html.is-matches-night .ml-head p,
html.is-matches-night .ml-state {
  color: #8290a8;
}
html.is-matches-night .ml-link {
  color: #fff;
  text-decoration-color: rgba(255, 255, 255, 0.5);
}
html.is-matches-night .ml-live.on {
  outline-color: #fff;
}
/* Logos des compétitions : fichiers en bleu marine, invisibles sur bleu nuit -> passés en blanc. */
html.is-matches-night .ml-comp img {
  filter: brightness(0) invert(1);
  opacity: 0.7;
}
html.is-matches-night .ml-comp:hover img {
  opacity: 1;
}
html.is-matches-night .ml-comp:focus-visible {
  outline-color: #fff;
}
html.is-matches-night .ml-skeleton {
  background: linear-gradient(90deg, #0c2148, #14305e, #0c2148) 0 0 / 200% 100%;
}
html.is-matches-night .ml-item .match-card {
  box-shadow: 0 0 0 1px rgba(130, 144, 168, 0.22);
}
html.is-matches-night .ml-item:first-child .match-card {
  box-shadow: 0 0 0 3px #4f8ef7, 0 18px 40px -18px rgba(79, 142, 247, 0.7);
}
html.is-matches-night .ml-item.is-focus:not(:first-child) .match-card {
  box-shadow: 0 0 0 1px rgba(130, 144, 168, 0.35);
}
</style>

<style scoped>
/* Bouton « Filtrer » (20/11/2026) : icône + texte, les filtres à sa droite
   n'apparaissent qu'au clic. */
/* Bloc du haut en carte « à la une » (20/11/2026) : photo en haut, texte
   dessous (voir MatchesHeroSlides.vue). La loupe et la recherche passent
   par-dessus la photo. */
.ml-hero.ml-hero--slides {
  display: block;
  min-height: 0;
  padding: 0;
  border-radius: 28px;
  background: #0e2247;
  box-shadow: 0 24px 50px -28px rgba(7, 21, 45, 0.6);
}
.ml-hero--slides .ml-hero-top {
  position: absolute;
  top: 14px;
  left: 14px;
  z-index: 3;
}
.ml-hero--slides .ml-search {
  position: absolute;
  top: 64px;
  left: 14px;
  right: 14px;
  z-index: 3;
  margin: 0;
}
.ml-sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}
html.is-matches-night .ml-hero.ml-hero--slides {
  box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.07);
}

/* Cartes compactes (21/11/2026) : seule la taille change, les animations
   (voir le bloc « Animation des cartes de matchs » plus bas). */
.ml-item :deep(.match-card) {
  min-height: 0;
  padding: 14px 16px 15px;
  border-radius: 22px;
  gap: 12px;
}
.ml-item :deep(.mc-top) {
  font-size: 10.5px;
}
.ml-item :deep(.mc-avatar) {
  width: 42px;
  height: 42px;
}
.ml-item :deep(.mc-name) {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 14px;
  line-height: 1.15;
}
.ml-item :deep(.mc-player-right .mc-name) {
  justify-content: flex-end;
}
.ml-item :deep(.mc-winner-icon) {
  flex: none;
}
.ml-item :deep(.mc-top) {
  gap: 6px 8px;
}
.ml-item :deep(.mc-rank) {
  font-size: 11px;
  margin-top: 2px;
}
.ml-item :deep(.mc-player) {
  gap: 10px;
}
.ml-item :deep(.mc-flag) {
  width: 15px;
  height: 15px;
}
.ml-item :deep(.mc-vs) {
  width: 30px;
  height: 30px;
  font-size: 10px;
}
/* Cartes identiques (21/11/2026) : en-tête toujours sur 2 lignes
   (compétition + surface / date + statut), joueurs en grille 1fr · VS · 1fr
   pour que le VS soit pile au centre sur toutes les cartes. */
.ml-item :deep(.mc-top) {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  grid-template-areas: 'tag surface' 'time extra';
  align-items: center;
  gap: 6px 10px;
}
.ml-item :deep(.mc-tag) {
  grid-area: tag;
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  display: block;
}
.ml-item :deep(.mc-tag > *) {
  vertical-align: middle;
}
.ml-item :deep(.mc-tag > :first-child) {
  margin-right: 6px;
}
.ml-item :deep(.mc-surface) {
  grid-area: surface;
  justify-self: end;
}
.ml-item :deep(.mc-time) {
  grid-area: time;
  white-space: nowrap;
}
.ml-item :deep(.mc-live),
.ml-item :deep(.mc-free) {
  grid-area: extra;
  justify-self: end;
}
.ml-item :deep(.mc-body) {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 30px minmax(0, 1fr);
  align-items: center;
  gap: 10px;
}
.ml-item :deep(.mc-player) {
  min-width: 0;
}
.ml-item :deep(.mc-info) {
  flex: 1;
  min-width: 0;
}
.ml-item :deep(.mc-name) {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.ml-item :deep(.mc-rank) {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
/* Vainqueur : plus de coche qui flotte, le perdant est simplement atténué. */
.ml-item :deep(.mc-winner-icon) {
  display: none;
}
.ml-item :deep(.mc-player.is-loser) {
  opacity: 0.5;
}
.ml-item :deep(.mc-result) {
  margin-top: 2px;
}
/* ===== Animation des cartes de matchs — comme le 19/11/2026 =====
   1. Première carte : respire en continu (1 -> 1.05 -> 1) avec un trait
      bleu fixe.
   2. Autres cartes : un peu réduites (0.94) hors du centre de l'écran, elles
      grossissent (1.06) quand elles passent au centre pendant le défilement
      (classe is-focus posée par focusObserver dans le script), avec une
      transition douce. Seul transform est animé : fluide sur iPhone. */
.ml-item :deep(.match-card) {
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  justify-content: center;
  opacity: 1;
  transform-origin: 50% 50%;
}
.ml-item:first-child {
  padding-top: 8px;
}
.ml-item:first-child :deep(.match-card) {
  animation: mlCardBreathe 2.2s ease-in-out infinite;
  box-shadow: 0 0 0 3px #4f8ef7, 0 18px 40px -18px rgba(79, 142, 247, 0.7);
}
@keyframes mlCardBreathe {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.05); }
}
.ml-item:not(:first-child) :deep(.match-card) {
  animation: none;
  transform: scale(0.94);
  will-change: transform;
  transition: transform 0.5s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.ml-item.is-focus:not(:first-child) :deep(.match-card) {
  transform: scale(1.06);
}
@media (prefers-reduced-motion: reduce) {
  .ml-item :deep(.match-card),
  .ml-item:first-child :deep(.match-card),
  .ml-item.is-focus:not(:first-child) :deep(.match-card) {
    animation: none;
    transform: none;
    transition: none;
  }
}
.ml-chip--icon.ml-chip--filter {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  width: auto;
  padding: 0 16px 0 13px;
  font-weight: 700;
}

/* Bandeau des compétitions un peu plus petit (23/11/2026). */
.ml-comps {
  margin-top: 12px;
}
.ml-comp {
  height: 38px;
}
.ml-comp img {
  height: 24px;
  max-width: 56px;
}
</style>
