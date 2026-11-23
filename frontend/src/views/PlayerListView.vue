<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { initials, avatarGradient, flagUrl, hasPhoto, studioUrl, onStudioError, surfaceLabel, GRAND_SLAMS } from '@/utils/playerVisuals'

/**
 * Page "Joueurs et compétitions" — refonte premium (19/11/2026, sur demande).
 * Même langage que l'accueil et /actualites : grandes images, cartes
 * immersives, typo Montserrat gras / fin, palette Tennly, fond en dégradé.
 *
 * Images (aucune téléchargée pour l'occasion) :
 *  - joueurs : photo officielle en base (Player::photoUrl, Wikimedia sous
 *    licence libre), sinon initiales sur un dégradé Tennly ;
 *  - Grands Chelems : les photos déjà utilisées par le site (GRAND_SLAMS) ;
 *  - autres tournois : une photo par surface, prise dans public/images.
 * Données : uniquement l'API (joueurs, matchs, calendrier) + la liste de
 * secours du calendrier déjà présente avant la refonte.
 */

/* ---------------- Images ---------------- */
const SURFACE_IMAGES = {
  dur: 'https://images.unsplash.com/photo-1622163642998-1ea32b0bbc67?w=1920&fm=jpg&q=80&auto=format&fit=crop',
  terre_battue: 'https://images.pexels.com/photos/5739115/pexels-photo-5739115.jpeg?auto=compress&cs=tinysrgb&w=1920',
  gazon: GRAND_SLAMS.wimbledon.img,
  indoor: '/images/courts-aerial.jpg',
}
function normSurface(s) {
  const k = String(s ?? '').toLowerCase()
  if (['hard', 'dur'].includes(k)) return 'dur'
  if (['clay', 'terre_battue', 'terre battue'].includes(k)) return 'terre_battue'
  if (['grass', 'gazon'].includes(k)) return 'gazon'
  if (['indoor', 'carpet', 'moquette'].includes(k)) return 'indoor'
  return k || 'dur'
}
function imageFor(name, surface, slamKey) {
  const slam = slamKey ? GRAND_SLAMS[slamKey] : GRAND_SLAMS[(name ?? '').trim().toLowerCase()]
  if (slam) return slam.img
  return SURFACE_IMAGES[normSurface(surface)] ?? SURFACE_IMAGES.dur
}

/* ---------------- Joueurs ---------------- */
const players = ref([])
const loading = ref(true)
const error = ref(null)
const searchQuery = ref('')
const tourTab = ref('atp')

const photoErrored = reactive(new Set())
function onPhotoError(id) {
  photoErrored.add(id)
}
function showPhoto(p) {
  return hasPhoto(p) && !photoErrored.has(p.id)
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
// Top joueurs du circuit choisi : classement mondial si connu, sinon Elo.
const topPlayers = computed(() =>
  players.value
    .filter((p) => (p.tour || 'atp') === tourTab.value)
    .sort((a, b) => (a.atpWtaRank ?? 9999) - (b.atpWtaRank ?? 9999) || b.eloOverall - a.eloOverall)
    .slice(0, 10),
)
function normalizeSearch(str) {
  return (str ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
}
// Liste complète dans l'ordre du classement mondial (23/11/2026) : N°1 ATP et
// N°1 WTA, puis N°2… (ATP avant WTA à rang égal) ; les non classés à la fin,
// par Elo.
const TOUR_ORDER = { atp: 0, wta: 1 }
const sortedPlayers = computed(() =>
  [...players.value].sort(
    (a, b) =>
      (a.atpWtaRank ?? 9999) - (b.atpWtaRank ?? 9999) ||
      (TOUR_ORDER[a.tour || 'atp'] ?? 2) - (TOUR_ORDER[b.tour || 'atp'] ?? 2) ||
      b.eloOverall - a.eloOverall,
  ),
)
const filteredPlayers = computed(() => {
  const q = normalizeSearch(searchQuery.value.trim())
  if (!q) return sortedPlayers.value
  return sortedPlayers.value.filter((p) => normalizeSearch(p.fullName).includes(q))
})
const PAGE = 24
const shown = ref(PAGE)
const visiblePlayers = computed(() => filteredPlayers.value.slice(0, searchQuery.value.trim() ? 200 : shown.value))

/* ---------------- Tournois de la semaine (matchs en base) ---------------- */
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
        t = { name: m.tournamentName, surface: m.surface, tour: m.playerA?.tour ?? null, count: 0, first: m.scheduledAt, last: m.scheduledAt, isLive: false }
        byName.set(m.tournamentName, t)
      }
      t.count += 1
      if (m.scheduledAt < t.first) t.first = m.scheduledAt
      if (m.scheduledAt > t.last) t.last = m.scheduledAt
      if (m.status === 'live') t.isLive = true
    }
    liveTournaments.value = [...byName.values()].map((t) => ({ ...t, img: imageFor(t.name, t.surface) }))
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

