<script setup>
import { computed, reactive, ref, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import { useFreeSampleStore } from '@/stores/freeSample'
import PaywallModal from '@/components/PaywallModal.vue'
import UnlockSheet from '@/components/UnlockSheet.vue'
import TourBadge from '@/components/TourBadge.vue'
import ProbabilityGauge from '@/components/ProbabilityGauge.vue'
import { initials, avatarGradient, flagUrl, surfaceCardVars, hasPhoto, surfaceLabel, eloForSurface, handLabel } from '@/utils/playerVisuals'

const props = defineProps({ id: { type: [String, Number], required: true } })
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
// Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
// match.freeSample (brut) ne veut plus dire "gratuit pour ce visiteur",
// seulement "éligible au tirage" (voir TennisMatch::$freeSample côté
// backend) — le bandeau plus bas compare à l'assignation personnelle du
// visiteur courant (voir stores/freeSample.js).
const freeSampleStore = useFreeSampleStore()

function goToLogin() {
  router.push({ name: 'connexion', query: { redirect: route.fullPath } })
}

function isFavorite(player) {
  return match.value?.prediction?.favoritePlayer?.id === player.id
}

// Même repli photo → avatar initiales qu'en liste (MatchCard.vue) : voir
// son commentaire sur photoErrored/showPhoto pour le pourquoi (URL Wikimedia
// en base mais image devenue inaccessible).
const photoErrored = reactive(new Set())
function onPhotoError(playerId) {
  photoErrored.add(playerId)
}
function showPhoto(player) {
  return hasPhoto(player) && !photoErrored.has(player.id)
}

const match = ref(null)
const prediction = ref(null)
const loading = ref(true)
const forbidden = ref(false)
const paywallOpen = ref(false)

// Mise en scène "versus" (16/09/2026, sur demande explicite) : juste après le
// chargement du match, un court écran affiche les deux joueurs face à face
// avant de révéler la suite (confrontation détaillée, puis soit l'analyse
// complète, soit son déblocage — cette dernière carte existe déjà juste
// au-dessus de l'analyse, voir plus bas dans le template, elle n'a pas
// besoin d'être déplacée). Coupé net pour prefers-reduced-motion : l'écran
// "versus" n'apparaît alors jamais, le contenu s'affiche directement.
function prefersReducedMotion() {
  return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}
const showVersusIntro = ref(false)
// Versus plein écran (18/11/2026) : la barre d'état de Safari prend la
// couleur du dégradé bleu pendant l'intro, puis revient au fond clair.
// Stats affichées sur l'écran versus (comme une affiche "head-to-head") :
// uniquement des données déjà publiques sur le match.
const versusStats = computed(() => {
  const m = match.value
  if (!m) return []
  const a = m.playerA
  const b = m.playerB
  const n = (v) => (v != null ? Math.round(v) : '—')
  const rows = []
  if (a.atpWtaRank || b.atpWtaRank) {
    rows.push({ label: 'Classement', a: a.atpWtaRank || '—', b: b.atpWtaRank || '—' })
  }
  if (a.eloOverall != null || b.eloOverall != null) {
    rows.push({ label: 'Niveau global', a: n(a.eloOverall), b: n(b.eloOverall) })
  }
  const ea = eloForSurface(a, m.surface)
  const eb = eloForSurface(b, m.surface)
  // "Elo" remplacé par "Niveau" (18/11/2026) : plus parlant pour le grand
  // public. C'est la note de niveau calculée à partir des résultats (plus
  // elle est haute, plus le joueur est fort).
  const SURF = { dur: 'Niveau sur dur', terre_battue: 'Niveau sur terre', gazon: 'Niveau sur gazon', indoor: 'Niveau en salle' }
  if (ea != null || eb != null) rows.push({ label: SURF[m.surface] || 'Niveau surface', a: n(ea), b: n(eb) })
  return rows.slice(0, 3)
})
const versusH2H = computed(() => {
  const h = headToHead.value
  if (!h || h.wins_player + h.wins_opponent === 0) return null
  return `${h.wins_player}-${h.wins_opponent}`
})

// Versus : photo DÉTOURÉE du joueur (fond enlevé, voir
// ml-service/make_player_cutouts.py) ; si elle n'existe pas encore, on
// retombe sur la photo normale (18/11/2026).
const cutoutMissing = ref({})
function versusPhoto(p) {
  // ?v= repris de photoUrl : quand la photo change, le détourage aussi (cache).
  const v = (p.photoUrl ?? '').split('?')[1]
  return cutoutMissing.value[p.id] ? p.photoUrl : `/uploads/players/cutout/${p.id}.webp${v ? '?' + v : ''}`
}
function onCutoutError(p) {
  if (!cutoutMissing.value[p.id]) cutoutMissing.value = { ...cutoutMissing.value, [p.id]: true }
  else onPhotoError(p.id)
}

function setThemeColor(c) {
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', c)
}
// Couleur "normale" de la barre Safari selon le thème en cours (19/11/2026) :
// bleu nuit (thème par défaut), blanc (thème blanc), bleu nuit accueil.
function pageThemeColor() {
  const html = document.documentElement
  if (html.classList.contains('is-home')) return '#030f23'
  return html.classList.contains('theme-night') ? '#07152d' : '#f5f5f7'
}
watch(showVersusIntro, (v) => {
  // En thème bleu nuit, l'écran versus commence et finit en bleu nuit
  // (19/11/2026) : même couleur que le header et la barre Safari.
  const night = document.documentElement.classList.contains('theme-night')
  setThemeColor(v ? (night ? '#07152d' : '#eef3fb') : pageThemeColor())
  // Safari colore ses barres (haut et bas) avec le fond de la page : on lui
  // donne le même blanc bleuté que les deux extrémités du dégradé.
  document.documentElement.classList.toggle('is-versus', v)
})
onBeforeUnmount(() => { if (showVersusIntro.value) setThemeColor(pageThemeColor()); document.documentElement.classList.remove('is-versus') })

// Popup "débloquer l'analyse complète" (16/09/2026, sur demande explicite,
// avec une capture de référence à l'appui) : sur un match verrouillé, plus
// de carte plate posée dans la page — une popup s'ouvre d'elle-même juste
// après l'écran "versus", construite comme une seule affiche (icône +
// message en gros, peu de texte autour) plutôt qu'un bloc de texte. Le
// bouton "S'abonner" à l'intérieur ouvre ensuite le vrai popup de
// paiement (paywallOpen / PaywallModal.vue) — jamais l'inverse : cette
// popup-ci ne collecte ni carte ni email, elle ne fait qu'annoncer.
const showUnlockPopup = ref(false)

/* ===== Formule Starter (21/11/2026) : 1 analyse complète par jour =====
   Un abonné Starter sur un match verrouillé voit cette fenêtre au lieu des
   formules : il peut utiliser son analyse du jour sur ce match (qui reste
   ensuite débloqué), ou passer en Pro pour l'illimité. */
const starterSheet = ref(false)
const starterBusy = ref(false)
const starterError = ref('')
const dailyUsed = computed(() => auth.todayUnlockMatchId !== null && auth.todayUnlockMatchId !== Number(props.id))
async function useDailyAnalysis() {
  starterBusy.value = true
  starterError.value = ''
  try {
    await api.post(`/api/matches/${props.id}/unlock-analysis`, {})
    await auth.fetchCurrentUser()
    starterSheet.value = false
    await loadMatch()
  } catch (e) {
    await auth.fetchCurrentUser().catch(() => {})
    starterError.value = e instanceof ApiError && e.message ? e.message : 'Impossible de débloquer ce match pour le moment.'
  } finally {
    starterBusy.value = false
  }
}
// 21/11/2026 (démo Visifoot) : avant les formules, la fenêtre « Tu veux voir
// l'analyse complète ? » (UnlockSheet) ; son bouton ouvre ensuite PaywallModal.
const unlockSheet = ref(false)
function openUnlock() {
  if (auth.isStarter) starterSheet.value = true
  else unlockSheet.value = true
}
function goToPlans() {
  unlockSheet.value = false
  paywallOpen.value = true
}
// Part réellement visible sans abonnement : 1 bloc (le face-à-face) sur les
// 7 de l'analyse complète (face-à-face + 6 sections débloquées).
const visibleShare = Math.round(100 / 7 / 5) * 5 // ≈ 14 %, arrondi à 15 %

// Carte "résultat" (11/09/2026) : visuel dédié affiché uniquement une fois
// le match terminé (status 'finished'/'walkover' avec un winner connu — un
// match 'live', par ex., n'a pas encore de vainqueur et ne doit rien
// afficher ici). `winner` est une vraie relation Player (Groups
// 'match:read' déjà présent sur TennisMatch::$winner), donc match.winner
// porte les mêmes champs que playerA/playerB (photoUrl, countryCode, etc.).
const matchLoser = computed(() => {
  const m = match.value
  if (!m?.winner) return null
  return m.winner.id === m.playerA.id ? m.playerB : m.playerA
})

// Découpe "6-7, 6-1, 6-3, 1-6, 7-6" (voir build_score_text() dans
// update_match_results.py) en sets individuels, avec le camp gagnant de
// CHAQUE set déduit du nombre de jeux le plus élevé — le premier nombre de
// chaque paire est TOUJOURS celui de playerA (voir le commentaire sur le
// mapping p1/p2 -> player_a_id/player_b_id dans import_upcoming_matches.py,
// respecté à l'identique par le script de clôture). Purement indicatif
// (mise en valeur visuelle set par set) : en cas de nombres égaux ou
// illisibles, le set est affiché sans mise en valeur plutôt que de deviner.
const resultSets = computed(() => {
  const m = match.value
  if (!m?.scoreText) return []
  return m.scoreText.split(',').map((part) => {
    const text = part.trim()
    const [a, b] = text.split('-').map((n) => parseInt(n.trim(), 10))
    if (Number.isNaN(a) || Number.isNaN(b) || a === b) return { text, wonByWinner: null }
    const aWonSet = a > b
    const winnerIsPlayerA = m.winner?.id === m.playerA.id
    return { text, wonByWinner: aWonSet === winnerIsPlayerA }
  })
})

// Repère "pronostic" sur la carte résultat (16/09/2026, passe premium) :
// confronte le vainqueur RÉEL au favori donné par match.prediction AVANT le
// match — cette donnée est déjà chargée pour tout le monde (gratuite, comme
// le favori affiché sur .face-off), donc rien de nouveau à charger ici, et
// jamais rien d'inventé : si le match n'avait pas de favori déclaré
// (prediction absente), ce repère ne s'affiche simplement pas.
const resultPronostic = computed(() => {
  const m = match.value
  const fav = m?.prediction?.favoritePlayer
  if (!m?.winner || !fav) return null
  const prob = m.prediction?.probabilityFavorite
  if (fav.id === m.winner.id) {
    const pct = prob != null ? Math.round(prob * 100) : null
    return {
      tone: 'confirmed',
      label: pct != null ? `Favori confirmé · ${pct}% donnés par notre analyse` : 'Favori confirmé par notre analyse',
    }
  }
  const pct = prob != null ? Math.round((1 - prob) * 100) : null
  return {
    tone: 'upset',
    label: pct != null ? `Résultat surprise · ${pct}% de chances données` : 'Résultat surprise par rapport à notre analyse',
  }
})

// Vitrine "pronostic" (06/11/2026, sur demande explicite, capture à l'appui :
// "je veux que ça mette direct l'image du joueur qui a gagner et pas ça" en
// visant .face-off, le double-portrait + jauge) — même traitement que
// .result-showcase une fois le match terminé (voir plus bas) : au lieu de
// confronter les deux joueurs à égalité, on montre directement, en grand, le
// joueur donné FAVORI par le modèle — jamais le "vainqueur" puisque le match
// n'a pas encore eu lieu, seule la probabilité donnée par Prediction existe
// à ce stade. N'existe que si une prédiction a déjà été calculée pour ce
// match (favoritePlayer peut être absent juste après l'import, avant le
// premier calcul) : sans ça, .face-off (ci-dessous, VS simple) reste affiché
// tel quel plutôt que d'inventer un favori.
const forecastFavorite = computed(() => match.value?.prediction?.favoritePlayer ?? null)
const forecastOpponent = computed(() => {
  const m = match.value
  const fav = forecastFavorite.value
  if (!m || !fav) return null
  return fav.id === m.playerA.id ? m.playerB : m.playerA
})
const forecastProbabilityPct = computed(() => {
  const prob = match.value?.prediction?.probabilityFavorite
  return prob != null ? Math.round(prob * 100) : null
})

// Palmarès carrière (table player_career_stats, cf.
// PlayerCareerStatsController) : réservé aux abonnés comme prediction, donc
// chargé juste après elle dans loadMatch(). Certains joueurs n'ont pas de
// ligne (import LiveTennisAPI encore partiel) — fetchCareerStats renvoie
// alors null sans lever d'erreur, et careerRows masque la carte entière si
// aucun des deux joueurs n'a la moindre donnée.
const careerStatsA = ref(null)
const careerStatsB = ref(null)

// Bilan des confrontations directes entre les deux joueurs de CE match
// précis (table player_head_to_head, cf. PlayerHeadToHeadController) — même
// donnée que celle qui alimente déjà l'axe "H2H" du radar comparatif, mais
// ici sous forme du vrai décompte de victoires plutôt qu'un score normalisé.
// null tant qu'aucune confrontation n'est connue en base (jamais joué l'un
// contre l'autre, ou historique pas encore importé) — la carte est alors
// simplement masquée, jamais un "0-0" trompeur.
const headToHead = ref(null)

// L'endpoint renvoie du JSON brut via Doctrine DBAL (fetchAssociative), donc
// des clés snake_case telles quelles en base (wins_hard, first_in_pct, …) —
// pas de camelCase ici, contrairement aux entités normalisées par API Platform.
async function fetchCareerStats(playerId) {
  try {
    return await api.get(`/api/players/${playerId}/career-stats`)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    console.error(e)
    return null
  }
}

async function fetchHeadToHead(playerId, opponentId) {
  try {
    return await api.get(`/api/players/${playerId}/head-to-head/${opponentId}`)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    console.error(e)
    return null
  }
}

// "Forme du moment" (table player_snapshot, cf. PlayerSnapshotController) :
// les mêmes chiffres qui alimentent déjà EN INTERNE les axes "Service",
// "Retour", "Forme" et "Repos" du radar comparatif (normalisés 1-99 côté
// backend) — ici sous leur vraie valeur (jours, minutes, %, delta Elo), qui
// n'était jusqu'ici visible nulle part.
const snapshotA = ref(null)
const snapshotB = ref(null)

async function fetchSnapshot(playerId) {
  try {
    return await api.get(`/api/players/${playerId}/snapshot`)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    console.error(e)
    return null
  }
}

// "Historique du modèle" (demande CEO du 05/10/2026, relayée par Meshach) :
// parmi tous les pronostics passés ayant reçu une probabilité dans la MÊME
// tranche que celle de ce match précis, quelle proportion du favori désigné
// a effectivement gagné — voir backend/src/State/PredictionCalibrationProvider.php
// (même calcul de tranches que la page /fiabilite, restreint à celle qui
// concerne ce match). Masqué (sampleSize === 0) tant qu'aucun match terminé
// ne tombe encore dans cette tranche, plutôt qu'afficher un taux inventé.
const calibration = ref(null)

async function fetchCalibration(predictionId) {
  try {
    return await api.get(`/api/predictions/${predictionId}/calibration`)
  } catch (e) {
    if (e instanceof ApiError && (e.status === 404 || e.status === 401 || e.status === 403)) return null
    console.error(e)
    return null
  }
}

function pctRow(label, statsA, statsB, key, { higher = true } = {}) {
  const rawA = statsA?.[key]
  const rawB = statsB?.[key]
  const a = rawA != null ? Math.round(rawA * 1000) / 10 : null
  const b = rawB != null ? Math.round(rawB * 1000) / 10 : null
  if (a == null && b == null) return null
  return {
    label,
    valueA: a != null ? `${a}%` : '—',
    valueB: b != null ? `${b}%` : '—',
    rawA: a,
    rawB: b,
    higher,
  }
}

function numberRow(label, statsA, statsB, key, { suffix = '', higher = true, compare = true, signed = false } = {}) {
  const rawA = statsA?.[key] ?? null
  const rawB = statsB?.[key] ?? null
  if (rawA == null && rawB == null) return null
  const fmt = (v) => {
    if (v == null) return '—'
    const n = Math.round(v)
    return signed && n > 0 ? `+${n}${suffix}` : `${n}${suffix}`
  }
  return {
    label,
    valueA: fmt(rawA),
    valueB: fmt(rawB),
    rawA: compare ? rawA : null,
    rawB: compare ? rawB : null,
    higher,
  }
}

const snapshotRows = computed(() => {
  if (!snapshotA.value && !snapshotB.value) return []
  const a = snapshotA.value
  const b = snapshotB.value

  return [
    pctRow('Matchs gagnés récemment', a, b, 'recent_form'),
    numberRow('Dynamique sur les 8 derniers matchs', a, b, 'momentum', { signed: true }),
    numberRow('Repos avant ce match', a, b, 'days_rest', { suffix: ' j', compare: false }),
    numberRow('Minutes jouées (10 derniers jours)', a, b, 'fatigue_minutes', { suffix: ' min', higher: false }),
    pctRow('Victoires contre un mieux classé', a, b, 'upset_rate'),
    pctRow('Victoires contre les gauchers', a, b, 'winrate_vs_left'),
    pctRow('Victoires contre les droitiers', a, b, 'winrate_vs_right'),
    numberRow('Note de service (sur 100)', a, b, 'serve_score'),
    numberRow('Note de retour (sur 100)', a, b, 'return_score'),
  ].filter(Boolean)
})

// Association surface du match → colonnes bilan carrière correspondantes.
// 'indoor' est rapproché de carpet faute d'une colonne indoor dédiée dans
// player_career_stats (hard/clay/grass/carpet seulement).
const SURFACE_CAREER_FIELD = {
  dur: { wins: 'wins_hard', losses: 'losses_hard', label: 'sur dur' },
  terre_battue: { wins: 'wins_clay', losses: 'losses_clay', label: 'sur terre battue' },
  gazon: { wins: 'wins_grass', losses: 'losses_grass', label: 'sur gazon' },
  indoor: { wins: 'wins_carpet', losses: 'losses_carpet', label: 'en indoor' },
}

function winPct(wins, losses) {
  const total = (wins ?? 0) + (losses ?? 0)
  if (!total) return null
  return Math.round((wins / total) * 1000) / 10
}

function recordRow(label, statsA, statsB, winsKey, lossesKey) {
  const wA = statsA?.[winsKey]
  const lA = statsA?.[lossesKey]
  const wB = statsB?.[winsKey]
  const lB = statsB?.[lossesKey]
  const pctA = wA != null && lA != null ? winPct(wA, lA) : null
  const pctB = wB != null && lB != null ? winPct(wB, lB) : null
  if (pctA == null && pctB == null) return null
  return {
    label,
    valueA: pctA != null ? `${wA} V · ${lA} D (${String(pctA).replace('.', ',')} %)` : '—',
    valueB: pctB != null ? `${wB} V · ${lB} D (${String(pctB).replace('.', ',')} %)` : '—',
    rawA: pctA,
    rawB: pctB,
    higher: true,
  }
}

// Formatage lisible (18/11/2026) : les pourcentages arrivent en fraction
// (0.6439) -> "64,4 %", les décimales sont arrondies, virgule française.
function fmtStat(v, { pct = false, decimals = 0 } = {}) {
  if (v == null) return '—'
  let n = Number(v)
  if (pct) {
    if (n <= 1) n *= 100
    return n.toLocaleString('fr-FR', { maximumFractionDigits: 1 }) + ' %'
  }
  return n.toLocaleString('fr-FR', { maximumFractionDigits: decimals })
}

function statRow(label, statsA, statsB, key, { suffix = '', higher = true, pct = false, decimals = 0 } = {}) {
  const rawA = statsA?.[key] ?? null
  const rawB = statsB?.[key] ?? null
  if (rawA == null && rawB == null) return null
  return {
    label,
    valueA: rawA != null ? fmtStat(rawA, { pct, decimals }) + (pct ? '' : suffix) : '—',
    valueB: rawB != null ? fmtStat(rawB, { pct, decimals }) + (pct ? '' : suffix) : '—',
    rawA,
    rawB,
    higher,
  }
}

const careerRows = computed(() => {
  if (!careerStatsA.value && !careerStatsB.value) return []
  const a = careerStatsA.value
  const b = careerStatsB.value
  const rows = [recordRow('Victoires / défaites en carrière', a, b, 'wins', 'losses')]

  const surfaceField = SURFACE_CAREER_FIELD[match.value?.surface]
  if (surfaceField) {
    rows.push(recordRow(`Victoires / défaites ${surfaceField.label}`, a, b, surfaceField.wins, surfaceField.losses))
  }

  rows.push(
    statRow('Titres remportés', a, b, 'titles'),
    statRow('Aces par match', a, b, 'aces_per_match', { decimals: 1 }),
    statRow('Doubles fautes (total carrière)', a, b, 'double_faults', { higher: false }),
    statRow('Premières balles réussies', a, b, 'first_in_pct', { pct: true }),
    statRow('Points gagnés sur 1re balle', a, b, 'first_won_pct', { pct: true }),
    statRow('Points gagnés sur 2e balle', a, b, 'second_won_pct', { pct: true }),
    statRow('Balles de break sauvées', a, b, 'bp_saved_pct', { pct: true }),
  )

  return rows.filter(Boolean)
})

function winsA(row) {
  if (row.rawA == null || row.rawB == null) return false
  return row.higher ? row.rawA > row.rawB : row.rawA < row.rawB
}
function winsB(row) {
  if (row.rawA == null || row.rawB == null) return false
  return row.higher ? row.rawB > row.rawA : row.rawB < row.rawA
}

// Tier list par critère, en remplacement du radar (28/10/2026) — d'abord
// remplacée par un texte en prose (toujours sur demande explicite, le radar
// n'étant pas compris), puis repassée en tier list S/A/B/C/D avec un code
// couleur. Le code couleur lui-même jugé pas assez clair au retour suivant
// ("à la place d'un code couleur, je veux des explications") : les badges
// restent (lettre + score), mais en style NEUTRE (plus de couleur par
// palier), et chaque critère gagne une phrase en clair qui dit concrètement
// qui est devant et de combien — voir dimensionExplanation() ci-dessous.
// Toujours les MÊMES données (prediction.radarProfile), 4e présentation.
// Le classement/Elo réel du joueur n'est volontairement pas répété ici :
// déjà affiché juste au-dessus dans le bandeau versus (.face-off). Le radar
// (RadarChart.vue) reste utilisé ailleurs (back-office, comparateur).
// Description en clair de CE QUE MESURE chaque critère (18/11/2026, "trop
// compliqué à comprendre pour les gens") : affichée sous chaque titre.
const RADAR_DIMENSIONS = [
  { key: 'eloSurface', label: 'Niveau sur cette surface', desc: "Sa note de niveau calculée sur ses résultats sur ce type de terrain." },
  { key: 'forme', label: 'Forme récente', desc: 'Ses victoires et défaites sur les derniers matchs joués.' },
  { key: 'repos', label: 'Repos avant ce match', desc: "Les jours de récupération depuis son dernier match et la fatigue accumulée." },
  { key: 'service', label: 'Service', desc: 'Sa capacité à gagner ses jeux de service (aces, 1res balles, points gagnés).' },
  { key: 'retour', label: 'Retour', desc: "Sa capacité à prendre le service adverse (points gagnés en retour, breaks)." },
  { key: 'h2h', label: 'Confrontations directes', desc: "Le bilan des matchs déjà joués entre ces deux joueurs." },
]

function verdict(nameA, nameB, scoreA, scoreB) {
  const diff = scoreA - scoreB
  if (Math.abs(diff) < 8) return { text: 'Égalité', side: 'eq' }
  return diff > 0 ? { text: `Avantage ${nameA}`, side: 'a' } : { text: `Avantage ${nameB}`, side: 'b' }
}

function lastName(player) {
  return player?.fullName?.split(' ').at(-1) ?? ''
}

// Paliers volontairement larges (5 lettres, pas 10) : une tier list reste
// lisible d'un coup d'œil tant qu'elle n'a pas trop de paliers — le score
// exact sur 100 reste affiché en petit dans le badge pour qui veut le
// détail.
function tierLetter(score) {
  if (score == null) return null
  if (score >= 80) return 'S'
  if (score >= 60) return 'A'
  if (score >= 40) return 'B'
  if (score >= 20) return 'C'
  return 'D'
}

// Une phrase par critère plutôt qu'une couleur à interpréter : dit qui est
// devant, de combien, avec les noms des deux joueurs — jamais juste "C vs D"
// sans contexte.
function dimensionExplanation(nameA, nameB, scoreA, scoreB) {
  const diff = scoreA - scoreB
  if (Math.abs(diff) < 8) {
    return `${nameA} et ${nameB} sont à peu près à égalité sur ce critère.`
  }
  const leader = diff > 0 ? nameA : nameB
  const trailer = diff > 0 ? nameB : nameA
  const magnitude = Math.abs(diff) >= 20 ? 'nettement' : 'légèrement'
  return `${leader} est ${magnitude} devant ${trailer} sur ce critère.`
}

const tierRows = computed(() => {
  if (!match.value || !prediction.value?.radarProfile) return []
  const nameA = lastName(match.value.playerA)
  const nameB = lastName(match.value.playerB)
  return RADAR_DIMENSIONS.map((dim) => {
    const pair = prediction.value.radarProfile[dim.key]
    if (!Array.isArray(pair)) return null
    const [scoreA, scoreB] = pair
    // Barre comparative (31/10/2026, refonte visuelle du bloc — toujours sur
    // demande explicite, "j'aime pas du tout le design") : les deux scores
    // sont normalisés pour occuper ENSEMBLE toute la largeur de la barre
    // (pctA + pctB = 100), pas chacun leur propre 0-100 indépendant — c'est
    // ce qui rend l'écart entre les deux joueurs immédiatement visible en un
    // coup d'œil, sans avoir à comparer deux barres séparées. Repli 50/50
    // si les deux scores sont à 0 (évite une division par zéro, jamais une
    // barre vide/cassée).
    const total = scoreA + scoreB
    const pctA = total > 0 ? (scoreA / total) * 100 : 50
    const pctB = 100 - pctA
    return {
      key: dim.key,
      label: dim.label,
      desc: dim.desc,
      verdict: verdict(nameA, nameB, scoreA, scoreB),
      scoreA,
      scoreB,
      pctA,
      pctB,
      tierA: tierLetter(scoreA),
      tierB: tierLetter(scoreB),
      explanation: dimensionExplanation(nameA, nameB, scoreA, scoreB),
    }
  }).filter(Boolean)
})

const justPaid = ref(route.query.paiement === 'reussi')
const activating = ref(false)

async function loadMatch() {
  try {
    match.value = await api.get(`/api/tennis_matches/${props.id}`)
    forbidden.value = false

    if (match.value.prediction) {
      prediction.value = await api.get(`/api/predictions/${match.value.prediction.id}`)

      const [statsA, statsB, h2h, snapA, snapB, calib] = await Promise.all([
        fetchCareerStats(match.value.playerA.id),
        fetchCareerStats(match.value.playerB.id),
        fetchHeadToHead(match.value.playerA.id, match.value.playerB.id),
        fetchSnapshot(match.value.playerA.id),
        fetchSnapshot(match.value.playerB.id),
        fetchCalibration(match.value.prediction.id),
      ])
      careerStatsA.value = statsA
      careerStatsB.value = statsB
      headToHead.value = h2h
      snapshotA.value = snapA
      snapshotB.value = snapB
      calibration.value = calib
    }
  } catch (e) {
    if (e instanceof ApiError && (e.status === 401 || e.status === 403)) {
      forbidden.value = true
    } else {
      console.error(e)
    }
  }
}

// Ce qui doit se passer une fois l'écran "versus" terminé (ou immédiatement
// s'il n'a jamais été affiché, cas prefers-reduced-motion) : inchangé pour
// le retour de paiement, mais la popup "débloquer l'analyse complète"
// remplace désormais l'ouverture automatique de paywallOpen — voir
// showUnlockPopup plus haut.
//
// Migration Stripe -> Whop (fin septembre 2026) : le cas "paiement juste
// confirmé mais pas encore connecté" a disparu — le paiement exige
// désormais d'être connecté AVANT de payer (voir PaywallModal.vue et
// CheckoutSessionController côté backend), donc `justPaid` implique
// toujours `auth.isAuthenticated`. Seul reste le cas normal : le webhook
// Whop met un court instant à activer l'abonnement côté backend, on
// réessaie donc une fois après un délai plutôt que d'afficher directement
// "accès refusé" juste après un paiement pourtant confirmé.
function afterVersusIntro() {
  if (justPaid.value && forbidden.value) {
    activating.value = true
    setTimeout(async () => {
      await loadMatch()
      activating.value = false
    }, 3000)
  } else if (forbidden.value) {
    // 13/11/2026 (sur demande explicite) : la popup "débloque l'analyse
    // complète" s'ouvre maintenant sur TOUS les matchs verrouillés, qu'ils
    // soient à venir, en cours ou terminés (avant : seulement les matchs pas
    // encore joués, voir le commentaire du 06/11/2026 ci-dessous). Pas de
    // changement pour les abonnés ni pour le match offert (forbidden = false).
    // Popup plein écran réservée aux matchs PAS encore joués (06/11/2026,
    // sur demande explicite "sur les images [cartes de victoires de la
    // semaine] quand je clique ça met juste l'image du vainqueur sans les
    // analyses, pas de popup qui bloque tout") : pour un match terminé, le
    // résultat (vainqueur, score — voir la carte "résultat" juste au-dessus
    // dans le template) est déjà public et n'a rien à cacher, seule
    // l'analyse (comparatif, confiance du modèle) reste réservée aux
    // abonnés. On laisse donc simplement la carte repliée inline
    // (.unlock-inline juste en dessous) s'afficher directement, sans
    // popup ouverte d'elle-même par-dessus le résultat — contrairement à un
    // match pas encore joué, où le pronostic LUI-MÊME est le contenu à
    // vendre et mérite l'invitation immédiate (comportement d'origine,
    // inchangé ici).
    // 17/11/2026 (sur demande explicite "quand on analyse un match je veux
    // qu'on soit directement renvoyé sur la page de paiement") : on ouvre
    // directement le popup de paiement (PaywallModal) au lieu de passer
    // d'abord par l'annonce "Débloque l'analyse complète" (showUnlockPopup,
    // gardée dans le template mais plus ouverte automatiquement).
    // 21/11/2026 (démo Visifoot) : d'abord l'écran « Tu n'as accès qu'à 15 %
    // de notre analyse » (on y fait défiler la page), et c'est son bouton qui
    // ouvre « Tu veux voir l'analyse complète ? » puis les formules.
    setTimeout(() => {
      document.querySelector('.lock-teaser')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    }, 150)
  }
}

onMounted(async () => {
  freeSampleStore.fetchFreeSampleMatch()
  await loadMatch()
  loading.value = false

  // Écran "versus" (16/09/2026) : uniquement si le match a bien pu être
  // chargé, et jamais pour prefers-reduced-motion — dans ce cas la suite
  // s'enchaîne immédiatement, sans attente artificielle.
  // (19/11/2026 : l'ancien raccourci autoPaywall=1 n'existe plus — après
  // connexion depuis une analyse, on passe désormais par /matchs.)
  if (match.value && !prefersReducedMotion()) {
    showVersusIntro.value = true
    setTimeout(() => {
      showVersusIntro.value = false
      afterVersusIntro()
    }, 4000)  // versus affiché 4 s (18/11/2026)
  } else {
    afterVersusIntro()
  }
})
</script>

<template>
  <div class="detail">
    <a class="back" @click="router.push('/matchs')"><span class="arrow">←</span> Retour au tableau des matchs</a>

    <p v-if="loading" class="state-msg">Chargement…</p>

    <template v-else-if="match">
      <!-- Mise en scène "versus" (16/09/2026, sur demande explicite) : les
           deux joueurs face à face pendant un court instant avant que le
           reste de la page (confrontation détaillée, puis analyse ou son
           déblocage) ne se révèle. Voir showVersusIntro dans le script pour
           la durée et le cas prefers-reduced-motion. -->
      <!-- Écran "versus" façon visuel Head-to-Head ATP (18/11/2026) : stade
           flouté en bleu glacier, deux joueurs détourés dos à dos en haut,
           cadre fin "HEAD-TO-HEAD" avec le score (ou VS) et trois lignes de
           stats symétriques. Format 9:16 centré. -->
      <div v-if="showVersusIntro" class="hh" role="img" :aria-label="`${match.playerA.fullName} contre ${match.playerB.fullName}`">
        <div class="hh-stage" aria-hidden="true">
          <div class="hh-player hh-player--a" :class="{ 'is-cutout': showPhoto(match.playerA) && !cutoutMissing[match.playerA.id] }">
            <img v-if="showPhoto(match.playerA)" class="hh-main" :src="versusPhoto(match.playerA)" alt="" @error="onCutoutError(match.playerA)" />
            <span v-else>{{ lastName(match.playerA) }}</span>
          </div>
          <div class="hh-player hh-player--b" :class="{ 'is-cutout': showPhoto(match.playerB) && !cutoutMissing[match.playerB.id] }">
            <img v-if="showPhoto(match.playerB)" class="hh-main" :src="versusPhoto(match.playerB)" alt="" @error="onCutoutError(match.playerB)" />
            <span v-else>{{ lastName(match.playerB) }}</span>
          </div>

          <div class="hh-frame-top"></div>
          <div class="hh-pill">Head-to-head</div>
          <div class="hh-score">{{ versusH2H || 'VS' }}</div>

          <div class="hh-stats">
            <div v-for="row in versusStats" :key="row.label" class="hh-row">
              <b>{{ row.a }}</b>
              <span>{{ row.label }}</span>
              <b>{{ row.b }}</b>
            </div>
          </div>
          <div class="hh-frame-bottom"></div>

          <div class="hh-progress"><span></span></div>
        </div>
      </div>

      <template v-else>
      <!-- Tournoi/round (11/09/2026) : déjà affichés sur MatchCard.vue (liste
           /matchs) depuis le début, jamais repris ici — un oubli, pas un
           choix. Placés en ligne au-dessus de la carte plutôt qu'ajoutés aux
           badges déjà positionnés en absolu dans .face-off (circuit-badge
           centré, surface-badge à droite) : un nom de tournoi long
           entrerait en collision avec eux, alors qu'une ligne simple
           au-dessus n'a pas cette contrainte. -->
      <!-- Repli (19/09/2026) : masque le round quand il est vide ou vaut
           "?" (voir même correctif sur MatchCard.vue). -->
      <p class="match-meta">
        <RouterLink :to="{ name: 'tournament-detail', params: { name: match.tournamentName } }" class="tournament-link">{{ match.tournamentName }}</RouterLink>
        {{ match.round && match.round !== '?' ? ' · ' + match.round : '' }}
      </p>

      <!-- Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
           CE match précis est accessible en analyse complète sans compte ni
           abonnement SEULEMENT s'il est celui assigné à ce visiteur (voir
           stores/freeSample.js) — ce bandeau explique pourquoi, pour qu'un
           visiteur ne pense pas à un bug ou à une faille, puis l'incite vers
           les formules. -->
      <div v-if="freeSampleStore.match?.id === match.id" class="free-sample-banner">
        <span class="fsb-tag">Analyse gratuite</span>
        <span class="fsb-text">On t'offre l'analyse complète de ce match pour que tu juges par toi-même — les autres matchs restent réservés aux abonnés.</span>
      </div>

      <!-- Face-off (11/09/2026) : masqué une fois le match terminé, sur
           demande explicite — "enlève ce qui est en bleu en haut quand le
           match est terminé, garde juste l'image du joueur qui a gagné".
           Reste affiché pour 'scheduled'/'live' (avant/pendant le match,
           la confrontation des deux joueurs a du sens), remplacé par
           .result-showcase juste en dessous une fois 'finished'/'walkover'. -->
      <div
        v-if="(match.status === 'scheduled' || match.status === 'live') && !forecastFavorite"
        class="card face-off"
        :style="surfaceCardVars(match.surface)"
      >
        <TourBadge :tour="match.playerA.tour" on-dark class="circuit-badge" />
        <span class="surface-badge">{{ surfaceLabel(match.surface) }}</span>
        <div class="player player-left">
          <div class="avatar" :class="{ 'is-favorite': isFavorite(match.playerA) }" :style="!showPhoto(match.playerA) ? avatarGradient(match.playerA.fullName) : null">
            <img
              v-if="showPhoto(match.playerA)"
              :src="match.playerA.photoUrl"
              class="avatar-photo"
              alt=""
              loading="lazy"
              @error="onPhotoError(match.playerA.id)"
            />
            <span v-else class="avatar-initials">{{ initials(match.playerA.fullName) }}</span>
            <img
              v-if="flagUrl(match.playerA.countryCode)"
              :src="flagUrl(match.playerA.countryCode)"
              class="avatar-flag"
              alt=""
              loading="lazy"
              @error="$event.target.style.display = 'none'"
            />
          </div>
          <div class="name">
            <RouterLink :to="{ name: 'player-profile', params: { id: match.playerA.id } }" class="player-name-link">{{ match.playerA.fullName }}</RouterLink>
            <svg v-if="match.winner?.id === match.playerA.id" class="winner-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-label="Vainqueur">
              <circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.22" />
              <path d="M7 12.5l3 3 7-7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
          <div class="rank">N°{{ match.playerA.atpWtaRank }} mondial</div>
          <div class="chips">
            <span v-if="eloForSurface(match.playerA, match.surface) != null" class="chip">Elo {{ Math.round(eloForSurface(match.playerA, match.surface)) }}</span>
            <span v-if="handLabel(match.playerA.dominantHand)" class="chip">{{ handLabel(match.playerA.dominantHand) }}</span>
          </div>
        </div>

        <div class="mid">
          <template v-if="match.prediction?.favoritePlayer">
            <div class="vslabel">PROBABILITÉ</div>
            <ProbabilityGauge
              :probability="match.prediction.probabilityFavorite"
              :label="match.prediction.favoritePlayer.fullName.split(' ').at(-1) + ' favori'"
            />
          </template>
          <div v-else class="vs-plain">VS</div>

          <!-- Score réel (voir ml-service/update_match_results.py,
               11/09/2026) : donnée publique, affichée à tout le monde y
               compris hors abonnement (comme le statut "Terminé" déjà
               visible sur MatchCard.vue) — jamais conditionnée à
               `prediction`, contrairement au reste de cette carte. -->
          <div v-if="match.status !== 'scheduled' && match.scoreText" class="final-score">
            <span class="final-score-label">{{ match.status === 'walkover' ? 'Forfait' : 'Score final' }}</span>
            <span class="final-score-text">{{ match.scoreText }}</span>
          </div>
        </div>

        <div class="player player-right">
          <div class="avatar" :class="{ 'is-favorite': isFavorite(match.playerB) }" :style="!showPhoto(match.playerB) ? avatarGradient(match.playerB.fullName) : null">
            <img
              v-if="showPhoto(match.playerB)"
              :src="match.playerB.photoUrl"
              class="avatar-photo"
              alt=""
              loading="lazy"
              @error="onPhotoError(match.playerB.id)"
            />
            <span v-else class="avatar-initials">{{ initials(match.playerB.fullName) }}</span>
            <img
              v-if="flagUrl(match.playerB.countryCode)"
              :src="flagUrl(match.playerB.countryCode)"
              class="avatar-flag"
              alt=""
              loading="lazy"
              @error="$event.target.style.display = 'none'"
            />
          </div>
          <div class="name">
            <RouterLink :to="{ name: 'player-profile', params: { id: match.playerB.id } }" class="player-name-link">{{ match.playerB.fullName }}</RouterLink>
            <svg v-if="match.winner?.id === match.playerB.id" class="winner-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" aria-label="Vainqueur">
              <circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.22" />
              <path d="M7 12.5l3 3 7-7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
          </div>
          <div class="rank">N°{{ match.playerB.atpWtaRank }} mondial</div>
          <div class="chips">
            <span v-if="eloForSurface(match.playerB, match.surface) != null" class="chip">Elo {{ Math.round(eloForSurface(match.playerB, match.surface)) }}</span>
            <span v-if="handLabel(match.playerB.dominantHand)" class="chip">{{ handLabel(match.playerB.dominantHand) }}</span>
          </div>
        </div>
      </div>

      <!-- Vitrine "pronostic" (06/11/2026, sur demande explicite) : même
           bannière plein cadre que .result-showcase (voir son commentaire
           juste en dessous pour l'historique du design), mais pour un match
           PAS encore joué — la photo mise en avant est celle du joueur
           FAVORI donné par le modèle, pas un "vainqueur" qui n'existe pas
           encore. Remplace entièrement .face-off (double portrait + jauge,
           "je veux que ça mette direct l'image du joueur qui a gagner et
           pas ça") dès qu'une prédiction existe pour ce match — voir
           forecastFavorite dans le script. Affichée aussi bien pour
           'scheduled' que 'live' : le pronostic d'avant-match reste le même
           pendant le match (pas de ré-analyse en direct). -->
      <div v-if="(match.status === 'scheduled' || match.status === 'live') && forecastFavorite" class="result-showcase">
        <div class="result-hairline"></div>
        <div class="result-bg">
          <img
            v-if="showPhoto(forecastFavorite)"
            :src="forecastFavorite.photoUrl"
            class="result-photo"
            alt=""
            loading="lazy"
            @error="onPhotoError(forecastFavorite.id)"
          />
          <div v-else class="result-photo result-photo-fallback" :style="avatarGradient(forecastFavorite.fullName)">
            <span class="result-ghost-initials">{{ initials(forecastFavorite.fullName) }}</span>
          </div>
        </div>
        <div class="result-duo"></div>
        <div class="result-glow result-glow-a"></div>
        <div class="result-glow result-glow-b"></div>
        <div class="result-vignette"></div>
        <div class="result-grain"></div>
        <div class="result-shine"></div>

        <img
          v-if="flagUrl(forecastFavorite.countryCode)"
          :src="flagUrl(forecastFavorite.countryCode)"
          class="result-flag"
          alt=""
          loading="lazy"
          @error="$event.target.style.display = 'none'"
        />
        <span class="result-brand">TENNLY</span>

        <div class="result-inner">
          <div class="result-body">
            <div class="result-top-row">
              <span class="result-eyebrow">{{ match.status === 'live' ? 'Match en cours' : 'Analyse avant-match' }}</span>
              <span v-if="forecastProbabilityPct != null" class="result-pronostic confirmed">{{ forecastProbabilityPct }}% de chances données par notre modèle</span>
            </div>
            <h2 class="result-winner">
              <RouterLink :to="{ name: 'player-profile', params: { id: forecastFavorite.id } }" class="player-name-link">{{ forecastFavorite.fullName }}</RouterLink>
            </h2>
            <p v-if="forecastOpponent" class="result-sub">
              face à <RouterLink :to="{ name: 'player-profile', params: { id: forecastOpponent.id } }" class="player-name-link">{{ forecastOpponent.fullName }}</RouterLink>
            </p>

            <div class="result-meta">
              <RouterLink :to="{ name: 'tournament-detail', params: { name: match.tournamentName } }" class="tournament-link">{{ match.tournamentName }}</RouterLink>
              {{ match.round && match.round !== '?' ? ' · ' + match.round : '' }} · {{ surfaceLabel(match.surface) }}
            </div>
          </div>
        </div>

        <div class="result-scrollcue" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
      </div>

      <!-- Carte "résultat" — refonte complète (09/09/2026), suite au retour
           tranché de l'utilisateur sur la version précédente (terrain SVG
           "deux tons" + photo encadrée à gauche fondue au mask-image) :
           "enlève moi ce fond bleu et ce carré moche et met un fond qui
           prend toute la page avec un effet wow et des animations". Deux
           défauts diagnostiqués dans cette version précédente : (1) la
           photo n'était fondue que sur UN bord (mask-image horizontal ou
           vertical) — comme les photos joueurs sont souvent recadrées sur
           un fond studio uni, les 3 autres bords restaient nets, d'où le
           "carré" ; (2) le fond était coloré par surfaceCardVars(surface),
           très bleu pour le dur (#04213f → #0071e3), et dominait toute la
           carte malgré le voile.
           Nouvelle approche : la photo devient le fond PLEIN CADRE de toute
           la carte (aucun cadre séparé => plus aucun bord net possible), la
           couleur de surface n'est plus utilisée ICI DU TOUT — seul
           l'accent citron vert de la marque (--lime) ponctue le visuel, sur
           un voile neutre quasi-noir. La carte casse volontairement la
           mise en page (pleine largeur d'écran, technique
           margin:calc(50%-50vw), voir .result-showcase) pour un effet
           bannière immersif plutôt qu'une carte de plus dans la colonne.
           Animations (désactivées si prefers-reduced-motion) : zoom lent
           de la photo (Ken Burns), reveal du texte en cascade, halos qui
           respirent, reflet qui balaie la carte une fois au chargement.
           Affichée UNIQUEMENT une fois le match réellement terminé — voir
           matchLoser/resultSets dans le script. -->
      <div v-if="match.status !== 'scheduled' && match.winner" class="result-showcase">
        <div class="result-hairline"></div>
        <div class="result-bg">
          <img
            v-if="showPhoto(match.winner)"
            :src="match.winner.photoUrl"
            class="result-photo"
            alt=""
            loading="lazy"
            @error="onPhotoError(match.winner.id)"
          />
          <div v-else class="result-photo result-photo-fallback" :style="avatarGradient(match.winner.fullName)">
            <span class="result-ghost-initials">{{ initials(match.winner.fullName) }}</span>
          </div>
        </div>
        <div class="result-duo"></div>
        <div class="result-glow result-glow-a"></div>
        <div class="result-glow result-glow-b"></div>
        <div class="result-vignette"></div>
        <div class="result-grain"></div>
        <div class="result-shine"></div>

        <img
          v-if="flagUrl(match.winner.countryCode)"
          :src="flagUrl(match.winner.countryCode)"
          class="result-flag"
          alt=""
          loading="lazy"
          @error="$event.target.style.display = 'none'"
        />
        <span class="result-brand">TENNLY</span>

        <div class="result-inner">
          <div class="result-body">
            <div class="result-top-row">
              <span class="result-eyebrow">{{ match.status === 'walkover' ? 'Victoire par forfait' : 'Match terminé' }}</span>
              <span v-if="resultPronostic" class="result-pronostic is-final" :class="resultPronostic.tone">{{ resultPronostic.label }}</span>
            </div>
            <h2 class="result-winner">
              <RouterLink :to="{ name: 'player-profile', params: { id: match.winner.id } }" class="player-name-link">{{ match.winner.fullName }}</RouterLink>
            </h2>
            <p v-if="matchLoser" class="result-sub">
              bat <RouterLink :to="{ name: 'player-profile', params: { id: matchLoser.id } }" class="player-name-link">{{ matchLoser.fullName }}</RouterLink>
            </p>

            <div v-if="resultSets.length" class="result-sets-wrap">
              <span class="result-sets-label">Sets</span>
              <div class="result-sets">
                <span
                  v-for="(s, i) in resultSets"
                  :key="i"
                  class="result-set-pill"
                  :class="{ won: s.wonByWinner === true, lost: s.wonByWinner === false }"
                >{{ s.text }}</span>
              </div>
            </div>
            <p v-else-if="match.scoreText" class="result-sub">{{ match.scoreText }}</p>

            <div class="result-meta">
              <RouterLink :to="{ name: 'tournament-detail', params: { name: match.tournamentName } }" class="tournament-link">{{ match.tournamentName }}</RouterLink>
              {{ match.round && match.round !== '?' ? ' · ' + match.round : '' }} · {{ surfaceLabel(match.surface) }}
            </div>
          </div>
        </div>

        <div class="result-scrollcue" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
      </div>

      <div v-if="forbidden && activating" class="card locked">
        <div class="lock-icon">⏳</div>
        <p>Paiement reçu, activation de ton abonnement en cours…</p>
      </div>

      <!-- Carte repliée inline (16/09/2026). Deux rôles selon le statut du
           match (voir afterVersusIntro) : pour un match PAS encore joué,
           simple repli — la vraie invitation vit dans la popup plein écran
           qui s'ouvre toute seule après l'écran versus, ce lien reste juste
           au cas où le visiteur la ferme sans agir, pour ne pas le laisser
           bloqué sans moyen de la rouvrir. Pour un match déjà TERMINÉ
           (06/11/2026, sur demande explicite), c'est l'inverse : aucune
           popup ne s'ouvre d'elle-même (le résultat au-dessus est déjà
           public), cette carte repliée est donc l'affichage normal et
           principal, pas un simple repli. -->
      <!-- Aperçu verrouillé (21/11/2026, démo Visifoot) : faux contenu flouté
           (purement décoratif, aucune donnée), part visible réelle et bouton
           qui ouvre « Tu veux voir l'analyse complète ? ». -->
      <div v-else-if="forbidden" class="lock-teaser">
        <div class="lock-ghost" aria-hidden="true">
          <div class="lock-ghost-card">
            <span class="g-title"></span>
            <span class="g-bar g-bar--a"></span>
            <span class="g-bar g-bar--b"></span>
            <span class="g-bar g-bar--c"></span>
          </div>
          <div class="lock-ghost-card">
            <span class="g-title"></span>
            <span class="g-ring"></span>
            <span class="g-bar g-bar--b"></span>
          </div>
          <div class="lock-ghost-card">
            <span class="g-title"></span>
            <span class="g-bar g-bar--c"></span>
            <span class="g-bar g-bar--a"></span>
          </div>
        </div>
        <div class="lock-panel">
          <h3>Tu n’as accès qu’à <b>{{ visibleShare }} %</b> de notre analyse</h3>
          <div class="lock-progress" aria-hidden="true"><i :style="{ width: visibleShare + '%' }"></i></div>
          <p>L’analyse complète contient les probabilités de victoire, le comparatif sur 6 critères, la forme des joueurs et la fiabilité du modèle.</p>
          <button type="button" class="lock-cta" @click="openUnlock">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2.5" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
            {{ auth.isStarter && !dailyUsed ? 'Utiliser mon analyse du jour' : "Débloquer l'analyse complète" }}
          </button>
        </div>
      </div>

      <template v-else-if="prediction">
        <div class="card tier-card">
          <h3>Tout ce qu'on analyse, critère par critère</h3>
          <p class="sub duel-intro">Pour chaque match, notre analyse compare les deux joueurs sur ces 6 critères. La barre montre qui domine.</p>
          <div class="sub duel-legend">
            <span class="duel-legend-item"><span class="duel-legend-dot a"></span>{{ lastName(match.playerA) }}</span>
            <span class="duel-legend-item"><span class="duel-legend-dot b"></span>{{ lastName(match.playerB) }}</span>
          </div>
          <div class="duel-list">
            <div v-for="row in tierRows" :key="row.key" class="duel-row">
              <div class="duel-row-top">
                <span class="duel-label">{{ row.label }}</span>
                <span class="duel-verdict" :class="row.verdict.side">{{ row.verdict.text }}</span>
              </div>
              <p class="duel-desc">{{ row.desc }}</p>
              <div class="duel-bar">
                <div class="duel-fill a" :style="{ width: row.pctA + '%' }"></div>
                <div class="duel-fill b" :style="{ width: row.pctB + '%' }"></div>
              </div>
              <p class="duel-explain">{{ row.explanation }}</p>
            </div>
          </div>
        </div>

        <div v-if="snapshotRows.length" class="card">
          <h3>Forme du moment</h3>
          <div class="stats-table-wrap">
            <table class="stats-table">
              <thead>
                <tr>
                  <th class="th-a">{{ match.playerA.fullName.split(' ').at(-1) }}</th>
                  <th></th>
                  <th class="th-b">{{ match.playerB.fullName.split(' ').at(-1) }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in snapshotRows" :key="row.label">
                  <td :class="{ win: winsA(row) }">{{ row.valueA }}</td>
                  <td class="label">{{ row.label }}</td>
                  <td :class="{ win: winsB(row) }">{{ row.valueB }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="headToHead && headToHead.wins_player + headToHead.wins_opponent > 0" class="card h2h-card">
          <h3>Face-à-face</h3>
          <div class="h2h-row">
            <div class="h2h-score" :class="{ lead: headToHead.wins_player > headToHead.wins_opponent }">
              <span class="h2h-number">{{ headToHead.wins_player }}</span>
              <span class="h2h-name">{{ match.playerA.fullName.split(' ').at(-1) }}</span>
              <span v-if="headToHead.wins_player > headToHead.wins_opponent" class="h2h-lead-tag">En tête</span>
            </div>
            <span class="h2h-sep">—</span>
            <div class="h2h-score" :class="{ lead: headToHead.wins_opponent > headToHead.wins_player }">
              <span class="h2h-number">{{ headToHead.wins_opponent }}</span>
              <span class="h2h-name">{{ match.playerB.fullName.split(' ').at(-1) }}</span>
              <span v-if="headToHead.wins_opponent > headToHead.wins_player" class="h2h-lead-tag">En tête</span>
            </div>
          </div>
        </div>

        <div v-if="careerRows.length" class="card career-card">
          <h3>Statistiques en carrière</h3>
          <p class="sub career-note">En gras : le joueur le meilleur sur la ligne. « — » : donnée pas encore disponible.</p>
          <div class="stats-table-wrap">
            <table class="stats-table">
              <thead>
                <tr>
                  <th class="th-a">{{ match.playerA.fullName.split(' ').at(-1) }}</th>
                  <th></th>
                  <th class="th-b">{{ match.playerB.fullName.split(' ').at(-1) }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in careerRows" :key="row.label">
                  <td :class="{ win: winsA(row) }">{{ row.valueA }}</td>
                  <td class="label">{{ row.label }}</td>
                  <td :class="{ win: winsB(row) }">{{ row.valueB }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="card why">
          <h3>Pourquoi cette analyse ?</h3>
          <div class="sub">Chaque ligne indique le joueur qu'elle avantage, pas seulement le constat.</div>
          <ul class="factors">
            <li v-for="(factor, i) in prediction.explanationFactors" :key="i" :class="factor.tone">
              <span class="tag" :class="factor.tone === 'warn' ? 'warn' : 'ok'">{{ factor.tone === 'warn' ? '!' : '✓' }}</span>
              <span class="factor-text">
                {{ factor.label }}
                <b class="factor-favors">— avantage {{ (factor.favors === 'A' ? match.playerA.fullName : match.playerB.fullName).split(' ').at(-1) }}</b>
              </span>
            </li>
          </ul>
        </div>

        <!-- "Historique du modèle" (05/10/2026, demande CEO) : voir
             calibration/fetchCalibration dans le script. Masquée tant que
             l'échantillon est nul (sampleSize === 0), jamais un taux
             inventé pour une tranche de probabilité sans historique. -->
        <div v-if="calibration && calibration.sampleSize > 0" class="card calibration-card">
          <h3>Historique du modèle</h3>
          <p class="calibration-sentence">
            Sur <b>{{ calibration.sampleSize }}</b> match{{ calibration.sampleSize > 1 ? 's' : '' }} ayant reçu une probabilité de
            <b>{{ calibration.rangeLabel }}</b>, le joueur désigné favori a gagné <b>{{ calibration.actualWinRate }}%</b> des fois.
          </p>
        </div>
      </template>
      </template>
    </template>
  </div>

  <UnlockSheet :open="unlockSheet" :match="match" @close="unlockSheet = false" @unlock="goToPlans" />
  <PaywallModal :open="paywallOpen" @close="paywallOpen = false" />

  <!-- Formule Starter (21/11/2026) : analyse du jour. -->
  <div v-if="starterSheet" class="unlock-overlay" @click.self="starterSheet = false">
    <div class="unlock-modal starter-modal" role="dialog" aria-modal="true" aria-labelledby="starter-title">
      <button type="button" class="starter-close" aria-label="Fermer" @click="starterSheet = false">✕</button>
      <img src="/logo-mark.png" alt="" class="starter-ball" />
      <template v-if="!dailyUsed">
        <h3 id="starter-title" class="starter-title">Ton analyse <b>du jour</b></h3>
        <p class="starter-text">
          Avec Starter, tu as <b>1 analyse complète par jour</b>. Utilise-la sur
          <b>{{ match ? `${lastName(match.playerA)} – ${lastName(match.playerB)}` : 'ce match' }}</b> ?
          Il restera débloqué ensuite.
        </p>
        <p v-if="starterError" class="starter-error" role="alert">{{ starterError }}</p>
        <button type="button" class="unlock-modal-cta" :disabled="starterBusy" @click="useDailyAnalysis">
          {{ starterBusy ? 'Déblocage…' : 'Débloquer ce match' }}
        </button>
      </template>
      <template v-else>
        <h3 id="starter-title" class="starter-title">Analyse du jour <b>déjà utilisée</b></h3>
        <p class="starter-text">
          Tu as déjà débloqué un match aujourd’hui. La prochaine analyse se débloque <b>demain</b>.
          <RouterLink v-if="auth.todayUnlockMatchId" class="starter-link" :to="{ name: 'match-detail', params: { id: auth.todayUnlockMatchId } }" @click="starterSheet = false">
            Revoir le match débloqué →
          </RouterLink>
        </p>
      </template>
      <button type="button" class="unlock-modal-already starter-upgrade" @click="starterSheet = false; paywallOpen = true">
        Passer en Pro · analyses illimitées
      </button>
    </div>
  </div>

  <!-- Popup "affiche" (16/09/2026) : une seule affiche (icône + message en
       gros), pas un formulaire — voir showUnlockPopup dans le script pour
       le pourquoi. Son bouton ouvre le vrai popup de paiement
       (paywallOpen) plutôt que de dupliquer les formules ici.
       Croix + fermeture au clic extérieur retirées (19/09/2026, sur demande
       explicite) : le visiteur bloqué doit choisir "S'abonner" ou
       "Déjà abonné ? Se connecter" plutôt que de pouvoir fermer ce popup
       sans rien faire. -->
  <div v-if="showUnlockPopup" class="unlock-overlay">
    <div class="unlock-modal">
      <div class="unlock-poster">
        <!-- Cadenas remplacé par le logo (17/09/2026, demande explicite),
             avec une animation "rebond" plutôt que le pulse précédent, pour
             évoquer une vraie balle de tennis qui rebondit. -->
        <img src="/logo-mark.png" alt="" class="unlock-poster-icon" />
        <h3 class="unlock-poster-text">Débloque<br />l'analyse<br />complète</h3>
      </div>
      <button class="unlock-modal-cta" @click="showUnlockPopup = false; paywallOpen = true">S'abonner</button>
      <a v-if="!auth.isAuthenticated" class="unlock-modal-already" @click="showUnlockPopup = false; goToLogin()">Déjà abonné ? Se connecter</a>
    </div>
  </div>
</template>

<style scoped>
/* Noms de joueur / tournoi rendus cliquables (05/10/2026, demande CEO
   relayée par Meshach : "chaque tournois"/"chaque joueur" cliquable) — on
   garde l'apparence exacte du texte existant (couleur héritée, pas de
   soulignement par défaut) et on ajoute juste l'affordance au survol, pour
   ne rien changer visuellement par défaut sur ces cartes déjà en place. */
.player-name-link,
.tournament-link {
  color: inherit;
  text-decoration: none;
}
.player-name-link:hover,
.tournament-link:hover {
  text-decoration: underline;
}

.calibration-sentence {
  font-size: 14px;
  line-height: 1.55;
  color: var(--grey);
  margin: 0;
}
.calibration-sentence b {
  color: var(--ink);
}

.detail {
  padding: 24px 0 60px;
}

@keyframes fadeUp {
  from {
    opacity: 0;
    transform: translateY(16px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
@media (prefers-reduced-motion: reduce) {
  * {
    animation-duration: 0.001ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.001ms !important;
  }
  .player-left,
  .player-right,
  .mid {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}

.back {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--grey);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  margin-bottom: 24px;
  transition: color 0.15s ease;
}
.back:hover {
  color: var(--ink);
}
.back .arrow {
  transition: transform 0.15s ease;
}
.back:hover .arrow {
  transform: translateX(-3px);
}

.state-msg {
  color: var(--grey);
  font-size: 14px;
}

.card {
  padding: 28px;
  margin-bottom: 18px;
  animation: fadeUp 0.5s ease both;
}
/* Léger relief au survol (passe "premium", 11/09/2026) — même langage que
   HomeView.vue/MatchesView.vue/ModelReliabilityView.vue. Exclue .face-off :
   cette carte a déjà sa propre ombre teintée par surface (surface-shadow),
   qu'une ombre neutre générique affadirait plutôt que sublimerait. */
.card:not(.face-off) {
  transition:
    box-shadow 0.35s var(--ease-premium),
    transform 0.35s var(--ease-premium);
}
.card:not(.face-off):hover {
  box-shadow: var(--shadow-elevated);
  transform: translateY(-2px);
}

.face-off {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  display: grid;
  grid-template-columns: 1fr 200px 1fr;
  gap: 24px;
  align-items: center;
  padding: 36px;
  color: #fff;
  background:
    radial-gradient(130% 160% at 50% -20%, var(--surface-glow) 0%, transparent 60%),
    linear-gradient(135deg, var(--surface-from), var(--surface-to));
  --card: rgba(255, 255, 255, 0.16);
  --green: var(--lime);
  box-shadow: 0 22px 44px -18px var(--surface-shadow);
  animation: cardIn 0.6s var(--ease-premium) both;
}
@keyframes cardIn {
  from {
    opacity: 0;
    transform: translateY(10px) scale(0.98);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}
/* Entrée en scène des deux joueurs (passe "premium", 11/09/2026) : chacun
   glisse depuis son côté plutôt que d'apparaître d'un bloc avec le reste de
   .face-off — un léger effet "confrontation" plus marqué que le simple
   fondu déjà porté par cardIn sur la carte entière. */
.player-left {
  animation: slideInLeft 0.7s var(--ease-premium) 0.08s both;
}
.player-right {
  animation: slideInRight 0.7s var(--ease-premium) 0.14s both;
}
.mid {
  animation: midFadeIn 0.6s var(--ease-premium) 0.2s both;
}
@keyframes slideInLeft {
  from {
    opacity: 0;
    transform: translateX(-22px);
  }
  to {
    opacity: 1;
    transform: translateX(0);
  }
}
@keyframes slideInRight {
  from {
    opacity: 0;
    transform: translateX(22px);
  }
  to {
    opacity: 1;
    transform: translateX(0);
  }
}
@keyframes midFadeIn {
  from {
    opacity: 0;
    transform: translateY(8px) scale(0.96);
  }
  to {
    opacity: 1;
    transform: none;
  }
}
.face-off::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 0;
  opacity: 0.07;
  background-image: repeating-linear-gradient(115deg, #fff 0 1.5px, transparent 1.5px 26px);
  pointer-events: none;
}
.circuit-badge {
  position: absolute;
  top: 14px;
  left: 50%;
  transform: translateX(-50%);
  z-index: 2;
}
.surface-badge {
  position: absolute;
  top: 16px;
  right: 20px;
  z-index: 2;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  padding: 4px 11px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.16);
}
.player {
  position: relative;
  z-index: 2;
  text-align: center;
}
.avatar {
  position: relative;
  width: 88px;
  height: 88px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  margin: 0 auto 14px;
  box-shadow:
    inset 0 0 0 2px rgba(255, 255, 255, 0.22),
    0 8px 20px rgba(0, 0, 0, 0.3);
  transition:
    transform 0.4s var(--ease-premium),
    box-shadow 0.4s var(--ease-premium);
}
.player:hover .avatar {
  transform: translateY(-3px) scale(1.04);
  box-shadow:
    inset 0 0 0 2px rgba(255, 255, 255, 0.3),
    0 12px 26px rgba(0, 0, 0, 0.36);
}
.player:hover .avatar.is-favorite {
  box-shadow:
    inset 0 0 0 2px rgba(255, 255, 255, 0.35),
    0 0 0 3px var(--lime),
    0 12px 28px rgba(130, 144, 168, 0.4);
}
.avatar.is-favorite {
  box-shadow:
    inset 0 0 0 2px rgba(255, 255, 255, 0.3),
    0 0 0 3px var(--lime),
    0 8px 22px rgba(130, 144, 168, 0.32);
}
.avatar-photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.avatar-initials {
  font-weight: 800;
  font-size: 26px;
  color: #fff;
  text-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
}
.avatar-flag {
  position: absolute;
  bottom: 0;
  right: 2px;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: #fff;
  object-fit: cover;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.4);
}
.name {
  font-weight: 700;
  font-size: 16px;
}
.rank {
  font-size: 12px;
  color: rgba(255, 255, 255, 0.7);
  margin-top: 4px;
  font-variant-numeric: tabular-nums;
}
.chips {
  display: flex;
  justify-content: center;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 8px;
}
.chip {
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.02em;
  color: rgba(255, 255, 255, 0.85);
  background: rgba(255, 255, 255, 0.14);
  padding: 3px 9px;
  border-radius: 999px;
  font-variant-numeric: tabular-nums;
}
.winner-icon {
  color: var(--lime);
  vertical-align: -2px;
  margin-left: 2px;
}

.match-meta {
  max-width: 880px;
  margin: 0 auto 14px;
  text-align: center;
  font-size: 13px;
  color: var(--grey);
}

/* Bandeau "essai gratuit" (28/10/2026) : même citron vert que le badge
   .mc-free de MatchCard.vue (couleur réservée au positif sur le site),
   jamais le bleu/gris des autres encarts informatifs — pour que le lien
   visuel avec le badge de la liste soit immédiat. */
.free-sample-banner {
  max-width: 880px;
  margin: 0 auto 18px;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px 14px;
  padding: 12px 18px;
  border-radius: 14px;
  background: rgba(130, 144, 168, 0.1);
  border: 1px solid rgba(130, 144, 168, 0.35);
}
.fsb-tag {
  flex-shrink: 0;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  font-size: 11px;
  padding: 4px 11px;
  border-radius: 999px;
  background: rgba(130, 144, 168, 0.22);
  color: var(--lime);
}
.fsb-text {
  font-size: 13px;
  color: var(--grey);
}

/* Écran "versus" — refonte "affiche" (16/09/2026, sur demande explicite
   avec capture de référence à l'appui) : abandon du fond dégradé teinté par
   la surface au profit d'un visuel proche d'une affiche de combat — fond
   blanc, très grandes photos rondes, "VS" énorme en Anton (même police que
   .result-winner), noms en majuscules dessous. Chaque élément entre en
   scène (glissade, "tampon" pour le VS) au lieu d'apparaître d'un bloc, et
   une fine barre de progression matérialise l'attente avant la révélation
   du reste de la page. */
.versus-intro {
  position: relative;
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  gap: 20px;
  padding: 56px 28px 44px;
  margin-bottom: 18px;
  border-radius: var(--radius-card);
  background: var(--card);
  border: 1px solid var(--line);
  text-align: center;
  animation: fadeUp 0.4s ease both;
}
.vi-player {
  min-width: 0;
}
.vi-avatar {
  position: relative;
  width: clamp(120px, 20vw, 180px);
  height: clamp(120px, 20vw, 180px);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  margin: 0 auto 16px;
  box-shadow: 0 16px 32px -14px rgba(12, 33, 72, 0.28);
}
.vi-player:first-child .vi-avatar {
  animation: viSlideLeft 0.6s var(--ease-premium) both;
}
.vi-player:last-child .vi-avatar {
  animation: viSlideRight 0.6s var(--ease-premium) both;
}
.vi-avatar-photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.vi-avatar-initials {
  font-family: 'Anton', sans-serif;
  font-size: clamp(32px, 6vw, 52px);
  color: #fff;
}
.vi-name {
  font-family: 'Anton', sans-serif;
  font-weight: 400;
  font-size: clamp(14px, 2.1vw, 21px);
  letter-spacing: 0.01em;
  text-transform: uppercase;
  color: var(--ink);
  animation: viRise 0.5s ease 0.35s both;
}
.vi-mid {
  padding: 0 4px;
}
.vi-vs {
  display: inline-block;
  font-family: 'Anton', sans-serif;
  font-weight: 400;
  font-size: clamp(42px, 7vw, 84px);
  line-height: 1;
  color: var(--ink);
  animation: viStamp 0.5s cubic-bezier(0.34, 1.56, 0.64, 1) 0.45s both;
}
.vi-progress {
  grid-column: 1 / -1;
  height: 3px;
  border-radius: 999px;
  background: var(--line);
  overflow: hidden;
  margin-top: 12px;
}
.vi-progress-bar {
  display: block;
  height: 100%;
  width: 100%;
  background: linear-gradient(90deg, var(--green), #2e4ea0);
  transform-origin: left;
  transform: scaleX(0);
  animation: viProgress 1.8s linear both;
}
@keyframes viSlideLeft {
  from {
    opacity: 0;
    transform: translateX(-32px) scale(0.85);
  }
  to {
    opacity: 1;
    transform: none;
  }
}
@keyframes viSlideRight {
  from {
    opacity: 0;
    transform: translateX(32px) scale(0.85);
  }
  to {
    opacity: 1;
    transform: none;
  }
}
@keyframes viRise {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
  to {
    opacity: 1;
    transform: none;
  }
}
@keyframes viStamp {
  0% {
    opacity: 0;
    transform: scale(0.4) rotate(-6deg);
  }
  60% {
    opacity: 1;
    transform: scale(1.12) rotate(2deg);
  }
  100% {
    opacity: 1;
    transform: scale(1) rotate(0);
  }
}
@keyframes viProgress {
  from {
    transform: scaleX(0);
  }
  to {
    transform: scaleX(1);
  }
}
@media (prefers-reduced-motion: reduce) {
  .vi-avatar,
  .vi-name,
  .vi-vs,
  .vi-progress-bar {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}
@media (max-width: 640px) {
  .versus-intro {
    grid-template-columns: 1fr;
    gap: 16px;
    padding: 40px 20px 32px;
  }
  .vi-vs {
    font-size: 40px;
  }
}

/* Centrage en flex colonne (06/10/2026, correctif explicite "le résultat
   pas aligné au milieu") plutôt qu'un simple text-align:center : ça ne
   centrait que le texte, jamais un bloc de largeur fixe comme .gauge
   (ProbabilityGauge.vue) — visible une fois .face-off repassé en une seule
   colonne en mobile (grid-template-columns: 1fr), où .mid s'étire sur toute
   la largeur de la carte et le rond de probabilité restait collé à gauche.
   align-items: center règle ça pour de bon, quel que soit l'enfant. */
.mid {
  position: relative;
  z-index: 2;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}
.vslabel {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12px;
  color: rgba(255, 255, 255, 0.7);
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  margin-bottom: 12px;
}
.vslabel::before,
.vslabel::after {
  content: '';
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--lime);
  flex: none;
}
.vs-plain {
  font-size: 15px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: var(--line);
}
.final-score {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px solid rgba(255, 255, 255, 0.16);
}
.final-score-label {
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.65);
}
.final-score-text {
  font-size: 14px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: #fff;
}

/* Carte "résultat" — refonte pleine page (09/09/2026, voir le commentaire
   dans le <template> pour le diagnostic complet des deux défauts de la
   version précédente). Bannière plein écran : width:100vw +
   margin:calc(50%-50vw) est la technique classique pour faire "sortir" un
   élément de son conteneur centré (ici <main>, max-width 1120px, voir
   App.vue) jusqu'aux bords du viewport, quelle que soit la largeur d'écran
   — fonctionne même avec le padding horizontal de <main> car il est
   symétrique. Volontairement PAS de classe .card ici : on réécrit fond,
   rayon, ombre et marge de zéro plutôt que de neutraliser ceux hérités. */
.result-showcase {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  width: 100vw;
  margin-left: calc(50% - 50vw);
  margin-right: calc(50% - 50vw);
  margin-bottom: 28px;
  min-height: clamp(440px, 56vw, 640px);
  background: #0b0c10;
  color: #fff;
}

/* Fine ligne d'accent en haut de la bannière (passe premium, 16/09/2026) :
   un "wipe" ponctuel de gauche à droite au chargement, comme un liseré de
   couverture de magazine — même accent lime que le reste, jamais une
   couleur nouvelle. */
.result-hairline {
  position: absolute;
  z-index: 4;
  top: 0;
  left: 0;
  right: 0;
  height: 3px;
  background: linear-gradient(90deg, transparent, var(--lime), transparent);
  transform-origin: left;
  transform: scaleX(0);
  animation: resultHairline 1s var(--ease-premium) 0.05s both;
  pointer-events: none;
}

.result-bg {
  position: absolute;
  inset: 0;
  z-index: 0;
}
/* Léger habillage colorimétrique de la photo (passe premium, 16/09/2026) :
   un voile teal profond en multiply, jamais une couleur nouvelle (mêmes
   --green/--green2 que le reste du site) — donne un rendu "éditorial
   sport" plus posé qu'une photo brute, sans jamais recolorer par surface
   (voir le commentaire plus haut sur le "fond bleu" à ne pas reproduire). */
.result-duo {
  position: absolute;
  inset: 0;
  z-index: 1;
  background: linear-gradient(160deg, rgba(7, 21, 45, 0.55) 0%, rgba(5, 6, 8, 0.1) 60%);
  mix-blend-mode: multiply;
  pointer-events: none;
}
/* Grain fin en overlay (passe premium, 16/09/2026) : texture SVG generée
   inline (feTurbulence), très discrète — évite l'aspect "gradient plat"
   d'un fond uni, sans ajouter de requête réseau ni de fichier image. */
.result-grain {
  position: absolute;
  inset: 0;
  z-index: 2;
  opacity: 0.05;
  mix-blend-mode: overlay;
  pointer-events: none;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='2' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
}
/* La photo EST le fond de toute la carte (plus de cadre séparé) : plus
   aucun bord net possible, donc plus de "carré". Léger zoom-arrière au
   chargement (Ken Burns) pour la partie "wow"/animations demandée. */
.result-photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center 18%;
  transform: scale(1.12);
  animation: resultKenBurns 9s cubic-bezier(0.16, 1, 0.3, 1) both;
}
.result-photo-fallback {
  display: flex;
  align-items: center;
  justify-content: center;
}
.result-ghost-initials {
  font-family: 'Anton', sans-serif;
  font-size: clamp(120px, 22vw, 260px);
  color: rgba(255, 255, 255, 0.14);
  letter-spacing: 0.02em;
}

/* Halos décoratifs : seule touche de couleur de toute la carte, l'accent
   citron vert de la marque (--lime) — jamais la couleur de surface du
   match, qui était précisément la source du "fond bleu" reproché. */
.result-glow {
  position: absolute;
  z-index: 1;
  aspect-ratio: 1 / 1;
  border-radius: 50%;
  pointer-events: none;
  filter: blur(60px);
}
.result-glow-a {
  top: -18%;
  right: -8%;
  width: 46%;
  background: radial-gradient(circle, rgba(130, 144, 168, 0.28) 0%, transparent 70%);
  animation: resultGlowDrift 14s ease-in-out infinite;
}
.result-glow-b {
  bottom: -22%;
  left: -10%;
  width: 40%;
  background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
  animation: resultGlowDrift 18s ease-in-out infinite reverse;
}

/* Voile neutre quasi-noir (jamais teinté par la surface) : très léger en
   haut, opaque en bas et sur la gauche pour que le texte reste lisible
   quelle que soit la photo — clair, sombre, cadrage serré ou large. */
.result-vignette {
  position: absolute;
  z-index: 2;
  inset: 0;
  background:
    linear-gradient(180deg, rgba(5, 6, 8, 0.15) 0%, rgba(5, 6, 8, 0.55) 55%, rgba(5, 6, 8, 0.94) 100%),
    linear-gradient(90deg, rgba(5, 6, 8, 0.75) 0%, rgba(5, 6, 8, 0.15) 42%, transparent 70%);
  pointer-events: none;
}

/* Reflet qui balaie la carte une seule fois au chargement — l'"effet wow"
   demandé, ponctuel plutôt qu'en boucle pour ne pas distraire. */
.result-shine {
  position: absolute;
  z-index: 2;
  top: -20%;
  left: 0;
  width: 34%;
  height: 140%;
  background: linear-gradient(100deg, transparent 0%, rgba(255, 255, 255, 0.16) 45%, transparent 100%);
  transform: translateX(-140%) skewX(-14deg);
  animation: resultShine 2.2s cubic-bezier(0.4, 0, 0.2, 1) 0.5s 1 both;
  pointer-events: none;
}

.result-flag {
  position: absolute;
  z-index: 3;
  top: 22px;
  left: 24px;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  background: #fff;
  object-fit: cover;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.5);
  opacity: 0;
  animation: resultRise 0.6s ease 0.05s both;
}
.result-brand {
  position: absolute;
  z-index: 3;
  top: 26px;
  right: 28px;
  font-family: 'Anton', sans-serif;
  font-size: 13px;
  font-weight: 400;
  letter-spacing: 0.14em;
  color: rgba(255, 255, 255, 0.55);
  opacity: 0;
  animation: resultRise 0.6s ease 0.1s both;
}

.result-inner {
  position: relative;
  z-index: 3;
  display: flex;
  align-items: flex-end;
  min-height: clamp(440px, 56vw, 640px);
  padding: 40px clamp(24px, 6vw, 72px) 48px;
}
.result-body {
  max-width: 720px;
}
.result-top-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 12px;
}
.result-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-family: 'Anton', sans-serif;
  font-size: 14px;
  font-weight: 400;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--lime);
  opacity: 0;
  animation: resultRise 0.6s ease 0.15s both;
}
.result-eyebrow::before {
  content: '';
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--lime);
  box-shadow: 0 0 12px 3px rgba(130, 144, 168, 0.75);
  animation: resultPulse 1.8s ease-in-out infinite;
}
/* Repère "pronostic" (passe premium, 16/09/2026) : confronte le résultat
   réel au favori annoncé avant le match — voir resultPronostic dans le
   script, jamais affiché si le match n'avait pas de favori déclaré. */
.result-pronostic {
  display: inline-flex;
  align-items: center;
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.01em;
  padding: 4px 12px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.1);
  color: rgba(255, 255, 255, 0.85);
  border: 1px solid rgba(255, 255, 255, 0.18);
  backdrop-filter: blur(2px);
  opacity: 0;
  animation: resultRise 0.6s ease 0.2s both;
}
.result-pronostic.confirmed {
  color: var(--lime);
  border-color: rgba(130, 144, 168, 0.5);
  background: rgba(130, 144, 168, 0.14);
}
.result-pronostic.upset {
  color: var(--amber);
  border-color: rgba(255, 159, 10, 0.5);
  background: rgba(255, 159, 10, 0.14);
}
.result-winner {
  margin: 0;
  font-family: 'Anton', sans-serif;
  font-weight: 400;
  font-size: clamp(40px, 6.8vw, 84px);
  letter-spacing: 0.01em;
  line-height: 0.94;
  text-transform: uppercase;
  text-wrap: balance;
  text-shadow: 0 4px 24px rgba(0, 0, 0, 0.5);
  opacity: 0;
  clip-path: inset(0 0 100% 0);
  animation: resultWinnerReveal 0.9s var(--ease-premium) 0.25s both;
}
.result-sub {
  margin: 10px 0 0;
  font-size: 17px;
  color: rgba(255, 255, 255, 0.72);
  opacity: 0;
  animation: resultRise 0.6s ease 0.35s both;
}
.result-sets-wrap {
  margin-top: 26px;
  opacity: 0;
  animation: resultRise 0.6s ease 0.45s both;
}
.result-sets-label {
  display: block;
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.45);
  margin-bottom: 8px;
}
.result-sets {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.result-set-pill {
  padding: 6px 15px;
  border-radius: 999px;
  font-size: 14px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  background: rgba(255, 255, 255, 0.1);
  color: rgba(255, 255, 255, 0.65);
  border: 1px solid rgba(255, 255, 255, 0.16);
  backdrop-filter: blur(2px);
}
.result-set-pill.won {
  background: rgba(130, 144, 168, 0.2);
  color: var(--lime);
  border-color: rgba(130, 144, 168, 0.55);
  box-shadow:
    0 0 0 1px rgba(130, 144, 168, 0.12),
    0 6px 16px -6px rgba(130, 144, 168, 0.4);
}
.result-meta {
  margin-top: 20px;
  font-size: 13px;
  letter-spacing: 0.01em;
  color: rgba(255, 255, 255, 0.58);
  opacity: 0;
  animation: resultRise 0.6s ease 0.55s both;
}

/* Invite discrète à poursuivre (passe premium, 16/09/2026) : il y a
   toujours quelque chose juste en dessous (analyse, ou son déblocage) — un
   simple chevron qui respire, jamais insistant. */
.result-scrollcue {
  position: absolute;
  z-index: 3;
  left: 50%;
  bottom: 18px;
  transform: translateX(-50%);
  color: rgba(255, 255, 255, 0.55);
  opacity: 0;
  animation:
    resultRise 0.6s ease 0.9s both,
    resultBounce 2s ease-in-out 1.6s infinite;
}

@keyframes resultKenBurns {
  from {
    transform: scale(1.12);
  }
  to {
    transform: scale(1);
  }
}
@keyframes resultGlowDrift {
  0%,
  100% {
    transform: translate(0, 0) scale(1);
  }
  50% {
    transform: translate(-4%, 5%) scale(1.1);
  }
}
@keyframes resultShine {
  from {
    transform: translateX(-140%) skewX(-14deg);
  }
  to {
    transform: translateX(340%) skewX(-14deg);
  }
}
@keyframes resultRise {
  from {
    opacity: 0;
    transform: translateY(18px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
@keyframes resultPulse {
  0%,
  100% {
    opacity: 1;
  }
  50% {
    opacity: 0.45;
  }
}
@keyframes resultHairline {
  from {
    transform: scaleX(0);
  }
  to {
    transform: scaleX(1);
  }
}
@keyframes resultWinnerReveal {
  from {
    opacity: 0;
    transform: translateY(12px);
    clip-path: inset(0 0 100% 0);
  }
  to {
    opacity: 1;
    transform: translateY(0);
    clip-path: inset(0 0 0% 0);
  }
}
@keyframes resultBounce {
  0%,
  100% {
    transform: translateX(-50%) translateY(0);
  }
  50% {
    transform: translateX(-50%) translateY(6px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .result-photo,
  .result-glow-a,
  .result-glow-b,
  .result-shine,
  .result-hairline,
  .result-flag,
  .result-brand,
  .result-eyebrow,
  .result-eyebrow::before,
  .result-pronostic,
  .result-winner,
  .result-sub,
  .result-sets-wrap,
  .result-meta,
  .result-scrollcue {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
    clip-path: none !important;
  }
}

@media (max-width: 640px) {
  .result-showcase {
    min-height: clamp(420px, 145vw, 560px);
  }
  .result-inner {
    min-height: clamp(420px, 145vw, 560px);
    padding: 32px 22px 34px;
  }
  .result-vignette {
    background: linear-gradient(180deg, rgba(5, 6, 8, 0.1) 0%, rgba(5, 6, 8, 0.6) 55%, rgba(5, 6, 8, 0.96) 100%);
  }
  .result-photo {
    object-position: center 12%;
  }
  .result-sets {
    justify-content: flex-start;
  }
  .result-scrollcue {
    display: none;
  }
}

/* Face-à-face — décompte brut des confrontations directes, présenté en
   gros pour être lu d'un coup d'œil (contrairement au tableau détaillé du
   palmarès carrière juste en dessous). Le joueur actuellement devant
   ressort en vert ; égalité : aucun des deux n'est mis en avant. */
.h2h-row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 28px;
}
.h2h-score {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  min-width: 84px;
}
.h2h-number {
  font-size: 34px;
  font-weight: 800;
  line-height: 1;
  font-variant-numeric: tabular-nums;
  color: var(--ink);
}
.h2h-score.lead .h2h-number {
  color: var(--green);
}
.h2h-name {
  font-size: 12.5px;
  font-weight: 600;
  color: var(--grey);
  text-transform: uppercase;
  letter-spacing: 0.02em;
}
.h2h-lead-tag {
  margin-top: 2px;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--green);
  background: rgba(12, 33, 72, 0.08);
  padding: 2px 9px;
  border-radius: 999px;
}
.h2h-sep {
  font-size: 20px;
  font-weight: 700;
  color: var(--line);
}

/* Palmarès carrière — même schéma visuel que le tableau comparatif de
   ComparateurView.vue (en-têtes vert/bleu par joueur, colonne label au
   centre, valeur la plus favorable en vert gras). Dupliqué ici plutôt que
   partagé : les styles scoped de Vue ne traversent pas les composants. */
.stats-table-wrap {
  overflow-x: auto;
}
.stats-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}
.stats-table th {
  font-size: 12.5px;
  font-weight: 700;
  letter-spacing: 0.02em;
  padding-bottom: 10px;
}
.stats-table th.th-a {
  color: var(--green);
  text-align: left;
}
.stats-table th.th-b {
  color: var(--blue);
  text-align: right;
}
.stats-table td {
  padding: 9px 4px;
  text-align: center;
  border-top: 1px solid var(--line);
  font-variant-numeric: tabular-nums;
}
.stats-table td:first-child {
  text-align: left;
}
.stats-table td:last-child {
  text-align: right;
}
.stats-table td.label {
  color: var(--grey);
  font-size: 12.5px;
  white-space: nowrap;
}
.stats-table td.win {
  font-weight: 700;
  color: var(--green);
}
/* Repère visuel du côté gagnant (passe "premium", 11/09/2026) : un point
   discret plutôt que de compter uniquement sur le gras + la couleur, pour
   rester lisible même en cas de daltonisme rouge/vert — et surlignage léger
   au survol de la ligne, pour que ce tableau dense se parcoure plus
   facilement que du texte figé. */
.stats-table td.win::after {
  content: '';
  display: inline-block;
  width: 5px;
  height: 5px;
  margin-left: 6px;
  border-radius: 50%;
  background: var(--green);
  vertical-align: middle;
}
.stats-table tbody tr {
  transition: background 0.2s ease;
}
.stats-table tbody tr:hover {
  background: rgba(12, 33, 72, 0.035);
}

.locked {
  text-align: center;
  padding: 44px 28px;
}
.lock-icon {
  font-size: 30px;
  margin-bottom: 12px;
}
.locked p {
  margin: 0;
  color: var(--ink);
  font-size: 15px;
}

/* Repli minimal (16/09/2026) : un simple lien-bouton, plus une carte pleine
   — la vraie invitation vit dans la popup "affiche" juste en dessous. */
/* ===== Aperçu verrouillé (21/11/2026, démo Visifoot) ===== */
.lock-teaser {
  position: relative;
  margin-top: 14px;
  border-radius: 24px;
  overflow: hidden;
  background: #0e2247;
  color: #fff;
  isolation: isolate;
}
.lock-ghost {
  display: grid;
  gap: 12px;
  padding: 16px;
  filter: blur(7px);
  opacity: 0.55;
}
.lock-ghost-card {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 16px;
  border-radius: 18px;
  background: rgba(255, 255, 255, 0.06);
}
.g-title {
  width: 45%;
  height: 12px;
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.35);
}
.g-bar {
  height: 10px;
  border-radius: 6px;
  background: linear-gradient(90deg, #4f8ef7, #2bd47f);
}
.g-bar--a { width: 82%; }
.g-bar--b { width: 58%; }
.g-bar--c { width: 70%; }
.g-ring {
  width: 74px;
  height: 74px;
  border-radius: 50%;
  border: 9px solid #4f8ef7;
  border-right-color: rgba(255, 255, 255, 0.15);
}
.lock-panel {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 24px 22px;
  text-align: center;
  background: linear-gradient(180deg, rgba(14, 34, 71, 0.35) 0%, rgba(14, 34, 71, 0.88) 45%, rgba(14, 34, 71, 0.95) 100%);
}
.lock-panel h3 {
  margin: 0;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(19px, 5.6vw, 23px);
  font-weight: 300;
  line-height: 1.25;
  letter-spacing: -0.01em;
}
.lock-panel h3 b {
  font-weight: 800;
}
.lock-progress {
  width: 100%;
  max-width: 300px;
  height: 7px;
  margin: 14px 0 0;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.12);
  overflow: hidden;
}
.lock-progress i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: #2bd47f;
  animation: lockFill 1.2s cubic-bezier(0.22, 1, 0.36, 1) 0.2s both;
}
@keyframes lockFill {
  from { width: 0 !important; }
}
.lock-panel p {
  max-width: 26em;
  margin: 14px 0 0;
  font-size: 13.5px;
  line-height: 1.5;
  color: rgba(255, 255, 255, 0.72);
}
.lock-cta {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  width: 100%;
  max-width: 320px;
  height: 54px;
  margin-top: 18px;
  border: 0;
  border-radius: 999px;
  background: #fff;
  color: #07152d;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 15px;
  font-weight: 800;
  cursor: pointer;
  box-shadow: 0 14px 30px -14px rgba(0, 0, 0, 0.6);
}
.lock-cta svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.2;
  stroke-linecap: round;
}
@media (prefers-reduced-motion: reduce) {
  .lock-progress i { animation: none; }
}
.unlock-inline {
  text-align: center;
  padding: 10px 0 18px;
}
.unlock-inline-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  border: none;
  background: none;
  padding: 6px 4px;
  font-size: 13.5px;
  font-weight: 600;
  color: var(--grey);
  text-decoration: underline;
  cursor: pointer;
  transition: color 0.15s ease;
}
.unlock-inline-btn:hover {
  color: var(--ink);
}
.unlock-inline-icon {
  font-size: 13px;
}

