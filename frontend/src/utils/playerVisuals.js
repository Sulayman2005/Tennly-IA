// Logique visuelle partagée pour représenter un joueur/une joueuse : vraie
// photo quand elle est connue (Player.photoUrl, voir ml-service/
// import_player_photos_wikipedia.py), sinon avatar en dégradé déterministe +
// petit drapeau image ; et identité visuelle (dégradé + accent) selon la
// surface du match.
// Utilisé par MatchCard.vue (liste /matchs) et MatchDetailView.vue (fiche
// détaillée) — factorisé ici pour que les deux restent visuellement
// identiques sans dupliquer la palette à deux endroits qui finiraient par
// diverger.

// Initiales façon "maillot" : prénom + nom de famille uniquement (jamais un
// éventuel deuxième prénom), pour rester lisible dans un avatar rond même
// sur les noms à rallonge ("Daniel Adolfo Vallejo" → "DV", pas "DAV").
export function initials(fullName) {
  const parts = fullName.trim().split(/\s+/).filter(Boolean)
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase()
}

// Dégradé d'avatar déterministe par joueur (même joueur = même dégradé
// d'une carte à l'autre, d'une visite à l'autre) : on hache le nom complet
// plutôt que de piocher au hasard, pour que Carlos Alcaraz ait toujours le
// même avatar. Palette resserrée sur des tons "pierre précieuse" proches de
// l'identité existante (teal + lime) pour ne jamais jurer avec le fond des
// cartes, plutôt que des couleurs arbitraires.
const AVATAR_GRADIENTS = [
  // Palette Tennly uniquement (18/11/2026) : bleu nuit, bleus, gris acier.
  ['#07152d', '#2e4ea0'],
  ['#1d3466', '#5d6f8f'],
  ['#0c2148', '#3b63b8'],
  ['#2e4ea0', '#8290a8'],
  ['#07152d', '#5d6f8f'],
  ['#1d3466', '#0071e3'],
]

function hash(str) {
  let h = 0
  for (let i = 0; i < str.length; i++) h = (h * 31 + str.charCodeAt(i)) | 0
  return Math.abs(h)
}

export function avatarGradient(fullName) {
  const [from, to] = AVATAR_GRADIENTS[hash(fullName) % AVATAR_GRADIENTS.length]
  return { background: `linear-gradient(135deg, ${from}, ${to})` }
}

// Vraie photo disponible pour ce joueur ? (Player.photoUrl, voir
// ml-service/import_player_photos_wikipedia.py — reste vide tant qu'aucune
// photo sous licence libre n'a été trouvée pour ce joueur précis). Un
// simple champ non-vide suffit ici : le composant appelant est responsable
// de basculer sur l'avatar initiales en repli si l'image échoue au
// chargement (URL Wikimedia cassée/renommée) — voir onPhotoError() dans
// MatchCard.vue / MatchDetailView.vue.
export function hasPhoto(player) {
  return typeof player?.photoUrl === 'string' && player.photoUrl.length > 0
}

// Rendu « studio » (23/11/2026) : la photo détourée du joueur (fond enlevé,
// voir ml-service/make_player_cutouts.py) posée sur un fond bleu nuit uni
// (classe CSS is-studio), comme les portraits officiels de tournoi. Si le
// détourage n'existe pas encore, onStudioError bascule sur la photo
// d'origine, puis sur l'avatar initiales (callback fail) si elle échoue aussi.
export function studioUrl(player) {
  const v = String(player?.photoUrl ?? '').split('?')[1]
  return `/uploads/players/cutout/${player.id}.webp${v ? '?' + v : ''}`
}
export function onStudioError(event, player, fail) {
  const img = event.target
  if (img.dataset.fallback === '1') {
    fail?.()
    return
  }
  img.dataset.fallback = '1'
  img.classList.remove('is-studio')
  img.src = player.photoUrl
}