/* ---------------- Calendrier ---------------- */
// Liste de secours (déjà présente avant la refonte) : comble seulement ce que
// l'API ne connaît pas encore.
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
const calendarLoaded = ref(false)
const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
function formatRange(start, end) {
  const a = new Date(`${start}T00:00:00`)
  const b = new Date(`${end}T00:00:00`)
  return a.getMonth() === b.getMonth() && a.getFullYear() === b.getFullYear()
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
          surface: normSurface(r.surface),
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
  } finally {
    calendarLoaded.value = true
  }
}
const todayKey = new Date().toISOString().slice(0, 10)
const upcomingCompetitions = computed(() => {
  const known = new Set(apiCalendar.value.map((c) => `${c.name}|${c.start.slice(0, 4)}`))
  const source = [...apiCalendar.value, ...FALLBACK_CALENDAR.filter((c) => !known.has(`${c.name}|${c.start.slice(0, 4)}`))]
  return source
    .filter((c) => c.end >= todayKey)
    .sort((a, b) => a.start.localeCompare(b.start))
    .slice(0, 8)
    .map((c) => ({ ...c, surface: normSurface(c.surface), img: imageFor(c.name, c.surface, c.slam), ongoing: c.start <= todayKey }))
})

/* ---------------- À la une ---------------- */
// Tournoi en cours (avec matchs en direct, sinon en cours au calendrier),
// sinon le prochain. Jamais inventé : rien n'est affiché si rien n'est connu.
const featured = computed(() => {
  const live = liveTournaments.value.find((t) => t.isLive)
  const cal = upcomingCompetitions.value
  const pick = (name) => cal.find((c) => c.name.toLowerCase() === (name ?? '').toLowerCase())
  if (live) {
    const c = pick(live.name)
    return { name: live.name, place: c?.place ?? '', surface: normSurface(live.surface), dates: c?.label ?? liveDates(live), img: c?.img ?? live.img, status: 'live', count: live.count }
  }
  const ongoing = cal.find((c) => c.ongoing)
  const next = ongoing ?? cal[0]
  if (!next) return null
  const lt = liveTournaments.value.find((t) => t.name.toLowerCase() === next.name.toLowerCase())
  return { name: next.name, place: next.place, surface: next.surface, dates: next.label, img: next.img, status: ongoing ? 'ongoing' : 'next', count: lt?.count ?? 0 }
})

// Le tournoi mis à la une n'est pas répété dans les carrousels juste dessous.
const isFeatured = (name) => !!featured.value && featured.value.name.toLowerCase() === (name ?? '').toLowerCase()
const weekTournaments = computed(() => liveTournaments.value.filter((t) => !isFeatured(t.name)))
const nextCompetitions = computed(() => upcomingCompetitions.value.filter((c) => !isFeatured(c.name)))

/* ---------------- Grandes compétitions ---------------- */
const FLAGSHIP_SLUGS = { 'Australian Open': 'ao', 'Roland-Garros': 'rg', Wimbledon: 'wm', 'US Open': 'us', 'Nitto ATP Finals': 'atp' }
const FLAGSHIPS = [
  { name: 'Australian Open', place: 'Melbourne', surface: 'dur', logo: '/logos/ao.png', slam: 'australian open', text: 'Le premier Grand Chelem de l\'année, en plein été austral.' },
  { name: 'Roland-Garros', place: 'Paris', surface: 'terre_battue', logo: '/logos/rg.png', slam: 'roland-garros', text: 'Le temple de la terre battue, où se joue le Grand Chelem le plus physique.' },
  { name: 'Wimbledon', place: 'Londres', surface: 'gazon', logo: '/logos/wm.png', slam: 'wimbledon', text: 'Le plus ancien tournoi du monde, seul Grand Chelem sur gazon.' },
  { name: 'US Open', place: 'New York', surface: 'dur', logo: '/logos/us.png', slam: 'us open', text: 'Le dernier Grand Chelem de la saison, sous les lumières de New York.' },
  { name: 'Nitto ATP Finals', place: 'Turin', surface: 'indoor', logo: '/logos/atp.png', text: 'Le Masters de fin de saison : seuls les 8 meilleurs joueurs de l\'année y sont qualifiés.' },
  { name: 'Masters 1000', place: '9 tournois par an', surface: 'dur', logo: '/logos/m1000.png', text: 'Les plus gros tournois après les Grands Chelems : Indian Wells, Miami, Monte-Carlo, Madrid, Rome, Paris…' },
].map((c) => ({ ...c, surface: normSurface(c.surface), img: imageFor(c.name, c.surface, c.slam), slug: FLAGSHIP_SLUGS[c.name] }))

