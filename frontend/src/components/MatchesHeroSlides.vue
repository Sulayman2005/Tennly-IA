<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { competitionImage, normSurface } from '@/utils/competitionImages'
import { flagUrl } from '@/utils/playerVisuals'

/**
 * Diaporama en fond du bloc "Tableau des matchs" (19/11/2026, sur demande).
 * Diapositives : 1) le terrain (toujours là) ; 2) top joueurs ATP / WTA
 * (photo officielle, classement, Elo qui défile) ; 3) 2-3 actus avec photo ;
 * 4) 2-3 compétitions en cours / à venir. Version "très animée" (19/11/2026) :
 * textes qui arrivent en glissant l'un après l'autre, barres de progression
 * façon story, chiffres qui défilent. Uniquement des données réelles :
 * une API qui ne répond pas = ses diapositives sont absentes.
 *
 * Seule la LÉGENDE (étiquette + titre, en haut du bloc) est cliquable : les
 * boutons, le titre et les jours de MatchesView restent par-dessus et ne
 * déclenchent jamais l'ouverture d'une actu ou d'un tournoi.
 * Le balayage au doigt est géré par MatchesView sur tout le bloc, via
 * next() / prev() / hold() / release() exposés ici.
 */
const COURT = { key: 'court', type: 'court', img: '/images/courts-aerial.jpg' }
const news = ref([])
const rawNews = ref([])
const comps = ref([])
const players = ref([])
const allPlayers = ref([])

// 20/11/2026 : 3 diapositives seulement — 1) une actualité, 2) le terrain,
// 3) la prochaine compétition, en grand. (Les diapos joueurs sont retirées :
// les joueurs servent encore à trouver une photo pour l'actu.)
const slides = computed(() => [news.value[0], COURT, comps.value[0]].filter(Boolean))

const current = ref(0)
// Images chargées au fur et à mesure : la diapositive affichée et la suivante.
const loaded = ref(new Set([0, 1]))
function markLoaded(i) {
  const s = new Set(loaded.value)
  s.add(i)
  s.add((i + 1) % Math.max(1, slides.value.length))
  loaded.value = s
}
function go(i) {
  const n = slides.value.length
  if (n < 2) return
  current.value = ((i % n) + n) % n
  markLoaded(current.value)
  restart()
}
function next() {
  go(current.value + 1)
}
function prev() {
  go(current.value - 1)
}

/* ---- Défilement automatique ---- */
const INTERVAL = 5500
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
let timer = null
let held = false
let visible = true
let resumeTimer = null
function canRun() {
  return !reducedMotion && !held && visible && !document.hidden && slides.value.length > 1
}
function restart() {
  clearTimeout(timer)
  if (canRun()) timer = setTimeout(next, INTERVAL)
}
function hold() {
  held = true
  clearTimeout(resumeTimer)
  clearTimeout(timer)
}
function release() {
  clearTimeout(resumeTimer)
  resumeTimer = setTimeout(() => {
    held = false
    restart()
  }, 2500)
}
defineExpose({ next, prev, hold: (...a) => holdUi(...a), release: (...a) => releaseUi(...a) })

