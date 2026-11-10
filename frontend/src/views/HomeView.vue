<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import { useRouter, RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { hasPhoto } from '@/utils/playerVisuals'
import MatchCard from '@/components/MatchCard.vue'
import { useFreeSampleStore } from '@/stores/freeSample'

const router = useRouter()
const freeSampleStore = useFreeSampleStore()

// Carrousel du hero : une photo par surface (dur / terre battue / gazon), en
// écho direct à la section "Couverture" plus bas. Chaque slide part d'une
// photo d'action générique sous licence libre (Pexels, aucun joueur
// identifiable) — voir SHOWCASE_FALLBACK — et loadShowcaseFavorites() la
// remplace, une fois le composant monté, par un VRAI joueur en tête d'un
// vrai match à venir/en cours sur cette surface (17/09/2026, sur demande
// explicite de mettre en avant "des grosses stars sur des matchs
// importants" en photo). Volontairement PAS de vraie photo d'action de
// presse (Getty/AP, etc. — droits d'auteur bien plus stricts qu'un portrait)
// : on réutilise exactement la même source déjà utilisée partout ailleurs
// sur le site pour les joueurs (portrait Wikipedia via player.photoUrl, voir
// import_player_photos_wikipedia.py) plutôt que d'inventer une photo qu'on
// n'a pas le droit de publier. Si aucun match exploitable n'est trouvé pour
// une surface (creux du calendrier, aucun joueur avec photo…), cette surface
// garde simplement sa photo de secours Pexels — jamais de portrait inventé.
//
// Photos de secours changées le 17/09/2026 (demande explicite) pour des
// prises de vue plus "premium" (drone/aérien, terrains vides, haute
// résolution) — voir aussi le filtre `p.tour === 'atp'` dans
// loadShowcaseFavorites() ci-dessous, qui garantit qu'un vrai joueur mis en
// avant ici est toujours un joueur du circuit ATP (jamais une joueuse WTA),
// sur demande explicite également.
//
// Deuxième passe le 17/09/2026 (toujours sur demande explicite, après retour
// sur le premier choix) : le court "Dur" coincé entre deux immeubles et le
// court "Gazon" au rendu trop sombre ont été remplacés — "Dur" par un
// ensemble de courts bleus en plein jour entouré de verdure (pas de bâtiment
// dans le cadre), "Gazon" par un gros plan lumineux sur les lignes blanches
// d'un vrai gazon (le rendu large de Melbourne posait un problème de
// luminosité). Terre battue inchangée (déjà jugée correcte).
//
// Troisième passe le 29/09/2026 (demande explicite du CEO, "plus premium,
// effet wow" que les courts vides ci-dessus) : d'abord essayé avec 5 captures
// fournies directement par le CEO (photos de tribunes/matchs, hébergées un
// temps dans frontend/public/hero/), puis abandonné sur demande explicite car
// leur provenance/droits n'étaient pas garantis (logos de sponsors visibles).
// Un premier remplacement par des photos d'action génériques sous licence
// libre a ensuite été jugé encore trop plat ("je n'aime pas les images").
// Remplacées ici par des vraies photos d'ambiance de tournoi (Roland-Garros,
// French Open, US Open), toujours sous licence libre Pexels — mêmes
// conditions d'usage que les photos de secours d'origine plus haut — mais
// avec de vrais stades/tribunes pleins plutôt que des courts vides ou une
// action générique, pour se rapprocher de l'effet recherché. Photo "Gazon"
// changée plusieurs fois ensuite sur retours explicites ("pas fade", "en
// grand sur un terrain") — choisie avec le CEO parmi plusieurs propositions,
// finalement une vue aérienne drone sous licence libre Unsplash (même
// principe que Pexels : gratuite, usage commercial autorisé) plutôt que
// Pexels, faute d'y trouver un rendu assez vif. Chargées
// directement depuis le CDN Pexels — pas de copie locale. Terre battue et Dur
// ont chacune 2 photos (2 entrées avec le même `apiSurface`) —
// loadShowcaseFavorites() ci-dessous boucle sur CHAQUE entrée du tableau, pas
// sur chaque surface unique, donc ça fonctionne sans changement à cette
// fonction.
//
// Quatrième passe le 10/11/2026 (demande explicite, nouvelle direction "bord
// de mer / Côte d'Azur") : 5 photos proposées pour cette passe, mais 3
// écartées après vérification des droits — une vraie photo de presse
// (joueur ATP identifiable, même risque que les captures écartées le
// 29/09/2026 ci-dessus), une avec filigrane Getty Images explicite, et une
// qui était en réalité une publicité sponsorisée Instagram (marque tierce,
// voir conversation). Remplacées par 3 photos Pexels (licence libre, mêmes
// conditions que plus haut) dans le même esprit "club de luxe, bord de mer,
// golden hour". Les 2 photos restantes (terre-1 et dur-1) sont les photos
// personnelles envoyées explicitement par le client, droits confirmés en
// conversation — copiées localement dans public/images/ (contrairement aux
// autres entrées ci-dessous, toujours hotlinkées depuis le CDN Pexels)
// puisqu'elles n'existent nulle part ailleurs en ligne.
const SHOWCASE_FALLBACK = [
  {
    key: 'terre-1',
    apiSurface: 'terre_battue',
    label: 'Terre battue',
    place: 'Court en terre battue, bord de mer',
    img: '/images/hero-terre-montecarlo.jpg',
  },
  {
    key: 'terre-2',
    apiSurface: 'terre_battue',
    label: 'Terre battue',
    place: 'Court en terre battue',
    img: 'https://images.pexels.com/photos/30617588/pexels-photo-30617588.jpeg?auto=compress&cs=tinysrgb&w=1920',
  },
  {
    key: 'gazon',
    apiSurface: 'gazon',
    label: 'Gazon',
    place: 'Court en gazon',
    img: 'https://images.pexels.com/photos/34116480/pexels-photo-34116480.jpeg?auto=compress&cs=tinysrgb&w=1920',
  },
  {
    key: 'dur-1',
    apiSurface: 'dur',
    label: 'Dur',
    place: 'Court en dur, golden hour',
    img: '/images/hero-dur-coucher-soleil.jpg',
  },
  {
    key: 'dur-2',
    apiSurface: 'dur',
    label: 'Dur',
    place: 'Court en dur',
    img: 'https://images.pexels.com/photos/5751696/pexels-photo-5751696.jpeg?auto=compress&cs=tinysrgb&w=1920',
  },
]
const slides = ref(SHOWCASE_FALLBACK.map((s) => ({ ...s, hasRealTournament: false })))
const activeSlide = ref(0)
let slideTimer = null

// Vérifie qu'une image se charge vraiment avant de l'utiliser en fond de
// carrousel : contrairement à une balise <img> (qui a déjà un repli visuel
// naturel en cas d'échec), un background-image CSS raté reste simplement
// invisible, sans aucun signal — d'où ce test explicite pour ne jamais
// remplacer une photo de secours qui marche par une URL cassée.
function preloadImage(url) {
  return new Promise((resolve) => {
    const img = new Image()
    img.onload = () => resolve(true)
    img.onerror = () => resolve(false)
    img.src = url
  })
}

async function loadShowcaseFavorites() {
  await Promise.all(
    SHOWCASE_FALLBACK.map(async (s, i) => {
      try {
        const data = await api.get(
          `/api/tennis_matches?surface=${s.apiSurface}&status[]=scheduled&status[]=live&order[scheduledAt]=asc&itemsPerPage=15`,
        )
        const matches = data['hydra:member'] ?? data['member'] ?? data
        for (const m of matches) {
          const favorite = m.prediction?.favoritePlayer
          const candidates = favorite ? [favorite, m.playerA, m.playerB] : [m.playerA, m.playerB]
          // tour === 'atp' (sur demande explicite, jamais une joueuse WTA en
          // photo ici) — donnée réelle exposée par l'API (Player::$tour, cf.
          // TourBadge.vue qui s'en sert déjà pour la puce ATP/WTA), jamais
          // devinée.
          const player = candidates.find((p) => p && p.tour === 'atp' && hasPhoto(p))
          if (player && (await preloadImage(player.photoUrl))) {
            slides.value[i] = { ...slides.value[i], img: player.photoUrl, place: m.tournamentName, player: player.fullName }
            return
          }
        }
      } catch {
        // Silencieux : cette surface garde sa photo de secours Pexels.
      }
    }),
  )
}

// Légendes cliquables (06/10/2026, demande explicite "comme pour les autres
// tournois") : volontairement une fonction SÉPARÉE de loadShowcaseFavorites()
// ci-dessus plutôt qu'une réactivation de celle-ci. loadShowcaseFavorites()
// reste désactivée pour la raison documentée dans onMounted (remplacer la
// photo de fond par un portrait de joueur rend mal en plein écran) — cette
// fonction-ci ne touche JAMAIS `img`, uniquement `place` (donc la légende
// affichée) et `hasRealTournament` (donc si cette légende devient un lien).
// Pas besoin non plus de chercher un joueur précis avec photo : seul le nom
// du tournoi du match le plus proche sur cette surface nous intéresse ici.
async function loadShowcaseTournaments() {
  // Perf (13/10/2026) : avant, cette fonction lançait UN appel API par
  // entrée de SHOWCASE_FALLBACK (5), alors que "terre_battue" et "dur" y
  // apparaissent chacune deux fois (2 photos, même apiSurface, voir le
  // commentaire en tête de SHOWCASE_FALLBACK) — 2 appels identiques (même
  // URL, même réponse) lancés en double pour rien à chaque visite de
  // l'accueil. On ne garde qu'UN appel par surface distincte (3 au lieu de
  // 5), puis son résultat est appliqué à toutes les entrées qui partagent
  // cette surface — comportement final identique, juste moins d'appels
  // réseau.
  const uniqueSurfaces = [...new Set(SHOWCASE_FALLBACK.map((s) => s.apiSurface))]
  await Promise.all(
    uniqueSurfaces.map(async (surface) => {
      try {
        const data = await api.get(
          `/api/tennis_matches?surface=${surface}&status[]=scheduled&status[]=live&order[scheduledAt]=asc&itemsPerPage=1`,
        )
        const matches = data['hydra:member'] ?? data['member'] ?? data
        const tournamentName = matches[0]?.tournamentName
        if (tournamentName) {
          SHOWCASE_FALLBACK.forEach((s, i) => {
            if (s.apiSurface === surface) {
              slides.value[i] = { ...slides.value[i], place: tournamentName, hasRealTournament: true }
            }
          })
        }
      } catch {
        // Silencieux : les slides de cette surface gardent leur légende de
        // secours (texte simple, jamais cliquable — voir
        // activeTournamentLink plus bas).
      }
    }),
  )
}

function scheduleNextSlide() {
  clearInterval(slideTimer)
  slideTimer = setInterval(() => {
    activeSlide.value = (activeSlide.value + 1) % slides.value.length
  }, 5500)
}

function goToSlide(i) {
  activeSlide.value = i
  scheduleNextSlide()
}

// Carrousel cliquable (06/10/2026, demande explicite "comme pour les autres
// tournois") : un slide ne pointe vers une fiche tournoi QUE s'il a été
// hydraté par un vrai match en ce moment sur cette surface (hasRealTournament,
// voir loadShowcaseTournaments() plus haut). Un slide resté sur sa légende de
// secours garde donc un texte simple, jamais un lien mort vers un tournoi qui
// n'existe pas forcément sous ce nom exact ("Court en terre battue" n'est pas
// un vrai tournoi).
const activeTournamentLink = computed(() => {
  const s = slides.value[activeSlide.value]
  if (!s?.hasRealTournament) return null
  return { name: 'tournament-detail', params: { name: s.place } }
})

// "Effet wow" d'entrée : le tout premier slide (index 0) reçoit une classe
// .intro-slide le temps d'une entrée en fondu/zoom marquée (voir
// @keyframes heroSlideIntro dans le <style>) — ensuite retirée pour de bon,
// pour laisser place au léger zoom continu (heroKenBurns) sans jamais
// rejouer l'entrée sur les rotations suivantes du carrousel.
const introDone = ref(false)

// Révélation au scroll : même langage visuel (fondu + léger déplacement
// vers le haut) que le hero, mais appliqué au reste de la page au moment où
// chaque bloc entre dans le viewport plutôt qu'au montage du composant —
// sans ça, tout ce qui est sous le premier écran (désormais plein cadre)
// avait déjà fini son animation avant même d'être visible.
const vReveal = {
  mounted(el, binding) {
    el.classList.add('reveal')
    if (typeof binding.value === 'number' && binding.value > 0) {
      el.style.transitionDelay = binding.value + 'ms'
    }
    if (typeof IntersectionObserver === 'undefined') {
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

// Chiffres réels de GET /api/stats (backend : HomeStatsSummary/HomeStatsProvider)
// — remplace les valeurs fixes qui étaient codées en dur ici (voir l'ancien
// TODO). `value: null` = pas encore assez de données (même principe "aucune
// donnée inventée" que la page Fiabilité du modèle) : on affiche "—" et on
// n'anime rien, plutôt que d'animer un chiffre inventé. C'est notamment le
// cas aujourd'hui de "Value moyenne" : aucune cote de marché n'est encore
// intégrée côté ml-service (voir le docstring de HomeStatsSummary côté back).
const stats = ref([
  { key: 'successRate', value: null, decimals: 1, prefix: '', suffix: ' %', label: 'Réussite sur 90 jours' },
  { key: 'analyzedMatches', value: null, decimals: 0, prefix: '', suffix: '', label: 'Matchs analysés' },
  { key: 'valueEdge', value: null, decimals: 1, prefix: '+', suffix: ' %', label: 'Value moyenne vs cote de clôture' },
  { key: 'brier', value: null, decimals: 2, prefix: '', suffix: '', label: 'Brier score (plus bas = meilleur)' },
])

// Compteurs animés "premium" (09/09/2026) : une fois le vrai chiffre reçu de
// /api/stats, il ne s'affiche plus figé d'un coup mais monte en douceur
// depuis 0 — habillage purement visuel de l'ARRIVÉE de la donnée, jamais de
// valeur inventée : la cible de l'animation est toujours exactement la
// valeur réelle de l'API (même logique que "value: null" plus haut — on
// n'anime jamais un chiffre qu'on n'a pas encore). Désactivé pour les
// personnes ayant réduit les animations système (voir prefersReducedMotion),
// qui voient directement la valeur finale sans étape intermédiaire.
function prefersReducedMotion() {
  return typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
}
function animateTo(targetRef, finalValue, duration = 1300) {
  if (finalValue === null || finalValue === undefined) return
  if (prefersReducedMotion()) {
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
const animSuccessRate = ref(0)
const animAnalyzedMatches = ref(0)

const heroSuccessRate = computed(() => {
  if (stats.value[0].value === null) return '—'
  return animSuccessRate.value.toFixed(1).replace('.', ',') + ' %'
})
const heroAnalyzedMatches = computed(() => {
  if (stats.value[1].value === null) return '—'
  return new Intl.NumberFormat('fr-FR').format(Math.round(animAnalyzedMatches.value))
})

// "Victoires de la semaine" (05/11/2026, demande explicite, puis correction
// explicite : "pas de nouveau design, les vraies cartes comme dans les
// matchs terminés") : HomeStatsSummary::$recentWinMatchIds (voir
// HomeStatsProvider::computeRecentWinMatchIds() côté backend) ne donne que
// des ids — on recharge chaque match via le même GET /api/tennis_matches/{id}
// public que /matchs et on affiche les vraies MatchCard.vue, inchangées,
// exactement comme pour un match terminé partout ailleurs sur le site.
// Tableau vide = section masquée entièrement (v-if plus bas dans le
// template), jamais de carte "exemple" : même principe "aucune donnée
// inventée" que la section avis juste en dessous sur la page.
const recentWinMatches = ref([])
async function loadRecentWinMatches(matchIds) {
  if (!matchIds?.length) return
  try {
    const results = await Promise.all(matchIds.map((id) => api.get(`/api/tennis_matches/${id}`)))
    recentWinMatches.value = results.filter(Boolean)
  } catch (e) {
    // Silencieux, même logique que le reste de onMounted ci-dessous : la
    // section reste simplement masquée (v-if sur un tableau resté vide).
  }
}
function goToWinMatch(match) {
  router.push({ name: 'match-detail', params: { id: match.id } })
}

// Essai gratuit, passe "un match différent par visiteur" (29/10/2026) :
// le match gratuit DE CE visiteur (tiré au hasard, une seule fois, parmi
// les matchs éligibles — voir stores/freeSample.js / GetFreeSampleMatchController
// côté backend), utilisé pour pointer le lien du hero directement vers SA
// fiche plutôt que vers la liste générale des matchs — reste `null` tant
// qu'aucun match n'est éligible (état normal, voir freeSampleStore) : le
// lien reste alors masqué (v-if plus bas).
const freeSampleMatch = computed(() => freeSampleStore.match)

// Halo qui suit le curseur dans le hero (09/09/2026, passe "rendu premium") :
// pur détail d'ambiance, jamais activé au toucher (pas de souris → rien à
// suivre) ni si les animations système sont réduites — voir spotlightEnabled
// et le v-if sur .hero-spotlight dans le template.
const heroSpotlight = reactive({ x: 50, y: 38 })
const spotlightEnabled = ref(false)
function onHeroPointerMove(e) {
  const rect = e.currentTarget.getBoundingClientRect()
  heroSpotlight.x = ((e.clientX - rect.left) / rect.width) * 100
  heroSpotlight.y = ((e.clientY - rect.top) / rect.height) * 100
}

onMounted(async () => {
  spotlightEnabled.value = Boolean(window.matchMedia?.('(pointer: fine)').matches) && !prefersReducedMotion()

  try {
    const data = await api.get('/api/stats')
    stats.value[0].value = data.successRateLast90Days
    stats.value[1].value = data.analyzedMatchesCount
    stats.value[2].value = data.averageValueEdgePercent
    stats.value[3].value = data.brierScore
    loadRecentWinMatches(data.recentWinMatchIds)
    // Léger décalage pour démarrer le compteur pile quand .hero-stats entre
    // en scène (animation-delay 0.95s côté CSS) plutôt qu'avant, invisible.
    setTimeout(() => {
      animateTo(animSuccessRate, stats.value[0].value)
      animateTo(animAnalyzedMatches, stats.value[1].value, 1600)
    }, 950)
  } catch (e) {
    // Silencieux : le hero affiche "—" via les computed heroSuccessRate/
    // heroAnalyzedMatches tant que value reste null.
  }

  // Silencieux et attendu si 404 (aucun match éligible) : voir
  // stores/freeSample.js, le lien du hero reste simplement masqué.
  await freeSampleStore.fetchFreeSampleMatch()
  // Appel désactivé (29/09/2026, sur demande explicite) : une fois le
  // backend enfin joignable en prod, cette fonction s'est déclenchée pour la
  // première fois et a remplacé une photo de terrain par un portrait
  // Wikipedia de joueur — pensé pour un portrait, il rend mal une fois étiré
  // en fond de hero plein écran (gros plan disgracieux sur le visage). Le
  // hero garde donc en permanence les photos de terrain choisies dans
  // SHOWCASE_FALLBACK. loadShowcaseFavorites() reste définie plus haut,
  // inchangée, au cas où on voudrait un jour la réactiver avec un affichage
  // adapté (ex: vignette à côté du texte plutôt qu'en fond plein écran).
  // loadShowcaseFavorites()
  // Légendes cliquables (06/10/2026) : voir loadShowcaseTournaments()
  // ci-dessus — celle-ci ne touche jamais `img`, donc aucun conflit avec la
  // désactivation ci-dessus.
  loadShowcaseTournaments()
  scheduleNextSlide()
  setTimeout(() => {
    introDone.value = true
  }, 1900)
})

// Bandeau défilant "façon Visifoot" sous le hero (17/09/2026, sur demande
// explicite) : uniquement des noms réels de circuits/tournois déjà utilisés
// ailleurs sur cette page (section Couverture plus bas).
//
// Passe "avec les logos" (29/09/2026, sur demande explicite) : d'abord un
// monogramme (rond colore + initiales) plutot qu'un vrai logo protege
// (marque deposee de chaque organisation), le client ayant alors choisi
// cette option plutot que de fournir ses propres fichiers de logos
// officiels — voir .tour-mono ::after pour l'ecusson a double anneau.
//
// Vrais logos (04/11/2026, sur demande explicite, le client fournit
// lui-meme les fichiers officiels — voir aussi le commentaire sur
// .comp-badge plus bas, meme logique) : chaque rond affiche le vrai logo
// (recadre/detoure a partir des fichiers fournis, voir frontend/public/
// logos/) par-dessus une couleur de fond unie reprise directement du
// logo source (garde pour AO/ATP/US/WTA dont le logo est detoure en
// transparence ; RG/Wimbledon/Monte-Carlo ont leur propre ecusson complet
// donc la couleur de fond ne se voit pas derriere).
// Mise a jour (04/11/2026, 2e lot) : nouveaux fichiers logos (meilleure
// resolution) envoyes par le client — logos remplaces, entree 'GC' (Grand
// Chelem, categorie generique, pas un tournoi precis) retiree du ruban a
// la demande du client, et les anciens degrades de couleur "invente" par
// nous remplaces par la vraie couleur plate du logo fourni (plus de
// gradient approxime).
const tourMarquee = [
  { label: 'Circuit ATP', mono: 'ATP', cls: 'atp', logo: '/logos/atp.png' },
  { label: 'Circuit WTA', mono: 'WTA', cls: 'wta', logo: '/logos/wta.png' },
  { label: 'Australian Open', mono: 'AO', cls: 'ao', logo: '/logos/ao.png' },
  { label: 'Roland-Garros', mono: 'RG', cls: 'rg', logo: '/logos/rg.png', logoFull: true },
  { label: 'Wimbledon', mono: 'W', cls: 'wm', logo: '/logos/wm.png', logoFull: true },
  { label: 'US Open', mono: 'US', cls: 'us', logo: '/logos/us.png' },
  { label: 'Masters 1000', mono: 'M1000', cls: 'm1000', logo: '/logos/m1000.png', logoFull: true },
]

onUnmounted(() => {
  clearInterval(slideTimer)
})

// Vidéo de présentation par surface (07/10/2026, demande explicite : "des
// images cliquables, un truc genre une vidéo de présentation de la
// compétition, grave premium"). Clips envoyés directement par le CEO et
// vérifiés image par image avant intégration (aucun joueur identifiable,
// aucun logo de sponsor/tournoi officiel, pas de scoreboard ni de
// signalétique de stade) — même exigence que pour les photos ailleurs sur
// le site. `img` reste défini pour chaque surface comme poster vidéo et
// comme repli (prefers-reduced-motion, .surface-card) ; `video` déclenche
// le rendu <video> dans le template — sinon l'effet "cinéma" photo
// (showcaseKenBurns plus bas) reste utilisé.
const SURFACE_SHOWCASE = {
  dur: {
    label: 'Dur',
    desc: 'Australian Open, US Open.',
    img: 'https://images.pexels.com/photos/171568/pexels-photo-171568.jpeg?auto=compress&cs=tinysrgb&w=1920',
    video: '/videos/surface-dur.mp4',
    accent: '#4f8fd1',
  },
  terre: {
    label: 'Terre battue',
    desc: 'Roland-Garros, Monte-Carlo, Rome.',
    img: 'https://images.pexels.com/photos/26841963/pexels-photo-26841963.jpeg?auto=compress&cs=tinysrgb&w=1920',
    video: '/videos/surface-terre.mp4',
    accent: 'var(--clay)',
  },
  gazon: {
    label: 'Gazon',
    desc: 'Wimbledon.',
    img: 'https://images.unsplash.com/photo-1717869835053-bc3f150e105f?w=1920&fm=jpg&q=80&auto=format&fit=crop',
    video: '/videos/surface-gazon.mp4',
    accent: '#6fd17e',
  },
}
// Respecte prefers-reduced-motion pour la vidéo plein écran (statique en
// CSS déjà via la règle globale, mais un <video autoplay> ignore le CSS :
// il faut couper l'autoplay nous-mêmes).
const reduceMotion =
  typeof window !== 'undefined' && window.matchMedia
    ? window.matchMedia('(prefers-reduced-motion: reduce)').matches
    : false
const activeShowcaseKey = ref(null)
const activeShowcase = computed(() => (activeShowcaseKey.value ? SURFACE_SHOWCASE[activeShowcaseKey.value] : null))
function openShowcase(key) {
  activeShowcaseKey.value = key
}
// Toujours au moins un moyen visible de revenir à l'accueil (demande
// explicite) : bouton "Retour à l'accueil" toujours affiché dans l'overlay,
// + clic sur le fond sombre, + touche Échap ci-dessous — jamais un seul
// chemin de sortie.
function closeShowcase() {
  activeShowcaseKey.value = null
}
function onShowcaseKeydown(e) {
  if (e.key === 'Escape') closeShowcase()
}
onMounted(() => window.addEventListener('keydown', onShowcaseKeydown))
onUnmounted(() => window.removeEventListener('keydown', onShowcaseKeydown))

// Animation de clic sur le bouton principal (16/09/2026, sur demande
// explicite) : au lieu de naviguer instantanément vers /matchs, le bouton
// joue un bref effet de "lancement" (voir .cta-main.launching / @keyframes
// ctaLaunchPulse dans le <style>) pendant ~420ms avant de changer de page —
// assez long pour être visible, assez court pour ne jamais donner
// l'impression que le clic n'a pas fonctionné. `launching` est partagé par
// les deux boutons "Lancer l'analyse" de la page (hero + bandeau final) :
// seul celui réellement cliqué est visible à l'écran au moment du clic.
// Respecte prefers-reduced-motion (déjà utilisé ailleurs dans ce fichier,
// voir prefersReducedMotion) : dans ce cas, navigation immédiate, sans
// délai artificiel ni animation.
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
  }, 420)
}

// Essai gratuit (28/10/2026) : même recette que goToMatches() (délai de
// "lancement" + respect de prefers-reduced-motion) mais vers la fiche du
// match désigné (freeSampleMatch) plutôt que vers la liste générale — voir
// le bandeau final dans le <template>, seul endroit qui l'utilise.
function goToFreeSample() {
  if (launching.value || !freeSampleMatch.value) return
  const target = `/matchs/${freeSampleMatch.value.id}`
  if (prefersReducedMotion()) {
    router.push(target)
    return
  }
  launching.value = true
  setTimeout(() => {
    router.push(target)
  }, 420)
}

// FAQ en accordéon (un seul item ouvert à la fois) — le premier reste ouvert
// par défaut pour que le format soit immédiatement compris au premier
// affichage, plutôt que de tout présenter fermé.
const faqs = [
  {
    q: 'Tennly est-il gratuit ?',
    a: "Le favori et ses chances de gagner sont gratuits sur tous les matchs. L'explication complète est réservée aux abonnés.",
  },
  {
    q: 'Comment on devine qui va gagner ?',
    a: "On analyse 6 points importants (niveau sur la surface, forme récente, service, retour, repos, confrontations directes), toujours à partir de vrais matchs déjà joués.",
  },
  {
    q: 'Est-ce que Tennly décide à ma place ?',
    a: "Non. Tennly t'aide à comprendre : ce n'est pas un conseil pour parier de l'argent, et rien n'est garanti.",
  },
  {
    q: 'Est-ce que c\'est vrai, tout ça ?',
    a: "Oui : tout vient de vrais matchs, et on explique comment on calcule, sans rien cacher.",
  },
]
const openFaqIndex = ref(0)
function toggleFaq(i) {
  openFaqIndex.value = openFaqIndex.value === i ? null : i
}

// Avis clients (04/11/2026, demande explicite, remplace le placeholder
// honnête "les vrais avis arriveront ici bientôt") : formulaire public
// (n'importe quel visiteur peut déposer un avis, pas de compte requis) +
// liste des avis déjà APPROUVÉS par un admin (voir ApproveReviewController
// côté backend, back-office "Avis") — volontairement PAS de faux avis
// écrits par nous pour remplir la section, voir Review.php pour le
// contexte complet. GET /api/reviews renvoie déjà uniquement les avis
// approuvés pour un visiteur non connecté (PublishedReviewExtension),
// donc aucun filtre supplémentaire n'est nécessaire ici.
const reviews = ref([])
const reviewsLoading = ref(true)
async function loadReviews() {
  try {
    reviews.value = await api.getReviews()
  } catch {
    // Page d'accueil : un échec de chargement des avis ne doit jamais
    // empêcher le reste de la page de s'afficher, on retombe simplement
    // sur l'état "aucun avis" (voir le <template>).
    reviews.value = []
  } finally {
    reviewsLoading.value = false
  }
}
onMounted(loadReviews)

const reviewAverage = computed(() => {
  if (reviews.value.length === 0) return null
  const sum = reviews.value.reduce((acc, r) => acc + r.rating, 0)
  return sum / reviews.value.length
})

function reviewDateLabel(iso) {
  return iso ? new Date(iso).toLocaleDateString('fr-FR', { dateStyle: 'long' }) : ''
}

// Formulaire "Laisser un avis" — `website` est le champ honeypot (voir
// SubmitReviewController côté backend) : un champ caché hors écran dans le
// <template>, qu'un visiteur humain ne remplit jamais.
const reviewForm = reactive({ authorName: '', rating: 0, comment: '', website: '' })
const reviewHoverRating = ref(0)
const reviewSubmitting = ref(false)
const reviewSubmitState = ref(null) // null | 'success' | 'error'
const reviewSubmitMessage = ref('')

async function submitReview() {
  if (reviewSubmitting.value) return

  if (!reviewForm.authorName.trim() || reviewForm.rating < 1 || reviewForm.comment.trim().length < 10) {
    reviewSubmitState.value = 'error'
    reviewSubmitMessage.value = 'Indique ton nom, une note (1 à 5 étoiles) et un avis d\'au moins 10 caractères.'
    return
  }

  reviewSubmitting.value = true
  reviewSubmitState.value = null
  try {
    const res = await api.submitReview({ ...reviewForm })
    reviewSubmitState.value = 'success'
    reviewSubmitMessage.value = res?.detail || 'Merci, ton avis a bien été envoyé. Il sera visible après validation.'
    reviewForm.authorName = ''
    reviewForm.rating = 0
    reviewForm.comment = ''
  } catch (e) {
    reviewSubmitState.value = 'error'
    reviewSubmitMessage.value = e?.message || "Impossible d'envoyer ton avis pour le moment, réessaie plus tard."
  } finally {
    reviewSubmitting.value = false
  }
}

// Actualité du jour (09/11/2026, demande explicite : remplace, à l'emplacement
// qu'elle occupait entre le ruban de logos et "Tous les terrains", la vidéo
// de démo — déplacée plus bas sous les 4 logos, voir COUVERTURE). "La plus
// intéressante du jour" n'a pas de sens mesurable côté données (pas de score
// d'engagement ni de champ "mis en avant" sur NewsArticle) : on affiche donc
// honnêtement le DERNIER article réellement importé par
// App\Command\ImportTennisNewsCommand, même source que /actualites (voir
// NewsView.vue) — c'est la seule définition qui ne soit pas inventée. Reste
// `null` (section masquée entièrement, voir v-if dans le <template>) si
// aucun article n'existe encore ou si l'appel échoue, même principe "aucune
// donnée inventée" que loadReviews() ci-dessus.
const featuredArticle = ref(null)
const FEATURED_ARTICLE_SOURCE_DOT = {
  "L'Équipe": 'var(--green)',
  'Le Figaro': '#0c2685',
  RFI: 'var(--amber)',
  'France Info': 'var(--clay)',
}
function featuredArticleDot(sourceName) {
  return FEATURED_ARTICLE_SOURCE_DOT[sourceName] ?? 'var(--grey)'
}
// Même recette de date relative courte que NewsView.vue (formatDate), pour
// rester cohérent avec la page "Actualités" complète.
function featuredArticleDate(iso) {
  const date = new Date(iso)
  const diffHours = (Date.now() - date.getTime()) / 3_600_000
  if (diffHours < 1) return 'À l’instant'
  if (diffHours < 24) return `Il y a ${Math.floor(diffHours)} h`
  const diffDays = diffHours / 24
  if (diffDays < 7) return `Il y a ${Math.floor(diffDays)} j`
  return date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
}
async function loadFeaturedArticle() {
  try {
    const data = await api.get('/api/news_articles?itemsPerPage=1')
    const list = data['hydra:member'] ?? data['member'] ?? data
    featuredArticle.value = list?.[0] ?? null
  } catch {
    // Silencieux, même logique que loadReviews() ci-dessus : la section
    // reste simplement masquée.
    featuredArticle.value = null
  }
}
onMounted(loadFeaturedArticle)
</script>

<template>
  <!--
    Hero plein cadre : carrousel de 3 vraies photos (terre battue / gazon /
    dur, licence libre Pexels — voir script) en fond, défilement automatique
    + pastilles cliquables. Remplace l'ancien duo "section.hero" (texte sur
    fond blanc) + ".clay-hero" (illustration SVG provisoire) par une seule
    scène immersive : le texte est maintenant surimposé à la photo.
  -->
  <section
    class="hero-carousel"
    :class="{ 'hero-carousel--tall': recentWinMatches.length }"
    @pointermove="spotlightEnabled && onHeroPointerMove($event)"
  >
    <div
      v-for="(slide, i) in slides"
      :key="slide.key"
      class="hero-slide"
      :class="{ active: i === activeSlide, 'intro-slide': i === 0 && !introDone }"
      :style="{ backgroundImage: `url('${slide.img}')`, animationDelay: i * 2 + 's' }"
    ></div>
    <div class="hero-overlay"></div>
    <div v-if="spotlightEnabled" class="hero-spotlight" :style="{ '--mx': heroSpotlight.x + '%', '--my': heroSpotlight.y + '%' }"></div>

    <div class="hero-content">
      <div class="eyebrow"><i></i>TENNIS · ANALYSE PRO, DONNÉES RÉELLES</div>
      <h1>Analyse et Prédis chaque <span class="accent">Victoire</span></h1>
      <button class="cta-main" :class="{ launching }" @click="goToMatches">
        Lancer l'analyse <span class="arrow">→</span>
      </button>
      <!-- Lien "Essayer un match gratuit" retiré du hero le 08/11/2026 (sur
           demande explicite, capture annotée) : il revenait trop tôt sous
           le bouton principal, juste par-dessus la photo. goToFreeSample /
           freeSampleMatch restent utilisés ailleurs (bandeau final de
           page), seul ce lien ici est retiré. -->
      <div class="hero-stats">
        <div class="hs"><b>{{ heroSuccessRate }}</b> de pronostics justes ces 3 derniers mois</div>
        <div class="hs"><b>{{ heroAnalyzedMatches }}</b> matchs déjà étudiés</div>
      </div>
    </div>

    <!--
      Navigation du carrousel (29/09/2026) : avec 3 photos, chaque pastille
      pouvait porter son nom + son lieu en toutes lettres sans problème. Avec
      5 photos, ces 5 pastilles à deux lignes de texte deviennent trop larges
      pour tenir sur une ligne (débordement/retour à la ligne moche, y compris
      en desktop). Remplacé par un indicateur compact universel (5 petits
      ronds, celui actif s'allonge en pilule) plus UNE seule légende texte
      au-dessus qui affiche le nom/lieu du slide actif — l'info n'est pas
      perdue, juste affichée une fois au lieu de 5 fois. `:key="activeSlide"`
      sur la légende force Vue à recréer l'élément à chaque changement de
      slide, ce qui relance son animation d'entrée (même technique que les
      fondus déjà utilisés dans cette page). -->
    <div class="hero-nav">
      <!-- Cliquable uniquement quand le slide actif pointe vers un vrai
           tournoi (voir activeTournamentLink ci-dessus) — <component :is>
           bascule entre RouterLink (vrai lien) et un simple <p> (texte,
           jamais de lien mort) selon ce cas. -->
      <component
        :is="activeTournamentLink ? RouterLink : 'p'"
        :to="activeTournamentLink ?? undefined"
        class="hero-nav-caption"
        :class="{ 'is-link': activeTournamentLink }"
        :key="activeSlide"
      >
        <span class="hero-nav-caption-name">{{ slides[activeSlide]?.label }}</span>
        <span class="hero-nav-caption-sep" aria-hidden="true"></span>
        <span class="hero-nav-caption-place">{{ slides[activeSlide]?.place }}</span>
        <svg v-if="activeTournamentLink" class="hero-nav-caption-arrow" width="11" height="11" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </component>
      <div class="hero-dots" role="tablist" aria-label="Choisir une surface">
        <button
          v-for="(slide, i) in slides"
          :key="'dot-' + slide.key"
          class="hero-dot"
          role="tab"
          :aria-selected="i === activeSlide"
          :aria-label="slide.label + ' — ' + slide.place"
          :class="{ active: i === activeSlide }"
          @click="goToSlide(i)"
        ></button>
      </div>

    </div>

    <div class="hero-scrollcue" aria-hidden="true"><i></i></div>
  </section>

  <!-- ================= VICTOIRES DE LA SEMAINE =================
       Redescendue ici le 08/11/2026 (sur demande explicite, "en bas juste
       ici" - entre le hero et "En 3 étapes") : elle avait été ramenée dans
       le hero le 07/11/2026, mais ça ne convenait pas non plus - retour à
       un bloc dédié en pleine largeur sur fond clair, comme avant. Même
       logique de données qu'avant (recentWinMatches / loadRecentWinMatches
       plus haut dans ce fichier, HomeStatsSummary::$recentWinMatchIds côté
       backend), mêmes vraies MatchCard.vue inchangées - seul l'emplacement
       change. Masqué entièrement s'il n'y a aucune victoire cette semaine
       (même principe "aucune donnée inventée" que le reste de la page). -->
  <div v-if="recentWinMatches.length" class="section">
    <div class="section-head center" v-reveal>
      <div class="eyebrow" style="justify-content: center"><i></i>VICTOIRES DE LA SEMAINE</div>
      <h2>Les 3 meilleures victoires de la semaine</h2>
    </div>
    <div class="wins-row">
      <MatchCard v-for="m in recentWinMatches" :key="m.id" :match="m" @open="goToWinMatch" />
    </div>
  </div>

  <!-- Section "Comment ça marche, Tennly ?" (en 3 étapes) retirée le
       09/11/2026 sur demande explicite. Ne pas la remettre sans nouvelle
       demande explicite. -->

  <!-- Bandeau défilant des circuits/tournois (17/09/2026, "façon Visifoot",
       sur demande explicite) — voir tourMarquee dans le script pour le choix
       monogramme coloré plutôt que vrai logo. Liste dupliquée une fois
       ci-dessous pour que la boucle CSS (translateX(-50%)) soit invisible,
       sans saut au raccord.
       Déplacé le 29/09/2026 (sur demande explicite) : il vivait juste après
       le hero, entre le hero et "Comment ça marche" — déplacé ici, entre
       "Comment ça marche" et "Couverture", pour combler le grand espace vide
       qui apparaissait à cet endroit (les deux sections juste au-dessus/
       en-dessous n'ayant chacune que leur propre padding, sans rien entre les
       deux).
       Fond vert retiré (29/09/2026, sur demande explicite "enlève le fond
       vert et met les logos") : le bandeau est sur fond blanc, chaque chip
       porte un rond coloré. Vrais logos fournis par le client intégrés le
       04/11/2026 (voir tourMarquee et le commentaire juste au-dessus dans
       le script) — même principe que .comp-badge plus bas. Le `v-else`
       textuel ci-dessous reste en filet de sécurité si une entrée sans
       logo était un jour réajoutée (ex. "Grand Chelem", retiré du ruban à
       la demande du client). -->
  <!-- Texte des chips retiré le 09/11/2026 (sur demande explicite, "juste
       les logos", même traitement que .comp-badge plus bas) : label gardé en
       aria-label pour l'accessibilité, .tour-chip en padding symétrique
       (voir CSS) puisqu'il n'y a plus de texte à caler à droite. -->
  <div class="tour-ribbon">
    <div class="tour-ribbon-track">
      <span v-for="t in tourMarquee" :key="t.label" class="tour-chip" :aria-label="t.label">
        <b class="tour-mono" :class="t.cls">
          <img v-if="t.logo" :src="t.logo" :alt="t.label" class="tour-mono-img" :class="{ 'is-full': t.logoFull }" />
          <template v-else>{{ t.mono }}</template>
        </b>
      </span>
      <span v-for="t in tourMarquee" :key="t.label + '-dup'" class="tour-chip" aria-hidden="true">
        <b class="tour-mono" :class="t.cls">
          <img v-if="t.logo" :src="t.logo" :alt="t.label" class="tour-mono-img" :class="{ 'is-full': t.logoFull }" />
          <template v-else>{{ t.mono }}</template>
        </b>
      </span>
    </div>
  </div>

  <!-- ================= ACTUALITÉ DU JOUR ================= -->
  <!-- Ajoutée le 09/11/2026 (sur demande explicite) à l'emplacement laissé
       libre par la vidéo de démo, déplacée plus bas sous les 4 logos (voir
       COUVERTURE) — voir loadFeaturedArticle() dans le <script> pour
       pourquoi "le plus intéressant du jour" veut dire ici "le dernier
       article réellement importé". Masquée entièrement si aucun article
       n'est encore disponible (featuredArticle reste alors `null`). -->
  <div class="section" style="padding-bottom: 24px" v-if="featuredArticle">
    <div class="news-feature" v-reveal="0">
      <a
        class="news-feature-media"
        :href="featuredArticle.sourceUrl"
        target="_blank"
        rel="noopener noreferrer"
        :aria-label="`Lire « ${featuredArticle.title} » sur ${featuredArticle.sourceName}`"
      >
        <img
          v-if="featuredArticle.imageUrl"
          :src="featuredArticle.imageUrl"
          :alt="featuredArticle.title"
          loading="lazy"
          referrerpolicy="no-referrer"
        />
        <div v-else class="news-feature-fallback">
          <svg width="30" height="30" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect x="3" y="4" width="18" height="16" rx="2" stroke="#fff" stroke-width="1.6" opacity="0.85" />
            <path d="M7 8h10M7 12h10M7 16h6" stroke="#fff" stroke-width="1.6" stroke-linecap="round" opacity="0.85" />
          </svg>
        </div>
      </a>
      <div class="news-feature-body">
        <div class="eyebrow"><i></i>TENNIS · À LA UNE</div>
        <a
          class="news-feature-title"
          :href="featuredArticle.sourceUrl"
          target="_blank"
          rel="noopener noreferrer"
        >{{ featuredArticle.title }}</a>
        <p v-if="featuredArticle.excerpt" class="news-feature-excerpt">{{ featuredArticle.excerpt }}</p>
        <div class="news-feature-meta">
          <span class="news-feature-source">
            <i :style="{ background: featuredArticleDot(featuredArticle.sourceName) }"></i>{{ featuredArticle.sourceName }}
          </span>
          <time :datetime="featuredArticle.publishedAt">{{ featuredArticleDate(featuredArticle.publishedAt) }}</time>
        </div>
        <RouterLink to="/actualites" class="news-feature-more">
          Toute l'actualité
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </RouterLink>
      </div>
    </div>
  </div>

  <div class="section-divider" aria-hidden="true"><span></span></div>

  <!-- ================= COUVERTURE (surfaces / tournois) ================= -->
  <div class="section">
    <div class="section-head center" v-reveal>
      <div class="eyebrow" style="justify-content: center"><i></i>TOUS LES TERRAINS</div>
      <h2>Toutes les surfaces, tous les grands tournois</h2>
    </div>
    <!-- Cartes cliquables (07/10/2026, demande explicite) : ouvrent la
         présentation "cinéma" plein écran de la surface (voir
         SURFACE_SHOWCASE/openShowcase dans le <script>) — tabindex + rôle
         bouton + Entrée/Espace pour rester utilisable au clavier, pas
         seulement à la souris. -->
    <div class="surface-row">
      <div
        class="surface-card dur"
        v-reveal="0"
        tabindex="0"
        role="button"
        aria-label="Voir la présentation de la surface Dur"
        @click="openShowcase('dur')"
        @keydown.enter="openShowcase('dur')"
        @keydown.space.prevent="openShowcase('dur')"
      >
        <div class="dot"></div>
        <div class="name">Dur</div>
        <div class="desc">Australian Open, US Open.</div>
      </div>
      <div
        class="surface-card terre"
        v-reveal="110"
        tabindex="0"
        role="button"
        aria-label="Voir la présentation de la surface Terre battue"
        @click="openShowcase('terre')"
        @keydown.enter="openShowcase('terre')"
        @keydown.space.prevent="openShowcase('terre')"
      >
        <div class="dot"></div>
        <div class="name">Terre battue</div>
        <div class="desc">Roland-Garros, Monte-Carlo, Rome.</div>
      </div>
      <div
        class="surface-card gazon"
        v-reveal="220"
        tabindex="0"
        role="button"
        aria-label="Voir la présentation de la surface Gazon"
        @click="openShowcase('gazon')"
        @keydown.enter="openShowcase('gazon')"
        @keydown.space.prevent="openShowcase('gazon')"
      >
        <div class="dot"></div>
        <div class="name">Gazon</div>
        <div class="desc">Wimbledon.</div>
      </div>
    </div>
    <!-- "Logos" des compétitions (17/09/2026, sur demande explicite du CEO,
         "façon Visifoot") : d'abord un bandeau de "blasons" texte (pas de
         vraie image de logo officiel réutilisée, pas les droits sur ces
         marques déposées) — même couleur signature par tournoi.
         Vrais logos (04/11/2026, sur demande explicite, le client fournit
         cette fois ses propres fichiers de logos officiels, voir
         frontend/public/logos/) : chaque <b> affiche maintenant le vrai
         logo recadré/détouré par-dessus la couleur signature qui lui sert
         de fond (voir .comp-badge b plus bas). -->
    <!-- Badges cliquables (05/10/2026, demande CEO relayée par Meshach :
         "bouton clicable pour chaque tournois") — RouterLink plutôt qu'une
         simple balise span, mêmes classes donc même rendu (les couleurs
         par :nth-child plus bas s'appliquent toujours, indépendamment de
         la balise utilisée).
         Chaque lien pointe sur /tournois/<nom>, qui retrouve les vrais
         matchs de ce Grand Chelem par correspondance tolérante (accents/
         casse/tirets ignorés, voir TournamentDetailProvider côté backend) —
         et affiche un état "pas encore de données" plutôt qu'une erreur
         tant qu'aucun match de l'édition en cours n'est encore importé. -->
    <!-- Texte des badges retiré le 09/11/2026 (sur demande explicite, "juste
         les logos") : alt conservé sur chaque <img> pour l'accessibilité,
         .comp-badge en padding symétrique (voir CSS) puisqu'il n'y a plus de
         texte à caler à droite. -->
    <div class="comp-row" v-reveal="280">
      <RouterLink :to="{ name: 'tournament-detail', params: { name: 'Australian Open' } }" class="comp-badge ao" aria-label="Australian Open"><b><img src="/logos/ao.png" alt="Australian Open" class="comp-badge-img" /></b></RouterLink>
      <RouterLink :to="{ name: 'tournament-detail', params: { name: 'Roland-Garros' } }" class="comp-badge rg" aria-label="Roland-Garros"><b><img src="/logos/rg.png" alt="Roland-Garros" class="comp-badge-img is-full" /></b></RouterLink>
      <RouterLink :to="{ name: 'tournament-detail', params: { name: 'Wimbledon' } }" class="comp-badge wm" aria-label="Wimbledon"><b><img src="/logos/wm.png" alt="Wimbledon" class="comp-badge-img is-full" /></b></RouterLink>
      <RouterLink :to="{ name: 'tournament-detail', params: { name: 'US Open' } }" class="comp-badge us" aria-label="US Open"><b><img src="/logos/us.png" alt="US Open" class="comp-badge-img" /></b></RouterLink>
    </div>
  </div>

  <!-- ================= VIDÉO DE DÉMO ================= -->
  <!-- Déplacée le 09/11/2026 (sur demande explicite) sous les 4 logos
       ci-dessus — plein écran continu filmé en vrai sur le site : compteur
       réel qui monte (66,8% / 1371 matchs), clic sur "Lancer l'analyse",
       sélection d'un match, écran VS, puis résultat. Reformatée en vertical
       4:5 sans ajout graphique (voir public/videos/demo-tennly.mp4). Pas de
       titre autour. -->
  <div class="section" style="padding: 24px 0">
    <div class="demo-video-panel" v-reveal="0">
      <video
        v-if="!reduceMotion"
        class="demo-video"
        src="/videos/demo-tennly.mp4"
        poster="/images/demo-tennly-poster.png"
        autoplay
        muted
        loop
        playsinline
      ></video>
      <img
        v-else
        class="demo-video"
        src="/images/demo-tennly-poster.png"
        alt="Démo Tennly : choisir un match, lancer l'analyse et voir le résultat."
      />
    </div>
  </div>

  <!-- Carte "Exemple concret" (demo-tennly-exemple.mp4, Ben Shelton bat
       Cameron Norrie) retirée le 09/11/2026 sur demande explicite — elle
       prêtait à confusion avec la vidéo de démo principale ci-dessus (même
       style de texte filmé dans la vidéo). Ne pas la remettre sans nouvelle
       demande explicite. -->

  <!-- Séparateur retiré le 08/11/2026 (sur demande explicite, "entouré" sur
       une capture) : trop d'espace vide entre la carte "Exemple concret" et
       "Comment on calcule" — padding du bloc du dessus réduit ci-dessus en
       complément (64px -> 24px). -->

  <!-- ================= FONCTIONNALITÉS ================= -->
  <div class="section band-soft">
    <div class="band-inner">
    <div class="section-head center" v-reveal>
      <div class="eyebrow" style="justify-content: center"><i></i>COMMENT ON CALCULE</div>
      <h2>Ce qu'on regarde vraiment</h2>
    </div>
    <div class="feature-grid">
      <div class="feature-card" v-reveal="0">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M4 18l5-6 4 4 7-9" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
        <h4>La force de chaque joueur, terrain par terrain</h4>
        <p>Recalculée après chaque match.</p>
      </div>
      <div class="feature-card" v-reveal="70">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <circle cx="12" cy="12" r="8" stroke="#fff" stroke-width="2" />
            <path d="M9 12l2 2 4-4" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
        </div>
        <h4>Le service et le retour</h4>
        <p>De vraies statistiques de jeu.</p>
      </div>
      <div class="feature-card" v-reveal="140">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M4 20V10M12 20V4M20 20v-7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
        </div>
        <h4>La forme et le repos</h4>
        <p>Ses derniers résultats et son temps de repos.</p>
      </div>
      <div class="feature-card" v-reveal="0">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M4 4l16 16M20 4L4 20" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
        </div>
        <h4>Leurs matchs l'un contre l'autre</h4>
        <p>Combien de fois ils se sont déjà affrontés, et qui a gagné.</p>
      </div>
      <div class="feature-card" v-reveal="70">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M4 16l5-9 4 6 3-4 4 6" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
        <h4>Sa dynamique du moment</h4>
        <p>Est-ce qu'il progresse ou recule sur ses 8 derniers matchs ?</p>
      </div>
      <div class="feature-card" v-reveal="140">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M12 3l2.6 6.2L21 10l-5 4.2L17.4 21 12 17.4 6.6 21 8 14.2 3 10l6.4-.8z" stroke="#fff" stroke-width="1.8" stroke-linejoin="round" />
          </svg>
        </div>
        <h4>Les surprises</h4>
        <p>Sa capacité à créer l'exploit face à un adversaire mieux classé.</p>
      </div>
    </div>
    </div>
  </div>

  <!-- ================= CHIFFRES CLÉS ================= -->
  <div class="section">
    <!-- Refait le 09/09/2026 (structure inspirée d'un site concurrent, qui
         présente 4 grands chiffres en rangée plutôt qu'un seul). Ancien
         .method-band n'affichait qu'un seul nombre ("3 synchronisations
         automatiques", lui-même un remplacement d'un "X ans d'historique"
         qui sonnait faible — voir l'historique de ce fichier). Il devient
         ici une des 4 cases, aux côtés des deux vrais chiffres déjà utilisés
         dans le hero (réussite/matchs analysés, voir heroSuccessRate/
         heroAnalyzedMatches) et du nombre de signaux réels déjà annoncé
         partout ailleurs sur la page (.live-ribbon, section "Sous le
         capot") — jamais un chiffre inventé pour l'occasion. -->
    <div class="stats-band" v-reveal>
      <div class="stat-cell">
        <div class="stat-num">{{ heroSuccessRate }}</div>
        <div class="stat-label">de pronostics justes ces 3 derniers mois</div>
      </div>
      <div class="stat-cell">
        <div class="stat-num">{{ heroAnalyzedMatches }}</div>
        <div class="stat-label">matchs déjà étudiés</div>
      </div>
      <div class="stat-cell">
        <div class="stat-num">6</div>
        <div class="stat-label">points importants analysés à chaque match</div>
      </div>
      <div class="stat-cell">
        <div class="stat-num">3<small>/nuit</small></div>
        <div class="stat-label">mises à jour automatiques</div>
      </div>
    </div>
  </div>

  <!-- ================= CONFIANCE (16/09/2026, sur demande explicite) =================
       Aucun badge inventé (pas de "10 000 utilisateurs", pas de fausse note
       app store) : les 4 points ci-dessous sont des faits vérifiables du
       site — paiement Whop déjà en place (voir PaywallModal.vue), page
       /fiabilite déjà publiée avec les vraies statistiques du modèle,
       résiliation "à tout moment" réellement prévue dans les CGV
       (CgvView.vue §"Durée et résiliation"), page /confidentialite déjà
       publiée. Même esprit que le reste de la page : jamais un argument
       qu'on ne peut pas prouver en cliquant dessus. -->
  <div class="section">
    <div class="section-head center" v-reveal>
      <div class="eyebrow" style="justify-content: center"><i></i>CONFIANCE</div>
      <h2>Pourquoi tu peux nous faire confiance</h2>
    </div>
    <div class="trust-grid">
      <div class="trust-item" v-reveal="0">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <rect x="5" y="11" width="14" height="9" rx="2" stroke="#fff" stroke-width="2" />
            <path d="M8 11V7a4 4 0 0 1 8 0v4" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
        </div>
        <h4>Paiement sécurisé</h4>
        <p>Via Whop — on ne voit ni ne garde jamais ta carte bancaire.</p>
      </div>
      <div class="trust-item" v-reveal="70">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7z" stroke="#fff" stroke-width="2" stroke-linejoin="round" />
            <circle cx="12" cy="12" r="3" stroke="#fff" stroke-width="2" />
          </svg>
        </div>
        <h4>Méthode publique</h4>
        <p><RouterLink :to="{ name: 'model-reliability' }">Voir la fiabilité réelle du modèle →</RouterLink></p>
      </div>
      <div class="trust-item" v-reveal="140">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M3 12a9 9 0 1 0 3-6.7" stroke="#fff" stroke-width="2" stroke-linecap="round" />
            <polyline points="3 4 3 9 8 9" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
        <h4>Résiliable à tout moment</h4>
        <p>Sans engagement, en 2 clics depuis ton compte.</p>
      </div>
      <div class="trust-item" v-reveal="0">
        <div class="fi">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M12 3l7 3v6c0 5-3.5 8-7 9-3.5-1-7-4-7-9V6l7-3z" stroke="#fff" stroke-width="2" stroke-linejoin="round" />
            <path d="M9 12l2 2 4-4" stroke="#fff" stroke-width="2" stroke-linecap="round" />
          </svg>
        </div>
        <h4>Données protégées</h4>
        <p><RouterLink :to="{ name: 'privacy' }">Conformes au RGPD →</RouterLink></p>
      </div>
    </div>
  </div>

  <!-- ================= AVIS (04/11/2026, vrai formulaire public + modération
       manuelle avant publication — voir Review.php côté backend pour le
       contexte complet sur pourquoi aucun faux avis n'est écrit ici) ================= -->
  <div class="section">
    <div class="section-head center" v-reveal>
      <div class="eyebrow" style="justify-content: center"><i></i>COMMUNAUTÉ</div>
      <h2>Ce que les joueurs en pensent</h2>
      <p v-if="reviewAverage" class="review-average">
        <span class="stars" aria-hidden="true">
          <svg v-for="n in 5" :key="n" :class="{ filled: n <= Math.round(reviewAverage) }" class="star-icon" viewBox="0 0 24 24">
            <path d="M12 2.5l2.95 6.6 7.05.63-5.4 4.72 1.63 7.05L12 17.6l-6.23 3.9 1.63-7.05-5.4-4.72 7.05-.63L12 2.5z" />
          </svg>
        </span>
        {{ reviewAverage.toFixed(1) }}/5 sur {{ reviews.length }} avis
      </p>
    </div>

    <p v-if="reviewsLoading" class="reviews-loading">Chargement des avis…</p>

    <!-- Défilement façon tour-ribbon plus haut dans ce fichier (même recette :
         translateX(-50%) sur une piste où la liste est dupliquée une fois,
         pour une boucle invisible). Rien n'est affiché tant qu'il n'y a aucun
         avis publié (05/11/2026, retour explicite : pas de placeholder
         "sois le premier"). -->
    <div v-else-if="reviews.length" class="review-ribbon" v-reveal="80">
      <div class="review-ribbon-track">
        <div v-for="r in reviews" :key="r.id" class="review-card">
          <div class="review-card-head">
            <span class="review-avatar" aria-hidden="true">{{ (r.authorName || '?')[0].toUpperCase() }}</span>
            <div class="review-stars" aria-hidden="true">
              <svg v-for="n in 5" :key="n" :class="{ filled: n <= r.rating }" class="star-icon" viewBox="0 0 24 24">
                <path d="M12 2.5l2.95 6.6 7.05.63-5.4 4.72 1.63 7.05L12 17.6l-6.23 3.9 1.63-7.05-5.4-4.72 7.05-.63L12 2.5z" />
              </svg>
            </div>
          </div>
          <p class="review-comment">{{ r.comment }}</p>
          <div class="review-meta">
            <strong>{{ r.authorName }}</strong>
            <span>{{ reviewDateLabel(r.createdAt) }}</span>
          </div>
        </div>
        <div v-for="r in reviews" :key="r.id + '-dup'" class="review-card" aria-hidden="true">
          <div class="review-card-head">
            <span class="review-avatar" aria-hidden="true">{{ (r.authorName || '?')[0].toUpperCase() }}</span>
            <div class="review-stars" aria-hidden="true">
              <svg v-for="n in 5" :key="n" :class="{ filled: n <= r.rating }" class="star-icon" viewBox="0 0 24 24">
                <path d="M12 2.5l2.95 6.6 7.05.63-5.4 4.72 1.63 7.05L12 17.6l-6.23 3.9 1.63-7.05-5.4-4.72 7.05-.63L12 2.5z" />
              </svg>
            </div>
          </div>
          <p class="review-comment">{{ r.comment }}</p>
          <div class="review-meta">
            <strong>{{ r.authorName }}</strong>
            <span>{{ reviewDateLabel(r.createdAt) }}</span>
          </div>
        </div>
      </div>
    </div>

    <div class="review-form-wrap" v-reveal="100">
      <h3>Laisser un avis</h3>
      <form class="review-form" @submit.prevent="submitReview" novalidate>
        <div class="review-form-row">
          <label class="review-field">
            Ton nom ou pseudo
            <input type="text" v-model="reviewForm.authorName" maxlength="80" placeholder="Ex. Camille" required />
          </label>
          <div class="review-field">
            Ta note
            <div class="star-picker" role="radiogroup" aria-label="Note de 1 à 5 étoiles">
              <button
                v-for="n in 5"
                :key="n"
                type="button"
                class="star-btn"
                :class="{ filled: n <= (reviewHoverRating || reviewForm.rating) }"
                role="radio"
                :aria-checked="reviewForm.rating === n"
                :aria-label="n + ' étoile' + (n > 1 ? 's' : '')"
                @click="reviewForm.rating = n"
                @mouseenter="reviewHoverRating = n"
                @mouseleave="reviewHoverRating = 0"
              >
                <svg class="star-icon" viewBox="0 0 24 24">
                  <path d="M12 2.5l2.95 6.6 7.05.63-5.4 4.72 1.63 7.05L12 17.6l-6.23 3.9 1.63-7.05-5.4-4.72 7.05-.63L12 2.5z" />
                </svg>
              </button>
            </div>
          </div>
        </div>
        <label class="review-field">
          Ton avis
          <textarea
            v-model="reviewForm.comment"
            maxlength="800"
            rows="4"
            placeholder="Qu'est-ce que tu as pensé de Tennly ?"
            required
          ></textarea>
        </label>
        <!-- Honeypot anti-spam (voir SubmitReviewController côté backend) :
             masqué hors écran, jamais rempli par un visiteur humain. -->
        <div class="review-honeypot" aria-hidden="true">
          <label>
            Site web
            <input type="text" v-model="reviewForm.website" tabindex="-1" autocomplete="off" />
          </label>
        </div>
        <button type="submit" class="btn-primary review-submit-btn" :disabled="reviewSubmitting">
          {{ reviewSubmitting ? 'Envoi…' : 'Envoyer mon avis' }}
        </button>
        <p v-if="reviewSubmitState" class="review-submit-msg" :class="reviewSubmitState">{{ reviewSubmitMessage }}</p>
      </form>
    </div>
  </div>

  <!-- ================= FAQ ================= -->
  <div class="section">
    <div class="section-head center" v-reveal>
      <div class="eyebrow" style="justify-content: center"><i></i>QUESTIONS FRÉQUENTES</div>
      <h2>Tout ce qu'on te demande le plus souvent</h2>
    </div>
    <div class="faq-list">
      <div
        v-for="(faq, i) in faqs"
        :key="faq.q"
        class="faq-item"
        :class="{ open: openFaqIndex === i }"
        v-reveal="i * 60"
      >
        <button type="button" class="faq-question" :aria-expanded="openFaqIndex === i" @click="toggleFaq(i)">
          <span>{{ faq.q }}</span>
          <svg class="faq-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none">
            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </button>
        <div class="faq-answer-wrap">
          <div class="faq-answer-inner">
            <p class="faq-answer">{{ faq.a }}</p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Essai gratuit (31/10/2026) : le CTA conditionnel qui vivait ici a été
       déplacé en haut, sous le bouton principal du hero (voir
       .cta-free-sample plus haut) — un seul point d'entrée sur la page,
       demande explicite. Ce bandeau reprend donc son contenu d'origine,
       inconditionnel. -->
  <div class="final-cta" v-reveal>
    <h3>Prêt à prédire ta première victoire ?</h3>
    <p>C'est gratuit à découvrir, pas besoin de carte bancaire.</p>
    <button class="cta-main" :class="{ launching }" @click="goToMatches">
      Lancer l'analyse <span class="arrow">→</span>
    </button>
  </div>

  <div class="site-footer">
    <div class="footer-legal-links">
      <RouterLink :to="{ name: 'legal-notice' }">Mentions légales</RouterLink>
      <RouterLink :to="{ name: 'cgu' }">CGU</RouterLink>
      <RouterLink :to="{ name: 'cgv' }">CGV</RouterLink>
      <RouterLink :to="{ name: 'privacy' }">Confidentialité</RouterLink>
    </div>
  </div>

  <!-- Présentation "cinéma" d'une surface (07/10/2026) : voir le commentaire
       sur SURFACE_SHOWCASE dans le <script> pour pourquoi ce n'est pas une
       vraie vidéo. Trois façons de revenir à l'accueil, toujours visibles :
       le bouton en haut, le clic sur le fond sombre (@click.self), la
       touche Échap (onShowcaseKeydown). -->
  <Transition name="showcase-fade">
    <div v-if="activeShowcase" class="showcase-overlay" @click.self="closeShowcase">
      <video
        v-if="activeShowcase.video && !reduceMotion"
        class="showcase-bg showcase-bg--video"
        :src="activeShowcase.video"
        :poster="activeShowcase.img"
        autoplay
        muted
        loop
        playsinline
      ></video>
      <div v-else class="showcase-bg" :style="{ backgroundImage: `url('${activeShowcase.img}')` }"></div>
      <div class="showcase-veil"></div>
      <button type="button" class="showcase-close" @click="closeShowcase">
        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" aria-hidden="true">
          <path d="M5 5l14 14M19 5L5 19" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" />
        </svg>
        Retour à l'accueil
      </button>
      <div class="showcase-content">
        <div class="showcase-eyebrow"><i :style="{ background: activeShowcase.accent }"></i>TENNLY · COUVERTURE</div>
        <h2>{{ activeShowcase.label }}</h2>
        <p>{{ activeShowcase.desc }}</p>
        <button type="button" class="showcase-cta" @click="closeShowcase">
          Retour à l'accueil <span class="arrow">→</span>
        </button>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
h1,
h2,
h3 {
  text-wrap: balance;
}
@media (prefers-reduced-motion: reduce) {
  * {
    animation-duration: 0.001ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.001ms !important;
  }
}

@keyframes fadeUp {
  from {
    opacity: 0;
    transform: translateY(18px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

/* -- Révélation au scroll (v-reveal) --
   Même langage que le hero (fondu + léger déplacement vers le haut),
   déclenché quand chaque bloc entre dans le viewport (voir vReveal dans le
   <script>) plutôt qu'au montage du composant — pour que tout ce qui est
   sous le hero plein écran s'anime vraiment au fil du scroll, pas juste une
   fois avant même d'être visible. Regroupe ici la transition de transform/
   box-shadow pour les cartes qui ont aussi un effet de survol, afin que les
   deux ne se marchent pas dessus. */
/* Passe "rendu premium" (09/09/2026) : léger flou en plus du fondu/
   déplacement, même langage que .hero-content h1 (heroTitleIn) plus haut —
   une "mise au point" progressive plutôt qu'un simple fondu, sur la courbe
   --ease-premium désormais partagée par toute la page. blur() reste léger
   (6px) pour ne pas coûter cher au rendu pendant le scroll. */
.reveal {
  opacity: 0;
  transform: translateY(26px);
  filter: blur(6px);
  transition:
    opacity 0.7s var(--ease-premium),
    transform 0.6s var(--ease-premium),
    filter 0.6s var(--ease-premium),
    box-shadow 0.3s ease;
}
.reveal.is-visible {
  opacity: 1;
  transform: none;
  filter: blur(0);
}

/* -- Hero carrousel --
   Sort volontairement du conteneur `main` (max-width: 1120px, padding
   0 32px — voir App.vue) pour occuper toute la largeur de l'écran, comme un
   vrai fond d'écran plein cadre plutôt qu'une image encadrée au centre de la
   page. Technique classique de "breakout" : on annule le conteneur avec
   100vw + marges négatives calées sur le centre de la fenêtre. */
.hero-carousel {
  position: relative;
  width: 100vw;
  left: 50%;
  right: 50%;
  margin-left: -50vw;
  margin-right: -50vw;
  overflow: hidden;
  min-height: calc(100vh - 71px); /* 71px ≈ hauteur du header sticky (App.vue) */
  /* dvh en plus de vh (17/09/2026, demande explicite "prendre tout le
     téléphone") : sur mobile, 100vh ne tient pas toujours compte de la barre
     d'adresse qui apparaît/disparaît au scroll, ce qui peut laisser un peu
     de blanc sous l'image. 100dvh suit la vraie hauteur visible ; navigateurs
     qui ne le supportent pas gardent simplement la valeur vh ci-dessus. */
  min-height: calc(100dvh - 71px);
  /* Revenu à l'ancien comportement (17/09/2026, demande explicite "redescend
     le header à 100vh comme avant") : le header reste solide/opaque en
     permanence (plus de mode transparent flottant sur le hero, voir App.vue),
     donc le hero reprend simplement sa place juste en dessous, sans le
     remonter derrière lui. */
  margin-top: -1px; /* colle au header, sans liseré d'un pixel */
  margin-bottom: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  isolation: isolate;
  animation: fadeUp 0.7s ease both;
}
.hero-slide {
  position: absolute;
  inset: 0;
  background-size: cover;
  background-position: center;
  opacity: 0;
  /* Anime aussi la luminosité/saturation en plus du fondu (17/09/2026, sur
     demande explicite "avec des animations") : chaque nouvelle photo se
     "réveille" doucement (un peu terne → pleine couleur) au lieu d'un simple
     fondu plat, en plus du zoom lent continu (heroKenBurns) déjà en place. */
  filter: brightness(0.86) saturate(0.85);
  transition:
    opacity 1.8s ease,
    filter 1.8s ease;
  animation: heroKenBurns 20s ease-in-out infinite alternate;
  will-change: opacity, transform, filter;
}
.hero-slide.active {
  opacity: 1;
  filter: brightness(1) saturate(1);
  z-index: 1;
}
@keyframes heroKenBurns {
  from {
    transform: scale(1);
  }
  to {
    transform: scale(1.12);
  }
}
/* Effet "wow" d'entrée : uniquement le tout premier slide, une seule fois
   (voir introDone dans le <script>) — zoom arrière marqué + montée en
   luminosité/saturation, qui se termine pile là où heroKenBurns démarre
   (scale(1), pas de filtre) pour un enchaînement sans à-coup vers la boucle
   continue. */
.hero-slide.active.intro-slide {
  animation:
    heroSlideIntro 1.9s cubic-bezier(0.16, 1, 0.3, 1) both,
    heroKenBurns 20s ease-in-out 1.9s infinite alternate;
}
@keyframes heroSlideIntro {
  from {
    transform: scale(1.26);
    filter: brightness(0.55) saturate(0.75);
  }
  to {
    transform: scale(1);
    filter: brightness(1) saturate(1);
  }
}
.hero-overlay {
  position: absolute;
  inset: 0;
  z-index: 2;
  /* Voile largement allégé (les photos doivent rester lumineuses et
     lisibles, pas assombries comme un fond de nuit) — juste assez de
     dégradé en bas pour garder le texte/les pastilles lisibles. */
  background:
    linear-gradient(180deg, rgba(6, 14, 13, 0.1) 0%, rgba(5, 12, 12, 0.18) 55%, rgba(4, 9, 9, 0.42) 100%),
    radial-gradient(90% 70% at 50% 0%, rgba(0, 0, 0, 0) 45%, rgba(0, 0, 0, 0.12) 100%);
  animation: heroOverlayIn 2s ease both;
}
@keyframes heroOverlayIn {
  from {
    opacity: 0;
  }
  to {
    opacity: 1;
  }
}
/* Halo qui suit le curseur (09/09/2026, passe "rendu premium") : détail
   d'ambiance discret, jamais rendu si spotlightEnabled est faux côté script
   (tactile ou animations système réduites — voir le v-if dans le template),
   donc jamais de listener pointermove posé pour rien sur mobile. */
.hero-spotlight {
  position: absolute;
  inset: 0;
  z-index: 2;
  background: radial-gradient(480px circle at var(--mx, 50%) var(--my, 38%), rgba(199, 255, 60, 0.16), transparent 62%);
  opacity: 0;
  transition: opacity 0.5s ease;
  pointer-events: none;
}
.hero-carousel:hover .hero-spotlight {
  opacity: 1;
}
.eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--green);
  margin: 0 0 14px;
  /* Responsive (04/11/2026) : sans flex-wrap, un libellé un peu long (ex.
     "TENNIS · ANALYSE PRO, DONNÉES RÉELLES" dans le hero) dépassait du
     viewport sur mobile au lieu de passer à la ligne — invisible ensuite à
     cause de l'overflow-x:hidden global (voir tokens.css). */
  flex-wrap: wrap;
  max-width: 100%;
}
.eyebrow i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--lime);
  box-shadow: 0 0 0 3px rgba(199, 255, 60, 0.25);
}
.hero-content {
  position: relative;
  z-index: 3;
  text-align: center;
  max-width: 720px;
  padding: 100px var(--page-gutter) 56px;
}
.hero-content .eyebrow {
  justify-content: center;
  color: var(--lime);
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.35);
  animation: fadeUp 0.6s 0.1s ease both;
  text-align: center;
}
.hero-content h1 {
  font-size: 58px;
  line-height: 1.05;
  font-weight: 700;
  letter-spacing: -0.02em;
  margin: 0 0 18px;
  color: #fff;
  /* Le voile sombre a été très allégé pour laisser les photos respirer —
     cette ombre légère garde le titre lisible même sur les zones claires
     d'une photo, sans avoir besoin de réassombrir le fond. */
  text-shadow: 0 2px 18px rgba(0, 0, 0, 0.45);
  animation: heroTitleIn 1.1s 0.35s cubic-bezier(0.16, 1, 0.3, 1) both;
}
@keyframes heroTitleIn {
  from {
    opacity: 0;
    transform: translateY(30px);
    filter: blur(14px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
    filter: blur(0);
  }
}
.hero-content h1 .accent {
  background: linear-gradient(90deg, var(--lime), #eaffb0);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}
.hero-content p {
  font-size: 19px;
  color: rgba(255, 255, 255, 0.92);
  max-width: 560px;
  margin: 0 auto 36px;
  text-shadow: 0 1px 12px rgba(0, 0, 0, 0.4);
  animation: fadeUp 0.6s 0.55s ease both;
}
.cta-main {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  display: inline-flex;
  align-items: center;
  gap: 10px;
  background: var(--btn);
  color: #fff;
  padding: 17px 32px;
  border-radius: 999px;
  font-size: 17px;
  font-weight: 600;
  border: none;
  cursor: pointer;
  box-shadow: var(--shadow-soft);
  /* Passe "rendu premium" : une seule courbe (--ease-premium) et une ombre
     qui se creuse en même temps que le bouton se soulève, plutôt qu'un
     simple scale sans profondeur. */
  transition:
    transform 0.4s var(--ease-premium),
    box-shadow 0.4s var(--ease-premium);
  animation: fadeUp 0.6s 0.2s ease both;
}
.hero-content .cta-main {
  background: var(--lime);
  color: var(--green2);
  animation-delay: 0.75s;
}

/* -- Essai gratuit, lien discret du hero (31/10/2026, restylé le
   29/10/2026) : d'abord un second bouton plein façon .cta-main, jugé trop
   présent ("gros bouton vert") à côté du bouton principal — remplacé par un
   lien texte, même famille que ".unlock-modal-already" (MatchDetailView.vue
   : petit texte souligné, discret), mais en vert ("--lime") plutôt qu'en
   gris pour rester bien visible malgré sa discrétion, sur demande
   explicite. -- */
.cta-free-sample-link {
  /* display:flex (pas inline-flex) + margin-top (04/11/2026, suite à
     l'inline-flex ci-dessus) : en inline-flex, ce lien "remontait" sur la
     même ligne que .cta-main dès qu'il y avait juste assez de largeur
     disponible (constaté au format tablette, ~820px) — pile texte collé au
     bouton, au lieu de rester toujours sur sa propre ligne en dessous comme
     prévu (voir commentaire plus haut, "juste sous le bouton principal").
     En display:flex (bloc), il repasse systématiquement à la ligne quelle
     que soit la largeur disponible. */
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 14px;
  font-size: 11.5px;
  font-weight: 600;
  color: var(--lime);
  text-decoration: underline;
  text-decoration-color: rgba(199, 255, 60, 0.45);
  text-underline-offset: 3px;
  cursor: pointer;
  transition: text-decoration-color 0.2s, opacity 0.2s;
  animation: fadeUp 0.6s 0.95s ease both;
  /* Responsive (04/11/2026) : noms de joueurs + texte ("Essayer un match
     gratuit — X vs Y") pouvaient dépasser du viewport sur mobile, le lien
     entier restant sur une seule ligne faute de flex-wrap. */
  flex-wrap: wrap;
  justify-content: center;
  text-align: center;
  max-width: 100%;
  row-gap: 2px;
}
.cta-free-sample-link:hover {
  text-decoration-color: var(--lime);
}
.cta-free-sample-link .arrow {
  transition: transform 0.15s;
}
.cta-free-sample-link:hover .arrow {
  transform: translateX(4px);
}
.cta-free-sample-link.launching {
  opacity: 0.5;
  pointer-events: none;
  transition: opacity 0.42s var(--ease-premium);
}
/* "Animations sur les boutons" (09/09/2026) : un reflet qui balaie le
   bouton au survol, en plus du soulèvement déjà en place — même idée que
   .result-shine sur la carte résultat de match, réutilisée ici en boucle
   courte déclenchée par :hover plutôt qu'une seule fois au chargement. */
.cta-main::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  background: linear-gradient(100deg, transparent 30%, rgba(255, 255, 255, 0.35) 48%, transparent 66%);
  transform: translateX(-120%);
  pointer-events: none;
}
.cta-main:hover::after {
  animation: ctaShine 0.9s var(--ease-premium);
}
@keyframes ctaShine {
  from {
    transform: translateX(-120%);
  }
  to {
    transform: translateX(120%);
  }
}
.cta-main > * {
  position: relative;
  z-index: 2;
}
.cta-main:hover {
  transform: translateY(-3px) scale(1.02);
  box-shadow: var(--shadow-elevated);
}
.cta-main:active {
  transform: translateY(-1px) scale(1.005);
  transition-duration: 0.1s;
}
/* Animation de "lancement" au clic (16/09/2026, sur demande explicite) :
   un anneau lumineux part du bouton et s'estompe pendant qu'il se
   comprime puis rebondit légèrement, pendant les ~420ms où la navigation
   vers /matchs est volontairement retardée côté script (voir `launching`/
   goToMatches) pour laisser le temps à l'animation d'être vue. `pointer-
   events: none` évite un double clic pendant que l'animation joue. */
.cta-main.launching {
  animation: ctaLaunchPulse 0.42s var(--ease-premium) both;
  pointer-events: none;
}
@keyframes ctaLaunchPulse {
  0% {
    transform: scale(1);
    box-shadow: 0 0 0 0 rgba(199, 255, 60, 0.55);
  }
  45% {
    transform: scale(0.94);
  }
  100% {
    transform: scale(1.03);
    box-shadow: 0 0 0 24px rgba(199, 255, 60, 0);
  }
}
.cta-main .arrow {
  transition: transform 0.15s;
}
.cta-main:hover .arrow {
  transform: translateX(4px);
}
.hero-stats {
  display: flex;
  justify-content: center;
  gap: 28px;
  flex-wrap: wrap;
  margin: 30px 0 0;
  animation: fadeUp 0.6s 0.95s ease both;
}
.hero-stats .hs {
  display: flex;
  align-items: baseline;
  gap: 7px;
  font-size: 14px;
  color: rgba(255, 255, 255, 0.85);
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.4);
  /* Responsive (04/11/2026), même raison que .eyebrow/.cta-free-sample-link
     juste au-dessus : le libellé d'une stat ("de pronostics justes ces 3
     derniers mois") pouvait dépasser du viewport sur mobile. */
  flex-wrap: wrap;
  justify-content: center;
  max-width: 100%;
}
.hero-stats .hs b {
  font-size: 20px;
  color: #fff;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}
/* Indicateur du carrousel (29/09/2026, voir commentaire dans le template) :
   conteneur .hero-nav = légende texte du slide actif + rangée de petits
   ronds, groupés et centrés en bas du hero. Volontairement compact (largeur
   totale toujours ~150-180px, quel que soit le nombre de slides) pour ne
   jamais déborder ni s'empiler sur plusieurs lignes, contrairement à
   l'ancienne version avec de grosses pastilles texte. */
.hero-nav {
  position: absolute;
  z-index: 3;
  left: 50%;
  bottom: 26px;
  transform: translateX(-50%);
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  animation: fadeUp 0.6s 1.1s ease both;
}
.hero-nav-caption {
  margin: 0;
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  font-weight: 600;
  color: #fff;
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.45);
  white-space: nowrap;
  /* Rejoue à chaque changement de slide grâce au :key côté template — même
     langage de fondu que le reste du hero (fadeUp), en plus discret. */
  animation: heroCaptionIn 0.45s ease both;
}
.hero-nav-caption-place {
  font-weight: 500;
  color: rgba(255, 255, 255, 0.78);
}
.hero-nav-caption-sep {
  width: 3px;
  height: 3px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.55);
  flex: none;
}
/* Affordance "bouton" explicite (07/10/2026, suite au retour "le carrousel
   n'est toujours pas cliquable") : la seule différence visuelle entre une
   légende cliquable et une légende simple texte tenait jusqu'ici à une
   petite flèche discrète + un soulignement au survol — trop subtil pour
   être repéré pendant la rotation automatique du carrousel (l'utilisateur
   tente de cliquer pendant un slide sans lien, légitimement, et conclut que
   "ça ne marche pas"). Une légende cliquable est maintenant un vrai petit
   bouton pilule (fond translucide, halo au survol) ; une légende non
   cliquable reste un texte plat, plus discret qu'avant (opacité réduite),
   pour que la différence se voie même sans survoler. */
.hero-nav-caption:not(.is-link) {
  opacity: 0.68;
}
.hero-nav-caption.is-link {
  cursor: pointer;
  text-decoration: none;
  padding: 7px 16px 7px 14px;
  border-radius: var(--radius-pill);
  background: rgba(255, 255, 255, 0.16);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.22);
  transition:
    background 0.2s ease,
    box-shadow 0.2s ease,
    transform 0.2s ease;
}
.hero-nav-caption.is-link:hover {
  background: rgba(255, 255, 255, 0.26);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.4);
  transform: translateY(-1px);
}
.hero-nav-caption.is-link:hover .hero-nav-caption-place {
  text-decoration: underline;
}
.hero-nav-caption-arrow {
  flex: none;
  opacity: 0.75;
  transition: transform 0.25s ease;
}
.hero-nav-caption.is-link:hover .hero-nav-caption-arrow {
  transform: translateX(2px);
  opacity: 1;
}
@keyframes heroCaptionIn {
  from {
    opacity: 0;
    transform: translateY(5px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}
.hero-dots {
  display: flex;
  align-items: center;
  gap: 8px;
  background: rgba(10, 20, 20, 0.32);
  border: 1px solid rgba(255, 255, 255, 0.16);
  backdrop-filter: blur(10px);
  border-radius: 999px;
  padding: 8px;
}
.hero-dot {
  border: none;
  background: rgba(255, 255, 255, 0.38);
  width: 8px;
  height: 8px;
  border-radius: 999px;
  padding: 0;
  cursor: pointer;
  transition:
    width 0.3s ease,
    background 0.3s ease,
    transform 0.2s ease;
}
.hero-dot:hover {
  background: rgba(255, 255, 255, 0.65);
}
.hero-dot.active {
  width: 24px;
  background: var(--lime);
  /* Petit "pop" au changement de photo (17/09/2026, "avec des animations") :
     renforce visuellement que la pastille active vient de changer. */
  transform: scaleY(1.15);
}

/* -- "Victoires de la semaine" (05/11/2026, demande explicite, puis
   correction explicite "pas de nouveau design, les vraies cartes comme dans
   les matchs terminés") -- Dans .hero-nav, donc avec le même positionnement
   responsive que la légende/pastilles juste au-dessus (ancré en bas du hero
   en desktop via .hero-nav, repasse en flux normal sous 820px). Les cartes
   elles-mêmes sont de vraies MatchCard.vue, inchangées — seul ce wrapper et
   le label sont spécifiques à cet emplacement. Label même famille que
   .eyebrow mais réécrit ici : .eyebrow tout seul (hors .hero-content)
   retomberait sur sa couleur par défaut (--green, illisible sur une photo). */
.hero-wins-label {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: var(--lime);
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.4);
  margin-bottom: 10px;
  animation: fadeUp 0.6s 1.2s ease both;
}
.hero-wins-label i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--lime);
  box-shadow: 0 0 0 3px rgba(199, 255, 60, 0.25);
}
.hero-wins-row {
  /* Largeur (05/11/2026, correctif) : un max-width fixe de 420px cassait le
     texte des MatchCard (noms/rangs coupés net par son overflow:hidden,
     surtout côté joueur droit) — MatchCard.vue est pensé pour la largeur que
     lui donne /matchs (page-gutter de chaque côté), pas pour une boîte plus
     étroite imposée ici. On reprend donc exactement le même calcul de
     largeur que le reste du hero (var(--page-gutter), déjà utilisée par
     .hero-content juste au-dessus), plafonné à 480px pour rester une colonne
     raisonnable sur grand écran plutôt que de s'étirer avec le hero entier. */
  display: flex;
  flex-direction: column;
  width: min(calc(100vw - 2 * var(--page-gutter)), 480px);
  margin: 0 auto;
}
/* Correctif (05/11/2026) : .hero-nav (caption + pastilles + désormais les
   cartes de victoires) reste ancré en bas du hero via position:absolute en
   desktop (>820px, voir .hero-nav plus haut), indépendamment du centrage
   vertical de .hero-content — jusqu'ici ça tenait tout seul parce que
   caption+pastilles ne mesurent qu'une grosse centaine de pixels de haut.
   Avec jusqu'à 3 vraies MatchCard en plus, ce bloc devient bien plus haut et
   venait chevaucher le titre/texte du hero sur une fenêtre de hauteur
   "normale" (ex. 1280×800) — repéré en testant la maquette avant livraison
   (une simple augmentation de min-height ne suffit pas : .hero-content reste
   centré sur TOUTE la boîte, donc l'agrandir repousse aussi son centre vers
   le bas, vers .hero-nav, au lieu de dégager de la place).
   On réutilise ici EXACTEMENT la recette déjà en place et déjà vérifiée sans
   chevauchement pour le mobile (voir @media max-width:820px plus bas) :
   flex-direction devient column et .hero-nav repasse en flux normal, sous
   .hero-content, plutôt qu'ancré en absolu — la boîte s'agrandit alors
   d'elle-même avec son contenu (min-height reste un plancher, jamais une
   hauteur figée), ce qui élimine le chevauchement par construction, quelle
   que soit la hauteur de fenêtre. Seulement quand des victoires sont
   affichées (classe .hero-carousel--tall, posée côté script) : sans victoire,
   le hero desktop garde exactement son comportement d'origine (pastilles
   ancrées au ras du bas de la photo). */
@media (min-width: 821px) {
  .hero-carousel.hero-carousel--tall {
    flex-direction: column;
    padding-bottom: 40px;
  }
  .hero-carousel.hero-carousel--tall .hero-nav {
    position: static;
    left: auto;
    bottom: auto;
    transform: none;
    margin: 28px 0 0;
  }
  /* Repère "scroll down" (voir .hero-scrollcue) pensé pour un hero qui
     occupe exactement la hauteur de l'écran — n'a plus de sens une fois la
     boîte simplement aussi haute que son contenu (même raison que le
     @media max-width:820px plus bas, qui le masque déjà pour mobile), et
     se retrouverait sinon au ras du coin de la dernière carte de victoire. */
  .hero-carousel.hero-carousel--tall .hero-scrollcue {
    display: none;
  }
}
.hero-scrollcue {
  position: absolute;
  z-index: 3;
  right: 28px;
  bottom: 30px;
  width: 30px;
  height: 30px;
  border: 1.5px solid rgba(255, 255, 255, 0.4);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}
.hero-scrollcue i {
  display: block;
  width: 6px;
  height: 6px;
  border-right: 1.5px solid #fff;
  border-bottom: 1.5px solid #fff;
  transform: rotate(45deg) translateY(-1px);
  animation: scrollcueBounce 1.6s ease-in-out infinite;
}
@keyframes scrollcueBounce {
  0%,
  100% {
    transform: rotate(45deg) translate(-1px, -3px);
    opacity: 0.6;
  }
  50% {
    transform: rotate(45deg) translate(2px, 2px);
    opacity: 1;
  }
}

/* -- Ruban animé "effet wow" --
   Remplace l'ancien stat-banner à 4 cases, qui dépendait de /api/stats et
   restait vide ou affichait une erreur tant que l'endpoint était lent ou en
   échec. Ici : un ruban défilant en boucle infinie, purement CSS, jamais
   bloqué par un chargement réseau. Sort du conteneur (même technique de
   "breakout" que le hero) pour occuper toute la largeur de l'écran. La liste
   de chips est dupliquée une fois dans le template pour que la boucle
   translateX(-50%) soit invisible (pas de saut au raccord). */
/* Fond vert + halo retirés (29/09/2026, sur demande explicite) : le bandeau
   vit maintenant directement sur le fond blanc de la page, comme la section
   "Couverture" juste après — un masque en dégradé sur les bords (mask-image)
   fait disparaître les chips en douceur plutôt qu'une coupure nette, vu qu'il
   n'y a plus de fond de couleur pour la camoufler. */
.tour-ribbon {
  position: relative;
  width: 100vw;
  left: 50%;
  right: 50%;
  margin-left: -50vw;
  margin-right: -50vw;
  overflow: hidden;
  padding: 32px 0;
  margin-top: -1px;
  margin-bottom: 8px;
  mask-image: linear-gradient(90deg, transparent 0, #000 64px, #000 calc(100% - 64px), transparent 100%);
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 64px, #000 calc(100% - 64px), transparent 100%);
}
.tour-ribbon-track {
  display: flex;
  width: max-content;
  gap: 20px;
  animation: tourRibbonScroll 38s linear infinite;
}
.tour-ribbon:hover .tour-ribbon-track {
  animation-play-state: paused;
}
@keyframes tourRibbonScroll {
  from {
    transform: translateX(0);
  }
  to {
    transform: translateX(-50%);
  }
}
/* Agrandis + animés "façon Visifoot" (09/11/2026, sur demande explicite) :
   chaque logo lévite doucement à son propre rythme (tourChipFloat), comme
   .comp-badge/badgeFloat plus bas dans ce fichier, et se détache au survol
   (scale + ombre) — l'animation de lévitation se met en pause pendant ce
   temps pour laisser le hover reprendre la main sur `transform` proprement,
   plutôt que de se battre avec la keyframe à chaque frame. */
.tour-chip {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 12px;
  padding: 10px;
  border-radius: 999px;
  background: var(--card);
  border: 1px solid var(--line);
  color: var(--ink);
  font-size: 13.5px;
  font-weight: 600;
  letter-spacing: 0.02em;
  white-space: nowrap;
  box-shadow: 0 2px 6px rgba(15, 61, 62, 0.06);
  transition:
    transform 0.25s ease,
    box-shadow 0.25s ease;
}
.tour-chip:hover {
  animation-play-state: paused;
  transform: scale(1.1);
  z-index: 2;
  box-shadow: 0 14px 26px -10px rgba(15, 61, 62, 0.35);
}
@keyframes tourChipFloat {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-6px);
  }
}
.tour-chip:nth-child(7n + 1) {
  animation: tourChipFloat 3.3s ease-in-out infinite;
  animation-delay: 0s;
}
.tour-chip:nth-child(7n + 2) {
  animation: tourChipFloat 3.8s ease-in-out infinite;
  animation-delay: -0.6s;
}
.tour-chip:nth-child(7n + 3) {
  animation: tourChipFloat 3.5s ease-in-out infinite;
  animation-delay: -1.4s;
}
.tour-chip:nth-child(7n + 4) {
  animation: tourChipFloat 4.1s ease-in-out infinite;
  animation-delay: -2.1s;
}
.tour-chip:nth-child(7n + 5) {
  animation: tourChipFloat 3.6s ease-in-out infinite;
  animation-delay: -0.3s;
}
.tour-chip:nth-child(7n + 6) {
  animation: tourChipFloat 4s ease-in-out infinite;
  animation-delay: -1.8s;
}
.tour-chip:nth-child(7n + 7) {
  animation: tourChipFloat 3.4s ease-in-out infinite;
  animation-delay: -2.6s;
}
@media (prefers-reduced-motion: reduce) {
  .tour-chip {
    animation: none !important;
  }
}
/* Rond écusson/"seal" (29/09/2026, sur demande explicite) : double anneau
   (blanc puis teinté) autour du rond, relief intérieur (inset) et légère
   ombre portée — même principe que .comp-badge b plus bas dans ce fichier.
   À l'origine pensé pour un monogramme texte (police condensée en petites
   capitales façon wordmark) ; depuis le 04/11/2026 chaque badge affiche le
   vrai logo fourni par le client par-dessus (voir tourMarquee et
   .tour-mono-img), le monogramme texte ne reste qu'en filet de sécurité
   (v-else dans le template). --ring fixe la teinte du second anneau,
   propre à chaque badge, prélevée sur la couleur réelle du logo. */
.tour-mono {
  --ring: rgba(15, 61, 62, 0.3);
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 58px;
  height: 58px;
  padding: 0 7px;
  border-radius: 50%;
  color: #fff;
  font-size: 11.5px;
  font-weight: 800;
  letter-spacing: -0.01em;
  flex: none;
  box-shadow:
    0 0 0 3px #fff,
    0 0 0 4.5px var(--ring),
    inset 0 1px 1px rgba(255, 255, 255, 0.4),
    inset 0 -2px 3px rgba(0, 0, 0, 0.3),
    0 4px 10px rgba(15, 25, 25, 0.18);
}
/* Largeur figee (04/11/2026, passe "vrais logos") : chaque badge qui
   affiche une vraie image (voir .tour-mono-img) reste un cercle parfait,
   jamais une pastille ovale. 'gc' (Grand Chelem) a ete retire du ruban
   (2e lot de logos, meme date) donc plus besoin de garder un gabarit
   ovale a part pour un monogramme texte.
   Agrandi 36px -> 58px (09/11/2026, sur demande explicite). */
.tour-mono.atp,
.tour-mono.wta,
.tour-mono.ao,
.tour-mono.rg,
.tour-mono.wm,
.tour-mono.us,
.tour-mono.m1000 {
  width: 58px;
  padding: 0;
  overflow: hidden;
}
/* Couleurs de fond (04/11/2026, 2e lot de logos) : chaque teinte est
   prelevee directement sur le fichier logo fourni par le client (couleur
   plate unie, plus de dégradé invente par nous) — c'est ce qui sert de
   fond derriere les logos detoures en transparence (AO/ATP/US/WTA). Pour
   RG/Wimbledon/Monte-Carlo le logo est deja un ecusson circulaire complet
   qui couvre tout le rond : la couleur de fond ne s'y voit pas, elle ne
   sert que de teinte de secours/anneau. */
.tour-mono.atp {
  --ring: rgba(25, 25, 207, 0.32);
  background: #1919cf;
}
.tour-mono.wta {
  /* Seule exception degradee : le fichier WTA fourni a lui-meme un fond en
     degrade (vert clair -> vert fonce), repris tel quel aux couleurs
     prelevees sur l'image. */
  --ring: rgba(94, 206, 122, 0.32);
  background: linear-gradient(135deg, #63d590, #5ece7a);
}
.tour-mono.ao {
  --ring: rgba(64, 143, 210, 0.32);
  background: #408fd2;
}
.tour-mono.rg {
  --ring: rgba(175, 102, 61, 0.32);
  background: #af663d;
}
.tour-mono.wm {
  --ring: rgba(75, 46, 132, 0.32);
  background: #4b2e84;
}
.tour-mono.us {
  --ring: rgba(12, 38, 133, 0.32);
  background: #0c2685;
}
.tour-mono.m1000 {
  --ring: rgba(0, 70, 36, 0.32);
  background: linear-gradient(135deg, #004624, #00140a);
}
/* Image du vrai logo (04/11/2026) a l'interieur du rond/ecusson existant
   (voir .tour-mono plus haut pour l'anneau double deja en place) : deux
   traitements selon le fichier fourni —
   - detoure en transparence (AO/US/ATP/WTA) : "contain" + marge, la couleur
     de fond du badge (voir les regles .tour-mono.xx ci-dessus) reste visible
     tout autour, comme un vrai sceau colore.
   - ecusson complet deja circulaire (RG/Wimbledon/Monte-Carlo, voir
     logoFull) : "cover" plein cadre, la couleur de fond ne se voit pas
     derriere (le logo a deja sa propre teinte de fond). */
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

/* -- Séparateur décoratif entre deux sections -- */
.section-divider {
  display: flex;
  justify-content: center;
  padding: 4px 0;
}
.section-divider span {
  width: 46px;
  height: 3px;
  border-radius: 3px;
  background: linear-gradient(90deg, var(--green), var(--lime));
}

/* -- Bande teintée (section Fonctionnalités) --
   Même technique de "breakout" que le hero (100vw + marges négatives) pour
   que le fond dégradé occupe tout l'écran, avec un conteneur interne recalé
   sur le même max-width/padding que `main` (App.vue) pour que le contenu
   reste parfaitement aligné avec le reste de la page. */
.band-soft {
  position: relative;
  width: 100vw;
  left: 50%;
  right: 50%;
  margin-left: -50vw;
  margin-right: -50vw;
  background:
    radial-gradient(1100px 420px at 15% 0%, rgba(31, 141, 107, 0.07), transparent 60%),
    radial-gradient(900px 460px at 88% 100%, rgba(199, 255, 60, 0.1), transparent 60%),
    var(--bg, #fff);
}
.band-inner {
  max-width: 1120px;
  margin: 0 auto;
  padding: 0 32px;
}

/* -- Sections génériques -- */
.section {
  padding: 64px 0;
}
.section-head {
  max-width: 600px;
  margin: 0 0 40px;
}
.section-head.center {
  margin-left: auto;
  margin-right: auto;
  text-align: center;
}
.section-head h2 {
  font-size: 32px;
  line-height: 1.15;
  font-weight: 700;
  letter-spacing: -0.015em;
  margin: 0 0 12px;
}
.section-head p {
  font-size: 16px;
  color: var(--grey);
  margin: 0;
  line-height: 1.55;
}

/* -- Couverture (surfaces / tournois) -- */
.surface-row {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
  margin-bottom: 18px;
}
.surface-card {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  min-height: 230px;
  border-radius: 18px;
  padding: 22px 22px 20px;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  background-size: cover;
  background-position: center;
  /* Cliquable (07/10/2026, demande explicite) : curseur main déclaré en dur
     plutôt que de dépendre d'un éventuel futur reset CSS global, même
     principe que .comp-badge/.hero-nav-caption.is-link ailleurs dans ce
     fichier. */
  cursor: pointer;
}
.surface-card:focus-visible {
  outline: 2px solid #fff;
  outline-offset: 2px;
}
.surface-card::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: linear-gradient(180deg, rgba(10, 20, 20, 0.15) 0%, rgba(6, 12, 12, 0.85) 100%);
  transition: background 0.3s ease;
}
/* La transition manquait ici (passe "rendu premium", 09/09/2026) : le
   survol changeait transform/box-shadow instantanément, sans le
   soulèvement fluide qu'on voit partout ailleurs sur la page. */
.surface-card {
  transition:
    transform 0.45s var(--ease-premium),
    box-shadow 0.45s var(--ease-premium);
}
.surface-card:hover {
  transform: translateY(-8px) scale(1.015);
  box-shadow: var(--shadow-elevated);
}
/* Alignées le 17/09/2026 (demande explicite "les mêmes images que sur les
   slides") sur les photos du carrousel du hero (voir SHOWCASE_FALLBACK plus
   haut dans le <script>) — avant, cette section "Tous les terrains" avait
   ses 3 propres photos, jamais mises à jour en même temps que le hero, d'où
   la confusion : les captures partagées montraient CETTE section-ci, pas le
   hero, alors que je ne corrigeais que le hero. */
/* Resynchronisées le 29/09/2026 avec les nouvelles photos du hero (mêmes
   images que la 1re entrée "Terre"/"Dur" du carrousel, voir SHOWCASE_FALLBACK
   plus haut) — décision produit du 17/09/2026 de garder cette section et le
   hero visuellement cohérents, toujours valable. */
.surface-card.dur {
  background-image: url('https://images.pexels.com/photos/171568/pexels-photo-171568.jpeg?auto=compress&cs=tinysrgb&w=1080');
}
.surface-card.terre {
  background-image: url('https://images.pexels.com/photos/26841963/pexels-photo-26841963.jpeg?auto=compress&cs=tinysrgb&w=1080');
}
.surface-card.gazon {
  background-image: url('https://images.unsplash.com/photo-1717869835053-bc3f150e105f?w=1080&fm=jpg&q=80&auto=format&fit=crop');
}
.surface-card .dot {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  margin-bottom: 14px;
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.25);
}
.surface-card.dur .dot {
  background: #4f8fd1;
}
.surface-card.terre .dot {
  background: var(--clay);
}
.surface-card.gazon .dot {
  background: #6fd17e;
}
.surface-card .name {
  color: #fff;
  font-weight: 700;
  font-size: 17px;
  margin-bottom: 5px;
}
.surface-card .desc {
  font-size: 13px;
  color: rgba(255, 255, 255, 0.82);
  line-height: 1.5;
}
.comp-row {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  /* Marge verticale ajoutée pour laisser la place au flottement des badges
     (transform translateY) sans que le haut/bas ne soit rogné. */
  padding: 10px 0 14px;
}
.comp-badge {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px;
  border-radius: 999px;
  background: var(--card);
  font-size: 12.5px;
  color: var(--grey);
  font-weight: 600;
  border: 1px solid var(--line);
  /* Curseur main explicite (06/10/2026, demande explicite) : ce sont déjà
     des RouterLink donc le navigateur affiche déjà la main par défaut, mais
     on le déclare en dur pour rester cohérent avec .hero-nav-caption.is-link
     plus haut dans ce fichier, et ne jamais dépendre d'un éventuel futur
     reset CSS global sur les liens. */
  cursor: pointer;
  text-decoration: none;
  /* "Flottement" demandé explicitement : chaque badge lévite doucement, à
     son propre rythme (durée/décalage différents par badge ci-dessous) pour
     ne jamais bouger en même temps que ses voisins — plus organique qu'un
     mouvement synchronisé. L'ombre respire en même temps (badgeFloat),
     comme si le badge se soulevait vraiment du fond. */
  animation: badgeFloat 3.6s ease-in-out infinite;
  box-shadow: 0 2px 6px rgba(15, 61, 62, 0.08);
}
@keyframes badgeFloat {
  0%,
  100% {
    transform: translateY(0);
    box-shadow: 0 2px 6px rgba(15, 61, 62, 0.08);
  }
  50% {
    transform: translateY(-7px);
    box-shadow: 0 14px 18px -10px rgba(15, 61, 62, 0.22);
  }
}
.comp-badge:nth-child(1) {
  animation-duration: 3.4s;
  animation-delay: 0s;
}
.comp-badge:nth-child(2) {
  animation-duration: 4s;
  animation-delay: -1.1s;
}
.comp-badge:nth-child(3) {
  animation-duration: 3.7s;
  animation-delay: -2.3s;
}
.comp-badge:nth-child(4) {
  animation-duration: 4.3s;
  animation-delay: -0.6s;
}
/* Écusson/"seal" (29/09/2026, sur demande explicite, même passe que
   .tour-mono plus haut dans ce fichier — pour que les deux endroits de la
   page qui montrent ces badges restent visuellement cohérents entre eux) :
   double anneau blanc puis teinté, relief intérieur et légère ombre portée.
   --ring fixe la teinte du second anneau, propre à chaque tournoi.
   Vrai logo (04/11/2026) : width fixe + overflow hidden ajoutés (plus de
   min-width/padding texte) pour que le cercle reste parfait maintenant que
   chacun des 4 Grand Chelems affiche son vrai logo (voir .comp-badge-img et
   le commentaire dans le <template>) plutôt que ses initiales. */
.comp-badge b {
  --ring: rgba(15, 61, 62, 0.3);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  padding: 0;
  overflow: hidden;
  border-radius: 50%;
  color: #fff;
  font-size: 11.5px;
  font-weight: 800;
  letter-spacing: -0.01em;
  box-shadow:
    0 0 0 2px #fff,
    0 0 0 3px var(--ring),
    inset 0 1px 1px rgba(255, 255, 255, 0.4),
    inset 0 -2px 3px rgba(0, 0, 0, 0.3),
    0 3px 7px rgba(15, 25, 25, 0.16);
}
.comp-badge-img {
  width: 66%;
  height: 66%;
  object-fit: contain;
  display: block;
  filter: drop-shadow(0 1px 1px rgba(0, 0, 0, 0.25));
}
.comp-badge-img.is-full {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 50%;
}
.comp-badge.ao b {
  --ring: rgba(64, 143, 210, 0.32);
  background: #408fd2;
}
.comp-badge.rg b {
  --ring: rgba(175, 102, 61, 0.32);
  background: #af663d;
}
.comp-badge.wm b {
  --ring: rgba(75, 46, 132, 0.32);
  background: #4b2e84;
}
.comp-badge.us b {
  --ring: rgba(12, 38, 133, 0.32);
  background: #0c2685;
}

/* -- Vidéo de démo principale -- plein écran continu filmé en vrai sur le
   site, reformatée en vertical 4:5 (voir commentaire HTML ci-dessus,
   remise le 09/11/2026). Fond quasi noir pendant le court chargement de
   la vidéo (son contenu est déjà sombre sur la plupart des plans). */
.demo-video-panel {
  position: relative;
  overflow: hidden;
  border-radius: 26px;
  box-shadow: var(--shadow-elevated);
  aspect-ratio: 4 / 5;
  width: 100%;
  max-width: 440px;
  margin: 4px auto 0;
  background: #05100e;
}
.demo-video {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: inherit;
}

/* -- Actualité du jour (bandeau "à la une", prend l'emplacement laissé par
   la vidéo de démo ci-dessus — voir loadFeaturedArticle() dans le <script>) :
   même langage visuel que les cartes de NewsView.vue (dégradé de repli par
   source, pastille + nom, lien "Lire l'article complet" ouvrant toujours
   l'article original dans un nouvel onglet). */
.news-feature {
  display: grid;
  grid-template-columns: minmax(0, 420px) 1fr;
  align-items: stretch;
  background: var(--card);
  border: 1px solid var(--line);
  border-radius: 26px;
  overflow: hidden;
  transition: box-shadow 0.45s var(--ease-premium);
}
.news-feature:hover {
  box-shadow: var(--shadow-elevated);
}
.news-feature-media {
  position: relative;
  display: block;
  min-height: 240px;
  background: #05100e;
  overflow: hidden;
}
.news-feature-media img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.6s var(--ease-premium);
}
.news-feature:hover .news-feature-media img {
  transform: scale(1.04);
}
.news-feature-fallback {
  width: 100%;
  height: 100%;
  min-height: 240px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: linear-gradient(135deg, var(--green), var(--green2));
}
.news-feature-body {
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 12px;
  padding: 30px 34px 30px 4px;
}
.news-feature-title {
  display: block;
  font-size: 23px;
  font-weight: 700;
  line-height: 1.28;
  letter-spacing: -0.01em;
  color: var(--ink);
  text-wrap: balance;
}
.news-feature-excerpt {
  margin: 0;
  font-size: 15px;
  line-height: 1.6;
  color: var(--grey);
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.news-feature-meta {
  display: flex;
  align-items: center;
  gap: 16px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--grey);
}
.news-feature-source {
  display: inline-flex;
  align-items: center;
  gap: 7px;
}
.news-feature-source i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex: none;
}
.news-feature-more {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: 2px;
  font-size: 14px;
  font-weight: 700;
  color: var(--green);
}
.news-feature-more svg {
  transition: transform 0.25s var(--ease-premium);
}
.news-feature-more:hover svg {
  transform: translateX(3px);
}
@media (max-width: 820px) {
  .news-feature {
    grid-template-columns: 1fr;
  }
  .news-feature-media,
  .news-feature-fallback {
    min-height: 220px;
  }
  .news-feature-body {
    padding: 24px 24px 28px;
  }
  .news-feature-title {
    font-size: 20px;
  }
}

/* -- Victoires de la semaine (section dédiée, voir commentaire HTML plus
   haut) : même grille 3 colonnes que .surface-row/.feature-grid, pour
   rester cohérent avec le reste de la page. */
.wins-row {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}

/* -- Fonctionnalités -- */
.feature-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}
.feature-card {
  background: var(--bg);
  border: 1px solid var(--line);
  border-radius: 18px;
  padding: 24px;
  /* Idem .surface-card ci-dessus : transition ajoutée pour un survol fluide
     plutôt qu'un changement instantané (passe "rendu premium"). */
  transition:
    transform 0.45s var(--ease-premium),
    box-shadow 0.45s var(--ease-premium),
    border-color 0.3s ease;
}
.feature-card:hover {
  transform: translateY(-7px);
  box-shadow: var(--shadow-elevated);
  border-color: transparent;
}
.feature-card .fi {
  width: 38px;
  height: 38px;
  border-radius: 11px;
  background: linear-gradient(135deg, var(--green), var(--lime));
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 16px;
  transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.feature-card:hover .fi {
  transform: scale(1.1) rotate(-6deg);
}
.feature-card h4 {
  font-size: 15px;
  margin: 0 0 8px;
  font-weight: 700;
}
.feature-card p {
  font-size: 13.5px;
  color: var(--grey);
  line-height: 1.55;
  margin: 0;
}

/* -- Confiance (16/09/2026) --
   Même grammaire visuelle que .feature-card (icône en pastille dégradée,
   carte bordée) pour rester cohérent avec le reste de la page, sur 4
   colonnes plutôt que 3 — 4 points de confiance courts et indépendants,
   pas des paragraphes. */
.trust-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 16px;
}
.trust-item {
  background: var(--bg);
  border: 1px solid var(--line);
  border-radius: 18px;
  padding: 22px;
  transition:
    transform 0.45s var(--ease-premium),
    box-shadow 0.45s var(--ease-premium),
    border-color 0.3s ease;
}
.trust-item:hover {
  transform: translateY(-5px);
  box-shadow: var(--shadow-elevated);
  border-color: transparent;
}
.trust-item .fi {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: linear-gradient(135deg, var(--green), var(--lime));
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 14px;
}
.trust-item h4 {
  font-size: 14.5px;
  margin: 0 0 6px;
  font-weight: 700;
}
.trust-item p {
  font-size: 13px;
  color: var(--grey);
  line-height: 1.5;
  margin: 0;
}
.trust-item p a {
  color: var(--green);
  font-weight: 600;
  text-decoration: none;
}
.trust-item p a:hover {
  text-decoration: underline;
}