/* ---------------- Fond, parallaxe, apparitions ---------------- */
const heroEl = ref(null)
const heroImg = ref(null)
let raf = 0
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
function parallax() {
  raf = 0
  const el = heroEl.value?.$el ?? heroEl.value
  if (!el?.getBoundingClientRect || !heroImg.value) return
  const top = el.getBoundingClientRect().top
  heroImg.value.style.transform = `translate3d(0, ${Math.max(-50, Math.min(50, top * -0.12))}px, 0) scale(1.1)`
}
function onScroll() {
  if (!raf) raf = requestAnimationFrame(parallax)
}
onMounted(() => {
  document.documentElement.classList.add('is-players')
  loadPlayers()
  loadLiveTournaments()
  loadCalendar()
  if (!reducedMotion) window.addEventListener('scroll', onScroll, { passive: true })
})
onBeforeUnmount(() => {
  document.documentElement.classList.remove('is-players')
  window.removeEventListener('scroll', onScroll)
  cancelAnimationFrame(raf)
})
const vReveal = {
  mounted(el, binding) {
    el.classList.add('reveal')
    if (typeof binding.value === 'number' && binding.value > 0) el.style.transitionDelay = binding.value + 'ms'
    if (typeof IntersectionObserver === 'undefined') {
      el.classList.add('is-visible')
      return
    }
    const io = new IntersectionObserver(
      (entries) => entries.forEach((e) => {
        if (e.isIntersecting) {
          el.classList.add('is-visible')
          io.unobserve(el)
        }
      }),
      { threshold: 0.1, rootMargin: '0px 0px -30px 0px' },
    )
    io.observe(el)
  },
}
const statusLabel = { live: 'En direct', ongoing: 'En cours', next: 'Prochain tournoi' }
</script>