/* ---- Données ---- */
const LOGO_RE = /medias\.lequipe\.fr\/img-photo-png\//i
const GENERIC_RE = /logo|default|placeholder|fallback|partage|share|og[-_]?image|no[-_]?image/i
async function loadNews() {
  try {
    const data = await api.get('/api/news_articles?itemsPerPage=30')
    const rows = (data['hydra:member'] ?? data['member'] ?? data) || []
    const counts = {}
    rows.forEach((a) => {
      if (!a.imageUrl) return
      const k = a.imageUrl.split('?')[0]
      counts[k] = (counts[k] ?? 0) + 1
    })
    // Image propre à l'article, sinon (comme sur /actualites) la photo du
    // joueur cité, sinon l'article n'est pas montré. Le logo d'un média
    // n'est jamais utilisé.
    rawNews.value = rows
      .filter((a) => a.title && a.sourceUrl && !LOGO_RE.test(a.imageUrl ?? ''))
      .map((a) => {
        const k = (a.imageUrl ?? '').split('?')[0]
        const ownOk = !!a.imageUrl && counts[k] === 1 && !GENERIC_RE.test(k.split('/').pop())
        return { ...a, ownImage: ownOk ? a.imageUrl : null }
      })
  } catch {
    rawNews.value = []
  }
}
function norm(s) {
  return (s ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
}
const AMBIGUOUS = new Set(['fils', 'paul', 'martin'])
function playerIn(text) {
  const t = norm(text)
  for (const p of allPlayers.value) {
    const parts = norm(p.fullName).split(/\s+/).filter(Boolean)
    const last = (parts[parts.length - 1] ?? '').replace(/[^a-z-]/g, '')
    if (last.length < 4) continue
    const needle = AMBIGUOUS.has(last) ? parts.join(' ').replace(/[^a-z -]/g, '') : last
    if (new RegExp(`(^|[^a-z])${needle}([^a-z]|$)`).test(t)) return p
  }
  return null
}
function buildNews() {
  news.value = rawNews.value
    .map((a) => {
      const p = a.ownImage ? null : playerIn(`${a.title} ${a.excerpt ?? ''}`)
      const img = a.ownImage ?? p?.photoUrl ?? null
      return img ? { key: `n${a.id}`, type: 'news', img, portrait: !a.ownImage, title: a.title, source: a.sourceName, url: a.sourceUrl } : null
    })
    .filter(Boolean)
    .slice(0, 3)
}
// Image « premium » de la compétition : photo du Grand Chelem si c'en est un,
// sinon la photo de surface — jamais la même que la diapositive terrain
// (courts vus du ciel) : dans ce cas, la photo du trophée.
const SURFACE_LABEL = { dur: 'Dur', terre_battue: 'Terre battue', gazon: 'Gazon', indoor: 'Indoor' }
function premiumImage(r) {
  const img = competitionImage(r.name, r.surface, r.slug)
  return img === COURT.img ? '/images/hero-trophee.jpg' : img
}
const monthShort = new Intl.DateTimeFormat('fr-FR', { month: 'short' })
function range(start, end) {
  const a = new Date(start + 'T12:00:00')
  const b = new Date(end + 'T12:00:00')
  return a.getMonth() === b.getMonth()
    ? `${a.getDate()} – ${b.getDate()} ${monthShort.format(b)}`
    : `${a.getDate()} ${monthShort.format(a)} – ${b.getDate()} ${monthShort.format(b)}`
}
async function loadComps() {
  try {
    const data = await api.get('/api/tournament_calendar_events')
    const rows = (data['hydra:member'] ?? data['member'] ?? data) || []
    const today = new Date().toISOString().slice(0, 10)
    const valid = rows
      .filter((r) => r.name && r.startDate && r.endDate && r.endDate.slice(0, 10) >= today)
      .sort((a, b) => a.startDate.localeCompare(b.startDate))
    // La PROCHAINE compétition (pas encore commencée) ; à défaut, celle en cours.
    const nextOne = valid.find((r) => r.startDate.slice(0, 10) > today) ?? valid[0]
    comps.value = (nextOne ? [nextOne] : [])
      .map((r) => ({
        key: `c${r.id ?? r.name}`,
        type: 'comp',
        img: premiumImage(r),
        title: r.name,
        place: r.place,
        surface: SURFACE_LABEL[normSurface(r.surface)] ?? '',
        daysLeft: Math.round((new Date(r.startDate.slice(0, 10) + 'T12:00:00') - new Date(today + 'T12:00:00')) / 86400000),
        dates: range(r.startDate.slice(0, 10), r.endDate.slice(0, 10)),
        ongoing: r.startDate.slice(0, 10) <= today,
      }))
  } catch {
    comps.value = []
  }
}

// Top joueurs : 3 ATP + 2 WTA les mieux classés, uniquement avec photo.
async function loadPlayers() {
  try {
    const data = await api.get('/api/players?order[eloOverall]=desc&itemsPerPage=100')
    const rows = (data['hydra:member'] ?? data['member'] ?? data) || []
    const withPhoto = rows.filter((p) => p.photoUrl && p.fullName)
    allPlayers.value = withPhoto
    const byRank = (a, b) => (a.atpWtaRank ?? 999) - (b.atpWtaRank ?? 999) || b.eloOverall - a.eloOverall
    const atp = withPhoto.filter((p) => (p.tour || 'atp') === 'atp').sort(byRank).slice(0, 3)
    const wta = withPhoto.filter((p) => p.tour === 'wta').sort(byRank).slice(0, 2)
    const pick = []
    for (let i = 0; i < 3; i++) {
      if (atp[i]) pick.push(atp[i])
      if (wta[i]) pick.push(wta[i])
    }
    players.value = pick.map((p) => ({
      key: `p${p.id}`,
      type: 'player',
      id: p.id,
      img: '/images/courts-aerial.jpg',
      photo: p.photoUrl,
      title: p.fullName,
      tour: (p.tour || 'atp').toUpperCase(),
      rank: p.atpWtaRank,
      elo: Math.round(p.eloOverall),
      flag: flagUrl(p.countryCode),
    }))
  } catch {
    players.value = []
  }
}

/* ---- Chiffre qui défile (Elo) ---- */
const counter = ref(0)
let counterRaf = 0
function countUp(target) {
  cancelAnimationFrame(counterRaf)
  if (reducedMotion) {
    counter.value = target
    return
  }
  const start = performance.now()
  const from = Math.max(0, target - 600)
  const step = (t) => {
    const k = Math.min(1, (t - start) / 1100)
    counter.value = Math.round(from + (target - from) * (1 - Math.pow(1 - k, 3)))
    if (k < 1) counterRaf = requestAnimationFrame(step)
  }
  counterRaf = requestAnimationFrame(step)
}

/* ---- Pause hors écran / onglet caché ---- */
const root = ref(null)
let io = null
function onVisibility() {
  restart()
}
onMounted(async () => {
  document.addEventListener('visibilitychange', onVisibility)
  if ('IntersectionObserver' in window && root.value) {
    io = new IntersectionObserver((entries) => {
      visible = entries[0]?.isIntersecting ?? true
      restart()
    })
    io.observe(root.value)
  }
  await Promise.all([loadNews(), loadComps(), loadPlayers()])
  buildNews()
  restart()
})
onBeforeUnmount(() => {
  cancelAnimationFrame(counterRaf)
  clearTimeout(timer)
  clearTimeout(resumeTimer)
  io?.disconnect()
  document.removeEventListener('visibilitychange', onVisibility)
})

const active = computed(() => slides.value[current.value] ?? COURT)
watch(active, (s) => {
  if (s.type === 'player') countUp(s.elo)
})
// Barres de progression : en pause pendant que l'utilisateur touche le bloc.
const paused = ref(false)
const _hold = hold
const _release = release
function holdUi() {
  paused.value = true
  _hold()
}
function releaseUi() {
  paused.value = false
  _release()
}
</script>

<template>
  <div ref="root" class="hs" aria-roledescription="carrousel">
    <div
      v-for="(s, i) in slides"
      :key="s.key"
      class="hs-slide"
      :class="{ on: i === current }"
      :aria-hidden="i !== current"
    >
      <img
        v-if="loaded.has(i)"
        class="hs-img"
        :data-type="s.portrait ? 'portrait' : s.type"
        :class="{ 'is-court': s.type === 'court' }"
        :src="s.img"
        alt=""
        :fetchpriority="i === 0 ? 'high' : 'low'"
        @error="$event.target.style.visibility = 'hidden'"
      />
    </div>
    <div class="hs-shade" aria-hidden="true"></div>

    <!-- Légende cliquable de la diapositive (joueur / actu / compétition).
         Chaque ligne arrive en glissant, l'une après l'autre (.hs-in). -->
    <Transition name="hs-cap" mode="out-in">
      <RouterLink
        v-if="active.type === 'player'"
        :key="active.key"
        class="hs-cap hs-cap--player"
        :to="{ name: 'player-profile', params: { id: active.id } }"
      >
        <span class="hs-photo hs-in" style="--k: 1">
          <img :src="active.photo" alt="" />
          <img v-if="active.flag" class="hs-flag" :src="active.flag" alt="" @error="$event.target.style.display = 'none'" />
        </span>
        <span class="hs-player-text">
          <span class="hs-tag hs-tag--lime hs-in" style="--k: 0">Top {{ active.tour }}<template v-if="active.rank"> · N°{{ active.rank }} mondial</template></span>
          <span class="hs-title hs-in" style="--k: 1">{{ active.title }}</span>
          <span class="hs-stat hs-in" style="--k: 2"><b>{{ counter }}</b> Elo</span>
        </span>
      </RouterLink>
      <a
        v-else-if="active.type === 'news'"
        :key="active.key"
        class="hs-cap"
        :href="active.url"
        target="_blank"
        rel="noopener noreferrer"
      >
        <span class="hs-eyebrow hs-in" style="--k: 0">Actualité tennis<template v-if="active.source"> · {{ active.source }}</template></span>
        <span class="hs-title hs-title--big hs-in" style="--k: 1">{{ active.title }}</span>
        <span class="hs-more hs-in" style="--k: 2">Lire l’article <span aria-hidden="true">↗</span></span>
      </a>
      <RouterLink
        v-else-if="active.type === 'comp'"
        :key="active.key"
        class="hs-cap"
        :to="{ name: 'tournament-detail', params: { name: active.title } }"
      >
        <span class="hs-eyebrow hs-in" style="--k: 0">
          {{ active.ongoing ? 'Compétition en cours' : 'Prochaine compétition' }}
          <span class="hs-count" :class="{ live: active.ongoing }">
            <i v-if="active.ongoing"></i>{{ active.ongoing ? 'En direct' : active.daysLeft <= 1 ? 'Demain' : `J-${active.daysLeft}` }}
          </span>
        </span>
        <span class="hs-title hs-title--comp hs-in" style="--k: 1">{{ active.title }}</span>
        <span class="hs-stat hs-in" style="--k: 2">{{ [active.dates, active.place, active.surface].filter(Boolean).join(' · ') }}</span>
      </RouterLink>
    </Transition>

  </div>
</template>

<style scoped>
.hs {
  position: absolute;
  inset: 0;
  z-index: 0;
  overflow: hidden;
  border-radius: inherit;
  background: #07152d;
}
.hs-slide {
  position: absolute;
  inset: 0;
  opacity: 0;
  transition: opacity 0.9s ease;
}
.hs-slide.on {
  opacity: 1;
}
.hs-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 35%;
  transform: scale(1);
  will-change: transform;
}
.hs-img.is-court {
  object-position: 50% 40%;
}
/* Ken Burns : zoom lent sur la diapositive affichée. */
.hs-slide.on .hs-img {
  animation: hsZoom 7s ease-out forwards;
}
@keyframes hsZoom {
  from { transform: scale(1); }
  to { transform: scale(1.08); }
}
.hs-shade {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(180deg, rgba(7, 21, 45, 0.55) 0%, rgba(7, 21, 45, 0.15) 34%, rgba(7, 21, 45, 0.55) 62%, rgba(7, 21, 45, 0.9) 100%);
  pointer-events: none;
}