/* -- Chiffres clés (09/09/2026, remplace l'ancien .method-band à un seul
   chiffre — voir le commentaire dans le <template>) -- */
.stats-band {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  background: linear-gradient(120deg, var(--green), var(--green2) 70%, #051616);
  color: #fff;
  border-radius: 28px;
  padding: 44px 40px;
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 28px;
}
.stats-band::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: radial-gradient(700px 260px at 85% -10%, rgba(199, 255, 60, 0.16), transparent 65%);
}
.stat-cell {
  text-align: center;
}
.stat-num {
  font-size: clamp(28px, 3.2vw, 42px);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--lime);
  font-variant-numeric: tabular-nums;
  line-height: 1;
}
.stat-num small {
  font-size: 14px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.6);
  margin-left: 1px;
}
.stat-label {
  margin-top: 9px;
  font-size: 12.5px;
  color: rgba(255, 255, 255, 0.72);
  line-height: 1.4;
}
.stats-note {
  max-width: 720px;
  margin: 22px auto 0;
  text-align: center;
  font-size: 13.5px;
  color: var(--grey);
  line-height: 1.6;
}
.stats-note strong {
  color: var(--ink);
}

/* -- Emplacement avis (placeholder honnête, pas de faux témoignages) --
   Resserré le 05/11/2026 (retour "c'est trop gros") : le padding/l'icône
   d'origine (pensés à l'époque où ce placeholder était seul dans la
   section) donnaient un bloc disproportionné une fois le vrai formulaire
   ajouté juste en dessous. */