<template>
  <section class="pl">
    <div class="pl-eyebrow" v-reveal><i></i>JOUEURS ET COMPÉTITIONS</div>
    <h1 class="pl-title" v-reveal="60">Le tennis, de <b>joueur</b> en <b>joueur</b>, de <b>tournoi</b> en <b>tournoi</b></h1>

    <!-- ===== À la une ===== -->
    <div v-if="!calendarLoaded && !featured" class="pl-sk pl-sk-hero" aria-hidden="true"></div>
    <RouterLink
      v-else-if="featured"
      ref="heroEl"
      class="pl-hero"
      :to="{ name: 'tournament-detail', params: { name: featured.name } }"
      v-reveal="100"
    >
      <img ref="heroImg" class="pl-hero-img" :src="featured.img" alt="" fetchpriority="high" @load="$event.target.classList.add('is-loaded')" />
      <span class="pl-shade" aria-hidden="true"></span>
      <span class="pl-hero-top">
        <span class="pl-tag" :class="{ 'pl-tag--lime': featured.status !== 'next' }">
          <i v-if="featured.status !== 'next'"></i>{{ statusLabel[featured.status] }}
        </span>
        <span class="pl-tag pl-tag--glass">{{ surfaceLabel(featured.surface) }}</span>
      </span>
      <span class="pl-hero-body">
        <span class="pl-meta"><b>{{ featured.dates }}</b><template v-if="featured.place"> · {{ featured.place }}</template></span>
        <span class="pl-hero-name">{{ featured.name }}</span>
        <span v-if="featured.count" class="pl-hero-sub">{{ featured.count }} match{{ featured.count > 1 ? 's' : '' }} à analyser sur Tennly</span>
        <span class="pl-pill"><img class="pl-ball" src="/logo-mark.png" alt="" aria-hidden="true" />VOIR LES MATCHS<span class="pl-pill-arrow" aria-hidden="true">↗</span></span>
      </span>
    </RouterLink>

    <!-- ===== Top joueurs ===== -->
    <div class="pl-sec pl-sec--row" v-reveal>
      <h2>Top <b>joueurs</b></h2>
      <div class="pl-tabs" role="tablist" aria-label="Circuit">
        <button type="button" role="tab" :aria-selected="tourTab === 'atp'" :class="{ on: tourTab === 'atp' }" @click="tourTab = 'atp'">ATP</button>
        <button type="button" role="tab" :aria-selected="tourTab === 'wta'" :class="{ on: tourTab === 'wta' }" @click="tourTab = 'wta'">WTA</button>
      </div>
    </div>
    <div v-if="loading" class="pl-rail" aria-hidden="true">
      <div v-for="n in 3" :key="n" class="pl-sk pl-sk-player"></div>
    </div>
    <div v-else-if="topPlayers.length" class="pl-rail">
      <RouterLink
        v-for="(p, i) in topPlayers"
        :key="p.id"
        class="pl-player"
        :to="{ name: 'player-profile', params: { id: p.id } }"
        v-reveal="i * 60"
      >
        <img v-if="showPhoto(p)" class="pl-img is-portrait is-studio" :src="studioUrl(p)" alt="" loading="lazy" @load="$event.target.classList.add('is-loaded')" @error="onStudioError($event, p, () => onPhotoError(p.id))" />
        <span v-else class="pl-initials" :style="avatarGradient(p.fullName)">{{ initials(p.fullName) }}</span>
        <span class="pl-shade pl-shade--card" aria-hidden="true"></span>
        <span class="pl-rank">{{ p.atpWtaRank ? `N°${p.atpWtaRank}` : '—' }}</span>
        <img v-if="flagUrl(p.countryCode)" class="pl-flag" :src="flagUrl(p.countryCode)" alt="" loading="lazy" @error="$event.target.style.display = 'none'" />
        <span class="pl-player-body">
          <span class="pl-player-name">{{ p.fullName }}</span>
          <span class="pl-player-meta"><b>{{ Math.round(p.eloOverall) }}</b> Elo · {{ p.atpWtaRank ? `N°${p.atpWtaRank} mondial` : 'Non classé' }}</span>
        </span>
      </RouterLink>
    </div>

    <!-- ===== Cette semaine sur Tennly ===== -->
    <template v-if="weekTournaments.length">
      <div class="pl-sec" v-reveal>
        <h2>Cette semaine <b>sur Tennly</b></h2>
      </div>
      <div class="pl-rail">
        <RouterLink
          v-for="(t, i) in weekTournaments"
          :key="t.name"
          class="pl-comp pl-comp--short"
          :to="{ name: 'tournament-detail', params: { name: t.name } }"
          v-reveal="i * 60"
        >
          <img class="pl-img" :src="t.img" alt="" loading="lazy" @load="$event.target.classList.add('is-loaded')" />
          <span class="pl-shade pl-shade--card" aria-hidden="true"></span>
          <span class="pl-comp-top">
            <span v-if="t.isLive" class="pl-tag pl-tag--lime"><i></i>En direct</span>
            <span v-else class="pl-tag pl-tag--glass">{{ liveDates(t) }}</span>
          </span>
          <span class="pl-comp-body">
            <span class="pl-comp-name">{{ t.name }}</span>
            <span class="pl-comp-meta">{{ surfaceLabel(normSurface(t.surface)) }} · {{ t.count }} match{{ t.count > 1 ? 's' : '' }} à analyser →</span>
          </span>
        </RouterLink>
      </div>
    </template>

    <!-- ===== Prochaines compétitions ===== -->
    <template v-if="nextCompetitions.length">
      <div class="pl-sec" v-reveal>
        <h2>Prochaines <b>compétitions</b></h2>
      </div>
      <div class="pl-rail">
        <RouterLink
          v-for="(c, i) in nextCompetitions"
          :key="c.name + c.start"
          class="pl-comp"
          :to="{ name: 'tournament-detail', params: { name: c.name } }"
          v-reveal="i * 60"
        >
          <img class="pl-img" :src="c.img" alt="" loading="lazy" @load="$event.target.classList.add('is-loaded')" />
          <span class="pl-shade pl-shade--card" aria-hidden="true"></span>
          <span class="pl-comp-top">
            <span class="pl-logo"><img :src="c.logo" alt="" loading="lazy" /></span>
            <span v-if="c.ongoing" class="pl-tag pl-tag--lime"><i></i>En cours</span>
            <span v-else-if="c.tag" class="pl-tag pl-tag--glass">{{ c.tag }}</span>
          </span>
          <span class="pl-comp-body">
            <span class="pl-comp-date">{{ c.label }}</span>
            <span class="pl-comp-name">{{ c.name }}</span>
            <span class="pl-comp-meta">{{ [c.place, surfaceLabel(c.surface)].filter(Boolean).join(' · ') }}</span>
          </span>
        </RouterLink>
      </div>
    </template>

    <!-- ===== Les plus grandes compétitions ===== -->
    <div class="pl-sec" v-reveal>
      <h2>Les plus grandes <b>compétitions</b></h2>
    </div>
    <div class="pl-flagships">
      <component
        :is="c.slug ? RouterLink : 'article'"
        v-for="(c, i) in FLAGSHIPS"
        :key="c.name"
        class="pl-flag-card"
        :to="c.slug ? { name: 'competition', params: { slug: c.slug } } : undefined"
        v-reveal="(i % 2) * 70"
      >
        <img class="pl-img" :src="c.img" alt="" loading="lazy" @load="$event.target.classList.add('is-loaded')" />
        <span class="pl-shade pl-shade--card" aria-hidden="true"></span>
        <span class="pl-logo pl-logo--lg"><img :src="c.logo" alt="" loading="lazy" /></span>
        <span class="pl-flag-body">
          <span class="pl-comp-name">{{ c.name }}</span>
          <span class="pl-comp-meta">{{ c.place }} · {{ surfaceLabel(c.surface) }}</span>
          <span class="pl-flag-text">{{ c.text }}</span>
        </span>
      </component>
    </div>

    <!-- ===== Tous les joueurs ===== -->
    <div class="pl-sec" v-reveal>
      <h2>Tous les <b>joueurs</b></h2>
      <p>Classement Elo interne, toutes surfaces confondues.</p>
    </div>
    <label class="pl-search" v-reveal>
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
      <input v-model="searchQuery" type="search" placeholder="Rechercher un joueur…" aria-label="Rechercher un joueur" />
    </label>

    <div v-if="loading" class="pl-list" aria-hidden="true">
      <div v-for="n in 5" :key="n" class="pl-sk pl-sk-row"></div>
    </div>
    <p v-else-if="error" class="pl-state">Impossible de charger la liste des joueurs.</p>
    <p v-else-if="!filteredPlayers.length" class="pl-state">Aucun joueur ne correspond à « {{ searchQuery.trim() }} ».</p>
    <div v-else class="pl-list">
      <RouterLink
        v-for="(p, i) in visiblePlayers"
        :key="p.id"
        class="pl-row"
        :to="{ name: 'player-profile', params: { id: p.id } }"
        v-reveal="(i % 6) * 40"
      >
        <span class="pl-row-pos">{{ sortedPlayers.indexOf(p) + 1 }}</span>
        <span class="pl-avatar" :style="!showPhoto(p) ? avatarGradient(p.fullName) : null">
          <img v-if="showPhoto(p)" class="is-studio" :src="studioUrl(p)" alt="" loading="lazy" @error="onStudioError($event, p, () => onPhotoError(p.id))" />
          <span v-else>{{ initials(p.fullName) }}</span>
          <img v-if="flagUrl(p.countryCode)" class="pl-avatar-flag" :src="flagUrl(p.countryCode)" alt="" loading="lazy" @error="$event.target.style.display = 'none'" />
        </span>
        <span class="pl-row-info">
          <span class="pl-row-name">{{ p.fullName }}</span>
          <span class="pl-row-meta">{{ (p.tour || 'atp').toUpperCase() }} · {{ p.atpWtaRank ? `N°${p.atpWtaRank} mondial` : 'Non classé' }}</span>
        </span>
        <span class="pl-row-elo"><b>{{ Math.round(p.eloOverall) }}</b><small>Elo</small></span>
      </RouterLink>
    </div>
    <button
      v-if="!loading && !searchQuery.trim() && shown < filteredPlayers.length"
      type="button"
      class="pl-more"
      @click="shown += PAGE"
    >
      Voir plus de joueurs
    </button>
  </section>