/* Popup "affiche" (16/09/2026, sur demande explicite avec capture de
   référence à l'appui) : même schéma d'overlay que PaywallModal.vue, mais
   un contenu réduit à une seule affiche (icône + message en très gros,
   fond dégradé vert/citron pleine carte façon poster) plutôt qu'un bloc de
   texte + formules — les formules restent dans le vrai popup de paiement,
   ouvert depuis le bouton "S'abonner" ci-dessous. */
.unlock-overlay {
  position: fixed;
  inset: 0;
  /* Voile renforcé (19/09/2026, sur demande explicite) : à 0.56 d'opacité
     et 3px de flou, le nom du gagnant et le score d'un match déjà terminé
     (voir .result-showcase, affiché en dessous même quand l'analyse est
     verrouillée) restaient lisibles en transparence derrière ce popup. Le
     popup doit maintenant masquer complètement ce qu'il y a dessous. */
  background: rgba(7, 21, 45, 0.86);
  backdrop-filter: blur(28px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  z-index: 50;
  box-sizing: border-box;
}
.unlock-modal {
  position: relative;
  width: 100%;
  max-width: 360px;
  background: var(--card);
  border-radius: 24px;
  overflow: hidden;
  box-shadow: 0 32px 64px -20px rgba(7, 21, 45, 0.45);
  animation: modalIn 0.32s cubic-bezier(0.16, 1, 0.3, 1) both;
  padding: 22px 22px 26px;
  text-align: center;
  box-sizing: border-box;
}
@media (prefers-reduced-motion: reduce) {
  .unlock-modal {
    animation: none;
  }
}
.unlock-poster {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  border-radius: 18px;
  padding: 36px 20px 30px;
  margin-bottom: 18px;
  background:
    radial-gradient(130% 160% at 50% -20%, rgba(130, 144, 168, 0.32) 0%, transparent 60%),
    linear-gradient(135deg, var(--green), var(--green2));
}
.unlock-poster-icon {
  display: block;
  width: 42px;
  height: 42px;
  margin: 0 auto 12px;
  /* Rebond façon vraie balle de tennis (17/09/2026, demande explicite) :
     un grand rebond puis un plus petit avant une pause, plutôt qu'un simple
     va-et-vient — voir unlockBallBounce ci-dessous. */
  animation: unlockBallBounce 1.8s ease-in-out infinite;
}
.unlock-poster-text {
  margin: 0;
  font-family: 'Anton', sans-serif;
  font-weight: 400;
  font-size: clamp(28px, 8vw, 36px);
  line-height: 1.05;
  letter-spacing: 0.01em;
  text-transform: uppercase;
  color: #fff;
  text-shadow: 0 4px 18px rgba(0, 0, 0, 0.3);
}
@keyframes unlockBallBounce {
  0%,
  20%,
  50%,
  80%,
  100% {
    transform: translateY(0);
  }
  40% {
    transform: translateY(-16px);
  }
  60% {
    transform: translateY(-7px);
  }
}
@media (prefers-reduced-motion: reduce) {
  .unlock-poster-icon {
    animation: none !important;
  }
}
.unlock-modal-cta {
  width: 100%;
  border: none;
  border-radius: 12px;
  padding: 13px;
  background: var(--green);
  color: #fff;
  font-size: 14.5px;
  font-weight: 700;
  cursor: pointer;
  transition: opacity 0.15s ease, transform 0.15s ease;
}
.unlock-modal-cta:hover {
  transform: translateY(-1px);
  opacity: 0.92;
}
.unlock-modal-already {
  display: block;
  margin-top: 14px;
  font-size: 12.5px;
  color: var(--grey);
  text-decoration: underline;
  cursor: pointer;
}

h3 {
  font-size: 15px;
  font-weight: 700;
  margin: 0 0 18px;
}
.sub {
  margin-top: -12px;
  margin-bottom: 16px;
  font-size: 13px;
  color: var(--grey);
  line-height: 1.5;
}
.factors {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 12px;
  font-size: 14px;
  line-height: 1.5;
}
.factors li {
  display: flex;
  gap: 10px;
  padding: 8px 10px;
  margin: 0 -10px;
  border-radius: 12px;
  transition: background 0.2s ease;
}
.factors li:hover {
  background: rgba(12, 33, 72, 0.035);
}
.factors .tag {
  flex: none;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  margin-top: 1px;
}
.factors .tag.ok {
  background: rgba(93, 111, 143, 0.16);
  color: #8290a8;
}
.factor-text {
  display: block;
}
.factor-favors {
  display: inline-block;
  margin-left: 4px;
  font-size: 12px;
  font-weight: 600;
  color: var(--green);
  white-space: nowrap;
}
.factors .tag.warn {
  background: rgba(255, 159, 10, 0.16);
  color: #ffc766;
}

/* -- Comparatif critère par critère (31/10/2026, refonte visuelle) : 3e
   itération de ce bloc — radar (incompris) -> texte en prose (pas assez
   visuel) -> tier list à badges colorés ("j'aime pas du tout le design") ->
   CETTE version. Toujours les mêmes données (prediction.radarProfile), voir
   tierRows dans le <script>. Parti pris : une barre comparative (les deux
   scores normalisés pour occuper ensemble 100% de la largeur, voir pctA/
   pctB) rend l'écart visible INSTANTANÉMENT, sans decoder un badge coloré
   ni lire une tier isolée — le vert/bleu ne sont pas un code de valeur
   (bon/mauvais) mais une identité (déjà utilisée ailleurs sur cette page
   pour "joueur A"/"joueur B", voir .stats-table th-a/th-b) : la LONGUEUR
   porte le sens, pas la couleur. La tier (S-D) et la phrase d'explication
   restent toutes les deux, demandées explicitement au tour précédent. -- */
.duel-legend {
  display: flex;
  align-items: center;
  gap: 18px;
  flex-wrap: wrap;
}
.duel-legend-item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 600;
}
.duel-legend-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex: none;
}
.duel-legend-dot.a {
  background: var(--green);
}
.duel-legend-dot.b {
  background: var(--blue);
}

