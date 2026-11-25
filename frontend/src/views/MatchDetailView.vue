<script setup>
import { computed, reactive, ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, ApiError } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import { useFreeSampleStore } from '@/stores/freeSample'
import { googleAds } from '@/utils/googleAds'
import PaywallModal from '@/components/PaywallModal.vue'
import TourBadge from '@/components/TourBadge.vue'
import SplitBar from '@/components/ui/SplitBar.vue'
import SurfaceTag from '@/components/ui/SurfaceTag.vue'
import TIcon from '@/components/ui/TIcon.vue'
import { initials, avatarGradient, flagUrl, hasPhoto, eloForSurface, handLabel } from '@/utils/playerVisuals'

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

// Popup "débloquer l'analyse complète" (16/09/2026, sur demande explicite,
// avec une capture de référence à l'appui) : sur un match verrouillé, plus
// de carte plate posée dans la page — une popup s'ouvre d'elle-même juste
// après l'écran "versus", construite comme une seule affiche (icône +
// message en gros, peu de texte autour) plutôt qu'un bloc de texte. Le
// bouton "S'abonner" à l'intérieur ouvre ensuite le vrai popup de
// paiement (paywallOpen / PaywallModal.vue) — jamais l'inverse : cette
// popup-ci ne collecte ni carte ni email, elle ne fait qu'annoncer.
const showUnlockPopup = ref(false)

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
    pctRow('Forme récente (victoires)', a, b, 'recent_form'),
    numberRow('Dynamique (Elo, 8 derniers matchs)', a, b, 'momentum', { signed: true }),
    numberRow('Repos avant ce match', a, b, 'days_rest', { suffix: ' j', compare: false }),
    numberRow('Minutes jouées (10 derniers jours)', a, b, 'fatigue_minutes', { suffix: ' min', higher: false }),
    pctRow("Taux d'exploit (vs mieux classé)", a, b, 'upset_rate'),
    pctRow('Efficacité vs gauchers', a, b, 'winrate_vs_left'),
    pctRow('Efficacité vs droitiers', a, b, 'winrate_vs_right'),
    numberRow('Indice de service', a, b, 'serve_score'),
    numberRow('Indice de retour', a, b, 'return_score'),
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
    valueA: pctA != null ? `${wA}V-${lA}D (${pctA}%)` : '—',
    valueB: pctB != null ? `${wB}V-${lB}D (${pctB}%)` : '—',
    rawA: pctA,
    rawB: pctB,
    higher: true,
  }
}

function statRow(label, statsA, statsB, key, { suffix = '', higher = true } = {}) {
  const rawA = statsA?.[key] ?? null
  const rawB = statsB?.[key] ?? null
  if (rawA == null && rawB == null) return null
  return {
    label,
    valueA: rawA != null ? `${rawA}${suffix}` : '—',
    valueB: rawB != null ? `${rawB}${suffix}` : '—',
    rawA,
    rawB,
    higher,
  }
}