.proof-placeholder {
  border: 1.5px dashed rgba(31, 141, 107, 0.3);
  border-radius: 16px;
  padding: 22px;
  text-align: center;
  color: var(--grey);
  background: radial-gradient(600px 200px at 50% 0%, rgba(199, 255, 60, 0.08), transparent 70%);
  margin-bottom: 20px;
}
.proof-placeholder .icon {
  font-size: 19px;
  margin-bottom: 6px;
  display: inline-block;
  animation: gentleBounce 2.4s ease-in-out infinite;
}
@keyframes gentleBounce {
  0%,
  100% {
    transform: translateY(0);
  }
  50% {
    transform: translateY(-6px);
  }
}
.proof-placeholder strong {
  color: var(--ink);
  display: block;
  font-size: 13.5px;
  margin-bottom: 4px;
}
.proof-placeholder span {
  font-size: 12.5px;
  line-height: 1.5;
  display: block;
  max-width: 400px;
  margin: 0 auto;
}

/* -- Avis clients (04/11/2026, resserré le 05/11/2026 : retour "c'est trop
   gros" — tout ce bloc était calibré avec les mêmes dimensions que des
   cartes pleine-page (.surface-card, .card), beaucoup trop lourd pour un
   simple formulaire texte. Paddings/tailles de police réduits partout,
   étoiles nettement plus petites, bouton non étiré en pleine largeur. -- */