</template>

<style scoped>
/* Palette Tennly : bleu nuit #07152D, blanc, vert fluo #B6FF27, gris acier
   #8290A8. Thème clair ici, thème bleu nuit (html.theme-night) en fin. */
.pl {
  --lime: #b6ff27;
  --navy: #07152d;
  --steel: #8290a8;
  padding: 18px 0 40px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  color: var(--ink);
}
.pl-eyebrow {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 4px 12px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.14em;
  color: var(--steel);
}
.pl-eyebrow i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--lime);
  box-shadow: 0 0 0 3px rgba(182, 255, 39, 0.25);
}
.pl-title {
  max-width: 14em;
  margin: 0 4px 22px;
  font-size: clamp(28px, 7.6vw, 52px);
  font-weight: 400;
  line-height: 1.12;
  letter-spacing: -0.02em;
  color: var(--grey);
}
.pl-title b {
  font-weight: 800;
  color: var(--ink);
}

/* ---- Images communes ---- */
.pl-img,
.pl-hero-img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  opacity: 0;
  transition: opacity 0.6s ease, transform 0.7s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.pl-img.is-loaded,
.pl-hero-img.is-loaded {
  opacity: 1;
}
.pl-img.is-portrait {
  object-position: 50% 18%;
}
.pl-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.15) 0%, rgba(7, 21, 45, 0) 30%, rgba(7, 21, 45, 0.78) 64%, #07152d 100%);
  pointer-events: none;
}
.pl-shade--card {
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.25) 0%, rgba(7, 21, 45, 0) 32%, rgba(7, 21, 45, 0.92) 100%);
}

/* ---- Étiquettes ---- */
.pl-tag {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 7px 12px;
  border-radius: 999px;
  background: rgba(7, 21, 45, 0.62);
  border: 1px solid rgba(255, 255, 255, 0.14);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.06em;
  white-space: nowrap;
}
.pl-tag i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
}
.pl-tag--lime {
  border: 0;
  background: var(--lime);
  color: var(--navy);
}
.pl-meta {
  display: block;
  margin-bottom: 8px;
  font-size: 12.5px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.75);
}
.pl-meta b {
  color: var(--lime);
}