const careerRows = computed(() => {
  if (!careerStatsA.value && !careerStatsB.value) return []
  const a = careerStatsA.value
  const b = careerStatsB.value
  const rows = [recordRow('Bilan carrière', a, b, 'wins', 'losses')]

  const surfaceField = SURFACE_CAREER_FIELD[match.value?.surface]
  if (surfaceField) {
    rows.push(recordRow(`Bilan ${surfaceField.label}`, a, b, surfaceField.wins, surfaceField.losses))
  }

  rows.push(
    statRow('Titres', a, b, 'titles'),
    statRow('Aces / match', a, b, 'aces_per_match'),
    statRow('Doubles fautes', a, b, 'double_faults', { higher: false }),
    statRow('1ères balles in', a, b, 'first_in_pct', { suffix: '%' }),
    statRow('Pts gagnés en 1ère balle', a, b, 'first_won_pct', { suffix: '%' }),
    statRow('Pts gagnés en 2e balle', a, b, 'second_won_pct', { suffix: '%' }),
    statRow('Balles de break sauvées', a, b, 'bp_saved_pct', { suffix: '%' }),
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
const RADAR_DIMENSIONS = [
  { key: 'eloSurface', label: 'Niveau sur cette surface' },
  { key: 'forme', label: 'Forme récente' },
  { key: 'repos', label: 'Repos avant ce match' },
  { key: 'service', label: 'Service' },
  { key: 'retour', label: 'Retour' },
  { key: 'h2h', label: 'Confrontations directes' },
]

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
// Conversion « Achat » Google Ads : la formule a été notée par PaywallModal
// juste avant la redirection Whop ; comptée une seule fois.
if (justPaid.value) googleAds.trackPendingPurchase()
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
  } else if (forbidden.value && route.query.autoPaywall === '1') {
    // autoPaywall=1 (03/11/2026, sur demande explicite "renvoie directement
    // sur la page de paiement") : vient de PaywallModal.vue -> ConnexionView
    // -> ici -- l'utilisateur venait déjà de cliquer "S'abonner" avant de se
    // connecter/inscrire, inutile de lui refaire voir le popup "débloquer
    // l'analyse" : on rouvre directement le vrai popup de paiement.
    paywallOpen.value = true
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
    paywallOpen.value = true
  }
}

onMounted(async () => {
  freeSampleStore.fetchFreeSampleMatch()
  await loadMatch()
  loading.value = false

  // Refonte 18/11/2026 : plus d'écran « versus » de 1,8 s avant le contenu,
  // la suite s'enchaîne immédiatement.
  afterVersusIntro()
})
// --- Refonte « feuille de match » (18/11/2026) ---------------------------
// La prédiction lisible : celle du détail (abonné ou match offert), sinon
// l'aperçu embarqué dans le match (abonné/admin).
const pred = computed(() => {
  if (prediction.value?.favoritePlayer) return prediction.value
  if (match.value?.prediction?.favoritePlayer) return match.value.prediction
  return null
})
const pctA = computed(() => {
  const p = pred.value
  if (!p || !match.value) return null
  const favIsA = p.favoritePlayer.id === match.value.playerA.id
  return (favIsA ? p.probabilityFavorite : 1 - p.probabilityFavorite) * 100
})
const isFinished = computed(() => ['finished', 'walkover'].includes(match.value?.status))
const CONFIDENCE = { faible: 'Confiance faible', moyen: 'Confiance moyenne', eleve: 'Confiance élevée' }
const whenText = computed(() => {
  if (!match.value) return ''
  if (match.value.status === 'live') return 'En cours'
  const d = new Date(match.value.scheduledAt)
  const date = d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
  return isFinished.value ? date : `${date}, ${d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}`
})
const verdict = computed(() => {
  const p = pred.value
  const w = match.value?.winner
  if (!isFinished.value || !p || !w) return null
  const favPct = Math.round(p.probabilityFavorite * 100)
  return p.favoritePlayer.id === w.id
    ? { ok: true, text: `Le favori du modèle a gagné (${favPct} % annoncés).` }
    : { ok: false, text: `Surprise : ${lastName(p.favoritePlayer)}, favori à ${favPct} %, a perdu.` }
})
const sides = computed(() => (match.value ? [match.value.playerA, match.value.playerB] : []))
</script>

<template>
  <div class="detail">
    <RouterLink to="/matchs" class="back"><TIcon name="arrow-left" :size="14" />Tous les matchs</RouterLink>

    <div v-if="loading" class="state" aria-label="Chargement du match">
      <div class="sk sk-1"></div>
      <div class="sk sk-2"></div>
      <div class="sk sk-2"></div>
    </div>

    <div v-else-if="!match" class="state">
      <h1 class="state-title">Match introuvable</h1>
      <p>Ce match n'existe pas ou n'a pas pu être chargé.</p>
      <RouterLink to="/matchs" class="t-btn t-btn--ghost">Retour aux matchs</RouterLink>
    </div>

    <template v-else>
      <!-- Feuille de match : en-tête et tableau de score -->
      <header class="head">
        <p class="meta">
          <TourBadge :tour="match.playerA.tour" />
          <RouterLink :to="{ name: 'tournament-detail', params: { name: match.tournamentName } }" class="meta-link">{{ match.tournamentName }}</RouterLink>
          <span v-if="match.round && match.round !== '?'">{{ match.round }}</span>
          <SurfaceTag :surface="match.surface" />
          <span :class="{ live: match.status === 'live' }">{{ whenText }}</span>
        </p>

        <table class="score">
          <caption class="visually-hidden">Joueurs et score</caption>
          <tbody>
            <tr
              v-for="p in sides"
              :key="p.id"
              :class="{ won: match.winner?.id === p.id, lost: isFinished && match.winner && match.winner.id !== p.id }"
            >
              <th scope="row">
                <span class="who">
                  <span class="avatar" :style="!showPhoto(p) ? avatarGradient(p.fullName) : null">
                    <img v-if="showPhoto(p)" :src="p.photoUrl" alt="" @error="onPhotoError(p.id)" />
                    <template v-else>{{ initials(p.fullName) }}</template>
                  </span>
                  <span class="who-text">
                    <RouterLink :to="{ name: 'player-profile', params: { id: p.id } }" class="name t-cond">{{ p.fullName }}</RouterLink>
                    <span class="facts">
                      <img v-if="flagUrl(p.countryCode)" :src="flagUrl(p.countryCode)" alt="" class="flag" width="16" height="12" @error="$event.target.style.display = 'none'" />
                      <span>{{ p.atpWtaRank ? `N°${p.atpWtaRank} mondial` : 'Non classé' }}</span>
                      <span v-if="eloForSurface(p, match.surface) != null">Elo surface {{ Math.round(eloForSurface(p, match.surface)) }}</span>
                      <span v-if="handLabel(p.dominantHand)">{{ handLabel(p.dominantHand) }}</span>
                    </span>
                  </span>
                </span>
              </th>
              <td class="mark">
                <span v-if="match.winner?.id === p.id" class="won-mark"><TIcon name="check" :size="16" />Vainqueur</span>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-if="isFinished && match.scoreText" class="final">
          <span>{{ match.status === 'walkover' ? 'Forfait' : 'Score' }}</span>
          <b class="t-cond">{{ match.scoreText }}</b>
        </p>
      </header>

      <p v-if="freeSampleStore.match?.id === match.id" class="offered">
        <b>Match offert.</b> L'analyse complète de ce match est ouverte pour toi. Les autres matchs sont réservés aux abonnés.
      </p>

      <!-- Probabilité -->
      <section v-if="pred && pctA != null" class="proba" aria-labelledby="h-proba">
        <div class="section-head">
          <h2 id="h-proba">{{ isFinished ? 'Ce que le modèle annonçait' : 'Chances de victoire' }}</h2>
          <span class="section-note">{{ CONFIDENCE[pred.confidenceLevel] ?? '' }}</span>
        </div>
        <div class="proba-names">
          <span>{{ lastName(match.playerA) }}</span>
          <span>{{ lastName(match.playerB) }}</span>
        </div>
        <SplitBar size="lg" :pct-a="pctA" :name-a="match.playerA.fullName" :name-b="match.playerB.fullName" />
        <p v-if="verdict" class="verdict" :class="{ ok: verdict.ok }">
          <TIcon :name="verdict.ok ? 'check' : 'alert'" :size="16" />{{ verdict.text }}
        </p>
      </section>

      <!-- Accès -->
      <section v-if="forbidden && activating" class="gate">
        <p class="gate-title">Paiement reçu. Ton abonnement s'active…</p>
        <p>La page se met à jour toute seule dans quelques secondes.</p>
      </section>
      <section v-else-if="forbidden" class="gate" aria-labelledby="h-gate">
        <h2 id="h-gate" class="gate-title"><TIcon name="lock" :size="18" />L'analyse de ce match est réservée aux abonnés</h2>
        <ul class="gate-list">
          <li>Les chances de victoire de chaque joueur</li>
          <li>Les raisons du favori, critère par critère</li>
          <li>Forme du moment, face-à-face et palmarès comparés</li>
        </ul>
        <div class="gate-actions">
          <button type="button" class="t-btn t-btn--lime" @click="paywallOpen = true">Voir les formules</button>
          <button v-if="!auth.isAuthenticated" type="button" class="t-btn t-btn--ghost" @click="goToLogin()">J'ai déjà un compte</button>
        </div>
      </section>

      <template v-else-if="prediction">
        <!-- Raisons -->
        <section v-if="prediction.explanationFactors?.length" class="block" aria-labelledby="h-why">
          <div class="section-head">
            <h2 id="h-why">Pourquoi ce favori</h2>
          </div>
          <ul class="factors">
            <li v-for="(factor, i) in prediction.explanationFactors" :key="i">
              <span class="factor-label">{{ factor.label }}</span>
              <span class="factor-side" :class="{ warn: factor.tone === 'warn' }">
                avantage {{ lastName(factor.favors === 'A' ? match.playerA : match.playerB) }}
              </span>
            </li>
          </ul>
        </section>

        <!-- Critère par critère -->
        <section v-if="tierRows.length" class="block" aria-labelledby="h-tier">
          <div class="section-head">
            <h2 id="h-tier">Critère par critère</h2>
            <span class="section-note">Note de S (meilleur) à D</span>
          </div>
          <div class="tier-names">
            <span>{{ lastName(match.playerA) }}</span>
            <span>{{ lastName(match.playerB) }}</span>
          </div>
          <div v-for="row in tierRows" :key="row.key" class="tier">
            <span class="tier-grade" :class="{ lead: row.scoreA > row.scoreB }">{{ row.tierA }}</span>
            <div class="tier-mid">
              <span class="tier-label">{{ row.label }}</span>
              <span class="tier-track" role="img" :aria-label="row.explanation">
                <span class="tier-a" :style="{ width: row.pctA + '%' }"></span>
                <span class="tier-b"></span>
              </span>
            </div>
            <span class="tier-grade" :class="{ lead: row.scoreB > row.scoreA }">{{ row.tierB }}</span>
          </div>
        </section>

        <!-- Face-à-face -->
        <section v-if="headToHead && headToHead.wins_player + headToHead.wins_opponent > 0" class="block" aria-labelledby="h-h2h">
          <div class="section-head">
            <h2 id="h-h2h">Face-à-face</h2>
          </div>
          <p class="h2h">
            <span>{{ lastName(match.playerA) }}</span>
            <b class="t-cond" :class="{ lead: headToHead.wins_player > headToHead.wins_opponent }">{{ headToHead.wins_player }}</b>
            <span class="h2h-dash">–</span>
            <b class="t-cond" :class="{ lead: headToHead.wins_opponent > headToHead.wins_player }">{{ headToHead.wins_opponent }}</b>
            <span>{{ lastName(match.playerB) }}</span>
          </p>
        </section>

        <!-- Tableaux comparés -->
        <section v-for="tbl in [{ id: 'form', title: 'Forme du moment', rows: snapshotRows }, { id: 'career', title: 'Palmarès carrière', rows: careerRows }]" v-show="tbl.rows.length" :key="tbl.id" class="block" :aria-labelledby="`h-${tbl.id}`">
          <div class="section-head">
            <h2 :id="`h-${tbl.id}`">{{ tbl.title }}</h2>
          </div>
          <table class="cmp">
            <thead>
              <tr>
                <th scope="col" class="cmp-a">{{ lastName(match.playerA) }}</th>
                <th scope="col"><span class="visually-hidden">Critère</span></th>
                <th scope="col" class="cmp-b">{{ lastName(match.playerB) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in tbl.rows" :key="row.label">
                <td class="cmp-a" :class="{ win: winsA(row) }">{{ row.valueA }}</td>
                <th scope="row">{{ row.label }}</th>
                <td class="cmp-b" :class="{ win: winsB(row) }">{{ row.valueB }}</td>
              </tr>
            </tbody>
          </table>
        </section>

        <!-- Historique -->
        <section v-if="calibration && calibration.sampleSize > 0" class="block" aria-labelledby="h-hist">
          <div class="section-head">
            <h2 id="h-hist">Ce niveau de probabilité, par le passé</h2>
          </div>
          <p class="hist">
            Sur <b>{{ calibration.sampleSize }}</b> match{{ calibration.sampleSize > 1 ? 's' : '' }} annoncés entre
            <b>{{ calibration.rangeLabel }}</b>, le favori a gagné <b>{{ calibration.actualWinRate }} %</b> des fois.
            <RouterLink :to="{ name: 'model-reliability' }" class="inline-link">Voir le bilan complet</RouterLink>
          </p>
        </section>
      </template>
    </template>
  </div>
  <PaywallModal :open="paywallOpen" @close="paywallOpen = false" />
</template>

<style scoped>
.detail {
  padding-top: 28px;
  max-width: 880px;
}
.back {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--fs-sm);
  font-weight: 600;
  color: var(--ink-2);
}
.back:hover {
  color: var(--ink);
}

/* En-tête / tableau de score */
.head {
  margin-top: 24px;
  border-top: 2px solid var(--ink);
}
.meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 14px;
  margin: 0;
  padding: 12px 0;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.meta-link {
  font-weight: 700;
  color: var(--ink);
  text-decoration: underline;
  text-decoration-color: var(--rule-strong);
  text-underline-offset: 3px;
}
.meta .live {
  padding: 1px 6px;
  border-radius: 3px;
  background: var(--lime);
  color: var(--ink);
  font-weight: 700;
}
.score {
  width: 100%;
  border-collapse: collapse;
}
.score th,
.score td {
  padding: 16px 0;
  border-top: 1px solid var(--rule);
  text-align: left;
  font-weight: inherit;
}
.who {
  display: flex;
  align-items: center;
  gap: 14px;
}
.avatar {
  flex: none;
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  overflow: hidden;
  background: var(--sunk);
  font-weight: 700;
}
.avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.who-text {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.name {
  font-size: clamp(1.75rem, 1.1rem + 2.4vw, 2.75rem);
  text-transform: uppercase;
}
.name:hover {
  text-decoration: underline;
  text-decoration-thickness: 2px;
  text-underline-offset: 4px;
}
.lost .name {
  color: var(--ink-3);
}
.facts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 14px;
  font-size: var(--fs-sm);
  color: var(--ink-3);
}
.flag {
  width: 16px;
  height: 12px;
  object-fit: cover;
  box-shadow: 0 0 0 1px var(--rule);
}
.mark {
  text-align: right !important;
  white-space: nowrap;
}
.won-mark {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  color: var(--good);
  font-weight: 700;
}
.final {
  display: flex;
  align-items: baseline;
  gap: 14px;
  margin: 0;
  padding: 14px 0;
  border-top: 1px solid var(--rule);
  color: var(--ink-3);
  font-size: var(--fs-sm);
}
.final b {
  font-size: var(--fs-2xl);
  color: var(--ink);
}

.offered {
  margin: 20px 0 0;
  padding: 12px 14px;
  border-radius: var(--r-control);
  background: var(--lime-soft);
}

/* Sections */
.proba,
.block,
.gate {
  margin-top: 48px;
}
.section-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 16px;
  padding-bottom: 8px;
  margin-bottom: 16px;
  border-bottom: 2px solid var(--ink);
}
.section-head h2 {
  margin: 0;
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-xl);
  text-transform: uppercase;
}
.section-note {
  font-size: var(--fs-sm);
  color: var(--ink-3);
}
.proba-names,
.tier-names {
  display: flex;
  justify-content: space-between;
  margin-bottom: 8px;
  font-size: var(--fs-sm);
  font-weight: 700;
}
.verdict {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 18px 0 0;
  font-weight: 600;
  color: var(--warn);
}
.verdict.ok {
  color: var(--good);
}