.star-icon {
  width: 13px;
  height: 13px;
  fill: var(--line);
  flex: none;
  transition: fill 0.15s ease;
}
.star-icon.filled {
  fill: var(--amber);
}
.review-average {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 600;
  color: var(--ink);
}
.review-average .stars {
  display: inline-flex;
  gap: 1px;
}
.reviews-loading {
  text-align: center;
  color: var(--grey);
  font-size: 13px;
}
/* Bandeau défilant (05/11/2026, retour explicite "je veux que les avis
   défilent") : même recette que .tour-ribbon plus haut dans ce fichier —
   piste flex en width:max-content, liste dupliquée une fois dans le
   template pour que translateX(-50%) boucle sans saut visible, mask-image
   pour un fondu en bord plutôt qu'une coupure nette. */
.review-ribbon {
  position: relative;
  width: 100vw;
  left: 50%;
  right: 50%;
  margin-left: -50vw;
  margin-right: -50vw;
  overflow: hidden;
  padding: 4px 0 24px;
  mask-image: linear-gradient(90deg, transparent 0, #000 64px, #000 calc(100% - 64px), transparent 100%);
  -webkit-mask-image: linear-gradient(90deg, transparent 0, #000 64px, #000 calc(100% - 64px), transparent 100%);
}
.review-ribbon-track {
  display: flex;
  width: max-content;
  gap: 12px;
  padding: 0 24px;
  animation: reviewRibbonScroll 32s linear infinite;
}
.review-ribbon:hover .review-ribbon-track {
  animation-play-state: paused;
}
@keyframes reviewRibbonScroll {
  from {
    transform: translateX(0);
  }
  to {
    transform: translateX(-50%);
  }
}
.review-card {
  background: var(--card);
  border-radius: 14px;
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  flex: none;
  width: 280px;
  min-height: 150px;
  /* Teinte verte/lime (05/11/2026, retour "mets un minimum de couleurs,
     que ça soit en harmonie avec le reste de la page") : même dégradé que
     .feature-card .fi / .tour-mono.* un peu plus haut dans ce fichier,
     repris très atténué en fond de carte plutôt qu'en aplat plein, pour
     rester lisible. */
  background-image: radial-gradient(140px 90px at 100% 0%, rgba(199, 255, 60, 0.1), transparent 70%);
  border: 1px solid transparent;
  transition:
    border-color 0.2s ease,
    transform 0.2s ease;
}
.review-card:hover {
  border-color: rgba(15, 61, 62, 0.14);
  transform: translateY(-2px);
}
.review-card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}
.review-avatar {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--green), var(--lime));
  color: var(--green2);
  font-size: 11px;
  font-weight: 800;
  display: flex;
  align-items: center;
  justify-content: center;
  flex: none;
}
.review-stars {
  display: inline-flex;
  gap: 1px;
}
.review-comment {
  font-size: 13px;
  line-height: 1.5;
  color: var(--ink);
  margin: 0;
  flex: 1;
  /* L'avis peut dépasser visuellement en largeur si le mot le plus long
     (URL, mot très long) excède la carte — comportement standard du texte
     par défaut, on force le retour plutôt que de laisser déborder la grille. */
  overflow-wrap: anywhere;
  /* Cartes à largeur fixe dans le bandeau défilant (05/11/2026) : on limite
     le texte à 4 lignes pour que toutes les cartes gardent une hauteur
     cohérente côte à côte, plutôt que de laisser un avis long étirer sa
     carte bien plus haut que ses voisines. */
  display: -webkit-box;
  -webkit-line-clamp: 4;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.review-meta {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
  font-size: 11px;
  color: var(--grey);
}
.review-meta strong {
  color: var(--green);
  font-size: 12px;
}

.review-form-wrap {
  max-width: 440px;
  margin: 0 auto;
  background: var(--card);
  background-image: radial-gradient(360px 160px at 50% 0%, rgba(199, 255, 60, 0.1), transparent 70%);
  border-radius: 16px;
  padding: 18px 20px 20px;
}
.review-form-wrap h3 {
  margin: 0 0 12px;
  font-size: 15px;
  font-weight: 700;
  text-align: center;
}
.review-form {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.review-form-row {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  align-items: flex-end;
}
.review-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 11.5px;
  font-weight: 600;
  color: var(--grey);
  flex: 1 1 160px;
}
.review-field input[type='text'],
.review-field textarea {
  border: 1px solid var(--line);
  background: #fff;
  border-radius: 9px;
  padding: 8px 10px;
  font-size: 13px;
  font-family: inherit;
  color: var(--ink);
  resize: vertical;
  transition: border-color 0.15s ease;
}
.review-field textarea {
  min-height: 70px;
}
.review-field input[type='text']:focus,
.review-field textarea:focus {
  outline: none;
  border-color: var(--green);
}
.star-picker {
  display: inline-flex;
  gap: 2px;
  /* Hauteur alignée sur les champs texte voisins (padding 8px + bordure +
     ~18px de ligne ≈ 36px) pour que la rangée nom/note ne saute pas d'une
     ligne à l'autre sur desktop. */
  height: 34px;
  align-items: center;
}
.star-btn {
  background: none;
  border: none;
  padding: 2px;
  cursor: pointer;
  line-height: 0;
}
.star-btn .star-icon {
  width: 17px;
  height: 17px;
}
/* Honeypot (voir SubmitReviewController côté backend) : masqué hors écran
   plutôt que display:none — certains bots ignorent les champs non rendus
   mais remplissent quand même ceux techniquement présents dans le DOM. */
.review-honeypot {
  position: absolute;
  left: -9999px;
  width: 1px;
  height: 1px;
  overflow: hidden;
}
.review-submit-btn {
  align-self: center;
  padding: 9px 22px;
  font-size: 13px;
  min-width: 0;
}
.review-submit-btn:disabled {
  opacity: 0.6;
  cursor: default;
}
.review-submit-msg {
  text-align: center;
  font-size: 12px;
  margin: 0;
}
.review-submit-msg.success {
  color: #1f7d33;
}
.review-submit-msg.error {
  color: var(--red);
}

@media (max-width: 640px) {
  .review-card {
    width: 240px;
  }
  .review-form-wrap {
    padding: 16px 16px 18px;
  }
  .review-form-row {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  /* Bug trouvé le 05/11/2026 (retour "c'est trop gros") : flex-basis
     (les "160px" de `flex: 1 1 160px` ci-dessus, pensés comme une largeur
     minimale en rangée horizontale) devient une HAUTEUR minimale dès que
     flex-direction passe à column — chaque champ se retrouvait étiré à
     160px de haut, d'où l'immense vide sous le nom et sous les étoiles.
     flex-basis: auto ici annule ce calcul en colonne. */
  .review-field {
    flex-basis: auto;
  }
  .star-picker {
    height: auto;
  }
}

/* -- FAQ -- */
.faq-list {
  display: flex;
  flex-direction: column;
  gap: 1px;
  background: var(--line);
  border-radius: 18px;
  overflow: hidden;
}
.faq-item {
  background: var(--bg);
}
.faq-question {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  background: none;
  border: none;
  text-align: left;
  font-family: inherit;
  cursor: pointer;
  padding: 22px 26px;
  transition: background 0.25s ease;
}
.faq-question:hover {
  background: var(--card);
}
.faq-question span {
  font-size: 15px;
  font-weight: 700;
  color: var(--ink);
  transition: color 0.2s ease;
}
.faq-chevron {
  flex: none;
  color: var(--grey);
  transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.faq-item.open .faq-question span {
  color: var(--green);
}
.faq-item.open .faq-chevron {
  transform: rotate(180deg);
  color: var(--green);
}
.faq-answer-wrap {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows 0.35s ease;
}
.faq-item.open .faq-answer-wrap {
  grid-template-rows: 1fr;
}
.faq-answer-inner {
  overflow: hidden;
}
.faq-answer {
  font-size: 14px;
  color: var(--grey);
  line-height: 1.6;
  margin: 0;
  padding: 0 26px 22px;
}

/* -- CTA finale -- */
.final-cta {
  background: linear-gradient(135deg, var(--btn), #000);
  color: #fff;
  border-radius: 30px;
  padding: 56px 40px;
  text-align: center;
  margin: 8px 0 40px;
}
.final-cta h3 {
  font-size: 30px;
  margin: 0 0 10px;
  font-weight: 700;
  letter-spacing: -0.015em;
}
.final-cta p {
  color: rgba(255, 255, 255, 0.68);
  margin: 0 0 28px;
  font-size: 15px;
}
.final-cta .cta-main {
  background: var(--lime);
  color: #0a2c2d;
}

.site-footer {
  padding: 26px 0 60px;
  color: var(--grey);
  font-size: 12px;
  text-align: center;
  line-height: 1.6;
}
.footer-legal-links {
  display: flex;
  justify-content: center;
  flex-wrap: wrap;
  gap: 8px 18px;
  margin-bottom: 12px;
}
.footer-legal-links a {
  color: var(--grey);
  font-weight: 600;
  text-decoration: none;
}
.footer-legal-links a:hover {
  color: var(--ink);
  text-decoration: underline;
}

/* Palier tablette / petit écran de bureau (29/09/2026, sur demande explicite,
   "au format desktop et tablette ça rend pas bien") : jusqu'ici le hero
   n'avait que deux paliers, un desktop "plein écran" (58px de titre) et un
   mobile empilé sous 820px. Sur une largeur intermédiaire (tablette en
   paysage, ou simplement une fenêtre de navigateur pas maximisée sur un
   ordinateur portable), le titre à 58px + le padding desktop laissaient trop
   peu de marge, surtout en hauteur sur un écran de portable. */
@media (max-width: 1180px) and (min-width: 821px) {
  .hero-content h1 {
    font-size: 46px;
  }
  .hero-content {
    padding: 80px var(--page-gutter) 48px;
  }
}

@media (max-width: 820px) {
  .hero-content h1 {
    font-size: 36px;
  }
  .hero-content p {
    font-size: 16px;
  }
  .hero-carousel {
    /* En dessous de 820px, le bloc de texte (titre + stats) peut devenir plus
       haut que le carrousel avec ses pastilles positionnées en absolu — elles
       se retrouvaient alors superposées au texte du hero. On repasse en flux
       normal (colonne) avec les pastilles après le texte, plutôt qu'en
       position absolue, pour que la hauteur s'adapte toujours au contenu
       sans jamais se chevaucher. */
    flex-direction: column;
    min-height: 560px;
    /* Revenu à 28px (17/09/2026) : l'essai à 140px pour repousser le bandeau
       hors du premier écran laissait un grand vide visible au milieu de la
       photo — sur retour explicite ("je préfère comme c'était avant"),
       annulé. */
    padding-bottom: 28px;
  }
  .hero-content {
    /* Remonté un peu (19/09/2026, sur demande explicite) : moins d'espace
       vide au-dessus du titre sur mobile, pour que le texte ne parte pas
       trop bas sur la photo. */
    padding: 60px var(--page-gutter) 0;
  }
  /* Ancienne version (avant le 29/09/2026) : chaque pastille portait son nom
     + son lieu en toutes lettres, ce qui obligeait à gérer ici un retour à
     la ligne (flex-wrap) et un style de pilule par pastille pour rester
     propre une fois empilées. Devenu inutile depuis le passage à .hero-nav
     (légende unique + petits ronds, voir plus haut dans ce fichier) : la
     barre est maintenant assez compacte pour toujours tenir sur une seule
     ligne, à toutes les largeurs. Il ne reste donc plus qu'à la repasser en
     flux normal (elle était en position absolue) puisque le bloc de texte
     peut devenir plus haut que le carrousel sur mobile. */
  .hero-nav {
    position: static;
    left: auto;
    bottom: auto;
    transform: none;
    margin: 24px 0 0;
  }
  .hero-scrollcue {
    display: none;
  }
  .surface-row,
  .feature-grid,
  .wins-row {
    grid-template-columns: 1fr;
  }
  .trust-grid {
    grid-template-columns: repeat(2, 1fr);
  }
  .stats-band {
    grid-template-columns: repeat(2, 1fr);
    gap: 26px 16px;
    padding: 32px 24px;
  }
  .band-inner {
    padding: 0 20px;
  }
  .section-head h2 {
    font-size: 26px;
  }
}

@media (max-width: 480px) {
  .hero-content h1 {
    font-size: 28px;
  }
  .hero-content {
    /* Remonté un peu (19/09/2026), même raison qu'au-dessus (820px). */
    padding: 48px var(--page-gutter) 0;
  }
  .hero-stats {
    gap: 16px 22px;
  }
  .band-inner {
    padding: 0 16px;
  }
  .tour-chip {
    padding: 8px;
    gap: 10px;
    font-size: 12.5px;
  }
  .tour-mono {
    min-width: 48px;
    height: 48px;
    font-size: 10.5px;
  }
  .tour-mono.atp,
  .tour-mono.wta,
  .tour-mono.ao,
  .tour-mono.rg,
  .tour-mono.wm,
  .tour-mono.us,
  .tour-mono.m1000 {
    width: 48px;
  }
  .section {
    padding: 48px 0;
  }
  .section-head h2 {
    font-size: 22px;
  }
  .section-head p {
    font-size: 14.5px;
  }
  .stats-band {
    grid-template-columns: 1fr 1fr;
    padding: 28px 18px;
  }
  .trust-grid {
    grid-template-columns: 1fr;
  }
  .proof-placeholder {
    padding: 28px 20px;
  }
  .faq-item {
    padding: 18px 20px;
  }
  .final-cta {
    padding: 40px 24px;
    border-radius: 22px;
  }
  .final-cta h3 {
    font-size: 23px;
  }
}

/* -- Présentation "cinéma" d'une surface (07/10/2026) --
   Voir le commentaire sur SURFACE_SHOWCASE dans le <script> : pas de vraie
   vidéo, un zoom/travelling lent (showcaseKenBurns, même recette que
   heroKenBurns plus haut dans ce fichier) sur la photo déjà utilisée sur
   .surface-card. prefers-reduced-motion est déjà couvert globalement (voir
   tout en haut de ce <style>, la règle qui ramène toute animation/transition
   à 0.001ms). */
.showcase-overlay {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  background: #060a0a;
}
.showcase-bg {
  position: absolute;
  inset: -4%;
  background-size: cover;
  background-position: center;
  animation: showcaseKenBurns 16s ease-in-out infinite alternate;
}
.showcase-bg--video {
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  animation: none;
}
@keyframes showcaseKenBurns {
  from {
    transform: scale(1) translate(0, 0);
  }
  to {
    transform: scale(1.14) translate(-1.5%, -1%);
  }
}
.showcase-veil {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(6, 10, 10, 0.4) 0%, rgba(6, 10, 10, 0.8) 100%);
}
.showcase-close {
  position: absolute;
  top: 22px;
  right: 22px;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 10px 18px 10px 14px;
  border: none;
  border-radius: var(--radius-pill);
  background: rgba(255, 255, 255, 0.14);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.26);
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  font-family: inherit;
  cursor: pointer;
  backdrop-filter: blur(6px);
  transition: background 0.2s ease;
}
.showcase-close:hover {
  background: rgba(255, 255, 255, 0.24);
}
.showcase-content {
  position: relative;
  z-index: 1;
  max-width: 640px;
  padding: 0 24px;
  text-align: center;
  color: #fff;
}
.showcase-eyebrow {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.75);
  margin-bottom: 18px;
}
.showcase-eyebrow i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex: none;
}
.showcase-content h2 {
  margin: 0 0 14px;
  font-size: clamp(34px, 6vw, 58px);
  font-weight: 800;
  letter-spacing: -0.02em;
  text-wrap: balance;
}
.showcase-content p {
  margin: 0 0 32px;
  font-size: 16px;
  color: rgba(255, 255, 255, 0.82);
}
.showcase-cta {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 13px 24px;
  border: none;
  border-radius: var(--radius-pill);
  background: rgba(255, 255, 255, 0.16);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.32);
  color: #fff;
  font-size: 14px;
  font-weight: 700;
  font-family: inherit;
  cursor: pointer;
  transition:
    background 0.2s ease,
    transform 0.2s ease;
}
.showcase-cta:hover {
  background: rgba(255, 255, 255, 0.26);
  transform: translateY(-1px);
}
.showcase-fade-enter-active,
.showcase-fade-leave-active {
  transition: opacity 0.3s ease;
}
.showcase-fade-enter-from,
.showcase-fade-leave-to {
  opacity: 0;
}
@media (max-width: 560px) {
  .showcase-close {
    top: 16px;
    right: 16px;
    padding: 9px 14px 9px 12px;
    font-size: 12px;
  }
  .showcase-content p {
    font-size: 14px;
    margin-bottom: 26px;
  }
}
</style>