/* ---- À la une ---- */
.pl-hero {
  position: relative;
  display: block;
  height: 500px;
  overflow: hidden;
  isolation: isolate;
  border-radius: 28px;
  background: var(--navy);
  color: #fff;
  box-shadow: 0 30px 60px -30px rgba(7, 21, 45, 0.6);
}
.pl-hero-img {
  position: absolute;
  inset: -40px 0;
  height: calc(100% + 80px);
  transform: scale(1.1);
  will-change: transform;
  transition: opacity 0.6s ease;
}
.pl-hero-top {
  position: absolute;
  top: 16px;
  left: 16px;
  right: 16px;
  display: flex;
  justify-content: space-between;
}
.pl-hero-body {
  position: absolute;
  left: 20px;
  right: 20px;
  bottom: 20px;
}
.pl-hero-name {
  display: block;
  margin-bottom: 6px;
  font-size: clamp(30px, 8.4vw, 46px);
  font-weight: 800;
  line-height: 1.05;
  letter-spacing: -0.02em;
}
.pl-hero-sub {
  display: block;
  margin-bottom: 18px;
  font-size: 14px;
  color: rgba(255, 255, 255, 0.74);
}
.pl-pill {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 54px;
  margin-top: 16px;
  border-radius: 999px;
  background: #fff;
  color: var(--navy);
  font-size: 15px;
  font-weight: 700;
  letter-spacing: 0.06em;
}
.pl-hero-sub + .pl-pill {
  margin-top: 0;
}
.pl-ball {
  position: absolute;
  left: 8px;
  width: 38px;
  height: 38px;
  object-fit: contain;
  transition: transform 0.6s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.pl-pill-arrow {
  position: absolute;
  right: 22px;
  font-size: 18px;
}
.pl-hero:hover .pl-ball {
  transform: rotate(200deg);
}
.pl-hero:active .pl-pill {
  transform: scale(0.98);
}

/* ---- Titres de section ---- */
.pl-sec {
  margin: 34px 4px 14px;
}
.pl-sec h2 {
  margin: 0;
  font-size: 22px;
  font-weight: 400;
  letter-spacing: -0.01em;
  color: var(--grey);
}
.pl-sec h2 b {
  font-weight: 800;
  color: var(--ink);
}
.pl-sec p {
  margin: 6px 0 0;
  font-size: 13.5px;
  color: var(--grey);
}
.pl-sec--row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.pl-tabs {
  display: flex;
  padding: 3px;
  border-radius: 999px;
  background: var(--card);
  box-shadow: inset 0 0 0 1px var(--line);
}
.pl-tabs button {
  padding: 7px 14px;
  border: 0;
  border-radius: 999px;
  background: none;
  color: var(--grey);
  font: inherit;
  font-size: 12.5px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease;
}
.pl-tabs button.on {
  background: var(--navy);
  color: #fff;
}

/* ---- Carrousels ---- */
.pl-rail {
  display: flex;
  gap: 12px;
  margin: 0 calc(-1 * var(--page-gutter));
  padding: 4px var(--page-gutter) 10px;
  overflow-x: auto;
  /* 20/11/2026 : stabilisation iPhone — le carrousel ne défile QUE à
     l'horizontale (sinon iOS le laisse rebondir verticalement et les cartes
     montent/descendent sous le titre), et le rebond de fin reste dans le
     carrousel au lieu de secouer la page. */
  overflow-y: hidden;
  overscroll-behavior-x: contain;
  touch-action: pan-x pan-y;
  scroll-snap-type: x mandatory;
  scroll-padding: 0 var(--page-gutter);
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}
.pl-rail > * {
  /* Une carte à la fois, sans à-coups pendant le glissé. */
  scroll-snap-stop: normal;
  transform: translateZ(0);
  backface-visibility: hidden;
}
.pl-rail::-webkit-scrollbar {
  display: none;
}

/* Carte joueur (portrait) */
.pl-player {
  position: relative;
  flex: none;
  width: 180px;
  height: 250px;
  overflow: hidden;
  isolation: isolate;
  border-radius: 22px;
  background: var(--navy);
  color: #fff;
  scroll-snap-align: start;
}
.pl-initials {
  display: grid;
  place-items: center;
  width: 100%;
  height: 100%;
  font-size: 46px;
  font-weight: 800;
  letter-spacing: -0.02em;
  color: rgba(255, 255, 255, 0.92);
}
.pl-rank {
  position: absolute;
  top: 12px;
  left: 12px;
  padding: 5px 10px;
  border-radius: 999px;
  background: var(--lime);
  color: var(--navy);
  font-size: 12px;
  font-weight: 800;
}
.pl-flag {
  position: absolute;
  top: 12px;
  right: 12px;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  object-fit: cover;
  box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.85);
}
.pl-player-body {
  position: absolute;
  left: 14px;
  right: 14px;
  bottom: 14px;
}
.pl-player-name {
  display: block;
  font-size: 17px;
  font-weight: 800;
  line-height: 1.15;
}
.pl-player-meta {
  display: block;
  margin-top: 4px;
  font-size: 12px;
  color: rgba(255, 255, 255, 0.75);
}
.pl-player-meta b {
  color: var(--lime);
}