.duel-list {
  display: flex;
  flex-direction: column;
  gap: 22px;
}
.duel-row {
  padding-top: 18px;
  border-top: 1px solid var(--line);
}
.duel-row:first-child {
  padding-top: 0;
  border-top: none;
}
.duel-row-top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 8px;
}
.duel-label {
  font-size: 13.5px;
  font-weight: 700;
  color: var(--ink);
}
.duel-scores {
  flex: none;
  font-size: 12px;
  font-weight: 700;
  color: var(--grey);
  white-space: nowrap;
}
.duel-scores b.a {
  color: var(--green);
}
.duel-scores b.b {
  color: var(--blue);
}
.duel-scores-sep {
  margin: 0 3px;
  opacity: 0.5;
}
.duel-bar {
  display: flex;
  height: 7px;
  border-radius: 999px;
  overflow: hidden;
  background: var(--card);
}
.duel-fill {
  height: 100%;
  transition: width 0.6s var(--ease-premium, ease);
}
.duel-fill.a {
  background: var(--green);
  border-radius: 999px 0 0 999px;
}
.duel-fill.b {
  background: var(--blue);
  border-radius: 0 999px 999px 0;
}
.duel-fill.a:first-child:last-child,
.duel-fill.b:first-child:last-child {
  border-radius: 999px;
}
.duel-explain {
  margin: 8px 0 0;
  font-size: 13.5px;
  line-height: 1.55;
  color: var(--grey);
}