/* Légende : sous les boutons ronds, au-dessus du titre. */
.hs-cap {
  position: absolute;
  top: 60px;
  left: 16px;
  right: 16px;
  z-index: 1;
  display: block;
  color: #fff;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  text-decoration: none;
}
.hs-tag {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(7, 21, 45, 0.55);
  border: 1px solid rgba(255, 255, 255, 0.16);
  -webkit-backdrop-filter: blur(8px);
  backdrop-filter: blur(8px);
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}
.hs-tag i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
}
.hs-tag--lime {
  border: 0;
  background: #fff;
  color: #07152d;
}
.hs-title {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 15px;
  font-weight: 700;
  line-height: 1.25;
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.35);
}
.hs-title small {
  font-size: 12.5px;
  font-weight: 500;
  opacity: 0.8;
}
.hs-cap-enter-active,
.hs-cap-leave-active {
  transition: opacity 0.45s ease, transform 0.45s ease;
}
.hs-cap-enter-from {
  opacity: 0;
  transform: translateY(8px);
}
.hs-cap-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* Légendes premium (20/11/2026) : surtitre espacé, grand titre gras,
   lien discret. Palette : bleu nuit, blanc, vert fluo, gris acier. */
.hs-eyebrow {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 6px;
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.82);
}
.hs-count {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 9px;
  border-radius: 999px;
  background: #fff;
  color: #07152d;
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: 0.04em;
}
.hs-count i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #07152d;
  animation: hsLive 1.4s ease-in-out infinite;
}
@keyframes hsLive {
  50% { opacity: 0.25; }
}
.hs-title--big {
  font-size: 17px;
  font-weight: 800;
  letter-spacing: -0.01em;
}
.hs-title--comp {
  -webkit-line-clamp: 1;
  font-size: 22px;
  font-weight: 800;
  letter-spacing: -0.02em;
}
.hs-more {
  display: inline-block;
  margin-top: 8px;
  font-size: 12.5px;
  font-weight: 700;
  color: #fff;
  border-bottom: 2px solid rgba(255, 255, 255, 0.6);
  padding-bottom: 1px;
}
.hs-img[data-type='comp'] {
  filter: saturate(1.08) contrast(1.04);
}