/* Carte compétition */
.pl-comp {
  position: relative;
  flex: none;
  width: 250px;
  height: 300px;
  overflow: hidden;
  isolation: isolate;
  border-radius: 22px;
  background: var(--navy);
  color: #fff;
  scroll-snap-align: start;
}
.pl-comp--short {
  height: 220px;
}
.pl-comp-top {
  position: absolute;
  top: 14px;
  left: 14px;
  right: 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.pl-logo {
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.92);
  box-shadow: 0 6px 16px rgba(0, 0, 0, 0.25);
}
.pl-logo img {
  width: 70%;
  height: 70%;
  object-fit: contain;
}
.pl-logo--lg {
  position: absolute;
  top: 16px;
  left: 16px;
  width: 54px;
  height: 54px;
}
.pl-comp-body {
  position: absolute;
  left: 16px;
  right: 16px;
  bottom: 16px;
}
.pl-comp-date {
  display: inline-block;
  margin-bottom: 8px;
  font-size: 12px;
  font-weight: 700;
  color: var(--lime);
}
.pl-comp-name {
  display: block;
  font-size: 19px;
  font-weight: 800;
  line-height: 1.15;
}
.pl-comp-meta {
  display: block;
  margin-top: 4px;
  font-size: 12.5px;
  color: rgba(255, 255, 255, 0.75);
}

/* Grandes compétitions */
.pl-flagships {
  display: grid;
  gap: 12px;
}
.pl-flag-card {
  position: relative;
  display: block;
  height: 240px;
  overflow: hidden;
  isolation: isolate;
  border-radius: 24px;
  background: var(--navy);
  color: #fff;
}
.pl-flag-body {
  position: absolute;
  left: 18px;
  right: 18px;
  bottom: 16px;
}
.pl-flag-text {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-top: 6px;
  font-size: 13px;
  line-height: 1.4;
  color: rgba(255, 255, 255, 0.78);
}
/* Zoom photo seulement à la souris : au doigt, il se déclenchait pendant
   le glissé du carrousel et faisait « trembler » les photos. */
@media (hover: hover) and (pointer: fine) {
  .pl-player:hover .pl-img.is-loaded,
  .pl-comp:hover .pl-img.is-loaded,
  .pl-flag-card:hover .pl-img.is-loaded {
    transform: scale(1.06);
  }
}

/* ---- Recherche + liste ---- */
.pl-search {
  display: flex;
  align-items: center;
  gap: 10px;
  height: 50px;
  margin: 0 0 14px;
  padding: 0 18px;
  border-radius: 999px;
  background: var(--card);
  box-shadow: inset 0 0 0 1px var(--line);
}
.pl-search svg {
  flex: none;
  width: 18px;
  height: 18px;
  fill: none;
  stroke: var(--steel);
  stroke-width: 2;
  stroke-linecap: round;
}
.pl-search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: none;
  color: var(--ink);
  font: inherit;
  font-size: 16px;
  outline: none;
}
.pl-list {
  display: grid;
  gap: 8px;
}
.pl-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 14px 10px 10px;
  border-radius: 20px;
  background: var(--card);
  color: var(--ink);
  box-shadow: 0 2px 16px rgba(7, 21, 45, 0.05);
  transition: transform 0.2s ease;
}
.pl-row:active {
  transform: scale(0.985);
}
.pl-row-pos {
  width: 22px;
  flex: none;
  text-align: center;
  font-size: 12px;
  font-weight: 700;
  color: var(--steel);
}
.pl-avatar {
  position: relative;
  display: grid;
  place-items: center;
  flex: none;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  color: #fff;
  font-size: 16px;
  font-weight: 800;
}
.pl-avatar > img:first-child {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  object-fit: cover;
  object-position: 50% 20%;
}
.pl-avatar-flag {
  position: absolute;
  right: -3px;
  bottom: -2px;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  object-fit: cover;
  box-shadow: 0 0 0 2px var(--card);
}
.pl-row-info {
  flex: 1;
  min-width: 0;
}
.pl-row-name {
  display: block;
  overflow: hidden;
  font-size: 15px;
  font-weight: 700;
  white-space: nowrap;
  text-overflow: ellipsis;
}
.pl-row-meta {
  display: block;
  margin-top: 2px;
  font-size: 12px;
  color: var(--grey);
}
.pl-row-elo {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  flex: none;
}
.pl-row-elo b {
  font-size: 17px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}