.gate {
  padding: 24px;
  border: 1px solid var(--rule-strong);
  border-radius: var(--r-panel);
  background: var(--sheet);
}
.gate-title {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 0 0 12px;
  font-size: var(--fs-xl);
  font-weight: 750;
}
.gate-list {
  margin: 0 0 20px;
  padding-left: 20px;
  color: var(--ink-2);
}
.gate-list li + li {
  margin-top: 4px;
}
.gate-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.factors {
  list-style: none;
  margin: 0;
  padding: 0;
}
.factors li {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 16px;
  padding: 11px 0;
  border-bottom: 1px solid var(--rule);
}
.factor-label {
  font-weight: 550;
}
.factor-side {
  flex: none;
  padding: 1px 7px;
  border-radius: 3px;
  background: var(--lime);
  font-size: var(--fs-sm);
  font-weight: 700;
}
.factor-side.warn {
  background: var(--sunk);
}

.tier {
  display: grid;
  grid-template-columns: 2rem 1fr 2rem;
  align-items: end;
  gap: 14px;
  padding: 10px 0;
  border-bottom: 1px solid var(--rule);
}
.tier-grade {
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-xl);
  line-height: 1;
  color: var(--ink-3);
  text-align: center;
}
.tier-grade.lead {
  color: var(--ink);
}
.tier-mid {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.tier-label {
  font-size: var(--fs-sm);
  text-align: center;
  color: var(--ink-2);
}
.tier-track {
  display: flex;
  gap: 2px;
  height: 6px;
}
.tier-a {
  background: var(--ink);
  border-radius: 1px 0 0 1px;
}
.tier-b {
  flex: 1;
  background: var(--rule-strong);
  border-radius: 0 1px 1px 0;
}

.h2h {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 16px;
  margin: 8px 0 0;
  font-weight: 600;
}
.h2h b {
  font-size: var(--fs-4xl);
  color: var(--ink-3);
}
.h2h b.lead {
  color: var(--ink);
}
.h2h-dash {
  color: var(--ink-3);
}

.cmp {
  width: 100%;
  border-collapse: collapse;
}
.cmp th,
.cmp td {
  padding: 10px 6px;
  border-bottom: 1px solid var(--rule);
  font-weight: inherit;
}
.cmp thead th {
  font-size: var(--fs-sm);
  font-weight: 700;
  border-bottom-color: var(--rule-strong);
}
.cmp tbody th {
  font-size: var(--fs-sm);
  color: var(--ink-2);
  text-align: center;
}
.cmp-a {
  text-align: left;
  width: 30%;
}
.cmp-b {
  text-align: right;
  width: 30%;
}
.cmp td.win {
  font-weight: 800;
}
.cmp td.win::after {
  content: '';
  display: inline-block;
  width: 6px;
  height: 6px;
  margin: 0 0 2px 6px;
  border-radius: 50%;
  background: var(--ink);
}
.cmp td.cmp-b.win::after {
  display: none;
}
.cmp td.cmp-b.win::before {
  content: '';
  display: inline-block;
  width: 6px;
  height: 6px;
  margin: 0 6px 2px 0;
  border-radius: 50%;
  background: var(--ink);
}

.hist {
  max-width: 62ch;
  margin: 0;
  color: var(--ink-2);
}
.hist b {
  color: var(--ink);
}
.inline-link {
  margin-left: 4px;
  font-weight: 650;
  color: var(--ink);
  text-decoration: underline;
  text-underline-offset: 3px;
}

/* États */
.state {
  margin-top: 24px;
}
.state-title {
  margin: 0 0 8px;
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-3xl);
  text-transform: uppercase;
}
.state p {
  margin: 0 0 16px;
  color: var(--ink-2);
}
.sk {
  border-radius: var(--r-control);
  background: var(--sunk);
  margin-bottom: 12px;
  animation: pulse 1.4s ease-in-out infinite;
}
.sk-1 {
  height: 40px;
  width: 60%;
}
.sk-2 {
  height: 84px;
}
@keyframes pulse {
  50% {
    opacity: 0.45;
  }
}

@media (max-width: 560px) {
  .avatar {
    width: 40px;
    height: 40px;
  }
  .won-mark {
    font-size: 0;
    gap: 0;
  }
  .cmp th,
  .cmp td {
    font-size: var(--fs-sm);
  }
}
</style>