@media (max-width: 640px) {
  .face-off {
    grid-template-columns: 1fr;
    text-align: center;
    gap: 20px;
    padding-top: 44px;
  }
  .circuit-badge {
    position: static;
    display: inline-flex;
    justify-self: center;
    width: auto;
    margin-bottom: 8px;
  }
  .surface-badge {
    top: 16px;
    right: 50%;
    transform: translateX(50%);
  }
}

/* ===================== Affiche "versus" (17/11/2026) ===================== */
.vx {
  --navy: #07152d;
  --lime: #8290a8;
  --steel: #8290a8;
  --paper: #efece4;
  position: relative;
  overflow: hidden;
  width: 100%;
  max-width: 520px;
  aspect-ratio: 9 / 14;
  margin: 0 auto 18px;
  border-radius: 28px;
  color: var(--navy);
  background:
    url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='160' height='160'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.85' numOctaves='3' stitchTiles='stitch'/><feColorMatrix values='0 0 0 0 0.03  0 0 0 0 0.08  0 0 0 0 0.18  0 0 0 .09 0'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>"),
    var(--paper);
  box-shadow: 0 30px 60px -30px rgba(7, 21, 45, 0.55);
  animation: vxIn 0.35s ease both;
}
.vx-line-v {
  position: absolute;
  top: 0;
  bottom: 0;
  left: 36%;
  width: 1.5px;
  background: var(--navy);
  opacity: 0.85;
  transform-origin: top;
  animation: vxGrowY 0.6s ease 0.05s both;
}
.vx-line-h {
  position: absolute;
  top: 55%;
  left: 36%;
  right: 0;
  height: 1.5px;
  background: var(--navy);
  opacity: 0.85;
  transform-origin: left;
  animation: vxGrowX 0.5s ease 0.35s both;
}
.vx-tag {
  position: absolute;
  top: 0;
  left: 0;
  width: 13%;
  height: 34%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  writing-mode: vertical-rl;
  transform: rotate(180deg);
  background: var(--paper);
  font-size: 12px;
  white-space: nowrap;
  overflow: hidden;
}
.vx-tag b {
  font-weight: 900;
  font-size: 15px;
  letter-spacing: 0.04em;
}
.vx-tag span {
  font-family: 'Libre Caslon Display', Georgia, 'Times New Roman', serif;
  font-size: 15px;
}
.vx-photo {
  position: absolute;
  overflow: hidden;
  display: grid;
  place-items: center;
  background: linear-gradient(160deg, #1d3466, var(--navy));
}
.vx-photo img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 22%;
}
.vx-photo span {
  font-family: 'Libre Caslon Display', Georgia, serif;
  font-size: clamp(56px, 18vw, 110px);
  color: var(--lime);
}
.vx-photo--a {
  top: 0;
  left: calc(36% + 1.5px);
  right: 0;
  height: 40%;
  -webkit-mask-image: linear-gradient(180deg, #000 78%, transparent 100%);
  mask-image: linear-gradient(180deg, #000 78%, transparent 100%);
  animation: vxDrop 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) 0.1s both;
}
.vx-photo--b {
  top: 72%;
  left: calc(36% + 1.5px);
  right: 4%;
  bottom: 4%;
  animation: vxRiseIn 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) 0.3s both;
}
.vx-name {
  position: absolute;
  font-family: 'Libre Caslon Display', Georgia, 'Times New Roman', serif;
  font-size: clamp(40px, 13.5vw, 72px);
  line-height: 1;
  letter-spacing: -0.01em;
  text-transform: uppercase;
  white-space: nowrap;
}
.vx-name.long {
  font-size: clamp(30px, 9.5vw, 52px);
}
.vx-name--a {
  top: 42%;
  left: 8%;
  animation: vxReveal 0.6s ease 0.45s both;
}
.vx-name--b {
  top: 61%;
  left: 39%;
  animation: vxReveal 0.6s ease 0.75s both;
}
.vx-vs {
  position: absolute;
  top: 51.5%;
  left: 39%;
  font-family: 'Inter', system-ui, sans-serif;
  font-weight: 900;
  font-size: clamp(30px, 9vw, 50px);
  line-height: 1;
  letter-spacing: -0.04em;
  animation: vxStamp 0.45s cubic-bezier(0.34, 1.56, 0.64, 1) 0.65s both;
}
.vx-vs::after {
  content: '';
  position: absolute;
  left: -6%;
  right: -6%;
  bottom: 8%;
  height: 34%;
  z-index: -1;
  background: var(--lime);
  transform-origin: left;
  animation: vxGrowX 0.35s ease 0.95s both;
}
.vx-brand {
  position: absolute;
  left: 4%;
  bottom: 9%;
  width: 29%;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  text-align: center;
  animation: vxReveal 0.5s ease 0.9s both;
}
.vx-brand img {
  width: 58%;
  max-width: 76px;
}
.vx-brand b {
  font-size: clamp(18px, 5vw, 26px);
  font-weight: 800;
  letter-spacing: -0.02em;
}
.vx-brand small {
  font-size: 11px;
  font-weight: 600;
  color: var(--steel);
}
.vx-scribble {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  pointer-events: none;
}
.vx-scribble path {
  fill: none;
  stroke: var(--navy);
  stroke-width: 2.2;
  stroke-linecap: round;
  stroke-dasharray: 600;
  stroke-dashoffset: 600;
  animation: vxDraw 0.9s ease 0.55s forwards;
}
.vx-scribble path + path {
  animation-delay: 0.8s;
}
.vx-progress {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 4px;
  background: rgba(7, 21, 45, 0.12);
}
.vx-progress span {
  display: block;
  height: 100%;
  background: var(--navy);
  transform-origin: left;
  animation: viProgress 1.8s linear both;
}
@keyframes vxIn { from { opacity: 0; } to { opacity: 1; } }
@keyframes vxGrowY { from { transform: scaleY(0); } to { transform: none; } }
@keyframes vxGrowX { from { transform: scaleX(0); } to { transform: none; } }
@keyframes vxDrop { from { opacity: 0; transform: translateY(-30px); } to { opacity: 1; transform: none; } }
@keyframes vxRiseIn { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: none; } }
@keyframes vxReveal { from { opacity: 0; clip-path: inset(0 100% 0 0); } to { opacity: 1; clip-path: inset(0 0 0 0); } }
@keyframes vxStamp { from { opacity: 0; transform: scale(1.8); } to { opacity: 1; transform: none; } }
@keyframes vxDraw { to { stroke-dashoffset: 0; } }