// Drapeau à partir du code pays (voir Player.php, countryCode) — codes à 3
// lettres façon IOC/ITF, casse non fiable ("USA" vs "usa" selon les
// joueurs), d'où le .toUpperCase(). Volontairement pas de repli par défaut
// pour un code absent de la liste (joueurs russes/biélorusses notamment,
// qui jouent sans drapeau) : pas de drapeau plutôt qu'un mauvais drapeau.
//
// Une vraie petite image (flagcdn.com, alpha-2) plutôt qu'un emoji drapeau :
// Windows ne fournit aucun glyphe pour les emoji drapeau (séquences
// d'indicateurs régionaux) dans Chrome/Edge — testé en conditions réelles,
// ça affichait un rond blanc vide sur la machine Windows du projet. Une image
// s'affiche pareil partout, quel que soit l'OS.
const COUNTRY_ALPHA2 = {
  ESP: 'es', FRA: 'fr', CHN: 'cn', USA: 'us', GER: 'de', ARG: 'ar',
  GBR: 'gb', ITA: 'it', HUN: 'hu', POL: 'pl', BEL: 'be', INA: 'id',
  CZE: 'cz', UKR: 'ua', AUT: 'at', THA: 'th', UZB: 'uz', MON: 'mc',
  PHI: 'ph', KAZ: 'kz', ROU: 'ro', JPN: 'jp', PER: 'pe', NED: 'nl',
  SVK: 'sk', CRO: 'hr', AUS: 'au', SUI: 'ch', CAN: 'ca', BRA: 'br',
  RSA: 'za', SRB: 'rs', SWE: 'se', NOR: 'no', DEN: 'dk', FIN: 'fi',
  GRE: 'gr', POR: 'pt', TUR: 'tr', EGY: 'eg', MAR: 'ma', TUN: 'tn',
  CHI: 'cl', COL: 'co', MEX: 'mx', IND: 'in', KOR: 'kr', TPE: 'tw',
  HKG: 'hk', SGP: 'sg', NZL: 'nz', IRL: 'ie', BUL: 'bg', SLO: 'si',
  SVN: 'si', LAT: 'lv', LTU: 'lt', EST: 'ee', GEO: 'ge', ARM: 'am',
  AZE: 'az', BLR: 'by', RUS: 'ru', ISR: 'il', QAT: 'qa', UAE: 'ae',
  KSA: 'sa', NGA: 'ng', KEN: 'ke', ALG: 'dz', CMR: 'cm', CIV: 'ci',
  SEN: 'sn', PAR: 'py', MDA: 'md', ISL: 'is', LUX: 'lu',
}

export function flagUrl(countryCode) {
  if (!countryCode) return null
  const a2 = COUNTRY_ALPHA2[countryCode.toUpperCase()]
  return a2 ? `https://flagcdn.com/48x36/${a2}.png` : null
}

// Identité visuelle par surface — chaque surface a désormais SON dégradé de
// fond (pas seulement un halo par-dessus un fond vert fixe partagé par
// tous : demande explicite du 09/09/2026, "pas un seul fond vert je sais
// plus de peps sur la page"). Choix ancrés dans la vraie identité de chaque
// surface plutôt qu'arbitraires : bleu nuit → bleu dur pour le dur (courts
// durs à dominante bleue sur le circuit, ex. US Open/Australian Open),
// terre cuite → ocre pour la terre battue (Roland-Garros), vert profond →
// vert gazon pour le gazon (Wimbledon, seule surface qui garde le vert
// historique de la marque), et une variante violette pour l'indoor
// (éclairage de salle). --terre/--clay existent déjà comme tokens globaux
// (voir tokens.css, section HomeView) : réutilisés ici tels quels pour la
// terre battue plutôt que d'inventer une deuxième paire de couleurs terre
// battue qui finirait par diverger.
//
// Correctif du 09/09/2026 : les clés de cette table (et de l'ancienne
// SURFACE_ACCENTS qu'elle remplace) étaient 'dur' / 'terre' / 'gazon', alors
// que Surface::TERRE_BATTUE (voir backend/src/Entity/Enum/Surface.php) se
// sérialise en 'terre_battue' — la clé 'terre' ne correspondait donc à
// AUCUN match réel. Tous les matchs sur terre battue (et sur indoor, absent
// de la table) retombaient silencieusement sur l'accent gazon par défaut,
// ce qui explique une bonne partie du "tout est vert" repéré : pas
// seulement un choix de design daté, un vrai bug d'accord de clé.
const SURFACE_GRADIENTS = {
  dur: ['#04213f', '#0071e3'],
  terre_battue: ['#6e3618', '#c1652e'],
  gazon: ['#0c2148', '#2e4ea0'],
  indoor: ['#241b3d', '#6b3fa0'],
}

const SURFACE_LABELS = {
  dur: 'Dur',
  terre_battue: 'Terre battue',
  gazon: 'Gazon',
  indoor: 'Indoor',
}

export function surfaceLabel(surface) {
  return SURFACE_LABELS[surface] ?? 'Surface'
}

// Elo du joueur SUR LA SURFACE DE CE MATCH précis (voir Player::$eloHard/
// eloClay/eloGrass, et PlayerComparisonService::eloForSurface côté backend,
// dont on reprend ici la même logique de repli) — plus pertinent à afficher
// que l'Elo global sur une carte déjà colorée par surface. Pas de colonne
// Elo dédiée pour l'indoor : on retombe sur l'Elo dur, comme le backend.
export function eloForSurface(player, surface) {
  if (!player) return null
  if (surface === 'terre_battue') return player.eloClay ?? null
  if (surface === 'gazon') return player.eloGrass ?? null
  return player.eloHard ?? null // 'dur' et 'indoor'
}

// Main dominante (Player::$dominantHand, 'L'/'R') — déjà affichée sur le
// Comparateur, jamais sur une vraie fiche match jusqu'ici. null (pas de
// chip du tout) plutôt qu'un libellé "Inconnue" quand la main n'est pas
// connue : plus adapté à une puce compacte qu'à une ligne de tableau.
export function handLabel(hand) {
  if (hand === 'L') return 'Gaucher'
  if (hand === 'R') return 'Droitier'
  return null
}

function hexToRgba(hex, alpha) {
  const n = parseInt(hex.slice(1), 16)
  const r = (n >> 16) & 255
  const g = (n >> 8) & 255
  const b = n & 255
  return `rgba(${r}, ${g}, ${b}, ${alpha})`
}

