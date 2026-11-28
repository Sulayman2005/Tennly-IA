<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useRouter, RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { hasPhoto, initials, avatarGradient } from '@/utils/playerVisuals'
import MatchCard from '@/components/MatchCard.vue'

/*
 * Refonte complète de la page d'accueil (11/11/2026, demande explicite du
 * CEO : reprendre la STRUCTURE de la page d'accueil de Visifoot, mais pour le
 * tennis et sous la marque Tennly). Ordre des sections, calqué sur Visifoot :
 *   1. hero sombre (pastille de preuve, titre, recherche, bandeau de ligues)
 *   2. duel : le prochain match avec les deux probabilités en gros chiffres
 *   3. "analyse prête" : maquette de téléphone + prochains matchs
 *   4. avis des utilisateurs
 *   5. "des analyses IA pour anticiper chaque match" (vidéo de démo réelle)
 *   6. chiffres clés, victoires de la semaine, ce qu'on analyse
 *   7. FAQ, appel à l'action final, pied de page
 *
 * Règle de fond, inchangée depuis les passes précédentes de ce fichier :
 * AUCUNE donnée inventée. Visifoot affiche "+100K utilisateurs", des
 * témoignages nominatifs et "92 % de précision" — ici, chaque chiffre vient de
 * GET /api/stats, chaque match de GET /api/tennis_matches, chaque avis de
 * GET /api/reviews (avis réels, approuvés à la main avant publication). Un
 * bloc sans donnée réelle est masqué ou affiche "—", jamais un faux chiffre.
 * Les textes sont écrits pour Tennly, pas recopiés.
 *
 * Retirés de l'accueil dans cette refonte (toujours accessibles ailleurs sur
 * le site) : l'actualité du jour (voir /actualites), la section "Tous les
 * terrains" avec présentations plein écran par surface, le carrousel photo du
 * hero. Leurs fichiers médias restent dans public/ au cas où.
 */

const router = useRouter()

// Accueil réduit au hero (17/11/2026).
const SHOW_HOME_SECTIONS = false

// ------------------------------------------------------------------
// Défiler vers le bas (molette, pavé tactile ou doigt) = ouvrir le tableau
// des matchs, avec une "résistance" : le contenu ne monte qu'un peu, de
// moins en moins, et il faut tirer assez loin pour déclencher.
// ------------------------------------------------------------------
const PULL_TRIGGER = 80 // px "ressentis" (après résistance) pour déclencher (~280 px de doigt)
const pull = ref(0)
const pullProgress = computed(() => Math.min(1, pull.value / PULL_TRIGGER))
const pullReady = computed(() => pull.value >= PULL_TRIGGER)
const pullStyle = computed(() => ({
  transform: pull.value ? `translateY(${-pull.value}px)` : null,
  transition: pullDragging.value ? 'none' : 'transform 0.6s cubic-bezier(0.34, 1.56, 0.64, 1)',
}))
// La photo suit aussi le geste, plus lentement et en se réduisant un peu.
// (propriétés translate/scale séparées : elles s'ajoutent au transform déjà
// posé en CSS sur la photo, mobile comme ordinateur)
const pullPhotoStyle = computed(() => ({
  translate: pull.value ? `0 ${-pull.value * 0.35}px` : null,
  scale: pull.value ? String(1 - pull.value / 1400) : null,
  transition: pullDragging.value ? 'none' : 'translate 0.6s cubic-bezier(0.34, 1.56, 0.64, 1), scale 0.6s cubic-bezier(0.34, 1.56, 0.64, 1)',
}))
const pullDragging = ref(false)
let pullNavigating = false
// Résistance : plus on tire, moins ça avance.
function resist(raw) {
  // Résistance forte (17/11/2026) : le doigt doit aller bien plus loin que le
  // contenu, qui plafonne vers 110 px -> effet "élastique" nettement ressenti.
  return 110 * (1 - Math.exp(-raw / 210))
}
// Retour haptique : Android via navigator.vibrate ; iPhone (Safari iOS 18+),
// qui ne gère pas vibrate, via un clic sur un interrupteur caché <input switch>
// qui déclenche le petit retour haptique du système.
const hapticLabel = ref(null)
let hapticDone = false
function haptic() {
  if (hapticDone) return
  hapticDone = true
  try {
    if (navigator.vibrate) navigator.vibrate(18)
    else hapticLabel.value?.click()
  } catch {
    /* pas de vibration possible : on ignore */
  }
}
function goFromPull() {
  if (pullNavigating) return
  pullNavigating = true
  router.push('/matchs')
}
let touchY0 = null
let rawPull = 0
function onTouchStart(e) {
  if (e.touches.length !== 1) return
  touchY0 = e.touches[0].clientY
  rawPull = 0
  hapticDone = false
  pullDragging.value = true
}
function onTouchMove(e) {
  if (touchY0 === null) return
  const dy = touchY0 - e.touches[0].clientY
  if (dy <= 0) {
    pull.value = 0
    return
  }
  e.preventDefault()
  rawPull = dy
  pull.value = resist(rawPull)
  if (pull.value >= PULL_TRIGGER) haptic()
  else hapticDone = false
}
function onTouchEnd() {
  if (touchY0 === null) return
  touchY0 = null
  pullDragging.value = false
  if (pull.value >= PULL_TRIGGER) goFromPull()
  else pull.value = 0
}
let wheelRaw = 0
let wheelTimer = null
function onWheel(e) {
  if (e.deltaY <= 0) return
  e.preventDefault()
  pullDragging.value = true
  wheelRaw += e.deltaY
  pull.value = resist(wheelRaw)
  if (pull.value >= PULL_TRIGGER) {
    haptic()
    goFromPull()
    return
  }
  clearTimeout(wheelTimer)
  wheelTimer = setTimeout(() => {
    wheelRaw = 0
    pullDragging.value = false
    pull.value = 0
  }, 260)
}
function onKey(e) {
  if (['ArrowDown', 'PageDown', ' '].includes(e.key) && !e.target.closest?.('input, textarea, button, a')) {
    e.preventDefault()
    goFromPull()
  }
}
onMounted(() => {
  window.addEventListener('touchstart', onTouchStart, { passive: true })
  window.addEventListener('touchmove', onTouchMove, { passive: false })
  window.addEventListener('touchend', onTouchEnd)
  window.addEventListener('touchcancel', onTouchEnd)
  window.addEventListener('wheel', onWheel, { passive: false })
  window.addEventListener('keydown', onKey)
})
onUnmounted(() => {
  window.removeEventListener('touchstart', onTouchStart)
  window.removeEventListener('touchmove', onTouchMove)
  window.removeEventListener('touchend', onTouchEnd)
  window.removeEventListener('touchcancel', onTouchEnd)
  window.removeEventListener('wheel', onWheel)
  window.removeEventListener('keydown', onKey)
  clearTimeout(wheelTimer)
})

/* ------------------------------------------------------------------ */
/* Utilitaires                                                          */
/* ------------------------------------------------------------------ */

function prefersReducedMotion() {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}
const reduceMotion = prefersReducedMotion()