/* Arrivée en glissant, ligne après ligne. */
.hs-in {
  animation: hsIn 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both;
  animation-delay: calc(var(--k, 0) * 0.12s + 0.1s);
}
@keyframes hsIn {
  from { opacity: 0; transform: translateX(-18px); }
  to { opacity: 1; transform: none; }
}
.hs-stat {
  display: block;
  margin-top: 4px;
  font-size: 12.5px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.8);
}
.hs-stat b {
  font-size: 17px;
  font-weight: 800;
  color: #fff;
  font-variant-numeric: tabular-nums;
}

/* Diapositive joueur : fond teinté bleu nuit + portrait rond qui arrive. */
.hs-img[data-type='portrait'] {
  object-position: 50% 18%;
}
.hs-img[data-type='player'] {
  filter: saturate(0.6) brightness(0.55);
}
.hs-cap--player {
  display: flex;
  align-items: center;
  gap: 14px;
  top: 56px;
}
.hs-photo {
  position: relative;
  flex: none;
  width: 78px;
  height: 78px;
  order: 2;
  margin-left: auto;
  animation-name: hsPop;
}
@keyframes hsPop {
  from { opacity: 0; transform: scale(0.6) rotate(-8deg); }
  to { opacity: 1; transform: none; }
}
.hs-photo > img:first-child {
  width: 100%;
  height: 100%;
  border-radius: 50%;
  object-fit: cover;
  object-position: 50% 20%;
  box-shadow: 0 0 0 3px #fff, 0 12px 26px rgba(0, 0, 0, 0.45);
}
.hs-flag {
  position: absolute;
  right: -2px;
  bottom: 0;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  object-fit: cover;
  box-shadow: 0 0 0 2px #07152d;
}
.hs-player-text {
  flex: 1;
  min-width: 0;
}

@media (prefers-reduced-motion: reduce) {
  .hs-slide {
    transition: none;
  }
  .hs-slide.on .hs-img,
  .hs-in,
  .hs-count i {
    animation: none;
  }
}
@media (min-width: 900px) {
  .hs-cap {
    top: 70px;
    left: 22px;
    right: 22px;
  }
  .hs-title {
    font-size: 18px;
  }
}
</style>