// Variables CSS à poser en :style sur le conteneur — fond dégradé propre à
// la surface (--surface-from/--surface-to) + halo et ombre assortis
// (--surface-glow/--surface-shadow/--surface-tint) — voir .match-card
// (MatchCard.vue) et .face-off (MatchDetailView.vue), qui consomment ces
// variables.
export function surfaceCardVars(surface) {
  const [from, to] = SURFACE_GRADIENTS[surface] ?? SURFACE_GRADIENTS.dur
  const accent = to
  return {
    '--surface-from': from,
    '--surface-to': to,
    '--surface-glow': hexToRgba(accent, 0.4),
    '--surface-shadow': hexToRgba(accent, 0.38),
    '--surface-tint': hexToRgba(accent, 0.18),
  }
}

// Identité "premium" pour l'entête d'une fiche tournoi (TournamentDetailView,
// demande CEO du 06/10/2026 relayée par Sulayman : "fond très premium type
// Roland-Garros/Grand Chelem, design épuré"). Les 4 Grand Chelems reprennent
// EXACTEMENT la couleur signature déjà utilisée pour leurs badges sur la
// page d'accueil (.comp-badge ao/rg/wm/us b, voir HomeView.vue) plutôt
// qu'une nouvelle palette inventée ici — pour qu'un même tournoi garde la
// même identité visuelle partout sur le site. Clés en minuscules : le nom
// vient tel quel de TournamentDetailProvider côté backend (voir
// TournamentDetailView.vue), comparaison insensible à la casse uniquement
// (les 4 noms sont toujours orthographiés pareil partout dans ce projet,
// voir les liens vers tournament-detail dans HomeView.vue/MatchCard.vue —
// pas besoin de la tolérance accents/tirets du backend ici).
// `img` ajoutée le 06/10/2026 (demande explicite "un fond complet, une
// image, comme sur une vraie photo du stade") : on réutilise TEL QUEL les
// photos d'ambiance déjà choisies (après plusieurs allers-retours avec le
// CEO) pour le carrousel d'accueil (SHOWCASE_FALLBACK, voir HomeView.vue) —
// jamais une nouvelle photo sourcée ici. Mêmes raisons qu'ailleurs dans ce
// fichier/HomeView.vue : licence libre Pexels/Unsplash, pas de logo officiel
// ni de photo de presse protégée, et ça garde une seule et même image par
// Grand Chelem sur tout le site (hero d'accueil ET fiche tournoi) plutôt que
// deux photos différentes du même tournoi.
export const GRAND_SLAMS = {
  'australian open': {
    mono: 'AO',
    from: '#0f4fa8',
    to: '#1976d2',
    img: 'https://images.pexels.com/photos/29893721/pexels-photo-29893721.jpeg?auto=compress&cs=tinysrgb&w=1920',
  },
  'roland-garros': {
    mono: 'RG',
    from: '#6e3618',
    to: '#b25a2e',
    img: 'https://images.pexels.com/photos/26841963/pexels-photo-26841963.jpeg?auto=compress&cs=tinysrgb&w=1920',
  },
  wimbledon: {
    mono: 'W',
    from: '#1d3466',
    to: '#1d3466',
    img: 'https://images.unsplash.com/photo-1717869835053-bc3f150e105f?w=1920&fm=jpg&q=80&auto=format&fit=crop',
  },
  'us open': {
    mono: 'US',
    from: '#123a6b',
    to: '#1d4e89',
    img: 'https://images.pexels.com/photos/171568/pexels-photo-171568.jpeg?auto=compress&cs=tinysrgb&w=1920',
  },
}

// Tout tournoi qui n'est pas l'un des 4 Grand Chelems retombe sur le dégradé
// de SA surface (SURFACE_GRADIENTS plus haut), déjà utilisé par les cartes
// de match — jamais un fond blanc plat par défaut : chaque fiche tournoi a
// désormais une identité, Grand Chelem ou pas. Pas de photo pour ces
// tournois "non-Grand Chelem" : on n'a pas de photo vérifiée/sous licence
// libre pour chacun d'eux (contrairement aux 4 majeurs ci-dessus), donc
// `img` reste `null` et .tournament-hero retombe sur son dégradé uni — voir
// le template de TournamentDetailView.vue.
export function tournamentHero(tournament) {
  const key = (tournament?.name ?? '').trim().toLowerCase()
  const slam = GRAND_SLAMS[key]
  if (slam) {
    return {
      isGrandSlam: true,
      mono: slam.mono,
      img: slam.img,
      vars: {
        '--surface-from': slam.from,
        '--surface-to': slam.to,
        '--surface-glow': hexToRgba(slam.to, 0.4),
        '--surface-shadow': hexToRgba(slam.to, 0.4),
        '--surface-tint': hexToRgba(slam.to, 0.2),
        '--hero-img': `url(${slam.img})`,
      },
    }
  }
  return { isGrandSlam: false, mono: null, img: null, vars: surfaceCardVars(tournament?.surfaces?.[0]) }
}