// Révélation au scroll (même directive qu'avant : fondu + léger déplacement
// vers le haut au moment où le bloc entre dans le viewport).
const vReveal = {
  mounted(el, binding) {
    el.classList.add('reveal')
    if (typeof binding.value === 'number' && binding.value > 0) {
      el.style.transitionDelay = binding.value + 'ms'
    }
    if (typeof IntersectionObserver === 'undefined' || reduceMotion) {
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

// Compteur animé : la cible est TOUJOURS la valeur réelle de l'API, jamais un
// chiffre inventé. Sans animation pour qui a réduit les animations système.
function animateTo(targetRef, finalValue, duration = 1300) {
  if (finalValue === null || finalValue === undefined) return
  if (reduceMotion) {
    targetRef.value = finalValue
    return
  }
  const start = performance.now()
  function tick(now) {
    const t = Math.min(1, (now - start) / duration)
    const eased = 1 - Math.pow(1 - t, 3)
    targetRef.value = finalValue * eased
    if (t < 1) requestAnimationFrame(tick)
    else targetRef.value = finalValue
  }
  requestAnimationFrame(tick)
}

function normalizeSearch(str) {
  return (str ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
}
function lastName(player) {
  return player?.fullName ? player.fullName.split(' ').at(-1) : ''
}
function shortDate(iso) {
  return new Date(iso).toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}
function hideBrokenImage(e) {
  e.target.style.display = 'none'
}

/* ------------------------------------------------------------------ */
/* Chiffres réels (GET /api/stats)                                      */
/* ------------------------------------------------------------------ */

// `null` = pas encore de donnée : on affiche "—" et on n'anime rien.
// `week` = true quand les deux chiffres portent sur les 7 derniers jours (cas
// normal). S'il n'y a aucun match analysé et terminé cette semaine, on retombe
// sur les chiffres des 90 jours / de l'historique plutôt que d'afficher 0.
const stats = ref({
  successRate: null,
  analyzedMatches: null,
  brier: null,
  week: false,
  // Chiffres réels affichés dans la bande de confiance du hero (12/11/2026) :
  // jamais saisis à la main, toujours lus dans GET /api/stats.
  rate90: null,
  rateWeek: null,
  matchesWeek: 0,
  total: null,
})
// Taux de réussite quand le modèle est "sûr de lui" (confiance >= 70 %),
// calculé à partir des tranches de calibration réelles de /api/model-reliability
// (moyenne pondérée par le nombre de matchs de chaque tranche).
const confident = ref({ rate: null, count: 0 })
async function loadConfidentRate() {
  try {
    const data = await api.get('/api/model-reliability')
    const buckets = (data.calibrationBuckets ?? []).filter((b) => b.rangeMin >= 0.7 && b.sampleSize > 0)
    const count = buckets.reduce((acc, b) => acc + b.sampleSize, 0)
    if (count >= 50) {
      confident.value = {
        rate: buckets.reduce((acc, b) => acc + b.sampleSize * b.actualWinRate, 0) / count,
        count,
      }
    }
  } catch {
    // Silencieux : la bande retombe sur le taux de la semaine.
  }
}
const fmtPct = (v) => (v === null || v === undefined ? '—' : Number(v).toFixed(1).replace('.', ',') + ' %')
const fmtInt = (v) => (v === null || v === undefined ? '—' : new Intl.NumberFormat('fr-FR').format(Math.round(v)))
const animSuccessRate = ref(0)
const animAnalyzedMatches = ref(0)

const heroSuccessRate = computed(() => {
  if (stats.value.successRate === null) return '—'
  return animSuccessRate.value.toFixed(1).replace('.', ',') + ' %'
})
const heroAnalyzedMatches = computed(() => {
  if (stats.value.analyzedMatches === null) return '—'
  return new Intl.NumberFormat('fr-FR').format(Math.round(animAnalyzedMatches.value))
})
const pillText = computed(() => {
  if (stats.value.analyzedMatches === null) return 'Analyses · circuits ATP et WTA'
  const n = new Intl.NumberFormat('fr-FR').format(stats.value.analyzedMatches)
  return stats.value.week ? `${n} matchs analysés cette semaine` : `${n} matchs déjà analysés`
})
const rateWindowLabel = computed(() => (stats.value.week ? 'cette semaine' : 'sur les 90 derniers jours'))
const analyzedLabel = computed(() => (stats.value.week ? 'matchs analysés cette semaine' : 'matchs analysés'))

/* ------------------------------------------------------------------ */
/* Matchs à venir : recherche, duel, maquette                           */
/* ------------------------------------------------------------------ */

const allMatches = ref([])
const matchesLoading = ref(true)

async function loadUpcomingMatches() {
  try {
    const nowIso = new Date().toISOString()
    const [liveData, upcomingData] = await Promise.all([
      api.get('/api/tennis_matches?status=live&order[scheduledAt]=asc&itemsPerPage=20'),
      api.get(
        `/api/tennis_matches?status=scheduled&scheduledAt[strictly_after]=${encodeURIComponent(nowIso)}&order[scheduledAt]=asc&order[id]=asc&itemsPerPage=50`,
      ),
    ])
    const live = liveData['hydra:member'] ?? liveData['member'] ?? liveData
    const upcoming = upcomingData['hydra:member'] ?? upcomingData['member'] ?? upcomingData
    allMatches.value = [...live, ...upcoming].filter((m) => m?.playerA && m?.playerB)
  } catch {
    // Silencieux : recherche vide, duel et maquette masqués/en repli.
    allMatches.value = []
  } finally {
    matchesLoading.value = false
  }
}

// Match mis en avant dans le duel : le premier match à venir (ou en cours)
// pour lequel le favori et sa probabilité sont déjà publics (voir MatchCard :
// prediction.probabilityFavorite est exposé à tout le monde).
const featured = computed(
  () =>
    allMatches.value.find(
      (m) => m.prediction?.favoritePlayer && typeof m.prediction?.probabilityFavorite === 'number',
    ) ?? null,
)
const featuredProbaA = computed(() => {
  const m = featured.value
  if (!m) return null
  const pFav = m.prediction.probabilityFavorite
  return m.prediction.favoritePlayer.id === m.playerA.id ? pFav : 1 - pFav
})
const targetPctA = computed(() => (featuredProbaA.value === null ? null : Math.round(featuredProbaA.value * 100)))
const targetPctB = computed(() => (targetPctA.value === null ? null : 100 - targetPctA.value))

const phoneMatches = computed(() => allMatches.value.slice(0, 5))

/* --- Recherche du hero (équivalent de la recherche d'équipe de Visifoot) -- */

const query = ref('')
const searchOpen = ref(false)
const searchRoot = ref(null)

const searchResults = computed(() => {
  const q = normalizeSearch(query.value.trim())
  if (!q) return allMatches.value.slice(0, 5)
  return allMatches.value
    .filter((m) => {
      const haystack = normalizeSearch(`${m.playerA.fullName} ${m.playerB.fullName} ${m.tournamentName ?? ''}`)
      return haystack.includes(q)
    })
    .slice(0, 6)
})
const searchHeading = computed(() => (query.value.trim() ? 'Résultats' : 'Prochains matchs'))

function openMatch(match) {
  searchOpen.value = false
  router.push({ name: 'match-detail', params: { id: match.id } })
}
// Bouton principal du hero : au clic, une balle de tennis tombe sur le bouton
// et rebondit (~1,3 s) avant de changer de page. Navigation immédiate si
// l'utilisateur préfère réduire les animations.
const launching = ref(false)
function goToMatches() {
  if (launching.value) return
  if (prefersReducedMotion()) {
    router.push('/matchs')
    return
  }
  launching.value = true
  setTimeout(() => {
    router.push('/matchs')
  }, 1300)
}

// Actualités tennis (défilement sous le téléphone). Vrais articles importés
// automatiquement côté serveur, les mêmes que sur la page /actualites. Chaque
// carte ouvre l'article d'origine dans un nouvel onglet. Section masquée s'il
// n'y en a aucun ou si l'appel échoue.
const newsArticles = ref([])
const newsFailed = ref({})
const NEWS_DOTS = {
  "L'Équipe": '#2e4ea0',
  'Le Figaro': '#4c6fff',
  RFI: '#f0a020',
  'France Info': '#e0653a',
  'Le Monde': '#e9e9e9',
  'Le Parisien': '#2f7cf6',
  '20 Minutes': '#21b6e8',
  'RMC Sport': '#d6202b',
}
function newsDot(sourceName) {
  return NEWS_DOTS[sourceName] ?? '#9db4b0'
}
function newsDate(iso) {
  const date = new Date(iso)
  const diffHours = (Date.now() - date.getTime()) / 3_600_000
  if (diffHours < 1) return 'À l’instant'
  if (diffHours < 24) return `Il y a ${Math.floor(diffHours)} h`
  const diffDays = diffHours / 24
  if (diffDays < 7) return `Il y a ${Math.floor(diffDays)} j`
  return date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
}
function onNewsImgError(id) {
  newsFailed.value = { ...newsFailed.value, [id]: true }
}
// "À la une" : le premier article qui parle de Djokovic (modifiable ici), sinon
// le plus récent. Les autres s'affichent dans la bande qu'on fait défiler au doigt.
const NEWS_FEATURED = /djokovic/i
const featuredNews = computed(() => newsArticles.value.find((a) => NEWS_FEATURED.test(a.title)) ?? newsArticles.value[0] ?? null)
const otherNews = computed(() => newsArticles.value.filter((a) => a !== featuredNews.value))
// Photo de l'article, sinon une photo de court Tennly (jamais un bloc vide).
const NEWS_FALLBACKS = ['https://images.pexels.com/photos/171568/pexels-photo-171568.jpeg?auto=compress&cs=tinysrgb&w=1920', 'https://images.pexels.com/photos/5739115/pexels-photo-5739115.jpeg?auto=compress&cs=tinysrgb&w=1920']
function newsImage(a, i) {
  if (a.imageUrl && !newsFailed.value[a.id]) return a.imageUrl
  return NEWS_FALLBACKS[i % NEWS_FALLBACKS.length]
}
async function loadNews() {
  try {
    const data = await api.get('/api/news_articles?itemsPerPage=16')
    const list = data['hydra:member'] ?? data['member'] ?? data
    newsArticles.value = Array.isArray(list) ? list.filter((a) => a && a.title && a.sourceUrl) : []
  } catch {
    newsArticles.value = []
  }
}
onMounted(loadNews)

function onSearchSubmit() {
  if (searchResults.value.length && query.value.trim()) {
    openMatch(searchResults.value[0])
  } else {
    router.push('/matchs')
  }
}
function onSearchKeydown(e) {
  if (e.key === 'Escape') searchOpen.value = false
}
function onDocumentPointerDown(e) {
  if (searchRoot.value && !searchRoot.value.contains(e.target)) searchOpen.value = false
}

/* --- Duel : probabilités qui montent au moment où la section est visible -- */

const duelRef = ref(null)
const animPctA = ref(0)
const animPctB = ref(0)
let duelStarted = false
let duelObserver = null

function startDuelAnimation() {
  if (duelStarted) return
  duelStarted = true
  animateTo(animPctA, targetPctA.value, 1400)
  animateTo(animPctB, targetPctB.value, 1400)
}
watch(featured, async (m) => {
  if (!m) return
  await nextTick()
  if (!duelRef.value || duelStarted) return
  if (typeof IntersectionObserver === 'undefined') {
    startDuelAnimation()
    return
  }
  duelObserver = new IntersectionObserver(
    (entries) => {
      if (entries.some((entry) => entry.isIntersecting)) {
        startDuelAnimation()
        duelObserver?.disconnect()
      }
    },
    { threshold: 0.35 },
  )
  duelObserver.observe(duelRef.value)
})

/* ------------------------------------------------------------------ */
/* Bandeau des circuits / tournois (vrais logos fournis par le client)  */
/* ------------------------------------------------------------------ */

const tourMarquee = [
  { label: 'Circuit ATP', cls: 'atp', logo: '/logos/atp.png' },
  { label: 'Circuit WTA', cls: 'wta', logo: '/logos/wta.png' },
  { label: 'Australian Open', cls: 'ao', logo: '/logos/ao.png' },
  { label: 'Roland-Garros', cls: 'rg', logo: '/logos/rg.png', logoFull: true },
  { label: 'Wimbledon', cls: 'wm', logo: '/logos/wm.png', logoFull: true },
  { label: 'US Open', cls: 'us', logo: '/logos/us.png' },
  { label: 'Masters 1000', cls: 'm1000', logo: '/logos/m1000.png', logoFull: true },
]
// Logos qui flottent autour de la maquette de téléphone.
const floatingLogos = [
  { label: 'Australian Open', cls: 'ao', logo: '/logos/ao.png' },
  { label: 'Roland-Garros', cls: 'rg', logo: '/logos/rg.png', logoFull: true },
  { label: 'Wimbledon', cls: 'wm', logo: '/logos/wm.png', logoFull: true },
  { label: 'US Open', cls: 'us', logo: '/logos/us.png' },
]

/* ------------------------------------------------------------------ */
/* Victoires de la semaine (vraies MatchCard, ids fournis par /api/stats) */
/* ------------------------------------------------------------------ */

const recentWinMatches = ref([])
async function loadRecentWinMatches(matchIds) {
  if (!matchIds?.length) return
  try {
    const results = await Promise.all(matchIds.map((id) => api.get(`/api/tennis_matches/${id}`)))
    recentWinMatches.value = results.filter(Boolean)
  } catch {
    // Silencieux : la section reste masquée (v-if sur un tableau vide).
  }
}
function goToWinMatch(match) {
  router.push({ name: 'match-detail', params: { id: match.id } })
}

/* ------------------------------------------------------------------ */
/* Avis réels (GET /api/reviews = uniquement les avis approuvés)        */
/* ------------------------------------------------------------------ */

const reviews = ref([])
const reviewsLoading = ref(true)
async function loadReviews() {
  try {
    reviews.value = await api.getReviews()
  } catch {
    reviews.value = []
  } finally {
    reviewsLoading.value = false
  }
}
const reviewAverage = computed(() => {
  if (reviews.value.length === 0) return null
  const sum = reviews.value.reduce((acc, r) => acc + r.rating, 0)
  return sum / reviews.value.length
})
const reviewAvatars = computed(() => reviews.value.slice(0, 5))
function reviewDateLabel(iso) {
  return iso ? new Date(iso).toLocaleDateString('fr-FR', { dateStyle: 'long' }) : ''
}

// Formulaire "Laisser un avis" — `website` est le champ honeypot (voir
// SubmitReviewController côté backend), caché hors écran.
const reviewForm = ref({ authorName: '', rating: 0, comment: '', website: '' })
const reviewHoverRating = ref(0)
const reviewSubmitting = ref(false)
const reviewSubmitState = ref(null) // null | 'success' | 'error'
const reviewSubmitMessage = ref('')

async function submitReview() {
  if (reviewSubmitting.value) return
  const f = reviewForm.value
  if (!f.authorName.trim() || f.rating < 1 || f.comment.trim().length < 10) {
    reviewSubmitState.value = 'error'
    reviewSubmitMessage.value = "Indique ton nom, une note (1 à 5 étoiles) et un avis d'au moins 10 caractères."
    return
  }
  reviewSubmitting.value = true
  reviewSubmitState.value = null
  try {
    const res = await api.submitReview({ ...f })
    reviewSubmitState.value = 'success'
    reviewSubmitMessage.value = res?.detail || 'Merci, ton avis a bien été envoyé. Il sera visible après validation.'
    reviewForm.value = { authorName: '', rating: 0, comment: '', website: '' }
  } catch (e) {
    reviewSubmitState.value = 'error'
    reviewSubmitMessage.value = e?.message || "Impossible d'envoyer ton avis pour le moment, réessaie plus tard."
  } finally {
    reviewSubmitting.value = false
  }
}

/* ------------------------------------------------------------------ */
/* Contenu éditorial : ce qu'on analyse, FAQ                            */
/* ------------------------------------------------------------------ */

// Les 4 objectifs de Tennly (section "L'objectif de Tennly" de l'accueil).
const factors = [
  {
    title: 'Prédire les victoires',
    text: 'Anticiper le vainqueur des matchs de tennis à venir grâce aux données analysées.',
    icon: 'M4 18l5-6 4 4 7-9',
  },
  {
    title: 'Analyser en continu',
    text: "Étudier les statistiques et l'historique des joueurs en continu, puis en faire un bilan clair.",
    icon: 'M4 20V10M12 20V4M20 20v-7',
  },
  {
    title: 'Identifier le favori',
    text: 'Savoir quel joueur a la plus forte probabilité de remporter le match.',
    icon: 'M12 3l2.6 6.2L21 10l-5 4.2L17.4 21 12 17.4 6.6 21 8 14.2 3 10l6.4-.8z',
  },
  {
    title: 'Repérer les opportunités',
    text: 'Se fier aux données plutôt qu\'au simple feeling pour lire un match.',
    icon: 'M12 4a8 8 0 1 0 0 16 8 8 0 0 0 0-16zM9 12l2 2 4-4',
  },
]

const faqs = [
  {
    q: 'Tennly est-il gratuit ?',
    a: "Le favori et ses chances de gagner sont gratuits sur tous les matchs. L'explication complète est réservée aux abonnés.",
  },
  {
    q: 'Comment fonctionnent les analyses ?',
    a: 'On analyse 6 points importants (niveau sur la surface, forme récente, service, retour, repos, confrontations directes), toujours à partir de vrais matchs déjà joués.',
  },
  {
    q: 'Est-ce que Tennly permet de parier ?',
    a: "Non. Tennly t'aide à comprendre un match : ce n'est ni un site de paris ni un conseil pour parier de l'argent, et rien n'est garanti.",
  },
  {
    q: 'Les données sont-elles fiables ?',
    a: 'Tout vient de vrais matchs, et on explique comment on calcule, sans rien cacher.',
    link: { name: 'model-reliability', label: 'Voir la fiabilité réelle du modèle' },
  },
]
const openFaqIndex = ref(0)
function toggleFaq(i) {
  openFaqIndex.value = openFaqIndex.value === i ? null : i
}

/* ------------------------------------------------------------------ */
/* Montage                                                              */
/* ------------------------------------------------------------------ */

onMounted(async () => {
  document.addEventListener('pointerdown', onDocumentPointerDown)
  loadUpcomingMatches()
  loadConfidentRate()

  try {
    const data = await api.get('/api/stats')
    const hasWeek = (data.analyzedMatchesLast7Days ?? 0) > 0 && data.successRateLast7Days != null
    stats.value = {
      successRate: hasWeek ? data.successRateLast7Days : data.successRateLast90Days,
      analyzedMatches: hasWeek ? data.analyzedMatchesLast7Days : data.analyzedMatchesCount,
      brier: data.brierScore,
      week: hasWeek,
      rate90: data.successRateLast90Days ?? null,
      rateWeek: hasWeek ? data.successRateLast7Days : null,
      matchesWeek: data.analyzedMatchesLast7Days ?? 0,
      total: data.analyzedMatchesCount ?? null,
    }
    loadRecentWinMatches(data.recentWinMatchIds)
    // Léger décalage pour que le compteur démarre quand le hero est en place.
    setTimeout(() => {
      animateTo(animSuccessRate, stats.value.successRate)
      animateTo(animAnalyzedMatches, stats.value.analyzedMatches, 1600)
    }, 500)
  } catch {
    // Silencieux : le hero affiche "—" tant que les valeurs restent null.
  }
})
onUnmounted(() => {
  document.removeEventListener('pointerdown', onDocumentPointerDown)
  duelObserver?.disconnect()
})
</script>

<template>
  <div class="vf">
    <!-- ================= 1. HERO ================= -->
    <!-- ================= 1. HERO "affiche" (17/11/2026, nouveau design) =================
         Grande photo en mouvement sur fond bleu nuit, titre en bas à gauche,
         puis un rond (balle) + une pilule blanche pour lancer l'analyse.
         L'ancien hero est sauvegardé hors du dépôt (HomeView.before_tenvibe.vue). -->
    <section class="tv-hero hx">
      <img class="tv-hero-photo" src="/images/hero-tennly3.webp" alt="" fetchpriority="high" :style="pullPhotoStyle" />
      <div class="tv-hero-fade" aria-hidden="true"></div>

      <!-- 28/11/2026 : texte et bouton fixes (seule la photo suit le geste). -->
      <div class="tv-hero-content">
        <!-- 21/11/2026 (maquette) : tout centré, titre en 3 temps, sous-titre,
             START, puis la précision RÉELLE du modèle (GET /api/stats). -->
        <h1 class="hx-title">
          <span class="hx-line">Prédis chaque</span>
          <span class="hx-line"><span class="hx-accent">victoire</span> de tennis</span>
          <span class="hx-line">grâce à <span class="hx-accent">l’IA</span></span>
        </h1>
        <p class="hx-sub" v-reveal="140">
          <span class="hx-line">Analyses IA, statistiques</span>
          <span class="hx-line">avancées <span class="hx-dim">et</span> <b>scénarios de match</b></span>
          <span class="hx-line">pour anticiper les résultats</span>
          <span class="hx-line"><span class="hx-dim">et</span> <b>mieux comprendre le jeu.</b></span>
        </p>

        <div class="tv-hero-actions" v-reveal="200">
          <button type="button" class="vf-cta tv-hero-cta" :class="{ launching }" @click="goToMatches">
            <span>START</span>
            <svg class="tv-hero-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8" /></svg>
            <svg class="vf-ball" viewBox="0 0 64 64" aria-hidden="true">
              <defs>
                <radialGradient id="tbG10" cx="36%" cy="30%" r="78%">
                  <stop offset="0" stop-color="#f3ff85" />
                  <stop offset="0.55" stop-color="#cdee2f" />
                  <stop offset="1" stop-color="#8fb414" />
                </radialGradient>
                <clipPath id="tbC10"><circle cx="32" cy="32" r="29" /></clipPath>
              </defs>
              <circle cx="32" cy="32" r="29" fill="url(#tbG10)" />
              <g clip-path="url(#tbC10)" fill="none" stroke="#fbfff0" stroke-width="3.4" stroke-linecap="round">
                <path d="M5 12 C 27 22, 27 42, 5 52" />
                <path d="M59 12 C 37 22, 37 42, 59 52" />
              </g>
              <ellipse cx="22" cy="17" rx="10" ry="5.5" fill="#fff" opacity="0.3" transform="rotate(-28 22 17)" />
            </svg>
          </button>
        </div>

        <p v-if="stats.successRate !== null && stats.analyzedMatches" class="hx-proof">
          <b>{{ heroSuccessRate }}</b> de précision sur les <b>{{ heroAnalyzedMatches }}</b> matchs analysés
          {{ stats.week ? 'ces 7 derniers jours' : 'ces 90 derniers jours' }}
        </p>

        <!-- Vibration au moment où le glissement déclenche (iPhone : astuce de
             l'interrupteur iOS 18, invisible ; Android : navigator.vibrate). -->
        <label ref="hapticLabel" class="tv-haptic" aria-hidden="true"><input type="checkbox" switch tabindex="-1" /></label>
      </div>
    </section>

    <!-- 17/11/2026 : l'accueil se limite au hero. Les sections ci-dessous
         sont gardées dans le code mais plus affichées (SHOW_HOME_SECTIONS). -->
    <template v-if="SHOW_HOME_SECTIONS">
    <!-- ================= TOURNOIS COUVERTS ================= -->
    <section class="vf-covered-sec">
      <div class="vf-covered">
      <p class="vf-covered-title">ATP · WTA · GRANDS CHELEMS <em>COUVERTS</em></p>
      <div class="vf-ribbon">
        <div class="vf-ribbon-track">
          <span v-for="t in tourMarquee" :key="t.label" class="vf-chip" :aria-label="t.label">
            <b class="tour-mono" :class="t.cls">
              <img :src="t.logo" :alt="t.label" class="tour-mono-img" :class="{ 'is-full': t.logoFull }" />
            </b>
          </span>
          <span v-for="t in tourMarquee" :key="t.label + '-dup'" class="vf-chip" aria-hidden="true">
            <b class="tour-mono" :class="t.cls">
              <img :src="t.logo" alt="" class="tour-mono-img" :class="{ 'is-full': t.logoFull }" />
            </b>
          </span>
        </div>
      </div>
    </div>
    </section>


    <!-- Victoires de la semaine : juste sous les logos du hero. Vraies MatchCard, masquées s'il n'y en a pas. -->
    <section v-if="recentWinMatches.length" class="vf-section vf-wins">
      <div class="vf-wrap">
        <p class="vf-kicker vf-center" v-reveal>Victoires de la semaine</p>
        <h2 class="vf-h2 vf-center" v-reveal="60">Les 3 dernières victoires <span>de la semaine</span></h2>
        <div class="vf-wins-row">
          <div
            v-for="(m, i) in recentWinMatches.slice(0, 3)"
            :key="m.id"
            class="vf-win"
            :style="{ '--i': i }"
            v-reveal="150 + i * 170"
          >
            <MatchCard :match="m" @open="goToWinMatch" />
          </div>
        </div>
      </div>
    </section>

    <!-- ================= 2. DUEL (probabilités du prochain match) ================= -->
    <section v-if="featured" ref="duelRef" class="vf-section vf-duel">
      <div class="vf-wrap">
        <p class="vf-kicker" v-reveal>Analyse Tennly · {{ featured.tournamentName }}</p>
        <h2 class="vf-versus" v-reveal="60">
          <span>{{ lastName(featured.playerA) }}</span>
          <i>vs</i>
          <span>{{ lastName(featured.playerB) }}</span>
        </h2>
        <p class="vf-lead" v-reveal="120">
          Pour chaque match, Tennly croise la force de chaque joueur sur la surface, sa forme, son service, son retour
          et leurs confrontations directes pour estimer les chances de victoire de chacun.
        </p>

        <div class="vf-proba" v-reveal="180">
          <div class="vf-proba-cell" :class="{ 'is-fav': featured.prediction.favoritePlayer.id === featured.playerA.id }">
            <b>{{ Math.round(animPctA) }}<small>%</small></b>
            <span>Victoire {{ lastName(featured.playerA) }}</span>
            <div class="vf-proba-bar"><i :style="{ width: targetPctA + '%' }"></i></div>
          </div>
          <div class="vf-proba-cell" :class="{ 'is-fav': featured.prediction.favoritePlayer.id === featured.playerB.id }">
            <b>{{ Math.round(animPctB) }}<small>%</small></b>
            <span>Victoire {{ lastName(featured.playerB) }}</span>
            <div class="vf-proba-bar"><i :style="{ width: targetPctB + '%' }"></i></div>
          </div>
        </div>

        <RouterLink :to="{ name: 'match-detail', params: { id: featured.id } }" class="vf-btn" v-reveal="240">
          Voir l'analyse de ce match <span aria-hidden="true">→</span>
        </RouterLink>
      </div>
    </section>


    <!-- ================= ACTUALITÉ TENNIS (défilement sous le téléphone) ================= -->
    <section v-if="newsArticles.length" class="vf-section vf-news">
      <div class="vf-wrap">
        <p class="vf-kicker vf-center" v-reveal><i class="vf-live" aria-hidden="true"></i>Actualité tennis</p>
        <h2 class="vf-h2 vf-center" v-reveal="60">L'actu tennis <span>du moment</span></h2>
      </div>

      <!-- À la une (grande carte) puis les autres actus à faire défiler au doigt -->
      <div class="vf-wrap" v-reveal="120">
        <a
          v-if="featuredNews"
          class="vf-news-hero"
          :href="featuredNews.sourceUrl"
          target="_blank"
          rel="noopener noreferrer"
        >
          <img
            class="vf-news-img"
            :src="newsImage(featuredNews, 0)"
            alt=""
            referrerpolicy="no-referrer"
            @error="onNewsImgError(featuredNews.id)"
          />
          <span class="vf-news-shade" aria-hidden="true"></span>
          <span class="vf-news-badge">À la une</span>
          <span class="vf-news-over">
            <span class="vf-news-meta">
              <i :style="{ background: newsDot(featuredNews.sourceName) }"></i>{{ featuredNews.sourceName }}
              <span aria-hidden="true">·</span>
              <time :datetime="featuredNews.publishedAt">{{ newsDate(featuredNews.publishedAt) }}</time>
            </span>
            <span class="vf-news-hero-title">{{ featuredNews.title }}</span>
            <span class="vf-news-read">Lire l'article <span aria-hidden="true">↗</span></span>
          </span>
        </a>
      </div>

      <div v-if="otherNews.length" class="vf-news-rail" v-reveal="160">
        <p class="vf-news-hint" aria-hidden="true">Fais défiler <span>→</span></p>
        <div class="vf-news-scroller" tabindex="0" aria-label="Autres actualités tennis">
          <a
            v-for="(a, i) in otherNews"
            :key="a.id"
            class="vf-news-slide"
            :href="a.sourceUrl"
            target="_blank"
            rel="noopener noreferrer"
          >
            <img
              class="vf-news-img"
              :src="newsImage(a, i + 1)"
              alt=""
              loading="lazy"
              referrerpolicy="no-referrer"
              @error="onNewsImgError(a.id)"
            />
            <span class="vf-news-shade" aria-hidden="true"></span>
            <span class="vf-news-over">
              <span class="vf-news-meta">
                <i :style="{ background: newsDot(a.sourceName) }"></i>{{ a.sourceName }}
                <span aria-hidden="true">·</span>
                <time :datetime="a.publishedAt">{{ newsDate(a.publishedAt) }}</time>
              </span>
              <span class="vf-news-slide-title">{{ a.title }}</span>
            </span>
          </a>
        </div>
      </div>

      <div class="vf-wrap">
        <div class="vf-center" v-reveal="160">
          <RouterLink to="/actualites" class="vf-news-more">Toute l'actualité <span aria-hidden="true">→</span></RouterLink>
        </div>
      </div>
    </section>

    <!-- ================= 6. CHIFFRES CLÉS ================= -->
    <section class="vf-section vf-numbers">
      <div class="vf-numbers-bg" aria-hidden="true"></div>
      <div class="vf-wrap vf-numbers-inner">
        <h2 class="vf-nums-title" v-reveal>Les chiffres du modèle</h2>
        <p class="vf-nums-sub" v-reveal="60">
          Calculés sur de vrais matchs déjà joués, mis à jour chaque jour.
        </p>

        <!-- Mêmes chiffres réels que la bande de confiance du hero. -->
        <div class="vf-bignums" v-reveal="120">
          <div v-if="confident.rate !== null" class="vf-bignum">
            <b>{{ fmtPct(confident.rate) }}</b>
            <span>de réussite quand le modèle est sûr à 70 % et plus ({{ fmtInt(confident.count) }}&nbsp;matchs)</span>
          </div>
          <div v-else class="vf-bignum">
            <b>{{ fmtPct(stats.week ? stats.rateWeek : stats.rate90) }}</b>
            <span>de prédictions justes {{ rateWindowLabel }}</span>
          </div>
          <div class="vf-bignum">
            <b>{{ fmtInt(stats.week ? stats.matchesWeek : stats.total) }}</b>
            <span>{{ analyzedLabel }}</span>
          </div>
          <div class="vf-bignum">
            <b>{{ fmtInt(stats.total) }}</b>
            <span>matchs analysés depuis le lancement</span>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= 7. L'OBJECTIF DE TENNLY (remplace "Ce qu'on regarde vraiment", 13/11/2026) ================= -->
    <section class="vf-section vf-factors">
      <div class="vf-wrap">
        <p class="vf-kicker vf-center" v-reveal>Notre mission</p>
        <h2 class="vf-h2 vf-center" v-reveal="60">L'objectif de <span>Tennly</span></h2>
        <p class="vf-lead vf-center" v-reveal="100">Permettre à chaque utilisateur de :</p>
        <div class="vf-factor-grid vf-factor-grid--4">
          <article v-for="(f, i) in factors" :key="f.title" class="vf-factor" v-reveal="(i % 2) * 70">
            <div class="vf-factor-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path :d="f.icon" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </div>
            <h3>{{ f.title }}</h3>
            <p>{{ f.text }}</p>
          </article>
        </div>
      </div>
    </section>

    <!-- ================= 8. FAQ ================= -->
    <section class="vf-section vf-faq">
      <div class="vf-wrap vf-faq-wrap">
        <p class="vf-kicker vf-center" v-reveal>Question fréquente</p>
        <h2 class="vf-h2 vf-center" v-reveal="60">Tout ce qu'on nous <span>demande le plus</span></h2>
        <div class="vf-faq-list">
          <div
            v-for="(faq, i) in faqs"
            :key="faq.q"
            class="vf-faq-item"
            :class="{ open: openFaqIndex === i }"
            v-reveal="i * 60"
          >
            <button type="button" class="vf-faq-q" :aria-expanded="openFaqIndex === i" @click="toggleFaq(i)">
              <span><em>{{ i + 1 }}.</em> {{ faq.q }}</span>
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </button>
            <div class="vf-faq-a-wrap">
              <div class="vf-faq-a-inner">
                <p class="vf-faq-a">
                  {{ faq.a }}
                  <RouterLink v-if="faq.link" :to="{ name: faq.link.name }">{{ faq.link.label }} →</RouterLink>
                </p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ================= 9. APPEL À L'ACTION FINAL + PIED DE PAGE ================= -->
    <section class="vf-final">
      <div class="vf-wrap">
        <h2 class="vf-h2 vf-center" v-reveal>Prêt à anticiper <span>ta prochaine victoire ?</span></h2>
        <p class="vf-lead vf-center" v-reveal="80">C'est gratuit à découvrir, pas besoin de carte bancaire.</p>
        <div class="vf-cta-wrap" v-reveal="140">
          <button type="button" class="vf-cta" :class="{ launching }" @click="goToMatches">
            Lancer l'analyse <span class="vf-cta-arrow" aria-hidden="true">→</span>
            <svg class="vf-ball" viewBox="0 0 64 64" aria-hidden="true">
              <defs>
                <radialGradient id="tbG11" cx="36%" cy="30%" r="78%">
                  <stop offset="0" stop-color="#f3ff85" />
                  <stop offset="0.55" stop-color="#cdee2f" />
                  <stop offset="1" stop-color="#8fb414" />
                </radialGradient>
                <clipPath id="tbC11"><circle cx="32" cy="32" r="29" /></clipPath>
              </defs>
              <circle cx="32" cy="32" r="29" fill="url(#tbG11)" />
              <g clip-path="url(#tbC11)" fill="none" stroke="#fbfff0" stroke-width="3.4" stroke-linecap="round">
                <path d="M5 12 C 27 22, 27 42, 5 52" />
                <path d="M59 12 C 37 22, 37 42, 59 52" />
              </g>
              <ellipse cx="22" cy="17" rx="10" ry="5.5" fill="#fff" opacity="0.3" transform="rotate(-28 22 17)" />
            </svg>
          </button>
        </div>
      </div>
    </section>

    <footer class="vf-footer">
      <div class="vf-wrap vf-footer-inner">
        <nav class="vf-footer-links" aria-label="Informations légales">
          <RouterLink :to="{ name: 'privacy' }">Politique de confidentialité</RouterLink>
          <RouterLink :to="{ name: 'cgu' }">Conditions d'utilisation</RouterLink>
          <RouterLink :to="{ name: 'cgv' }">CGV</RouterLink>
          <RouterLink :to="{ name: 'legal-notice' }">Mentions légales</RouterLink>
        </nav>
        <p>© 2026 Tennly. Tous droits réservés.</p>
      </div>
    </footer>
    </template>
  </div>
</template>

<style scoped>
/*
 * Thème sombre de la page d'accueil, aux couleurs Tennly (vert profond + lime).
 * Les variables vivent sur .vf (et pas sur :root) pour ne rien changer au
 * reste du site, qui reste en thème clair. Toutes les couleurs ci-dessous
 * passent par ces variables.
 */
.vf {
  --vf-bg: #070b1f;
  --vf-bg2: #0b1330;
  --vf-card: rgba(255, 255, 255, 0.045);
  --vf-card-hi: rgba(255, 255, 255, 0.075);
  --vf-line: rgba(255, 255, 255, 0.1);
  --vf-ink: #eef2f9;
  --vf-mute: #9db4b0;
  --vf-lime: #8290a8;
  --vf-teal: #2e4ea0;
  --vf-display: 'Anton', 'Impact', 'Arial Narrow', sans-serif;

  /* Sort du conteneur <main> (App.vue) pour occuper toute la largeur : même
     technique de "breakout" 100vw + marges négatives que l'ancien hero. */
  position: relative;
  width: 100vw;
  left: 50%;
  right: 50%;
  margin-left: -50vw;
  margin-right: -50vw;
  margin-top: 0;
  overflow: hidden;
  /* Fond uni pour toute la page (comme Visifoot) : une seule couleur, aucune bande ni dégradé. */
  background: var(--vf-bg);
  color: var(--vf-ink);
  isolation: isolate;
}

.vf-wrap {
  width: 100%;
  max-width: 1120px;
  margin: 0 auto;
  padding: 0 var(--page-gutter);
}
.vf-center {
  text-align: center;
  margin-left: auto;
  margin-right: auto;
}
.vf-muted {
  color: var(--vf-mute);
}

/* -- Révélation au scroll -- */
.reveal {
  opacity: 0;
  transform: translateY(26px);
  filter: blur(6px);
  transition:
    opacity 0.7s var(--ease-premium),
    transform 0.6s var(--ease-premium),
    filter 0.6s var(--ease-premium);
}
.reveal.is-visible {
  opacity: 1;
  transform: none;
  filter: blur(0);
}

/* -- Typographie partagée -- */
.vf-h1,
.vf-h2,
.vf-versus,
.vf-proba-cell b {
  font-family: var(--vf-display);
  font-weight: 400;
  text-transform: uppercase;
  letter-spacing: 0.004em;
  margin: 0;
}
.vf-h2 {
  font-size: clamp(34px, 7vw, 62px);
  line-height: 1.02;
  text-wrap: balance;
}
.vf-h2.vf-center {
  margin-left: auto;
  margin-right: auto;
}
.vf-h2 span,
.vf-h1 span {
  color: var(--vf-lime);
}
.vf-lead {
  max-width: 62ch;
  margin: 18px 0 0;
  font-size: clamp(16px, 2.2vw, 19px);
  line-height: 1.55;
  color: var(--vf-mute);
}
.vf-lead.vf-center {
  margin-left: auto;
  margin-right: auto;
}
.vf-kicker {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  margin: 0 0 16px;
  font-family: 'JetBrains Mono', ui-monospace, 'SF Mono', Menlo, monospace;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: var(--vf-lime);
}
.vf-kicker.vf-center {
  display: flex;
  justify-content: center;
}
.vf-live {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--vf-lime);
  box-shadow: 0 0 0 0 rgba(130, 144, 168, 0.55);
  animation: vfPulse 2s ease-out infinite;
  flex: none;
}
@keyframes vfPulse {
  70% {
    box-shadow: 0 0 0 9px rgba(130, 144, 168, 0);
  }
  100% {
    box-shadow: 0 0 0 0 rgba(130, 144, 168, 0);
  }
}

/* -- Bouton principal -- */
.vf-btn {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  margin-top: 28px;
  padding: 16px 30px;
  border: 0;
  border-radius: 999px;
  background: var(--vf-lime);
  color: #07152d;
  font: inherit;
  font-size: 16px;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 14px 34px -12px rgba(130, 144, 168, 0.55);
  transition:
    transform 0.2s var(--ease-premium),
    box-shadow 0.2s ease,
    filter 0.2s ease;
}
.vf-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 20px 40px -12px rgba(130, 144, 168, 0.7);
}
.vf-btn:focus-visible,
.vf-faq-q:focus-visible,
.vf-search-go:focus-visible,
.vf-result:focus-visible,
.vf-star-btn:focus-visible {
  outline: 2px solid var(--vf-lime);
  outline-offset: 3px;
}
.vf-btn:disabled {
  opacity: 0.6;
  cursor: progress;
  transform: none;
}

/* ===================== 1. HERO ===================== */
/* Photo plein cadre (mobile : affiche en haut, texte dessous ; bureau : photo
   à droite qui se fond dans la page, texte à gauche). */
.vf-hero {
  position: relative;
  /* Contexte d'empilement propre : photo et voile (z-index négatif) restent
     au-dessus du fond du hero mais sous son contenu. */
  isolation: isolate;
  overflow: hidden;
  padding: 34px 0 0;
  text-align: center;
}
.vf-hero-photo {
  /* Photo "de loin" et légère : tout le cliché visible, plus petit, en haut,
     translucide, bords et bas fondus dans la page. */
  position: absolute;
  top: 165px;
  left: 50%;
  width: 390px;
  height: 600px;
  margin-left: -195px;
  z-index: -2;
  background: url('/images/hero-trophee.jpg') 50% 0 / cover no-repeat;
  opacity: 0.62;
  filter: brightness(0.95) contrast(1.05) saturate(0.9);
  -webkit-mask-image:
    linear-gradient(90deg, transparent 0, #000 22%, #000 78%, transparent 100%),
    linear-gradient(180deg, transparent 0%, #000 24%, #000 52%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-image:
    linear-gradient(90deg, transparent 0, #000 22%, #000 78%, transparent 100%),
    linear-gradient(180deg, transparent 0%, #000 24%, #000 52%, transparent 100%);
  mask-composite: intersect;
}
.vf-hero-shade {
  position: absolute;
  inset: 0;
  z-index: -1;
  pointer-events: none;
  background:
    linear-gradient(180deg, rgba(7, 11, 31, 0.12) 0%, rgba(7, 11, 31, 0.2) 45%, rgba(7, 11, 31, 0.45) 78%, transparent 100%);
}
.vf-hero-inner {
  display: flex;
  flex-direction: column;
  align-items: center;
}
@media (min-width: 900px) {
  .vf-hero {
    padding-top: 92px;
    text-align: left;
  }
  .vf-hero-photo {
    inset: 0 0 auto auto;
    margin-left: 0;
    width: min(46%, 560px);
    height: 720px;
    opacity: 0.82;
    filter: brightness(0.86) contrast(1.05) saturate(0.92);
    background-size: cover;
    background-position: 62% 10%;
    -webkit-mask-image:
      linear-gradient(90deg, transparent 0%, #000 42%),
      linear-gradient(180deg, #000 68%, transparent 100%);
    -webkit-mask-composite: source-in;
    mask-image:
      linear-gradient(90deg, transparent 0%, #000 42%),
      linear-gradient(180deg, #000 68%, transparent 100%);
    mask-composite: intersect;
  }
  .vf-hero-shade {
    background:
      linear-gradient(90deg, var(--vf-bg) 0%, rgba(7, 11, 31, 0.78) 38%, rgba(7, 11, 31, 0.05) 74%),
      linear-gradient(180deg, rgba(7, 11, 31, 0) 70%, transparent 100%);
  }
  .vf-hero-inner {
    align-items: flex-start;
  }
  .vf-hero .vf-h1 {
    max-width: 13ch;
    font-size: clamp(48px, 5.1vw, 80px);
  }
  .vf-hero .vf-sub {
    max-width: 35ch;
    color: white;
  }
  .vf-hero .vf-cta-wrap {
    justify-content: flex-start;
  }
  .vf-hero .vf-trust {
    margin-left: 0;
  }
  .vf-hero .vf-assure {
    justify-content: flex-start;
  }
  .vf-covered-title {
    text-align: left;
  }
}
.vf-pill {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  padding: 10px 18px;
  border: 1px solid var(--vf-line);
  border-radius: 999px;
  background: var(--vf-card);
  backdrop-filter: blur(8px);
  font-size: 14px;
  font-weight: 600;
  color: var(--vf-ink);
}
.vf-pill svg {
  fill: var(--vf-lime);
  flex: none;
}
.vf-h1 {
  margin-top: 26px;
  max-width: 14ch;
  font-size: clamp(46px, 12.4vw, 112px);
  line-height: 0.98;
  text-wrap: balance;
}
.vf-sub {
  max-width: 54ch;
  margin: 24px 0 0;
  font-size: clamp(16px, 2.3vw, 20px);
  line-height: 1.55;
  color: #d6dff0;
}

/* -- Gros bouton du hero -- */
.vf-cta-wrap {
  display: flex;
  justify-content: center;
  width: 100%;
  margin-top: 34px;
  position: relative;
  z-index: 5;
}
.vf-cta {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  min-width: min(100%, 340px);
  padding: 20px 40px;
  border: 0;
  border-radius: 999px;
  background: var(--vf-lime);
  color: #07152d;
  font: inherit;
  font-size: 18px;
  font-weight: 700;
  cursor: pointer;
  box-shadow: 0 16px 40px -12px rgba(130, 144, 168, 0.55);
  transition:
    transform 0.3s var(--ease-premium),
    box-shadow 0.3s var(--ease-premium);
}
.vf-cta:hover {
  transform: translateY(-3px) scale(1.02);
  box-shadow: 0 22px 48px -12px rgba(130, 144, 168, 0.7);
}
.vf-cta:active {
  transform: translateY(-1px) scale(1.005);
  transition-duration: 0.1s;
}
.vf-cta:focus-visible {
  outline: 3px solid #fff;
  outline-offset: 3px;
}
.vf-cta-arrow {
  transition: transform 0.15s;
}
.vf-cta:hover .vf-cta-arrow {
  transform: translateX(4px);
}
/* Bouton qui "respire" : il grossit puis redescend, en boucle. Pause au survol
   et pendant le rebond de la balle ; rien si les animations sont réduites. */
.vf-cta-wrap {
  animation: vfCtaPulse 1.8s ease-in-out infinite;
}
.vf-cta-wrap:has(.vf-cta:hover),
.vf-cta-wrap:has(.vf-cta.launching) {
  animation: none;
}
@keyframes vfCtaPulse {
  0%, 100% { transform: scale(1); }
  50% { transform: scale(1.07); }
}
@media (prefers-reduced-motion: reduce) {
  .vf-cta-wrap {
    animation: none;
  }
}
/* Balle de tennis : cachée au repos, elle jaillit du bouton au clic */
.vf-ball {
  position: absolute;
  left: 50%;
  top: 50%;
  width: 32px;
  height: 32px;
  margin: -16px 0 0 -16px;
  opacity: 0;
  pointer-events: none;
  z-index: 3;
  filter: drop-shadow(0 6px 8px rgba(0, 0, 0, 0.35));
}
.vf-cta.launching {
  pointer-events: none;
}
.vf-cta.launching .vf-ball {
  animation: vfBall 1.3s linear both;
}
/* Juste la balle : elle tombe sur le bouton et rebondit de moins en moins haut
   (le bord haut du bouton est à environ -46 px du centre de la balle), avec un
   petit écrasement à chaque impact, puis elle s'efface. */
@keyframes vfBall {
  0% {
    opacity: 0;
    transform: translate(0, -150px) scale(1) rotate(0deg);
    animation-timing-function: ease-in;
  }
  5% {
    opacity: 1;
    transform: translate(0, -150px) scale(1) rotate(0deg);
    animation-timing-function: ease-in;
  }
  24% {
    opacity: 1;
    transform: translate(0, -42px) scale(1.18, 0.82) rotate(-120deg);
    animation-timing-function: ease-out;
  }
  26% {
    opacity: 1;
    transform: translate(0, -52px) scale(1, 1) rotate(-130deg);
    animation-timing-function: ease-out;
  }
  44% {
    opacity: 1;
    transform: translate(0, -132px) scale(1) rotate(-260deg);
    animation-timing-function: ease-in;
  }
  60% {
    opacity: 1;
    transform: translate(0, -42px) scale(1.14, 0.86) rotate(-380deg);
    animation-timing-function: ease-out;
  }
  62% {
    opacity: 1;
    transform: translate(0, -51px) scale(1) rotate(-390deg);
    animation-timing-function: ease-out;
  }
  73% {
    opacity: 1;
    transform: translate(0, -90px) scale(1) rotate(-470deg);
    animation-timing-function: ease-in;
  }
  83% {
    opacity: 1;
    transform: translate(0, -42px) scale(1.1, 0.9) rotate(-540deg);
    animation-timing-function: ease-out;
  }
  85% {
    opacity: 1;
    transform: translate(0, -49px) scale(1) rotate(-545deg);
    animation-timing-function: ease-out;
  }
  92% {
    opacity: 1;
    transform: translate(0, -64px) scale(1) rotate(-580deg);
    animation-timing-function: ease-in;
  }
  97% {
    opacity: 1;
    transform: translate(0, -42px) scale(1.06, 0.94) rotate(-600deg);
  }
  100% {
    opacity: 0;
    transform: translate(0, -42px) scale(1) rotate(-610deg);
  }
}
@media (prefers-reduced-motion: reduce) {
  .vf-cta,
  .vf-cta-arrow {
    transition: none;
  }
}

/* -- Recherche -- */
.vf-search {
  position: relative;
  width: 100%;
  max-width: 640px;
  margin-top: 34px;
  text-align: left;
  z-index: 5;
}
.vf-search-box {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 0 8px 0 20px;
  height: 62px;
  border: 2px solid transparent;
  border-radius: 999px;
  background:
    linear-gradient(var(--vf-bg), var(--vf-bg)) padding-box,
    linear-gradient(100deg, #2fa8ff, var(--vf-teal) 55%, var(--vf-lime)) border-box;
  color: var(--vf-mute);
  transition: box-shadow 0.25s ease;
}
.vf-search-box:focus-within {
  box-shadow: 0 0 0 4px rgba(130, 144, 168, 0.16);
}
.vf-search-box svg {
  flex: none;
}
.vf-search-box input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--vf-ink);
  font: inherit;
  font-size: 16px;
}
.vf-search-box input::placeholder {
  color: #7f9893;
  opacity: 1;
}
.vf-search-box input::-webkit-search-cancel-button {
  display: none;
}
.vf-search-go {
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  height: 46px;
  padding: 0 24px;
  border: 0;
  border-radius: 999px;
  background: var(--vf-lime);
  color: #07152d;
  font: inherit;
  font-size: 16px;
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
  box-shadow: 0 10px 26px -10px rgba(130, 144, 168, 0.6);
  transition:
    transform 0.2s var(--ease-premium),
    box-shadow 0.2s ease;
}
.vf-search-go:hover {
  transform: scale(1.06);
}
.vf-results {
  position: absolute;
  top: calc(100% + 10px);
  left: 0;
  right: 0;
  display: flex;
  flex-direction: column;
  padding: 10px;
  border: 1px solid var(--vf-line);
  border-radius: 18px;
  background: #0a1a36;
  box-shadow: 0 28px 60px -20px rgba(0, 0, 0, 0.7);
  max-height: 380px;
  overflow-y: auto;
}
.vf-results-head {
  margin: 4px 10px 6px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--vf-mute);
}
.vf-results-empty {
  margin: 6px 10px 10px;
  font-size: 14px;
  color: var(--vf-mute);
}
.vf-result {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 11px 12px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  color: var(--vf-ink);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.vf-result:hover {
  background: var(--vf-card-hi);
}
.vf-result-names {
  font-size: 15px;
  font-weight: 650;
}
.vf-result-names i,
.app-names i {
  font-style: normal;
  font-weight: 500;
  color: var(--vf-mute);
}
.vf-result-meta {
  font-size: 12.5px;
  color: var(--vf-mute);
}
.vf-results-all {
  margin: 6px 10px 4px;
  font-size: 13.5px;
  font-weight: 650;
  color: var(--vf-lime);
}

/* -- Bande de confiance (chiffres réels) -- */
.vf-trust {
  display: flex;
  width: 100%;
  max-width: 560px;
  margin: 34px 0 0;
  padding: 0;
  list-style: none;
  border-top: 1px solid var(--vf-line);
}
.vf-trust li {
  display: flex;
  flex: 1 1 0;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
  padding: 18px 12px 0;
  border-left: 1px solid var(--vf-line);
}
.vf-trust li:first-child {
  padding-left: 0;
  border-left: 0;
}
.vf-trust b {
  font-family: var(--vf-display);
  font-size: clamp(26px, 7.4vw, 40px);
  font-weight: 400;
  line-height: 1;
  letter-spacing: 0.01em;
  color: var(--vf-lime);
  font-variant-numeric: tabular-nums;
}
.vf-trust span {
  font-size: 12.5px;
  line-height: 1.35;
  color: var(--vf-mute);
}
.vf-assure {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 10px 20px;
  max-width: 600px;
  margin: 22px 0 0;
  padding: 0;
  list-style: none;
  font-size: 13.5px;
  line-height: 1.4;
  color: #d6dff0;
}
.vf-assure li {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  text-align: left;
}
.vf-assure svg {
  flex: none;
  width: 16px;
  height: 16px;
  fill: none;
  stroke: var(--vf-lime);
  stroke-width: 2.6;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.vf-assure a {
  color: inherit;
  text-decoration: underline;
  text-decoration-color: rgba(130, 144, 168, 0.5);
  text-underline-offset: 3px;
}
.vf-assure a:hover {
  color: var(--vf-lime);
}
@media (max-width: 430px) {
  .vf-trust li {
    padding-left: 10px;
    padding-right: 6px;
  }
  .vf-trust span {
    font-size: 11.5px;
  }
  .vf-assure {
    flex-direction: column;
    align-items: flex-start;
    margin-left: auto;
    margin-right: auto;
    gap: 8px;
  }
}

/* -- Bandeau des circuits -- */
.vf-covered {
  position: relative;
  margin-top: 56px;
  padding-bottom: 44px;
}
.vf-covered-title {
  margin: 0 0 22px;
  padding: 0 var(--page-gutter);
  font-family: var(--vf-display);
  font-size: clamp(30px, 6.4vw, 54px);
  line-height: 1.02;
  text-transform: uppercase;
  text-wrap: balance;
}
.vf-covered-title em {
  font-style: normal;
  color: var(--vf-lime);
}
.vf-ribbon {
  overflow: hidden;
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 64px, #000 calc(100% - 64px), transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0, #000 64px, #000 calc(100% - 64px), transparent 100%);
}
.vf-ribbon-track {
  display: flex;
  width: max-content;
  gap: 22px;
  padding: 10px 0;
  animation: vfRibbon 38s linear infinite;
}
.vf-ribbon:hover .vf-ribbon-track {
  animation-play-state: paused;
}
@keyframes vfRibbon {
  from {
    transform: translateX(0);
  }
  to {
    transform: translateX(-50%);
  }
}
.vf-chip {
  flex: none;
  display: inline-flex;
  padding: 10px;
}
/* Bandeau qui défile : le logo seul, sans pastille ni anneau/contour. */
.vf-ribbon .tour-mono {
  box-shadow: none;
}

/* Rond "écusson" des logos (couleurs prélevées sur les vrais fichiers fournis
   par le client). L'anneau extérieur est sombre pour se fondre dans le thème. */
.tour-mono {
  --ring: rgba(255, 255, 255, 0.28);
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 58px;
  height: 58px;
  border-radius: 50%;
  overflow: hidden;
  flex: none;
  box-shadow:
    0 0 0 3px rgba(255, 255, 255, 0.92),
    0 0 0 4.5px var(--ring),
    inset 0 1px 1px rgba(255, 255, 255, 0.4),
    inset 0 -2px 3px rgba(0, 0, 0, 0.3),
    0 6px 14px rgba(0, 0, 0, 0.4);
}
.tour-mono.atp {
  background: #1919cf;
}
.tour-mono.wta {
  background: linear-gradient(135deg, #5d6f8f, #5d6f8f);
}
.tour-mono.ao {
  background: #408fd2;
}
.tour-mono.rg {
  background: #af663d;
}
.tour-mono.wm {
  background: #4b2e84;
}
.tour-mono.us {
  background: #0c2685;
}
.tour-mono.m1000 {
  background: linear-gradient(135deg, #0c2148, #07152d);
}
.tour-mono-img {
  width: 66%;
  height: 66%;
  object-fit: contain;
  display: block;
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.25));
}
.tour-mono-img.is-full {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
}

/* ===================== Sections génériques ===================== */
.vf-section {
  position: relative;
  padding: clamp(52px, 8vw, 92px) 0;
}

/* ===================== 2. DUEL ===================== */
.vf-duel {
  text-align: center;
}
.vf-duel .vf-wrap {
  display: flex;
  flex-direction: column;
  align-items: center;
}
.vf-versus {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: center;
  gap: 0.18em 0.32em;
  font-size: clamp(40px, 10.4vw, 96px);
  line-height: 1;
  color: #8290a8;
}
.vf-versus i {
  font-style: normal;
  font-size: 0.5em;
  color: var(--vf-mute);
}
.vf-proba {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: clamp(14px, 3vw, 28px);
  width: 100%;
  max-width: 640px;
  margin-top: 44px;
}
.vf-proba-cell {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 26px 14px 22px;
  border: 1px solid var(--vf-line);
  border-radius: 24px;
  background: var(--vf-card);
}
.vf-proba-cell.is-fav {
  border-color: rgba(130, 144, 168, 0.45);
  background: linear-gradient(180deg, rgba(130, 144, 168, 0.12), rgba(130, 144, 168, 0.03));
}
.vf-proba-cell b {
  font-size: clamp(54px, 13vw, 104px);
  line-height: 1;
  font-variant-numeric: tabular-nums;
}
.vf-proba-cell b small {
  font-size: 0.5em;
  margin-left: 2px;
  color: var(--vf-mute);
}
.vf-proba-cell.is-fav b {
  color: var(--vf-lime);
}
.vf-proba-cell span {
  font-size: 14px;
  color: var(--vf-mute);
}
.vf-proba-bar {
  width: 100%;
  height: 6px;
  margin-top: 6px;
  overflow: hidden;
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.09);
}
.vf-proba-bar i {
  display: block;
  height: 100%;
  border-radius: 6px;
  background: linear-gradient(90deg, var(--vf-teal), var(--vf-lime));
}

/* ===================== 3. ANALYSE PRÊTE (téléphone) ===================== */
.vf-phone-sec {
  background: none;
}
.vf-phone-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 56px;
  align-items: center;
}
.vf-phone-grid.vf-phone-grid--solo {
  grid-template-columns: minmax(0, 1fr);
  gap: 40px;
}
.vf-phone-grid--solo .vf-phone-stage {
  width: 100%;
  max-width: 480px;
  margin: 0 auto;
}
.vf-phone-copy {
  text-align: center;
}
.vf-phone-copy .vf-lead {
  margin-left: auto;
  margin-right: auto;
}
.vf-phone-stage {
  position: relative;
  display: flex;
  justify-content: center;
  padding: 24px 0;
}
.vf-phone {
  position: relative;
  width: min(300px, 78vw);
  aspect-ratio: 9 / 17;
  padding: 10px;
  border-radius: 46px;
  background: linear-gradient(160deg, #1d3466, #07152d);
  box-shadow:
    0 0 0 1.5px rgba(255, 255, 255, 0.14),
    0 40px 80px -24px rgba(0, 0, 0, 0.8),
    0 0 90px -20px rgba(46, 78, 160, 0.55);
}
.vf-phone-grid--solo .vf-phone-copy {
  text-align: center;
}
.vf-phone-grid--solo .vf-phone-copy .vf-lead {
  margin-left: auto;
  margin-right: auto;
}
/* Écran = la vidéo au format téléphone. Le bandeau blanc du haut (là où se
   trouve l'encoche) se fond avec l'en-tête blanc du site dans la vidéo. */
.vf-phone-screen--video {
  position: relative;
  padding: 36px 0 0;
  background: #070b1f;
}
.vf-phone-video {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.vf-phone-notch {
  position: absolute;
  top: 18px;
  left: 50%;
  width: 78px;
  height: 22px;
  transform: translateX(-50%);
  border-radius: 20px;
  background: #020708;
  z-index: 2;
}
.vf-phone-screen {
  height: 100%;
  overflow: hidden;
  padding: 46px 14px 14px;
  border-radius: 37px;
  background: linear-gradient(180deg, #0a1a36, #030f23);
  color: var(--vf-ink);
}
.app-top {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 13px;
  font-weight: 700;
}
.app-logo {
  width: 18px;
  height: 18px;
  object-fit: contain;
}
.app-title {
  margin: 14px 0 0;
  text-align: center;
  font-size: 17px;
  font-weight: 800;
}
.app-sub {
  margin: 4px 0 0;
  text-align: center;
  font-size: 10.5px;
  color: var(--vf-mute);
}
.app-duel {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  margin-top: 14px;
  padding: 12px 10px;
  border: 1px solid rgba(255, 255, 255, 0.12);
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.04);
}
.app-duel--empty {
  justify-content: center;
  font-size: 11px;
  color: var(--vf-mute);
}
.app-player {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  flex: 1;
  min-width: 0;
}
.app-player b {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 11px;
}
.app-av {
  position: relative;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  overflow: hidden;
  border-radius: 50%;
  font-size: 13px;
  font-weight: 800;
  color: #fff;
  box-shadow: 0 0 0 2px rgba(130, 144, 168, 0.55);
}
.app-av img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.app-vs {
  font-family: var(--vf-display);
  font-size: 15px;
  color: var(--vf-mute);
}
.app-cta {
  margin-top: 12px;
  padding: 10px;
  border-radius: 12px;
  background: linear-gradient(90deg, var(--vf-teal), #5d6f8f);
  text-align: center;
  font-size: 11.5px;
  font-weight: 700;
}
.app-list-title {
  margin: 16px 0 6px;
  font-size: 11px;
  font-weight: 700;
}
.app-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.app-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 8px 9px;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.05);
  font-size: 10px;
}
.app-when {
  flex: none;
  color: var(--vf-mute);
  font-variant-numeric: tabular-nums;
}
.app-names {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.app-names b {
  font-weight: 700;
}
.app-skeleton {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.app-skeleton span {
  height: 30px;
  border-radius: 10px;
  background: linear-gradient(90deg, rgba(255, 255, 255, 0.04), rgba(255, 255, 255, 0.1), rgba(255, 255, 255, 0.04));
  background-size: 200% 100%;
  animation: vfShimmer 1.4s linear infinite;
}
@keyframes vfShimmer {
  to {
    background-position: -200% 0;
  }
}

/* Logos qui flottent autour de la maquette */
.vf-float {
  position: absolute;
  z-index: 3;
  animation: vfFloat 4s ease-in-out infinite;
}
.vf-float .tour-mono {
  width: 64px;
  height: 64px;
}
.vf-float-1 {
  top: 2%;
  left: 2%;
}
.vf-float-2 {
  top: 12%;
  right: 0;
  animation-delay: -1.2s;
}
.vf-float-3 {
  bottom: 20%;
  left: 0;
  animation-delay: -2.1s;
}
.vf-float-4 {
  bottom: 6%;
  right: 3%;
  animation-delay: -0.6s;
}
@keyframes vfFloat {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-10px);
  }
}
.vf-toast {
  position: absolute;
  left: 50%;
  bottom: 0;
  z-index: 4;
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 12px 18px;
  transform: translateX(-50%);
  border: 1px solid var(--vf-line);
  border-radius: 16px;
  background: rgba(10, 26, 54, 0.92);
  backdrop-filter: blur(10px);
  box-shadow: 0 18px 40px -14px rgba(0, 0, 0, 0.7);
  font-size: 13px;
  color: var(--vf-mute);
  white-space: nowrap;
}
.vf-toast b {
  display: block;
  font-size: 13.5px;
  color: var(--vf-ink);
}

/* ===================== Actualité tennis : "À la une" + bande à faire défiler ===================== */
.vf-news {
  background: none;
}
.vf-news-hero,
.vf-news-slide {
  position: relative;
  display: block;
  overflow: hidden;
  isolation: isolate;
  border-radius: 28px;
  border: 1px solid rgba(255, 255, 255, 0.1);
  background: #0a1a36;
  color: #fff;
  text-decoration: none;
  box-shadow: 0 30px 60px -30px rgba(0, 0, 0, 0.8);
}
.vf-news-hero {
  margin-top: 40px;
  aspect-ratio: 4 / 5;
  max-height: 560px;
  width: 100%;
}
.vf-news-img {
  position: absolute;
  inset: 0;
  z-index: -2;
  width: 100%;
  height: 100%;
  object-fit: cover;
  transform: scale(1.02);
  transition: transform 0.8s var(--ease-premium);
}
.vf-news-hero:hover .vf-news-img,
.vf-news-slide:hover .vf-news-img {
  transform: scale(1.07);
}
.vf-news-shade {
  position: absolute;
  inset: 0;
  z-index: -1;
  background:
    linear-gradient(180deg, rgba(7, 11, 31, 0) 30%, rgba(7, 11, 31, 0.75) 62%, rgba(7, 11, 31, 0.97) 100%),
    linear-gradient(0deg, rgba(46, 78, 160, 0.18), transparent 50%);
}
.vf-news-badge {
  position: absolute;
  top: 18px;
  left: 18px;
  padding: 8px 14px;
  border-radius: 999px;
  background: var(--vf-lime);
  color: #07152d;
  font-size: 12px;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}
.vf-news-over {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 22px;
}
.vf-news-meta {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 13px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.78);
}
.vf-news-meta i {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex: none;
}
.vf-news-hero-title {
  font-family: var(--vf-display);
  font-size: clamp(28px, 7.6vw, 44px);
  line-height: 1.04;
  text-transform: uppercase;
  text-wrap: balance;
}
.vf-news-read {
  font-size: 14px;
  font-weight: 700;
  color: var(--vf-lime);
}
.vf-news-rail {
  margin-top: 34px;
}
.vf-news-hint {
  margin: 0 0 12px;
  padding: 0 var(--page-gutter);
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--vf-mute);
}
.vf-news-hint span {
  color: var(--vf-lime);
}
.vf-news-scroller {
  display: flex;
  gap: 14px;
  overflow-x: auto;
  overscroll-behavior-x: contain;
  scroll-snap-type: x mandatory;
  scroll-padding-left: var(--page-gutter);
  padding: 4px var(--page-gutter) 18px;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}
.vf-news-scroller::-webkit-scrollbar {
  display: none;
}
.vf-news-scroller:focus-visible {
  outline: 2px solid var(--vf-lime);
  outline-offset: 4px;
}
.vf-news-slide {
  flex: none;
  width: min(78vw, 300px);
  aspect-ratio: 3 / 4;
  scroll-snap-align: start;
}
.vf-news-slide-title {
  font-size: 17px;
  font-weight: 800;
  line-height: 1.25;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.vf-news-more {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  margin-top: 26px;
  font-weight: 700;
  color: var(--vf-lime);
  text-decoration: none;
}
.vf-news-more:hover {
  text-decoration: underline;
}
@media (min-width: 900px) {
  .vf-news-hero {
    aspect-ratio: 16 / 8;
  }
  .vf-news-scroller {
    padding-left: max(var(--page-gutter), calc((100vw - 1120px) / 2 + var(--page-gutter)));
  }
}
@media (prefers-reduced-motion: reduce) {
  .vf-news-img {
    transition: none;
  }
}

/* Sous-titre du hero : blanc pur, en gras, léger ombrage pour rester lisible sur la photo */
.vf-hero .vf-sub {
  font-weight: 700;
  color: #fff;
  text-shadow: 0 1px 14px rgba(0, 0, 0, 0.6);
}
/* -- Hero mobile en "affiche" : photo grande sous le bouton, lueur verte, faisceau
      lumineux et confettis (même esprit que les offres des sites de paris) -- */
.vf-hero-beam,
.vf-hero-confetti {
  display: none;
}
@media (max-width: 899px) {
  .vf-hero::before {
    content: '';
    position: absolute;
    z-index: -3;
    left: 50%;
    top: 300px;
    width: 540px;
    height: 540px;
    margin-left: -270px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(46, 78, 160, 0.3) 0%, rgba(46, 78, 160, 0.12) 45%, transparent 70%);
    pointer-events: none;
  }
  .vf-hero-beam {
    display: block;
    position: absolute;
    z-index: -3;
    left: -30%;
    right: -30%;
    top: 513px;
    height: 150px;
    transform: rotate(-16deg);
    background: linear-gradient(90deg, transparent 5%, rgba(130, 144, 168, 0.55) 45%, rgba(255, 255, 255, 0.4) 55%, transparent 95%);
    filter: blur(22px);
    pointer-events: none;
  }
  .vf-hero-photo {
    top: 390px;
    left: 50%;
    width: min(100%, 470px);
    height: calc(min(100vw, 470px) * 1.1);
    margin-left: 0;
    transform: translateX(-50%);
    opacity: 1;
    filter: brightness(1.04) contrast(1.1) saturate(1.08);
    mix-blend-mode: normal;
    background-size: 100% auto;
    background-position: 50% calc(min(100vw, 470px) * -0.178);
    -webkit-mask-image:
      linear-gradient(90deg, transparent 0, #000 12%, #000 88%, transparent 100%),
      linear-gradient(180deg, transparent 0%, rgba(0, 0, 0, 0.35) 18%, rgba(0, 0, 0, 0.55) 36%, #000 46%, #000 62%, transparent 98%);
    mask-image:
      linear-gradient(90deg, transparent 0, #000 12%, #000 88%, transparent 100%),
      linear-gradient(180deg, transparent 0%, rgba(0, 0, 0, 0.35) 18%, rgba(0, 0, 0, 0.55) 36%, #000 46%, #000 62%, transparent 98%);
  }
  .vf-hero-shade {
    background: none;
  }
  .vf-hero .vf-hero-inner {
    padding-bottom: 80px;
  }
  .vf-hero-confetti {
    display: block;
    position: absolute;
    z-index: -1;
    left: var(--x);
    top: var(--y);
    width: 8px;
    height: 15px;
    border-radius: 2px;
    background: var(--c);
    opacity: 0.85;
    transform: rotate(var(--r));
    animation: vfConfetti 5.5s ease-in-out var(--d) infinite;
    pointer-events: none;
  }
}

@keyframes vfConfetti {
  0%, 100% { transform: translateY(0) rotate(var(--r)); }
  50% { transform: translateY(14px) rotate(calc(var(--r) + 40deg)); }
}
@media (prefers-reduced-motion: reduce) {
  .vf-hero-confetti {
    animation: none;
  }
}
/* Ligne de stats façon Visifoot : une phrase centrée, chiffres mis en avant en vert clair */
.vf-statline {
  max-width: 21em;
  margin: 56px auto 0;
  font-size: 19px;
  font-weight: 500;
  line-height: 1.35;
  color: #b4c7c2;
  text-wrap: balance;
  text-shadow: 0 1px 12px rgba(0, 0, 0, 0.85), 0 0 2px rgba(0, 0, 0, 0.6);
}
.vf-statline b {
  font-weight: 500;
  color: #8290a8;
  font-variant-numeric: tabular-nums;
}
@media (min-width: 900px) {
  .vf-hero .vf-statline {
    margin-left: 0;
  }
}
/* Téléphone de démo juste sous le hero : peu d'espace au-dessus, comme Visifoot */
.vf-phone-sec--hero {
  padding-top: 24px;
}
.vf-covered-sec .vf-covered-title {
  text-align: center;
}
/* Texte du bouton du hero en majuscules ("ANALYSE PRÊTE") */
.vf-cta-label {
  text-transform: uppercase;
  letter-spacing: 0.05em;
  font-weight: 800;
}
/* ===================== HERO "affiche" (17/11/2026) ===================== */

.tv-hero {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  display: flex;
  align-items: flex-end;
  min-height: min(100svh, 860px);
  padding: 96px 0 28px;
  background: #070b1f;
}
.tv-hero-photo {
  position: absolute;
  z-index: -2;
  top: 0;
  left: 50%;
  width: min(100%, 620px);
  height: 100%;
  object-fit: cover;
  object-position: 50% 30%;
  transform: translateX(-50%);
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 12%, #000 88%, transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0, #000 12%, #000 88%, transparent 100%);
}
.tv-hero-fade {
  position: absolute;
  inset: 0;
  z-index: -1;
  pointer-events: none;
  background:
    linear-gradient(180deg, rgba(7, 11, 31, 0.55) 0%, rgba(7, 11, 31, 0) 16%),
    linear-gradient(0deg, #070b1f 0%, rgba(7, 11, 31, 0.92) 18%, rgba(7, 11, 31, 0) 48%);
}
.tv-hero-content {
  width: 100%;
  max-width: 1120px;
  margin: 0 auto;
  padding: 0 var(--page-gutter);
}
.tv-hero-title {
  max-width: 11.5em;
  margin: 0 0 28px;
  font-family: 'Inter', system-ui, sans-serif;
  font-size: clamp(30px, 8.4vw, 64px);
  font-weight: 800;
  line-height: 1.08;
  letter-spacing: -0.01em;
  text-transform: uppercase;
  color: #fff;
  text-wrap: balance;
  text-shadow: 0 2px 24px rgba(0, 0, 0, 0.45);
}
.tv-hero-actions {
  display: flex;
  align-items: center;
  gap: 14px;
}
.tv-hero-round {
  flex: none;
  display: grid;
  place-items: center;
  width: 72px;
  height: 72px;
  border-radius: 50%;
  border: 1px solid rgba(255, 255, 255, 0.28);
  background: radial-gradient(circle at 35% 30%, rgba(255, 255, 255, 0.22), rgba(255, 255, 255, 0.06) 70%);
  backdrop-filter: blur(10px);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.3), 0 14px 30px -12px rgba(0, 0, 0, 0.6);
  cursor: pointer;
  transition: transform 0.2s ease;
}
.tv-hero-round:hover {
  transform: scale(1.05);
}
.tv-hero-round svg {
  width: 34px;
  height: 34px;
}
.vf-cta.tv-hero-cta {
  flex: 1;
  min-width: 0;
  height: 72px;
  justify-content: space-between;
  padding: 0 28px 0 32px;
  background: #fff;
  color: #0b1330;
  font-size: 17px;
  font-weight: 700;
  box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.7);
}
.vf-cta.tv-hero-cta:hover {
  box-shadow: 0 22px 48px -14px rgba(255, 255, 255, 0.25);
}
.tv-hero-arrow {
  width: 22px;
  height: 22px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.2;
  stroke-linecap: round;
  stroke-linejoin: round;
  transition: transform 0.2s ease;
}
.tv-hero-cta:hover .tv-hero-arrow {
  transform: translate(2px, -2px);
}
.tv-hero-round:focus-visible,
.tv-hero-cta:focus-visible {
  outline: 3px solid var(--vf-lime);
  outline-offset: 3px;
}
@media (min-width: 900px) {
  .tv-hero {
    min-height: 760px;
    padding-bottom: 64px;
  }
  .tv-hero-photo {
    left: auto;
    right: 0;
    width: 56%;
    transform: none;
    -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 22%);
    mask-image: linear-gradient(90deg, transparent 0, #000 22%);
  }
  .tv-hero-actions {
    max-width: 520px;
  }
}

/* Retours à la ligne du titre : seulement sur mobile (sur bureau le titre se coupe tout seul) */
.vf-br {
  display: none;
}
/* -- Hero mobile : mêmes respirations que Visifoot (grands espaces verticaux,
      sous-titre plus grand, plus blanc et plus étroit) -- */
@media (max-width: 899px) {
  .vf-hero {
    padding-top: 52px;
  }
  .vf-hero .vf-pill {
    padding: 8px 18px;
    font-size: 15px;
  }
  .vf-hero .vf-h1 {
    max-width: none;
    margin-top: 44px;
    font-size: min(12.4vw, 64px);
    white-space: nowrap;
  }
  .vf-hero .vf-br {
    display: inline;
  }
  .vf-hero .vf-sub {
    max-width: 19em;
    margin-top: 40px;
    font-size: 16.5px;
    line-height: 1.4;
  }
  .vf-hero .vf-cta-wrap {
    margin-top: 140px;
  }
  .vf-hero .vf-statline {
    margin-top: 110px;
  }
}

/* ===================== 4. AVIS ===================== */
.vf-reviews {
  background: none;
}
.vf-avatars {
  display: flex;
  justify-content: center;
  margin-bottom: 28px;
}
.vf-avatars span {
  overflow: hidden;
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  margin-left: -10px;
  border: 3px solid var(--vf-bg);
  border-radius: 50%;
  background: linear-gradient(135deg, var(--vf-teal), var(--vf-lime));
  font-size: 16px;
  font-weight: 800;
  color: #07152d;
}
.vf-avatars span:first-child {
  margin-left: 0;
}
.vf-review-average {
  margin: 20px 0 0;
  font-size: 15px;
  color: var(--vf-mute);
}
.star-icon {
  width: 17px;
  height: 17px;
  fill: rgba(255, 255, 255, 0.18);
  vertical-align: -3px;
}
.star-icon.filled {
  fill: var(--vf-lime);
}
.vf-review-ribbon {
  position: relative;
  width: 100vw;
  left: 50%;
  margin: 44px 0 0 -50vw;
  overflow: hidden;
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 56px, #000 calc(100% - 56px), transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0, #000 56px, #000 calc(100% - 56px), transparent 100%);
}
.vf-review-track {
  display: flex;
  width: max-content;
  gap: 16px;
  padding: 6px 0;
  animation: vfRibbon 60s linear infinite;
}
.vf-review-ribbon:hover .vf-review-track {
  animation-play-state: paused;
}
/* Peu d'avis : pas de boucle (elle ferait apparaître des doublons), simple rangée centrée */
.vf-review-track.is-static {
  width: auto;
  justify-content: center;
  flex-wrap: wrap;
  padding: 6px var(--page-gutter);
  animation: none;
}
.vf-review-card {
  display: flex;
  flex-direction: column;
  gap: 14px;
  flex: none;
  width: min(320px, 82vw);
  padding: 22px;
  border: 1px solid var(--vf-line);
  border-radius: 22px;
  background: var(--vf-card);
}
.vf-review-card p {
  flex: 1;
  margin: 0;
  font-size: 15px;
  line-height: 1.55;
  color: #d6dff0;
}
.vf-review-card footer {
  display: flex;
  align-items: center;
  gap: 11px;
}
.vf-review-card footer span:last-child {
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.vf-review-av img,
.vf-avatars span img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.vf-review-card strong {
  font-size: 14px;
}
.vf-review-card small {
  font-size: 12px;
  color: var(--vf-mute);
}
.vf-review-av {
  display: grid;
  place-items: center;
  flex: none;
  overflow: hidden;
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--vf-teal), var(--vf-lime));
  font-size: 14px;
  font-weight: 800;
  color: #07152d;
}

.vf-review-form-wrap {
  width: 100%;
  max-width: 640px;
  margin: 56px auto 0;
  padding: clamp(20px, 4vw, 32px);
  border: 1px solid var(--vf-line);
  border-radius: 26px;
  background: var(--vf-card);
}
.vf-review-form-wrap h3 {
  margin: 0 0 18px;
  font-size: 20px;
}
.vf-review-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.vf-form-row {
  display: grid;
  grid-template-columns: 1fr;
  gap: 16px;
}
.vf-field {
  display: flex;
  flex-direction: column;
  gap: 8px;
  font-size: 13.5px;
  font-weight: 600;
  color: var(--vf-mute);
}
.vf-field input,
.vf-field textarea {
  width: 100%;
  padding: 13px 15px;
  border: 1px solid var(--vf-line);
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.04);
  color: var(--vf-ink);
  font: inherit;
  font-size: 15px;
  font-weight: 400;
  resize: vertical;
}
.vf-field input::placeholder,
.vf-field textarea::placeholder {
  color: #6f8782;
}
.vf-field input:focus-visible,
.vf-field textarea:focus-visible {
  outline: 2px solid var(--vf-lime);
  outline-offset: 1px;
}
.vf-star-picker {
  display: flex;
  gap: 2px;
}
.vf-star-btn {
  padding: 4px;
  border: 0;
  background: none;
  cursor: pointer;
}
.vf-star-btn .star-icon {
  width: 26px;
  height: 26px;
}
.vf-star-btn.filled .star-icon {
  fill: var(--vf-lime);
}
.vf-honeypot {
  position: absolute;
  left: -9999px;
  width: 1px;
  height: 1px;
  overflow: hidden;
}
.vf-btn--form {
  align-self: flex-start;
  margin-top: 4px;
}
.vf-form-msg {
  margin: 0;
  font-size: 14px;
  line-height: 1.5;
}
.vf-form-msg.success {
  color: var(--vf-lime);
}
.vf-form-msg.error {
  color: #ff8a80;
}

/* ===================== 5. ANALYSES IA (vidéo) ===================== */
.vf-ai {
  background: none;
}
.vf-ai-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 48px;
  align-items: center;
}
.vf-ai-copy {
  text-align: center;
}
.vf-ai-copy .vf-lead {
  margin-left: auto;
  margin-right: auto;
}
.vf-demo {
  width: 100%;
  max-width: 440px;
  margin: 0 auto;
  aspect-ratio: 4 / 5;
  overflow: hidden;
  border-radius: 28px;
  background: #0a1a36;
  box-shadow:
    0 0 0 1.5px rgba(255, 255, 255, 0.14),
    0 40px 80px -28px rgba(0, 0, 0, 0.85),
    0 0 100px -24px rgba(130, 144, 168, 0.35);
}
.vf-demo-media {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

/* ===================== 6. CHIFFRES CLÉS ===================== */
/* Gros chiffres blancs centrés sur photo de court assombrie (même principe que
   le bloc "analyse" de Visifoot), avec les vrais chiffres de Tennly. */
.vf-numbers {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  padding-top: clamp(64px, 11vw, 110px);
  padding-bottom: clamp(64px, 11vw, 110px);
  text-align: center;
}
.vf-numbers-bg {
  position: absolute;
  inset: 0;
  z-index: -2;
  background: url('https://images.pexels.com/photos/171568/pexels-photo-171568.jpeg?auto=compress&cs=tinysrgb&w=1920') 50% 60% / cover no-repeat;
  filter: saturate(0.8) brightness(0.62);
  -webkit-mask-image: linear-gradient(180deg, transparent 0%, #000 24%, #000 76%, transparent 100%);
  mask-image: linear-gradient(180deg, transparent 0%, #000 24%, #000 76%, transparent 100%);
}
.vf-numbers-bg::before {
  /* voile : se fond dans la page en haut et en bas, assombrit au centre */
  content: '';
  position: absolute;
  inset: 0;
  background:
    linear-gradient(180deg, rgba(7, 11, 31, 0.5) 0%, rgba(7, 11, 31, 0.5) 100%);
}
.vf-numbers-bg::after {
  /* trame de points discrète */
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(rgba(255, 255, 255, 0.1) 1.4px, transparent 1.6px) 0 0 / 30px 30px;
  -webkit-mask-image: linear-gradient(180deg, transparent 0%, #000 25%, #000 75%, transparent 100%);
  mask-image: linear-gradient(180deg, transparent 0%, #000 25%, #000 75%, transparent 100%);
}
.vf-numbers-inner {
  display: flex;
  flex-direction: column;
  align-items: center;
}
.vf-nums-title {
  margin: 0;
  font-family: var(--vf-display);
  font-weight: 400;
  font-size: clamp(44px, 12.5vw, 104px);
  line-height: 0.98;
  letter-spacing: 0.004em;
  text-transform: uppercase;
  text-wrap: balance;
  color: #d6dff0;
}
.vf-nums-sub {
  max-width: 28ch;
  margin: 26px 0 0;
  font-family: 'Inter', 'SF Pro Display', -apple-system, 'Segoe UI', Helvetica, Arial, sans-serif;
  font-size: clamp(19px, 5.2vw, 26px);
  font-weight: 600;
  line-height: 1.35;
  color: #fff;
  text-shadow: 0 2px 14px rgba(0, 0, 0, 0.5);
}
.vf-bignums {
  display: flex;
  flex-direction: column;
  gap: clamp(30px, 8vw, 52px);
  width: 100%;
  margin-top: clamp(38px, 9vw, 64px);
}
.vf-bignum {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
}
.vf-bignum b {
  font-family: 'Inter', 'SF Pro Display', -apple-system, 'Segoe UI', Helvetica, Arial, sans-serif;
  font-size: clamp(66px, 21vw, 132px);
  font-weight: 800;
  line-height: 1;
  letter-spacing: 0.01em;
  color: #fff;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
  text-shadow: 0 6px 30px rgba(0, 0, 0, 0.45);
}
.vf-bignum span {
  max-width: 24ch;
  font-family: 'Inter', 'SF Pro Display', -apple-system, 'Segoe UI', Helvetica, Arial, sans-serif;
  font-size: clamp(17px, 4.6vw, 22px);
  font-weight: 500;
  line-height: 1.35;
  color: #fff;
  text-shadow: 0 2px 12px rgba(0, 0, 0, 0.5);
}
/* Pastille d'action : balle à gauche + capsule verte (comme "ANALYSE PRÊTE") */
.vf-readybar {
  display: inline-flex;
  align-items: center;
  gap: 14px;
  width: min(100%, 420px);
  margin-top: clamp(40px, 9vw, 64px);
  text-decoration: none;
  transition: transform 0.3s var(--ease-premium);
}
.vf-readybar:hover {
  transform: translateY(-3px);
}
.vf-readybar:focus-visible {
  outline: 3px solid #fff;
  outline-offset: 4px;
  border-radius: 999px;
}
.vf-readyball {
  display: grid;
  place-items: center;
  flex: none;
  width: 62px;
  height: 62px;
  border-radius: 50%;
  background: linear-gradient(145deg, #e8ecf2, #aeb8c8);
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.4), inset 0 -4px 8px rgba(0, 0, 0, 0.12);
}
.vf-readyball svg {
  width: 40px;
  height: 40px;
}
.vf-readypill {
  display: flex;
  flex: 1;
  align-items: center;
  justify-content: center;
  height: 66px;
  padding: 0 22px;
  border-radius: 999px;
  background: linear-gradient(90deg, #1d3466 0%, #2e4ea0 100%);
  font-family: var(--vf-display);
  font-size: clamp(24px, 6.4vw, 32px);
  letter-spacing: 0.01em;
  text-transform: uppercase;
  color: #fff;
  box-shadow: 0 12px 30px -10px rgba(46, 78, 160, 0.6);
}

.vf-wins {
  background: none;
  padding-top: clamp(16px, 4vw, 40px);
}
.vf-wins-row {
  display: grid;
  grid-template-columns: 1fr;
  gap: 16px;
  margin-top: 40px;
}
/* Victoires de la semaine : entrée en cascade (une carte après l'autre, qui
   monte en grossissant), puis un reflet lumineux qui traverse chaque carte
   une seule fois. Le survol (soulèvement + reflet) reste géré par MatchCard. */
.vf-win.reveal {
  transform: translateY(44px) scale(0.95);
  transition:
    opacity 0.7s var(--ease-premium),
    transform 0.85s var(--ease-premium),
    filter 0.7s var(--ease-premium);
}
.vf-win.reveal.is-visible {
  transform: none;
}
/* 1re victoire de la semaine : elle rebondit en boucle (comme une balle), avec un
   halo vert à chaque impact, pour attirer l'œil. Démarre après son apparition. */
.vf-win.reveal.is-visible:first-child {
  animation: vfWinBounce 2.6s cubic-bezier(0.33, 0, 0.67, 1) 1.1s infinite;
  transform-origin: 50% 100%;
}
.vf-win.reveal.is-visible:first-child :deep(.match-card) {
  animation: vfWinGlow 2.6s ease-out 1.1s infinite;
}
@keyframes vfWinBounce {
  0% { transform: translateY(0) scale(1, 1); animation-timing-function: cubic-bezier(0.2, 0.6, 0.35, 1); }
  12% { transform: translateY(-22px) scale(1, 1); animation-timing-function: cubic-bezier(0.55, 0, 1, 0.45); }
  22% { transform: translateY(0) scale(1, 1); animation-timing-function: ease-out; }
  25% { transform: translateY(0) scale(1.025, 0.965); animation-timing-function: ease-out; }
  28% { transform: translateY(0) scale(1, 1); animation-timing-function: cubic-bezier(0.2, 0.6, 0.35, 1); }
  35% { transform: translateY(-9px) scale(1, 1); animation-timing-function: cubic-bezier(0.55, 0, 1, 0.45); }
  42% { transform: translateY(0) scale(1, 1); animation-timing-function: ease-out; }
  44% { transform: translateY(0) scale(1.01, 0.988); animation-timing-function: ease-out; }
  47%, 100% { transform: translateY(0) scale(1, 1); }
}
@keyframes vfWinGlow {
  0%, 20% { box-shadow: 0 0 0 0 rgba(130, 144, 168, 0); }
  25% { box-shadow: 0 0 0 3px rgba(130, 144, 168, 0.55), 0 18px 50px -12px rgba(130, 144, 168, 0.45); }
  60%, 100% { box-shadow: 0 0 0 0 rgba(130, 144, 168, 0); }
}
@media (prefers-reduced-motion: reduce) {
  .vf-win.reveal.is-visible:first-child,
  .vf-win.reveal.is-visible:first-child :deep(.match-card) {
    animation: none;
  }
}
/* Les 3 cartes ont la même hauteur, quelle que soit la longueur des noms. */
.vf-win {
  display: flex;
}
.vf-win :deep(.match-card) {
  flex: 1;
  margin-bottom: 0;
}
.vf-win.is-visible :deep(.match-card::before) {
  animation: vfWinSheen 1.2s ease calc(0.75s + var(--i, 0) * 0.17s) 1 backwards;
}
@keyframes vfWinSheen {
  from {
    transform: translateX(-130%);
  }
  to {
    transform: translateX(130%);
  }
}
@media (prefers-reduced-motion: reduce) {
  .vf-win.is-visible :deep(.match-card::before) {
    animation: none;
  }
}
/* 3 cartes côte à côte : on compacte pour que les noms ne se coupent pas en
   plein mot (cartes d'environ 320 px de large). */
@media (min-width: 821px) {
  .vf-win :deep(.match-card) {
    padding: 18px 16px;
  }
  .vf-win :deep(.mc-body) {
    gap: 6px;
  }
  .vf-win :deep(.mc-player) {
    gap: 8px;
  }
  .vf-win :deep(.mc-avatar) {
    width: 42px;
    height: 42px;
  }
  .vf-win :deep(.mc-vs) {
    width: 26px;
    height: 26px;
  }
  .vf-win :deep(.mc-name) {
    font-size: 14px;
  }
}

/* ===================== 7. CE QU'ON ANALYSE ===================== */
.vf-factors {
  background: none;
}
.vf-factor-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 16px;
  margin-top: 44px;
}
.vf-factor {
  padding: 26px 24px;
  border: 1px solid var(--vf-line);
  border-radius: 24px;
  background: var(--vf-card);
  transition:
    transform 0.3s var(--ease-premium),
    border-color 0.3s ease,
    background 0.3s ease;
}
.vf-factor:hover {
  transform: translateY(-4px);
  border-color: rgba(130, 144, 168, 0.4);
  background: var(--vf-card-hi);
}
.vf-factor-icon {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  margin-bottom: 18px;
  border-radius: 14px;
  background: rgba(130, 144, 168, 0.12);
  color: var(--vf-lime);
}
.vf-factor h3 {
  margin: 0 0 8px;
  font-size: 18px;
  line-height: 1.3;
}
.vf-factor p {
  margin: 0;
  font-size: 15px;
  line-height: 1.55;
  color: var(--vf-mute);
}

/* ===================== 8. FAQ ===================== */
.vf-faq {
  background: none;
}
.vf-faq-wrap {
  max-width: 820px;
}
.vf-faq-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 44px;
}
.vf-faq-item {
  border: 1px solid var(--vf-line);
  border-radius: 20px;
  background: var(--vf-card);
  transition: border-color 0.25s ease;
}
.vf-faq-item.open {
  border-color: rgba(130, 144, 168, 0.4);
}
.vf-faq-q {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  width: 100%;
  padding: 20px 22px;
  border: 0;
  background: none;
  color: var(--vf-ink);
  font: inherit;
  font-size: 17px;
  font-weight: 650;
  text-align: left;
  cursor: pointer;
}
.vf-faq-q em {
  font-style: normal;
  color: var(--vf-lime);
  margin-right: 4px;
}
.vf-faq-q svg {
  flex: none;
  color: var(--vf-mute);
  transition: transform 0.3s var(--ease-premium);
}
.vf-faq-item.open .vf-faq-q svg {
  transform: rotate(180deg);
  color: var(--vf-lime);
}
.vf-faq-a-wrap {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows 0.35s var(--ease-premium);
}
.vf-faq-item.open .vf-faq-a-wrap {
  grid-template-rows: 1fr;
}
.vf-faq-a-inner {
  overflow: hidden;
}
.vf-faq-a {
  margin: 0;
  padding: 0 22px 22px;
  font-size: 15.5px;
  line-height: 1.6;
  color: var(--vf-mute);
}
.vf-faq-a a {
  display: inline-block;
  margin-left: 4px;
  font-weight: 650;
  color: var(--vf-lime);
}

/* ===================== 9. FINAL + PIED DE PAGE ===================== */
.vf-final {
  padding: clamp(56px, 9vw, 96px) 0;
}
.vf-footer {
  padding: 34px 0 44px;
  border-top: 1px solid var(--vf-line);
}
.vf-footer-inner {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
  text-align: center;
}
.vf-footer-links {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 10px 26px;
  font-size: 14px;
  color: var(--vf-mute);
}
.vf-footer-links a:hover {
  color: var(--vf-ink);
}
.vf-footer p {
  margin: 0;
  font-size: 13px;
  color: #6f8782;
}

/* ===================== Desktop ===================== */
@media (min-width: 821px) {
  .vf-phone-grid,
  .vf-ai-grid {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 72px;
  }
  .vf-phone-copy,
  .vf-ai-copy {
    text-align: left;
  }
  .vf-phone-copy .vf-lead,
  .vf-ai-copy .vf-lead {
    margin-left: 0;
  }
  .vf-phone-copy .vf-kicker,
  .vf-ai-copy .vf-kicker {
    display: flex;
  }
  .vf-demo {
    margin: 0 0 0 auto;
  }
  .vf-form-row {
    grid-template-columns: 1fr 1fr;
  }
  .vf-bignums {
    flex-direction: row;
    justify-content: center;
    align-items: flex-start;
    gap: clamp(32px, 5vw, 80px);
  }
  .vf-bignum {
    flex: 1 1 0;
    max-width: 360px;
  }
  .vf-bignum b {
    font-size: clamp(56px, 6.4vw, 100px);
  }
  .vf-wins-row {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  .vf-factor-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  .vf-factor-grid--4 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 820px) {
  .vf-factor {
    display: grid;
    grid-template-columns: 44px 1fr;
    gap: 2px 16px;
    padding: 20px;
  }
  .vf-factor-icon {
    grid-row: span 2;
    margin-bottom: 0;
  }
  .vf-factor h3 {
    font-size: 17px;
  }
}

@media (max-width: 430px) {
  .vf-search-go .vf-go-arrow,
  .vf-search-box > svg {
    display: none;
  }
}

@media (max-width: 480px) {
  .vf-search-box {
    height: 58px;
    padding-left: 16px;
  }
  .vf-search-box input {
    font-size: 15px;
  }
  .vf-search-box {
    gap: 8px;
  }
  .vf-search-go {
    padding: 0 16px;
    font-size: 14px;
  }
  .vf-float .tour-mono {
    width: 52px;
    height: 52px;
  }
  .vf-toast {
    font-size: 12px;
    padding: 10px 14px;
  }
  .vf-faq-q {
    font-size: 16px;
    padding: 18px;
  }
  .vf-faq-a {
    padding: 0 18px 18px;
  }
}

/* Animations réduites : tout reste visible, rien ne bouge. */
@media (prefers-reduced-motion: reduce) {
  .vf-ribbon-track,
  .vf-review-track,
  .vf-float,
  .vf-live,
  .app-skeleton span {
    animation: none !important;
  }
  .reveal {
    opacity: 1;
    transform: none;
    filter: none;
    transition: none;
  }
}

/* =====================================================================
   THÈME CLAIR "style Apple" (17/11/2026)
   Fond blanc, texte quasi noir, gris Apple pour les cartes, titres en
   Inter serré (plus d'Anton en majuscules), boutons noirs. Bloc
   volontairement regroupé ici pour pouvoir l'ajuster ou le retirer d'un coup.
   ===================================================================== */
.vf {
  --vf-bg: #ffffff;
  --vf-bg2: #f5f5f7;
  --vf-card: #f5f5f7;
  --vf-card-hi: #ececf0;
  --vf-line: rgba(0, 0, 0, 0.08);
  --vf-ink: #1d1d1f;
  --vf-mute: #6e6e73;
  --vf-lime: #2e4ea0;
  --vf-teal: #2e4ea0;
  --vf-display: 'Inter', -apple-system, 'SF Pro Display', system-ui, sans-serif;
  background: #fff;
  color: #1d1d1f;
  -webkit-font-smoothing: antialiased;
}
.vf-h1,
.vf-h2,
.vf-versus,
.vf-covered-title,
.vf-proba-cell b {
  font-weight: 700;
  text-transform: none;
  letter-spacing: -0.035em;
}
.vf-h2 {
  font-size: clamp(32px, 7.4vw, 56px);
  line-height: 1.06;
}
.vf-h2 span,
.vf-h1 span,
.vf-covered-title em {
  background: linear-gradient(90deg, #1d3466, #2e4ea0);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}
.vf-kicker {
  color: #2e4ea0;
  font-family: 'Inter', system-ui, sans-serif;
  letter-spacing: 0.08em;
}
.vf-lead {
  color: var(--vf-mute);
}
/* Boutons pleins : noirs, texte blanc (comme les boutons Apple). */
.vf-btn,
.vf-cta,
.vf-search-go,
.vf-news-badge {
  background: #1d1d1f;
  color: #fff;
  box-shadow: 0 12px 30px -14px rgba(0, 0, 0, 0.45);
}
.vf-cta:hover,
.vf-btn:hover {
  box-shadow: 0 16px 36px -14px rgba(0, 0, 0, 0.5);
}
.vf-news-more,
.vf-news-read,
.vf-faq-a a {
  color: #2e4ea0;
}
.vf-news-hero,
.vf-news-slide {
  border-color: transparent;
  box-shadow: 0 24px 50px -28px rgba(0, 0, 0, 0.35);
}
.vf-factor,
.vf-faq-item {
  border-color: transparent;
}
.vf-footer p {
  color: var(--vf-mute);
}
/* Hero (plus besoin de passer sous le header : il est clair et collant) */
.tv-hero {
  min-height: min(calc(100svh - 63px), 800px);
  padding-top: 24px;
  background: #fff;
}
.tv-hero-fade {
  background: linear-gradient(0deg, #fff 0%, rgba(255, 255, 255, 0.94) 16%, rgba(255, 255, 255, 0) 44%);
}
.tv-hero-title {
  color: #1d1d1f;
  font-weight: 800;
  letter-spacing: -0.035em;
  text-transform: none;
  text-shadow: none;
}
.tv-hero-round {
  border: 1px solid rgba(0, 0, 0, 0.06);
  background: #f5f5f7;
  backdrop-filter: none;
  box-shadow: 0 10px 24px -14px rgba(0, 0, 0, 0.35);
}
.vf-cta.tv-hero-cta {
  background: #1d1d1f;
  color: #fff;
  box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.55);
}
.vf-cta.tv-hero-cta:hover {
  box-shadow: 0 22px 48px -14px rgba(0, 0, 0, 0.6);
}
.vf-versus {
  color: #1d1d1f;
}
.vf-news-hero-title,
.vf-nums-title {
  font-weight: 800;
  text-transform: none;
  letter-spacing: -0.03em;
}
.vf-nums-title {
  color: #fff;
}
.vf-faq-item.open {
  border-color: rgba(46, 78, 160, 0.35);
}
.vf-toast {
  background: rgba(255, 255, 255, 0.96);
  border-color: rgba(0, 0, 0, 0.06);
  color: #1d1d1f;
  box-shadow: 0 18px 40px -18px rgba(0, 0, 0, 0.45);
}
.vf-toast b {
  color: #1d1d1f;
}

/* =====================================================================
   PALETTE TENNLY (17/11/2026) — appliquée par-dessus le thème clair :
   Bleu nuit #07152D (texte, boutons, blocs sombres), Blanc #FFFFFF (fond),
   Vert fluo #8290a8 (accent : surlignage des titres, pastilles, balle),
   Gris acier #8290A8 (textes secondaires).
   ===================================================================== */
.vf {
  --tn-navy: #07152d;
  --tn-lime: #8290a8;
  --tn-steel: #8290a8;
  --vf-ink: #07152d;
  --vf-mute: #8290a8;
  --vf-lime: #07152d;
  --vf-teal: #07152d;
  --vf-card: #f3f5f9;
  --vf-card-hi: #e9edf4;
  color: #07152d;
}
/* Mot mis en avant dans les titres : surligné au vert fluo (lisible sur blanc). */
.vf-h2 span,
.vf-h1 span,
.vf-covered-title em {
  background: linear-gradient(transparent 58%, var(--tn-lime) 58%, var(--tn-lime) 92%, transparent 92%);
  -webkit-background-clip: border-box;
  background-clip: border-box;
  color: inherit;
  padding: 0 0.08em;
}
.vf-kicker {
  color: var(--tn-navy);
}
.vf-kicker .vf-live,
.vf-live {
  background: var(--tn-lime);
  box-shadow: 0 0 0 4px rgba(130, 144, 168, 0.25);
}
.vf-btn,
.vf-cta,
.vf-search-go,
.vf-news-badge,
.vf-cta.tv-hero-cta {
  background: var(--tn-navy);
  color: #fff;
}
.vf-news-badge {
  background: var(--tn-lime);
  color: var(--tn-navy);
}
.tv-hero-round {
  background: var(--tn-navy);
  border-color: transparent;
}
.tv-hero-title,
.vf-versus {
  color: var(--tn-navy);
}
.vf-news-more,
.vf-news-read,
.vf-faq-a a {
  color: var(--tn-navy);
  text-decoration: underline;
  text-decoration-color: var(--tn-lime);
  text-decoration-thickness: 3px;
  text-underline-offset: 4px;
}
.vf-news-read {
  color: var(--tn-lime);
  text-decoration: none;
}
.vf-faq-item.open {
  border-color: rgba(7, 21, 45, 0.18);
}
.vf-factor-icon {
  background: var(--tn-navy);
  color: var(--tn-lime);
}

/* =====================================================================
   HERO bleu nuit "copie de la maquette" (17/11/2026) : fond #07152D, photo
   en mouvement, titre blanc, rond en verre (joueur) + pilule blanche.
   Le reste de la page garde le fond blanc.
   ===================================================================== */
.vf {
  margin-top: -63px;
}
@media (min-width: 861px) {
  .vf {
    margin-top: -74px;
  }
}
.tv-hero {
  min-height: min(100svh, 880px);
  padding-top: 96px;
  background: #07152d;
}
.tv-hero-fade {
  background:
    linear-gradient(180deg, rgba(7, 21, 45, 0.6) 0%, rgba(7, 21, 45, 0) 14%),
    linear-gradient(0deg, #07152d 0%, rgba(7, 21, 45, 0.9) 18%, rgba(7, 21, 45, 0) 46%);
}
.tv-hero-title {
  color: #fff;
  font-weight: 800;
  letter-spacing: -0.01em;
  text-transform: uppercase;
  text-shadow: 0 2px 24px rgba(0, 0, 0, 0.45);
}
.tv-hero-round {
  border: 1px solid rgba(255, 255, 255, 0.3);
  background: radial-gradient(circle at 35% 30%, rgba(255, 255, 255, 0.24), rgba(255, 255, 255, 0.06) 70%);
  backdrop-filter: blur(10px);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.3), 0 14px 30px -12px rgba(0, 0, 0, 0.6);
}
.tv-player {
  width: 38px;
  height: 38px;
  fill: none;
  stroke: #fff;
  stroke-width: 4.2;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.tv-player .fill {
  fill: #fff;
  stroke: none;
}
.tv-player ellipse {
  stroke-width: 2.4;
}
.vf-cta.tv-hero-cta {
  background: #fff;
  color: #07152d;
  font-weight: 600;
  box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.7);
}

/* Fond du hero en dégradé de couleur (17/11/2026) au lieu d'une image : la
   joueuse est détourée (PNG/WebP transparent) et posée sur ce dégradé, donc
   plus de "cadre" de photo visible. */
.tv-hero {
  background:
    radial-gradient(60% 42% at 50% 38%, rgba(52, 86, 170, 0.55), transparent 72%),
    radial-gradient(28% 20% at 88% 52%, rgba(130, 144, 168, 0.16), transparent 75%),
    radial-gradient(30% 22% at 10% 34%, rgba(130, 144, 168, 0.22), transparent 75%),
    radial-gradient(70% 40% at 50% 100%, rgba(29, 52, 102, 0.9), transparent 70%),
    linear-gradient(180deg, #07152d 0%, #0b1f44 48%, #07152d 100%);
}
.tv-hero-photo {
  top: 60px;
  width: 128%;
  max-width: 760px;
  height: auto;
  object-fit: contain;
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 12%, #000 90%, transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0, #000 12%, #000 90%, transparent 100%);
}
@media (min-width: 900px) {
  .tv-hero {
    background:
      radial-gradient(40% 50% at 72% 40%, rgba(52, 86, 170, 0.55), transparent 72%),
      radial-gradient(18% 22% at 92% 58%, rgba(130, 144, 168, 0.14), transparent 75%),
      linear-gradient(180deg, #07152d 0%, #0b1f44 55%, #07152d 100%);
  }
  .tv-hero-photo {
    top: 40px;
    left: auto;
    right: 4%;
    width: auto;
    height: 92%;
    max-width: none;
    transform: none;
  }
}

/* Image du hero générée pour Tennly (17/11/2026) : joueur fictif en mouvement
   sur fond bleu nuit. Elle remplit le haut, puis se fond dans un dégradé qui
   rejoint le bleu nuit de la palette (#07152D). */
.tv-hero {
  background: linear-gradient(180deg, #010818 0%, #020b1f 55%, #07152d 100%);
}
.tv-hero-photo {
  top: 0;
  left: 50%;
  width: 100%;
  max-width: 640px;
  height: 100%;
  object-fit: cover;
  object-position: 62% 0%;
  transform: translateX(-50%);
  -webkit-mask-image: linear-gradient(180deg, #000 70%, transparent 98%);
  mask-image: linear-gradient(180deg, #000 70%, transparent 98%);
}
.tv-hero-fade {
  background: linear-gradient(0deg, #07152d 0%, rgba(7, 21, 45, 0.85) 16%, rgba(7, 21, 45, 0) 40%);
}
@media (min-width: 641px) {
  .tv-hero-photo {
    -webkit-mask-image:
      linear-gradient(90deg, transparent 0, #000 14%, #000 86%, transparent 100%),
      linear-gradient(180deg, #000 70%, transparent 98%);
    -webkit-mask-composite: source-in;
    mask-image:
      linear-gradient(90deg, transparent 0, #000 14%, #000 86%, transparent 100%),
      linear-gradient(180deg, #000 70%, transparent 98%);
    mask-composite: intersect;
  }
}
@media (min-width: 900px) {
  .tv-hero-photo {
    left: auto;
    right: 4%;
    width: auto;
    max-width: none;
    height: 100%;
    object-fit: fill;
    transform: none;
  }
}

/* Hero : dégradé de couleur (17/11/2026, v2). Le joueur est détouré avec ses
   traînées de flou (WebP transparent) et posé directement sur le dégradé. */
.tv-hero {
  background:
    radial-gradient(62% 40% at 50% 36%, rgba(46, 78, 160, 0.6), transparent 72%),
    radial-gradient(30% 20% at 90% 30%, rgba(130, 144, 168, 0.18), transparent 75%),
    radial-gradient(32% 22% at 8% 26%, rgba(130, 144, 168, 0.26), transparent 75%),
    radial-gradient(80% 36% at 50% 104%, rgba(29, 52, 102, 0.95), transparent 70%),
    linear-gradient(180deg, #07152d 0%, #0c2148 50%, #07152d 100%);
}
.tv-hero-photo {
  -webkit-mask-image: none;
  mask-image: none;
}
.tv-hero-fade {
  background: linear-gradient(0deg, #07152d 0%, rgba(7, 21, 45, 0.7) 14%, rgba(7, 21, 45, 0) 36%);
}
@media (min-width: 900px) {
  .tv-hero {
    background:
      radial-gradient(38% 52% at 74% 42%, rgba(46, 78, 160, 0.6), transparent 72%),
      radial-gradient(16% 22% at 92% 26%, rgba(130, 144, 168, 0.16), transparent 75%),
      radial-gradient(30% 30% at 20% 30%, rgba(130, 144, 168, 0.16), transparent 75%),
      linear-gradient(180deg, #07152d 0%, #0c2148 55%, #07152d 100%);
  }
}

/* Bas de page en dégradé bleu nuit (17/11/2026), miroir du haut : le blanc
   se fond dans le bleu nuit, avec les mêmes lueurs (bleu, vert fluo, gris acier). */
.vf-final {
  position: relative;
  padding-top: 140px;
  padding-bottom: 96px;
  color: #fff;
  background:
    radial-gradient(60% 45% at 50% 62%, rgba(46, 78, 160, 0.55), transparent 72%),
    radial-gradient(26% 22% at 90% 78%, rgba(130, 144, 168, 0.16), transparent 75%),
    radial-gradient(30% 24% at 8% 70%, rgba(130, 144, 168, 0.24), transparent 75%),
    linear-gradient(180deg, #ffffff 0%, #c9d2e3 9%, #1d3466 28%, #0c2148 55%, #07152d 100%);
}
.vf-final .vf-h2 {
  color: #fff;
}
.vf-final .vf-h2 span {
  background: none;
  color: var(--tn-lime);
  padding: 0;
}
.vf-final .vf-lead {
  color: rgba(255, 255, 255, 0.72);
}
.vf-final .vf-cta {
  background: #fff;
  color: #07152d;
  box-shadow: 0 18px 40px -16px rgba(0, 0, 0, 0.7);
}
.vf-footer {
  background: #07152d;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
}
.vf-footer,
.vf-footer a,
.vf-footer p {
  color: rgba(255, 255, 255, 0.62);
}
.vf-footer-links a:hover {
  color: #fff;
}

/* Bas du hero : dégradé du bleu nuit vers le blanc (17/11/2026) au lieu
   d'une coupure nette avec la section suivante. */
.tv-hero {
  padding-bottom: 150px;
}
.tv-hero::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: -1;
  height: 170px;
  pointer-events: none;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0) 0%, rgba(29, 52, 102, 0.55) 30%, #c9d2e3 72%, #ffffff 100%);
}
@media (min-width: 900px) {
  .tv-hero {
    padding-bottom: 180px;
  }
  .tv-hero::after {
    height: 200px;
  }
}

/* Dégradés plus doux (17/11/2026) : transitions plus longues et progressives
   (paliers bleutés, pas de bande grise) pour qu'on ne voie plus la démarcation. */
.tv-hero {
  padding-bottom: 230px;
}
.tv-hero::after {
  height: 380px;
  background: linear-gradient(
    180deg,
    rgba(7, 21, 45, 0) 0%,
    rgba(12, 33, 72, 0.35) 14%,
    rgba(29, 52, 102, 0.7) 26%,
    #2a4478 36%,
    #4a64a0 46%,
    #7a90c0 56%,
    #aebde0 66%,
    #d6dff0 76%,
    #eef2f9 86%,
    #ffffff 100%
  );
}
@media (min-width: 900px) {
  .tv-hero {
    padding-bottom: 260px;
  }
  .tv-hero::after {
    height: 420px;
  }
}
.vf-final {
  padding-top: 240px;
  background:
    radial-gradient(60% 40% at 50% 66%, rgba(46, 78, 160, 0.5), transparent 72%),
    radial-gradient(26% 20% at 90% 80%, rgba(130, 144, 168, 0.14), transparent 75%),
    radial-gradient(30% 22% at 8% 74%, rgba(130, 144, 168, 0.2), transparent 75%),
    linear-gradient(
      180deg,
      #ffffff 0%,
      #eef2f9 7%,
      #d6dff0 13%,
      #aebde0 19%,
      #7a90c0 25%,
      #4a64a0 31%,
      #2a4478 37%,
      #142a5c 45%,
      #0c2148 60%,
      #07152d 100%
    );
}

/* Texte du hero remis en bas (17/11/2026) : le dégradé bleu nuit -> blanc ne
   pousse plus le contenu du hero ; il est porté par le haut de la section
   suivante ("ATP · WTA · Grands Chelems"). */
.tv-hero,
.tv-hero {
  padding-bottom: 28px;
}
.tv-hero::after {
  display: none;
}
@media (min-width: 900px) {
  .tv-hero {
    padding-bottom: 64px;
  }
}
.vf-covered-sec {
  padding-top: 300px;
  background: linear-gradient(
    180deg,
    #07152d 0px,
    #0c2148 40px,
    #1d3466 80px,
    #2a4478 115px,
    #4a64a0 155px,
    #7a90c0 195px,
    #aebde0 235px,
    #d6dff0 270px,
    #eef2f9 300px,
    #ffffff 340px
  );
}
.vf-covered-sec .vf-covered {
  margin-top: 0;
}

/* Image finale du hero (17/11/2026) : elle a déjà son propre fond bleu marine
   (#030f23 sur les bords). Le hero prend exactement cette couleur pour que
   l'image se fonde sans aucun bord visible. */
.tv-hero {
  background: #030f23;
}
.tv-hero-photo {
  top: 0;
  left: 50%;
  width: 100%;
  max-width: 620px;
  height: 100%;
  object-fit: cover;
  object-position: 50% 18%;
  transform: translateX(-50%);
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 10%, #000 90%, transparent 100%);
  mask-image: linear-gradient(90deg, transparent 0, #000 10%, #000 90%, transparent 100%);
}
.tv-hero-fade {
  background: linear-gradient(0deg, #030f23 0%, rgba(3, 15, 35, 0.85) 14%, rgba(3, 15, 35, 0) 36%);
}
@media (min-width: 900px) {
  .tv-hero-photo {
    left: auto;
    right: 3%;
    width: auto;
    max-width: none;
    height: 100%;
    object-fit: fill;
    transform: none;
    -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 16%, #000 86%, transparent 100%);
    mask-image: linear-gradient(90deg, transparent 0, #000 16%, #000 86%, transparent 100%);
  }
}
.vf-covered-sec {
  background: linear-gradient(
    180deg,
    #030f23 0px,
    #0c2148 50px,
    #1d3466 90px,
    #2a4478 120px,
    #4a64a0 160px,
    #7a90c0 198px,
    #aebde0 236px,
    #d6dff0 270px,
    #eef2f9 300px,
    #ffffff 340px
  );
}

/* Titre du hero, typo façon "Step in — your game starts now" (17/11/2026) :
   Montserrat, mots-clés (victoire, tennis, données) en gras blanc, le reste
   en fin et gris clair. */
.tv-hero-title {
  max-width: 11em;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(36px, 10vw, 68px);
  font-weight: 300;
  line-height: 1.12;
  letter-spacing: -0.02em;
  text-transform: none;
  color: rgba(255, 255, 255, 0.62);
}
.tv-hero-title b {
  font-weight: 700;
  color: #fff;
}
/* Bouton Start : texte plus gros et centré, flèche à droite. */
.vf-cta.tv-hero-cta {
  position: relative;
  justify-content: center;
  padding: 0 64px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 22px;
  font-weight: 700;
}
.tv-hero-cta .tv-hero-arrow {
  position: absolute;
  right: 28px;
  top: 50%;
  margin-top: -12px;
  width: 24px;
  height: 24px;
}
.tv-hero-cta:hover .tv-hero-arrow {
  transform: translate(2px, -2px);
}

/* Accueil = un seul écran (17/11/2026) + indicateur "glisse pour voir les matchs". */
.tv-hero {
  height: 100svh;
  min-height: 0;
}
.tv-pull {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  margin-top: 18px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 13px;
  font-weight: 600;
  letter-spacing: 0.02em;
  color: rgba(255, 255, 255, 0.6);
  transition: color 0.2s ease;
}
.tv-pull.ready {
  color: var(--tn-lime);
}
.tv-pull-ring {
  position: relative;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: conic-gradient(var(--tn-lime) calc(var(--p, 0) * 360deg), rgba(255, 255, 255, 0.18) 0);
  -webkit-mask: radial-gradient(circle, transparent 7px, #000 7.5px);
  mask: radial-gradient(circle, transparent 7px, #000 7.5px);
  animation: tvPullHint 1.8s ease-in-out infinite;
}
@keyframes tvPullHint {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(4px); }
}
@media (prefers-reduced-motion: reduce) {
  .tv-pull-ring {
    animation: none;
  }
}

/* Interrupteur caché qui sert uniquement au retour haptique sur iPhone. */
.tv-haptic {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  opacity: 0;
  pointer-events: none;
}

/* Titre un peu plus petit + bouton START en majuscules (17/11/2026). */
.tv-hero-title {
  font-size: clamp(29px, 8vw, 54px);
}
.vf-cta.tv-hero-cta {
  letter-spacing: 0.08em;
}

/* Aucune démarcation (17/11/2026) : l'image se fond aussi par le HAUT (sous la
   barre Safari / le header) et sur les côtés, avec des fondus longs ; un léger
   voile en dégradé unifie le tout avec le bleu nuit #030f23. */
.tv-hero-photo {
  -webkit-mask-image:
    linear-gradient(180deg, transparent 0%, rgba(0, 0, 0, 0.35) 7%, #000 18%, #000 100%),
    linear-gradient(90deg, transparent 0%, #000 16%, #000 84%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-image:
    linear-gradient(180deg, transparent 0%, rgba(0, 0, 0, 0.35) 7%, #000 18%, #000 100%),
    linear-gradient(90deg, transparent 0%, #000 16%, #000 84%, transparent 100%);
  mask-composite: intersect;
}
.tv-hero-fade {
  background:
    linear-gradient(180deg, #030f23 0%, rgba(3, 15, 35, 0.6) 9%, rgba(3, 15, 35, 0) 20%),
    linear-gradient(0deg, #030f23 0%, rgba(3, 15, 35, 0.88) 16%, rgba(3, 15, 35, 0) 38%),
    radial-gradient(120% 70% at 50% 45%, transparent 55%, rgba(3, 15, 35, 0.55) 100%);
}
@media (min-width: 900px) {
  .tv-hero-photo {
    -webkit-mask-image:
      linear-gradient(180deg, transparent 0%, #000 16%, #000 84%, transparent 100%),
      linear-gradient(90deg, transparent 0%, #000 22%, #000 80%, transparent 100%);
    mask-image:
      linear-gradient(180deg, transparent 0%, #000 16%, #000 84%, transparent 100%),
      linear-gradient(90deg, transparent 0%, #000 22%, #000 80%, transparent 100%);
  }
}
/* Titre du hero plus lisible (19/11/2026) : mots-clés en 800, le reste en 500
   (au lieu de 700 / 300), et sur mobile le titre est décalé de 5px vers la
   gauche pour s'aligner sur le bord du bouton START (la lettre "C" a un
   retrait naturel). Bureau inchangé côté position. */
.tv-hero-title {
  font-weight: 500;
  font-size: clamp(25px, 6.8vw, 46px);
}
.tv-hero-title b {
  font-weight: 800;
}
@media (max-width: 899px) {
  .tv-hero-title {
    margin-left: -5px;
  }
}
</style>

<style scoped>
/* ===== Hero « maquette » (21/11/2026) : contenu centré =====
   Photo en haut, titre majuscule en 3 temps (ligne du milieu en vert),
   sous-titre clair/gras, grande pilule blanche START, preuve chiffrée. */
.vf .tv-hero.hx {
  align-items: flex-end;
  padding-bottom: 22px;
  text-align: center;
}
.vf .tv-hero.hx .tv-hero-content {
  display: flex;
  flex-direction: column;
  align-items: center;
}
.hx-title {
  max-width: 14em;
  margin: 0 auto 14px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(23px, 6.8vw, 52px);
  font-weight: 800;
  line-height: 1.12;
  letter-spacing: -0.01em;
  text-transform: uppercase;
  color: #fff;
  text-wrap: balance;
  text-shadow: 0 2px 24px rgba(0, 0, 0, 0.45);
}
.hx-line {
  display: block;
  white-space: nowrap;
}
/* 23/11/2026 (maquette) : titre en capitales étroites, tout en blanc,
   bloc remonté au milieu du joueur. */
@font-face {
  font-family: 'Barlow Condensed';
  font-style: normal;
  font-weight: 800;
  /* block (et non swap) : pas de changement de police visible au chargement. */
  font-display: block;
  src: url('/fonts/barlow-condensed-latin-800-normal.woff2') format('woff2');
}
.vf .tv-hero.hx .hx-title {
  max-width: none;
  font-family: 'Barlow Condensed', 'Oswald', 'Arial Narrow', sans-serif;
  font-size: clamp(38px, 11.2vw, 84px);
  font-weight: 800;
  line-height: 0.98;
  letter-spacing: 0.005em;
}
.hx-accent {
  color: #fff;
}
@media (max-width: 899px) {
  .vf .tv-hero.hx .hx-title {
    position: relative;
    /* svh : hauteur stable sur iPhone (vh change quand la barre de Safari
       apparaît ou disparaît, ce qui faisait bouger le titre). */
    top: -12vh;
    top: -12svh;
  }
}
.hx-sub {
  max-width: 15.5em;
  margin: 0 auto 22px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(14px, 3.95vw, 18px);
  font-weight: 400;
  line-height: 1.4;
  color: rgba(255, 255, 255, 0.88);
}
.hx-sub b {
  font-weight: 600;
  color: #fff;
}
.hx-dim {
  color: rgba(255, 255, 255, 0.55);
}
/* Bouton START : grande pilule blanche, texte centré, flèche à droite. */
.vf .tv-hero.hx .tv-hero-actions {
  width: 100%;
  max-width: 560px;
}
.vf .tv-hero.hx .vf-cta.tv-hero-cta {
  position: relative;
  justify-content: center;
  height: 66px;
  padding: 0 60px;
  border-radius: 999px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 19px;
  font-weight: 800;
  letter-spacing: 0.12em;
}
.vf .tv-hero.hx .tv-hero-arrow {
  position: absolute;
  right: 30px;
  top: 50%;
  margin-top: -11px;
}
.vf .tv-hero.hx .vf-cta.tv-hero-cta {
  overflow: visible;
}
.hx-proof {
  animation: hxProofIn 0.8s ease 0.6s both;
  margin: 14px auto 0;
  max-width: 22em;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 11.5px;
  line-height: 1.4;
  color: rgba(255, 255, 255, 0.82);
}
@keyframes hxProofIn {
  from { opacity: 0; transform: translateY(8px); }
  to { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .hx-proof { animation: none; }
}
.hx-proof b {
  font-weight: 800;
  color: #006039; /* vert Rolex */
}
@media (min-width: 900px) {
  .vf .tv-hero.hx .tv-hero-photo {
    left: 50%;
    right: auto;
    width: 100%;
    max-width: 680px;
    height: 100%;
    transform: translateX(-50%);
  }
}
</style>
