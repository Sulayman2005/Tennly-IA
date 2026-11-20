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

// Photo de joueur (20/11/2026) : les photos sont verticales et la carte est
// large -> recadrées, on ne voyait qu'une main. On montre donc le joueur
// ENTIER : détouré (même fichier que l'écran versus, make_player_cutouts.py)
// devant un stade, sinon la photo complète sur un fond flou d'elle-même.
const cutFailed = ref({})
function cutoutUrl(s) {
  const v = String(s.img ?? '').split('?')[1]
  return `/uploads/players/cutout/${s.playerId}.webp${v ? '?' + v : ''}`
}
function onCutError(s) {
  cutFailed.value = { ...cutFailed.value, [s.key]: true }
}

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
function mentions(p, t) {
  const parts = norm(p.fullName).split(/\s+/).filter(Boolean)
  const last = (parts[parts.length - 1] ?? '').replace(/[^a-z-]/g, '')
  if (last.length < 4) return false
  const needle = AMBIGUOUS.has(last) ? parts.join(' ').replace(/[^a-z -]/g, '') : last
  return new RegExp(`(^|[^a-z])${needle}([^a-z]|$)`).test(t)
}
function playerIn(text) {
  const t = norm(text)
  return allPlayers.value.find((p) => mentions(p, t)) ?? null
}
function slideOf(a, p, forcePlayerPhoto) {
  const img = forcePlayerPhoto ? p.photoUrl : (a.ownImage ?? p?.photoUrl ?? null)
  const player = p ? { id: p.id, last: p.fullName.trim().split(/\s+/).pop() } : null
  return img
    ? { key: `n${a.id}`, type: 'news', img, portrait: img !== a.ownImage, playerId: img !== a.ownImage ? p?.id : null, bg: '/images/versus-stade.webp', title: a.title, source: a.sourceName, url: a.sourceUrl, player }
    : null
}
// 20/11/2026 : l'actu mise en avant parle d'une STAR (top 20 ATP ou WTA,
// classement de /api/players) : le premier joueur cité dans le TITRE doit
// être cette star (« Kouame fait mieux qu'Alcaraz » parle de Kouame, pas
// d'Alcaraz). Priorité aux articles de moins de 7 jours, sinon les plus
// récents disponibles. Plusieurs articles : la star la mieux classée, puis
// le plus récent. Photo = celle de la star en tenue de sport (notre base).
const STAR_RANK = 20
const STAR_DAYS = 7
function firstPlayerInTitle(title) {
  const t = norm(title)
  let best = null
  for (const p of allPlayers.value) {
    const parts = norm(p.fullName).split(/\s+/).filter(Boolean)
    const last = (parts[parts.length - 1] ?? '').replace(/[^a-z-]/g, '')
    if (last.length < 4) continue
    const needle = AMBIGUOUS.has(last) ? parts.join(' ').replace(/[^a-z -]/g, '') : last
    const m = new RegExp(`(^|[^a-z])${needle}([^a-z]|$)`).exec(t)
    if (m && (!best || m.index < best.at)) best = { p, at: m.index }
  }
  return best?.p ?? null
}
function pickStarArticle() {
  const isStar = (p) => p?.photoUrl && p.atpWtaRank && p.atpWtaRank <= STAR_RANK
  const minDate = Date.now() - STAR_DAYS * 86400000
  const pick = (recentOnly) => {
    let best = null
    for (const a of rawNews.value) {
      const when = new Date(a.publishedAt ?? 0).getTime()
      if (recentOnly && !(when >= minDate)) continue
      const star = firstPlayerInTitle(a.title)
      if (!isStar(star)) continue
      if (!best || star.atpWtaRank < best.star.atpWtaRank || (star.atpWtaRank === best.star.atpWtaRank && when > best.when)) {
        best = { a, star, when }
      }
    }
    return best
  }
  return pick(true) ?? pick(false)
}
// Jamais le même joueur sur l'actu et sur la compétition.
function dedupeCompStar() {
  const c = comps.value[0]
  const newsId = news.value[0]?.player?.id
  if (!c?.stars?.length || !newsId) return
  const s = c.stars.find((p) => p.id !== newsId)
  comps.value = [{ ...c, img: s?.photoUrl ?? c.fallbackImg, portrait: !!s, playerId: s?.id ?? null }]
}
function buildNews() {
  const star = pickStarArticle()
  if (star) {
    news.value = [slideOf(star.a, star.star, true)]
    dedupeCompStar()
    return
  }
  news.value = rawNews.value
    .map((a) => slideOf(a, playerIn(`${a.title} ${a.excerpt ?? ''}`), false))
    .filter(Boolean)
    .slice(0, 3)
}
// Image « premium » de la compétition : photo du Grand Chelem si c'en est un,
// sinon la photo de surface — jamais la même que la diapositive terrain
// (courts vus du ciel) : dans ce cas, la photo du trophée.
const SURFACE_LABEL = { dur: 'Dur', terre_battue: 'Terre battue', gazon: 'Gazon', indoor: 'Indoor' }
function premiumImage(r) {
  const img = competitionImage(r.name, r.surface, r.slug)
  // Jamais la même photo que la diapositive terrain, ni l'ancienne photo
  // du trophée : à défaut, le stade au coucher de soleil.
  return img === COURT.img ? '/images/hero-dur-coucher-soleil.jpg' : img
}
// 20/11/2026 : photo de la compétition = la star la mieux classée qui y
// JOUE vraiment (matchs de ce tournoi dans notre base, filtre par ville
// ou par nom). Aucun match connu : photo du Grand Chelem / du stade.
async function starOfComp(r) {
  const keys = [String(r.place ?? '').split('·')[0].trim(), r.name].filter((k) => k && k.length >= 4)
  for (const k of keys) {
    try {
      const data = await api.get(`/api/tennis_matches?tournamentName=${encodeURIComponent(k)}&itemsPerPage=60`)
      const rows = (data['hydra:member'] ?? data['member'] ?? data) || []
      const ps = rows.flatMap((m) => [m.playerA, m.playerB]).filter((p) => p?.photoUrl && p.atpWtaRank)
      if (ps.length) {
        const seen = new Set()
        return ps
          .sort((x, y) => x.atpWtaRank - y.atpWtaRank)
          .filter((p) => !seen.has(p.id) && seen.add(p.id))
      }
    } catch {
      /* on essaie la clé suivante */
    }
  }
  return []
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
    const stars = nextOne ? await starOfComp(nextOne) : []
    const star = stars[0] ?? null
    comps.value = (nextOne ? [nextOne] : [])
      .map((r) => ({
        stars,
        fallbackImg: premiumImage(r),
        bg: premiumImage(r),
        playerId: star?.id ?? null,
        portrait: !!star,
        key: `c${r.id ?? r.name}`,
        type: 'comp',
        img: star?.photoUrl ?? premiumImage(r),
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
    // L'API renvoie 50 joueurs par page au maximum : on charge toutes les
    // pages (en parallèle) pour reconnaître n'importe quel joueur cité.
    const base = '/api/players?order[eloOverall]=desc&itemsPerPage=50'
    const first = await api.get(base)
    const membersOf = (d) => (d['hydra:member'] ?? d['member'] ?? d) || []
    const total = first['hydra:totalItems'] ?? first['totalItems'] ?? 0
    const pages = Math.min(20, Math.ceil(total / 50))
    const rest = await Promise.all(
      Array.from({ length: Math.max(0, pages - 1) }, (_, i) => api.get(`${base}&page=${i + 2}`).catch(() => ({ member: [] }))),
    )
    const rows = [first, ...rest].flatMap(membersOf)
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
  <!-- Carte « à la une » (20/11/2026, sur demande) : photo en haut, texte
       en dessous sur fond bleu nuit, comme les cartes de la page Actualités.
       Le texte change avec la photo (actu, terrain, prochaine compétition). -->
  <div ref="root" class="hs" aria-roledescription="carrousel">
    <div class="hs-media">
      <div
        v-for="(s, i) in slides"
        :key="s.key"
        class="hs-slide"
        :class="{ on: i === current }"
        :aria-hidden="i !== current"
      >
        <template v-if="loaded.has(i) && s.portrait && s.playerId && !cutFailed[s.key]">
          <img class="hs-img hs-img--stage" :src="s.bg" alt="" />
          <img class="hs-cut" :src="cutoutUrl(s)" alt="" :fetchpriority="i === 0 ? 'high' : 'low'" @error="onCutError(s)" />
        </template>
        <template v-else-if="loaded.has(i) && s.portrait">
          <img class="hs-img hs-img--blur" :src="s.img" alt="" />
          <img class="hs-fit" :src="s.img" alt="" @error="$event.target.style.visibility = 'hidden'" />
        </template>
        <img
          v-else-if="loaded.has(i)"
          class="hs-img"
          :data-type="s.type"
          :src="s.img"
          alt=""
          :fetchpriority="i === 0 ? 'high' : 'low'"
          @error="$event.target.style.visibility = 'hidden'"
        />
      </div>
      <span class="hs-shade" aria-hidden="true"></span>
      <Transition name="hs-fade" mode="out-in">
        <span v-if="active.type === 'news' && active.source" :key="active.key" class="hs-pill"><i></i>{{ active.source }}</span>
        <span v-else-if="active.type === 'comp'" :key="active.key" class="hs-pill hs-pill--count">
          <i v-if="active.ongoing" class="live"></i>{{ active.ongoing ? 'En direct' : active.daysLeft <= 1 ? 'Demain' : `J-${active.daysLeft}` }}
        </span>
      </Transition>
    </div>

    <div class="hs-body">
      <Transition name="hs-cap" mode="out-in">
        <div v-if="active.type === 'news'" :key="active.key" class="hs-cap">
          <span class="hs-cat hs-in" style="--k: 0">Actualité tennis</span>
          <a class="hs-title hs-in" style="--k: 1" :href="active.url" target="_blank" rel="noopener noreferrer">{{ active.title }}</a>
          <span class="hs-foot hs-in" style="--k: 2">
            <a class="hs-read" :href="active.url" target="_blank" rel="noopener noreferrer">Lire l’article <span aria-hidden="true">↗</span></a>
            <RouterLink v-if="active.player" class="hs-related" :to="{ name: 'player-profile', params: { id: active.player.id } }">
              Profil de {{ active.player.last }} →
            </RouterLink>
          </span>
        </div>
        <div v-else-if="active.type === 'comp'" :key="active.key" class="hs-cap">
          <span class="hs-cat hs-in" style="--k: 0">{{ active.ongoing ? 'Compétition en cours' : 'Prochaine compétition' }}</span>
          <RouterLink class="hs-title hs-title--one hs-in" style="--k: 1" :to="{ name: 'tournament-detail', params: { name: active.title } }">{{ active.title }}</RouterLink>
          <span class="hs-foot hs-in" style="--k: 2">
            <span class="hs-meta">{{ [active.dates, active.place, active.surface].filter(Boolean).join(' · ') }}</span>
            <RouterLink class="hs-related" :to="{ name: 'tournament-detail', params: { name: active.title } }">Voir le tournoi →</RouterLink>
          </span>
        </div>
        <div v-else :key="'court'" class="hs-cap">
          <span class="hs-cat hs-in" style="--k: 0">Tennly</span>
          <span class="hs-title hs-title--page hs-in" style="--k: 1">Tableau des <b>matchs</b></span>
          <span class="hs-foot hs-in" style="--k: 2">
            <span class="hs-meta">L’analyse de chaque match ATP et WTA, avec des données réelles.</span>
          </span>
        </div>
      </Transition>
    </div>
  </div>
</template>

<style scoped>
/* Palette Tennly : bleu nuit #07152D, blanc, gris acier #8290A8. */
.hs {
  position: relative;
  overflow: hidden;
  border-radius: inherit;
  background: #0e2247;
  color: #fff;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
}
.hs-media {
  position: relative;
  height: 210px;
  overflow: hidden;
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
  will-change: transform;
}
.hs-img[data-type='court'] {
  object-position: 50% 40%;
}
.hs-img[data-type='portrait'] {
  object-position: 50% 15%;
}
.hs-img[data-type='comp'] {
  filter: saturate(1.08) contrast(1.04);
}
/* Joueur détouré devant le stade (assombri). */
.hs-img--stage {
  filter: brightness(0.55) saturate(1.1);
}
.hs-cut {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  width: 100%;
  height: 94%;
  object-fit: contain;
  object-position: bottom center;
  filter: drop-shadow(0 18px 30px rgba(0, 0, 0, 0.55));
  animation: hsCutIn 0.9s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes hsCutIn {
  from { opacity: 0; transform: translateY(16px) scale(0.97); }
  to { opacity: 1; transform: none; }
}
/* Sans détourage : photo entière, sur un fond flou d'elle-même. */
.hs-img--blur {
  filter: blur(18px) brightness(0.55);
  transform: scale(1.2);
}
.hs-slide.on .hs-img--blur {
  animation: none;
}
.hs-fit {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: contain;
}

/* Ken Burns : zoom lent sur la photo affichée. */
.hs-slide.on .hs-img {
  animation: hsZoom 7s ease-out forwards;
}
@keyframes hsZoom {
  from { transform: scale(1); }
  to { transform: scale(1.08); }
}
/* Voile léger : haut assombri pour la loupe, bas fondu dans le bleu nuit. */
.hs-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.35) 0%, rgba(7, 21, 45, 0) 35%, rgba(7, 21, 45, 0) 70%, rgba(14, 34, 71, 0.9) 100%);
  pointer-events: none;
}
/* Pastille en haut à droite : source de l'actu, ou compte à rebours. */
.hs-pill {
  position: absolute;
  top: 14px;
  right: 14px;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 7px 13px;
  border-radius: 999px;
  background: #fff;
  color: #07152d;
  font-size: 12px;
  font-weight: 800;
  box-shadow: 0 6px 18px rgba(0, 0, 0, 0.25);
}
.hs-pill i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #3f66ad;
}
.hs-pill i.live {
  background: #07152d;
  animation: hsLive 1.4s ease-in-out infinite;
}
@keyframes hsLive {
  50% { opacity: 0.25; }
}

/* ---- Texte sous la photo ---- */
.hs-body {
  height: 148px;
  padding: 14px 18px 0;
  overflow: hidden;
}
.hs-cap {
  display: flex;
  flex-direction: column;
  height: 100%;
}
.hs-cat {
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: #8290a8;
}
.hs-title {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-top: 6px;
  font-size: 19px;
  font-weight: 800;
  line-height: 1.22;
  letter-spacing: -0.01em;
  color: #fff;
  text-decoration: none;
}
.hs-title--one {
  -webkit-line-clamp: 1;
  font-size: 24px;
}
.hs-title--page {
  font-size: 26px;
  font-weight: 400;
  letter-spacing: -0.02em;
}
.hs-title--page b {
  font-weight: 800;
}
.hs-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: auto;
  padding: 11px 0 14px;
  border-top: 1px solid rgba(255, 255, 255, 0.1);
}
.hs-read {
  font-size: 13.5px;
  font-weight: 800;
  color: #fff;
  text-decoration: none;
  white-space: nowrap;
}
.hs-related {
  flex: none;
  padding: 7px 12px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  font-size: 12.5px;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
}
.hs-meta {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  min-width: 0;
  overflow: hidden;
  font-size: 12.5px;
  line-height: 1.35;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.72);
}

/* ---- Animations ---- */
.hs-cap-enter-active,
.hs-cap-leave-active,
.hs-fade-enter-active,
.hs-fade-leave-active {
  transition: opacity 0.4s ease, transform 0.4s ease;
}
.hs-cap-enter-from,
.hs-fade-enter-from {
  opacity: 0;
  transform: translateY(6px);
}
.hs-cap-leave-to,
.hs-fade-leave-to {
  opacity: 0;
}
/* Lignes qui arrivent en glissant, l'une après l'autre. */
.hs-in {
  animation: hsIn 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both;
  animation-delay: calc(var(--k, 0) * 0.1s + 0.05s);
}
@keyframes hsIn {
  from { opacity: 0; transform: translateX(-14px); }
  to { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .hs-slide {
    transition: none;
  }
  .hs-slide.on .hs-img,
  .hs-cut,
  .hs-in,
  .hs-pill i.live {
    animation: none;
  }
}
@media (min-width: 900px) {
  .hs-media {
    height: 280px;
  }
  .hs-body {
    height: 150px;
    padding: 16px 24px 0;
  }
  .hs-title {
    font-size: 22px;
  }
}
</style>