.pl-row-elo small {
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--steel);
}
.pl-more {
  display: block;
  margin: 18px auto 0;
  padding: 13px 26px;
  border: 1.5px solid var(--line);
  border-radius: 999px;
  background: none;
  color: var(--ink);
  font: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
}
.pl-state {
  margin: 10px 4px;
  padding: 28px 16px;
  border: 1.5px dashed var(--line);
  border-radius: 20px;
  text-align: center;
  color: var(--grey);
}

/* ---- Squelettes ---- */
.pl-sk {
  border-radius: 22px;
  background: linear-gradient(90deg, rgba(7, 21, 45, 0.06), rgba(7, 21, 45, 0.12), rgba(7, 21, 45, 0.06)) 0 0 / 200% 100%;
  animation: plShimmer 1.4s linear infinite;
}
.pl-sk-hero {
  height: 500px;
  border-radius: 28px;
}
.pl-sk-player {
  flex: none;
  width: 180px;
  height: 250px;
}
.pl-sk-row {
  height: 72px;
  border-radius: 20px;
}
@keyframes plShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Apparition au défilement ---- */
.reveal {
  opacity: 0;
  transform: translateY(18px);
  transition: opacity 0.7s cubic-bezier(0.2, 0.8, 0.2, 1), transform 0.7s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.reveal.is-visible {
  opacity: 1;
  transform: none;
}
@media (prefers-reduced-motion: reduce) {
  .reveal {
    opacity: 1;
    transform: none;
    transition: none;
  }
  .pl-sk {
    animation: none;
  }
  .pl-img,
  .pl-hero-img,
  .pl-ball {
    transition: none;
  }
}

/* ---- Bureau ---- */
@media (min-width: 900px) {
  .pl {
    padding-top: 34px;
  }
  .pl-hero,
  .pl-sk-hero {
    height: 540px;
  }
  .pl-hero-body {
    left: 40px;
    bottom: 36px;
    max-width: 620px;
  }
  .pl-pill {
    max-width: 340px;
  }
  .pl-flagships {
    grid-template-columns: repeat(3, 1fr);
  }
  .pl-list {
    grid-template-columns: repeat(2, 1fr);
  }
}
@media (min-width: 600px) and (max-width: 899px) {
  .pl-flagships {
    grid-template-columns: repeat(2, 1fr);
  }
}

/* ===== Thème bleu nuit ===== */
html.theme-night .pl-tabs {
  background: rgba(130, 144, 168, 0.14);
  box-shadow: none;
}
html.theme-night .pl-tabs button.on {
  background: #b6ff27;
  color: #07152d;
}
html.theme-night .pl-search {
  background: rgba(130, 144, 168, 0.14);
  box-shadow: none;
}
html.theme-night .pl-row {
  background: rgba(130, 144, 168, 0.1);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.06);
}
html.theme-night .pl-avatar-flag {
  box-shadow: 0 0 0 2px #0e2247;
}
html.theme-night .pl-more {
  border-color: rgba(255, 255, 255, 0.18);
  color: #fff;
}
html.theme-night .pl-sk {
  background: linear-gradient(90deg, #0e2247, #163060, #0e2247) 0 0 / 200% 100%;
}
html.theme-night .pl-hero {
  box-shadow: 0 30px 60px -30px rgba(0, 0, 0, 0.8);
}
</style>

<style>
/* Fond en dégradé de la page (comme /actualites), via html.is-players posée
   par la page. Haut et bas (~220/280 px) de la couleur exacte du header et
   du fond : aucune démarcation. */
html.is-players body {
  background:
    radial-gradient(95% 38% at 100% 30%, rgba(130, 144, 168, 0.5) 0%, rgba(130, 144, 168, 0) 70%),
    radial-gradient(90% 34% at 0% 55%, rgba(182, 255, 39, 0.32) 0%, rgba(182, 255, 39, 0) 70%),
    radial-gradient(100% 30% at 90% 72%, rgba(29, 52, 102, 0.3) 0%, rgba(29, 52, 102, 0) 70%),
    linear-gradient(180deg, #f5f5f7 0, #f5f5f7 220px, #e6edf8 45%, #d9e3f3 calc(100% - 280px), #d9e3f3 100%) #f5f5f7;
}
html.is-players.theme-night body {
  background:
    radial-gradient(95% 38% at 100% 30%, rgba(130, 144, 168, 0.4) 0%, rgba(130, 144, 168, 0) 70%),
    radial-gradient(90% 34% at 0% 55%, rgba(182, 255, 39, 0.2) 0%, rgba(182, 255, 39, 0) 70%),
    radial-gradient(100% 30% at 90% 72%, rgba(79, 124, 204, 0.55) 0%, rgba(79, 124, 204, 0) 70%),
    linear-gradient(180deg, #07152d 0, #07152d 220px, #12306a 48%, #0d2550 72%, #07152d calc(100% - 280px), #07152d 100%) #07152d;
}
</style>