/* Affiche versus : correctifs (17/11/2026) — les noms s'adaptent à la largeur
   disponible (nom long = police plus petite) et les photos remplissent bien
   leur cadre. */
.vx {
  container-type: inline-size;
  box-shadow: 0 30px 60px -32px rgba(7, 21, 45, 0.4);
}
.vx-name,
.vx-name.long {
  font-size: min(14cqw, calc(118cqw / var(--len, 7)));
}
.vx-name--b {
  font-size: min(14cqw, calc(76cqw / var(--len, 7)));
}
.vx-photo img {
  position: absolute;
  inset: 0;
}
.vx-photo span {
  position: relative;
  font-size: 22cqw;
}

/* Affiche versus : dégradé bleu brumeux (18/11/2026) — fond bleu ciel
   qui s'éclaircit vers le bas, halos blancs, photos fondues dans le bleu,
   textes en blanc. */
.vx {
  --sky: #8fadd6;
  color: #fff;
  background:
    url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='160' height='160'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/><feColorMatrix values='0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 0 0 .12 0'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>"),
    radial-gradient(70% 45% at 100% 0%, rgba(255, 255, 255, 0.55), transparent 70%),
    radial-gradient(60% 40% at 0% 100%, rgba(255, 255, 255, 0.6), transparent 70%),
    radial-gradient(80% 50% at 50% 55%, rgba(255, 255, 255, 0.18), transparent 70%),
    linear-gradient(180deg, #7f9fcc 0%, #9db9e0 40%, #b7cdec 75%, #d3e1f4 100%);
  box-shadow: 0 30px 60px -30px rgba(7, 21, 45, 0.45);
}
.vx-line-v,
.vx-line-h {
  background: #fff;
  opacity: 0.75;
}
.vx-tag {
  background: rgba(255, 255, 255, 0.16);
  color: #fff;
}
.vx-photo {
  background: linear-gradient(160deg, rgba(255, 255, 255, 0.25), rgba(127, 159, 204, 0.4));
}
.vx-photo::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(143, 173, 214, 0.12) 0%, rgba(143, 173, 214, 0.5) 100%);
  pointer-events: none;
}
.vx-photo img {
  filter: saturate(0.85) contrast(1.04);
}
.vx-photo span {
  color: #fff;
}
.vx-photo--a {
  -webkit-mask-image: linear-gradient(180deg, #000 55%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 18%);
  mask-image: linear-gradient(180deg, #000 55%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 18%);
  -webkit-mask-composite: source-in;
  mask-composite: intersect;
}
.vx-photo--b {
  -webkit-mask-image: linear-gradient(180deg, transparent 0%, #000 22%, #000 62%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 16%, #000 84%, transparent 100%);
  mask-image: linear-gradient(180deg, transparent 0%, #000 22%, #000 62%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 16%, #000 84%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-composite: intersect;
}
.vx-name {
  color: #fff;
}
.vx-vs {
  color: var(--navy);
}
.vx-vs::after {
  background: #fff;
}
.vx-brand b {
  color: var(--navy);
}
.vx-brand small {
  color: #5f6b80;
}
.vx-scribble path {
  stroke: #fff;
  opacity: 0.9;
}
.vx-progress {
  background: rgba(255, 255, 255, 0.3);
}
.vx-progress span {
  background: #fff;
}

/* Versus : forme d'origine sur fond dégradé bleu brumeux (18/11/2026). */
.versus-intro {
  overflow: hidden;
  border: 0;
  color: #fff;
  background:
    url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='160' height='160'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/><feColorMatrix values='0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 0 0 .12 0'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>"),
    radial-gradient(70% 55% at 100% 0%, rgba(255, 255, 255, 0.5), transparent 70%),
    radial-gradient(60% 50% at 0% 100%, rgba(255, 255, 255, 0.55), transparent 70%),
    linear-gradient(180deg, #7f9fcc 0%, #9db9e0 45%, #b7cdec 80%, #d3e1f4 100%);
  box-shadow: 0 30px 60px -30px rgba(7, 21, 45, 0.45);
}
.versus-intro .vi-avatar {
  box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.55), 0 18px 36px -14px rgba(7, 21, 45, 0.4);
}
.versus-intro .vi-name {
  color: #fff;
  text-shadow: 0 1px 12px rgba(7, 21, 45, 0.25);
}
.versus-intro .vi-vs {
  color: #fff;
  text-shadow: 0 4px 24px rgba(7, 21, 45, 0.25);
}
.versus-intro .vi-progress {
  background: rgba(255, 255, 255, 0.35);
}
.versus-intro .vi-progress-bar {
  background: #fff;
}

/* ======= Versus façon visuel Head-to-Head ATP (18/11/2026) =======
   Tout est positionné en % de la hauteur de la scène 9:16 et dimensionné en
   cqw (largeur de la scène) : la composition reste identique quel que soit
   l'écran. */
.hh {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: grid;
  place-items: center;
  overflow: hidden;
  color: #fff;
  font-family: 'Montserrat', 'Helvetica Neue', Helvetica, Arial, sans-serif;
  /* Dégradé continu sur tout l'écran (18/11/2026) : bleu profond en haut
     vers bleu glacier en bas, une lumière douce derrière le VS, et un grain
     quasi invisible qui évite les bandes de couleur sur iPhone. */
  background:
    url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='160' height='160'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='2' stitchTiles='stitch'/><feColorMatrix values='0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 0 0 .05 0'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>"),
    radial-gradient(70% 45% at 50% 62%, rgba(255, 255, 255, 0.16), rgba(255, 255, 255, 0) 70%),
    linear-gradient(180deg, #eef3fb 0%, #d6e2f4 8%, #a3bde3 17%, #6a90cb 27%, #4269ab 38%, #2f5797 50%, #4269ab 62%, #6a90cb 73%, #a3bde3 83%, #d6e2f4 92%, #eef3fb 100%);
  background-color: #eef3fb;
  animation: hhFade 0.35s ease both;
}
.hh-stage {
  position: relative;
  /* scène réduite et centrée (18/11/2026) : tout le versus prend moins
     de place, avec de l'air autour */
  width: min(82vw, calc(100svh * 9 / 16 * 0.82));
  aspect-ratio: 9 / 16;
  container-type: inline-size;
}
.hh-player {
  position: absolute;
  top: 6%;
  height: 46%;
  width: 54%;
  display: grid;
  place-items: center;
  -webkit-mask-image: linear-gradient(180deg, transparent 0%, #000 8%, #000 70%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 14%, #000 86%, transparent 100%);
  mask-image: linear-gradient(180deg, transparent 0%, #000 8%, #000 70%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 14%, #000 86%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-composite: intersect;
}
.hh-player.is-cutout {
  -webkit-mask-image: linear-gradient(180deg, #000 72%, transparent 100%);
  mask-image: linear-gradient(180deg, #000 72%, transparent 100%);
}
.hh-player img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 12%;
}
.hh-player.is-cutout img {
  object-position: 50% 0;
  filter: drop-shadow(0 20px 34px rgba(7, 21, 45, 0.22));
}
.hh-player span {
  font-weight: 800;
  font-size: 9cqw;
  letter-spacing: -0.02em;
  text-transform: uppercase;
  text-align: center;
  opacity: 0.9;
}
.hh-player--a {
  left: 3%;
  z-index: 2;
  animation: hhFromLeft 0.75s cubic-bezier(0.2, 0.8, 0.2, 1) 0.05s both;
}
.hh-player--b {
  right: 3%;
  z-index: 1;
  animation: hhFromRight 0.75s cubic-bezier(0.2, 0.8, 0.2, 1) 0.15s both;
}
.hh-frame-top {
  position: absolute;
  z-index: 3;
  top: 50%;
  left: 20%;
  right: 20%;
  height: 21.5%;
  border: 2px solid rgba(255, 255, 255, 0.95);
  border-bottom: 0;
  animation: hhFade 0.5s ease 0.35s both;
}
.hh-frame-bottom {
  position: absolute;
  z-index: 3;
  top: 88%;
  left: 20%;
  right: 20%;
  height: 3%;
  border: 2px solid rgba(255, 255, 255, 0.95);
  border-top: 0;
  animation: hhFade 0.5s ease 0.55s both;
}
.hh-pill {
  position: absolute;
  z-index: 4;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  padding: 0.6cqw 2.4cqw;
  background: #fff;
  color: #9db9e0;
  font-weight: 800;
  font-size: 5.6cqw;
  line-height: 1.15;
  letter-spacing: 0.01em;
  text-transform: uppercase;
  white-space: nowrap;
  animation: hhFade 0.5s ease 0.4s both;
}
.hh-score {
  position: absolute;
  z-index: 4;
  top: 53.5%;
  left: 0;
  right: 0;
  text-align: center;
  font-weight: 800;
  font-size: 30cqw;
  line-height: 1;
  letter-spacing: -0.02em;
  font-variant-numeric: tabular-nums;
  text-shadow: 0 6px 30px rgba(7, 21, 45, 0.12);
  animation: hhStamp 0.55s cubic-bezier(0.34, 1.56, 0.64, 1) 0.5s both;
}
.hh-stats {
  position: absolute;
  z-index: 4;
  top: 72%;
  left: 0;
  right: 0;
  display: grid;
  gap: 1.6cqw;
  animation: hhFade 0.5s ease 0.7s both;
}
.hh-row {
  position: relative;
  height: 8cqw;
  display: flex;
  align-items: center;
  justify-content: center;
}
.hh-row b {
  position: absolute;
  top: 50%;
  transform: translate(-50%, -50%);
  font-weight: 800;
  font-size: 6.6cqw;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.hh-row b:first-child {
  left: 20%;
}
.hh-row b:last-child {
  left: 80%;
}
.hh-row span {
  font-weight: 700;
  font-size: 3.9cqw;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  white-space: nowrap;
}
.hh-progress {
  position: absolute;
  left: 20%;
  right: 20%;
  bottom: 4%;
  height: 2px;
  background: rgba(255, 255, 255, 0.35);
  overflow: hidden;
}
.hh-progress span {
  display: block;
  height: 100%;
  background: #fff;
  transform-origin: left;
  animation: viProgress 4s linear both;
}
@keyframes hhFade { from { opacity: 0; } to { opacity: 1; } }
@keyframes hhFromLeft { from { opacity: 0; transform: translateX(-8%); } to { opacity: 1; transform: none; } }
@keyframes hhFromRight { from { opacity: 0; transform: translateX(8%); } to { opacity: 1; transform: none; } }
@keyframes hhStamp { from { opacity: 0; transform: scale(1.25); } to { opacity: 1; transform: none; } }

/* Photo pas encore détourée : on estompe au maximum son fond (ovale doux
   centré sur le joueur) en attendant le détourage. */
.hh-player:not(.is-cutout) {
  -webkit-mask-image: radial-gradient(48% 50% at 50% 42%, #000 55%, transparent 100%);
  mask-image: radial-gradient(48% 50% at 50% 42%, #000 55%, transparent 100%);
}

/* Versus : joueurs nets, sans contour, halo ni traînée (18/11/2026). */
.hh-player img.hh-main,
.hh-player.is-cutout img.hh-main,
.hh-player.is-cutout img {
  filter: none;
}

/* Versus descendu (18/11/2026) : le bloc est abaissé pour tomber au niveau
   du regard, et les intitulés de stats sont un peu plus petits pour ne plus
   toucher les chiffres. */
.hh-stage {
  transform: translateY(8svh);
}
.hh-row span {
  font-size: 3.5cqw;
}

/* Bords des photos détourées adoucis sur les côtés : plus de coupure nette
   quand le détourage touche le bord de l'image (18/11/2026). */
.hh-player.is-cutout {
  -webkit-mask-image: linear-gradient(180deg, #000 72%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 7%, #000 93%, transparent 100%);
  mask-image: linear-gradient(180deg, #000 72%, transparent 100%), linear-gradient(90deg, transparent 0%, #000 7%, #000 93%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-composite: intersect;
}

/* Match terminé : favori confirmé en VERT (18/11/2026, demande explicite). */
.result-pronostic.is-final.confirmed {
  /* vert clair transparent (18/11/2026) */
  color: #b8f5cb;
  border-color: rgba(134, 239, 172, 0.55);
  background: rgba(74, 222, 128, 0.16);
}
/* Critères en clair (18/11/2026) */
.duel-intro {
  margin: 4px 0 6px;
  line-height: 1.45;
}
.duel-desc {
  margin: 2px 0 8px;
  font-size: 13px;
  line-height: 1.4;
  color: var(--grey);
}
.duel-verdict {
  flex: none;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
  background: #eef0f4;
  color: #5f6b80;
}
.duel-verdict.a {
  background: #07152d;
  color: #fff;
}
.duel-verdict.b {
  background: rgba(47, 111, 224, 0.12);
  color: #2f6fe0;
}
.career-note {
  margin: 4px 0 10px;
  font-size: 12.5px;
}
</style>

<style scoped>
/* ===== Fluidité de l'ouverture d'une analyse (19/11/2026) =====
   - Pendant le chargement, le message occupe l'écran : le footer ne remonte
     plus juste en dessous puis ne redescend plus d'un coup.
   - Thème bleu nuit : l'écran versus commence et finit en bleu nuit #07152D
     (dégradé bleu au centre). Avant, il était bleu très clair en haut et en
     bas : flash clair à l'ouverture et barre Safari restée bleu nuit au-dessus. */
.detail > .state-msg {
  min-height: 70vh;
}
html.theme-night .hh {
  background:
    url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='160' height='160'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='2' stitchTiles='stitch'/><feColorMatrix values='0 0 0 0 1  0 0 0 0 1  0 0 0 0 1  0 0 0 .05 0'/></filter><rect width='100%' height='100%' filter='url(%23n)'/></svg>"),
    radial-gradient(70% 45% at 50% 62%, rgba(255, 255, 255, 0.14), rgba(255, 255, 255, 0) 70%),
    linear-gradient(180deg, #07152d 0%, #0c2148 9%, #2a4a85 20%, #4269ab 32%, #5b84c4 50%, #4269ab 68%, #2a4a85 80%, #0c2148 91%, #07152d 100%);
  background-color: #07152d;
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .avatar {
  box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.22),
    0 8px 20px rgba(0, 0, 0, 0.66);
}
html.theme-night .player:hover .avatar {
  box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.3),
    0 12px 26px rgba(0, 0, 0, 0.7);
}
html.theme-night .avatar-initials {
  text-shadow: 0 1px 3px rgba(0, 0, 0, 0.55);
}
html.theme-night .avatar-flag {
  background: #0e2247;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.7);
}
html.theme-night .result-showcase {
  background: #1f3a6e;
}
html.theme-night .result-flag {
  background: #0e2247;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.7);
}
html.theme-night .result-winner {
  text-shadow: 0 4px 24px rgba(0, 0, 0, 0.7);
}
html.theme-night .h2h-score.lead .h2h-number {
  color: #fff;
}
html.theme-night .h2h-lead-tag {
  color: #fff;
  background: rgba(255, 255, 255, 0.1);
}
html.theme-night .stats-table th.th-a {
  color: #fff;
}
html.theme-night .stats-table td.win {
  color: #fff;
}
html.theme-night .stats-table tbody tr:hover {
  background: rgba(255, 255, 255, 0.05);
}
html.theme-night .unlock-overlay {
  background: rgba(31, 58, 110, 0.86);
}
html.theme-night .unlock-modal {
  box-shadow: 0 32px 64px -20px rgba(0, 0, 0, 0.7);
}
html.theme-night .unlock-poster-text {
  text-shadow: 0 4px 18px rgba(0, 0, 0, 0.66);
}
html.theme-night .factors li:hover {
  background: rgba(255, 255, 255, 0.05);
}
html.theme-night .factor-favors {
  color: #fff;
}
html.theme-night .duel-scores b.a {
  color: #fff;
}
html.theme-night .duel-verdict {
  background: #152b52;
  color: #a9b4c8;
}
html.theme-night .duel-verdict.a {
  background: #1f3a6e;
}
</style>

<style scoped>
/* Fenêtre « analyse du jour » (formule Starter, 21/11/2026). */
.starter-modal {
  padding-top: 26px;
}
.starter-close {
  position: absolute;
  top: 10px;
  right: 12px;
  border: 0;
  background: none;
  color: var(--grey);
  font-size: 16px;
  cursor: pointer;
}
.starter-ball {
  display: block;
  width: 40px;
  height: 40px;
  margin: 0 auto 12px;
  animation: unlockBallBounce 1.8s ease-in-out infinite;
}
.starter-title {
  margin: 0 0 8px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 22px;
  font-weight: 400;
  letter-spacing: -0.01em;
}
.starter-title b {
  font-weight: 800;
}
.starter-text {
  margin: 0 0 18px;
  font-size: 14px;
  line-height: 1.5;
  color: var(--grey);
}
.starter-text b {
  color: var(--ink);
}
.starter-link {
  display: block;
  margin-top: 10px;
  font-weight: 700;
  color: var(--ink);
}
.starter-error {
  margin: -6px 0 12px;
  font-size: 13px;
  color: #d9534f;
}
.starter-upgrade {
  width: 100%;
  border: 0;
  background: none;
  font: inherit;
  font-size: 13px;
  font-weight: 700;
  color: var(--ink);
}
@media (prefers-reduced-motion: reduce) {
  .starter-ball {
    animation: none;
  }
}
</style>
