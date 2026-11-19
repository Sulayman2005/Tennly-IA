<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'

/**
 * Page "Actualités" — refonte complète (19/11/2026, demande explicite) :
 * même langage visuel que l'accueil (Montserrat, mots-clés en gras / reste
 * fin, pilule blanche + balle vert fluo, palette Tennly), une grande
 * "À la une", un carrousel "Dernières actus", des filtres ATP / WTA /
 * Grands Chelems / média, et une grille d'articles.
 *
 * Règles sur les images :
 *  1. on affiche la photo de l'article fournie par le média ;
 *  2. si elle manque ou ne charge pas et que l'article cite un joueur connu
 *     de notre base, on affiche la photo officielle de ce joueur (Player::
 *     photoUrl, Wikimedia sous licence libre) ;
 *  3. sinon l'article n'est PAS affiché.
 * "À la une" : priorité à un article dont l'image est assez grande (≥ 700 px
 * de large) pour ne jamais afficher une photo floue en plein écran.
 *
 * Inchangé sur le fond : on n'affiche que titre + résumé + image fournis par
 * l'éditeur, et chaque article s'ouvre sur le site ORIGINAL du média
 * (NewsArticle::$sourceUrl), dans un nouvel onglet. Les articles sont
 * importés par App\Command\ImportTennisNewsCommand côté backend.
 */

const articles = ref([])
const players = ref([])
const loading = ref(true)
const loadingMore = ref(false)
const error = ref(null)
const nextPagePath = ref(null)

const failedImages = ref(new Set()) // id d'article dont l'image du média a échoué
const failedPlayerPhotos = ref(new Set()) // id de joueur dont la photo a échoué
const imgWidths = ref({}) // url -> largeur réelle de l'image (pour l'"À la une")

function norm(s) {
  return (s ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
}

/* ---------- Reconnaissance des joueurs cités ---------- */
// Joueurs triés par Elo (ordre par défaut de l'API) : en cas de doute, le
// mieux classé l'emporte. On cherche le NOM DE FAMILLE en mot entier
// ("Sinner", "Swiatek", "Auger-Aliassime"…), 4 lettres minimum pour éviter
// les faux positifs.
// Noms de famille qui sont aussi des mots ou prénoms courants ("le fils
// de…", "Paul") : pour eux on exige le nom COMPLET ("Arthur Fils").
const AMBIGUOUS_LAST_NAMES = new Set(['fils', 'paul', 'martin'])
const playerIndex = computed(() =>
  players.value
    .map((p) => {
      const parts = norm(p.fullName).split(/\s+/).filter(Boolean)
      const last = (parts[parts.length - 1] ?? '').replace(/[^a-z-]/g, '')
      if (last.length < 4) return null
      const needle = AMBIGUOUS_LAST_NAMES.has(last) ? parts.join(' ').replace(/[^a-z -]/g, '') : last
      return { re: new RegExp(`(^|[^a-z])${needle}([^a-z]|$)`), player: p }
    })
    .filter(Boolean),
)
function findPlayer(article) {
  const title = norm(article.title)
  const hitTitle = playerIndex.value.find((e) => e.re.test(title))
  if (hitTitle) return hitTitle.player
  const excerpt = norm(article.excerpt)
  return playerIndex.value.find((e) => e.re.test(excerpt))?.player ?? null
}
function lastName(fullName) {
  const parts = (fullName ?? '').trim().split(/\s+/)
  return parts[parts.length - 1] ?? ''
}

/* ---------- Catégories (déduites du texte : la base n'en a pas) ---------- */
const GC_RE = /roland[- ]garros|wimbledon|us open|open d.australie|australian open|grand chelem|grand slam/
const WTA_RE = /\bwta\b|\bjoueuse|\bfeminin|billie jean king|\bbjk\b/
const ATP_RE = /\batp\b|coupe davis|masters 1000|\bmasters\b|\bjoueurs? francais\b/
function tagsFor(article, player) {
  const text = norm(`${article.title} ${article.excerpt ?? ''}`)
  const tags = []
  if (GC_RE.test(text)) tags.push('gc')
  if (WTA_RE.test(text) || player?.tour === 'wta') tags.push('wta')
  else if (ATP_RE.test(text) || player?.tour === 'atp') tags.push('atp')
  return tags
}
const TAG_LABELS = { gc: 'Grand Chelem', atp: 'ATP', wta: 'WTA' }
function tagLabel(tags) {
  return tags.map((t) => TAG_LABELS[t]).join(' · ') || 'Tennis'
}

/* ---------- Images génériques (logo du média) ---------- */
// Certains médias (L'Équipe notamment) envoient leur LOGO quand l'article n'a
// pas de photo. On le reconnaît de deux façons : la même image utilisée par
// plusieurs articles (une vraie photo d'actu est propre à son article), ou une
// URL qui ressemble à un logo / une image par défaut. Dans ces cas, on fait
// comme s'il n'y avait pas d'image : photo du joueur cité, sinon article masqué.
const GENERIC_IMAGE_RE = /logo|default|placeholder|fallback|defaut|partage|share|social|og[-_]?image|blank|no[-_]?image/i
function imageKey(url) {
  return (url ?? '').split('?')[0].split('#')[0]
}
const imageUseCount = computed(() => {
  const counts = {}
  for (const a of articles.value) {
    if (!a.imageUrl) continue
    const k = imageKey(a.imageUrl)
    counts[k] = (counts[k] ?? 0) + 1
  }
  return counts
})
// Logo de L'Équipe (19/11/2026) : servi en PNG depuis medias.lequipe.fr
// (leurs vraies photos d'article sont en JPG), même quand un seul article
// l'utilise — la détection "même image sur plusieurs articles" ne suffit pas.
const PUBLISHER_LOGO_RE = /medias\.lequipe\.fr\/img-photo-png\//i
function isPublisherLogo(url) {
  return !!url && PUBLISHER_LOGO_RE.test(url)
}
function isGenericImage(url) {
  if (!url) return true
  const key = imageKey(url)
  const file = key.split('/').pop() ?? ''
  return isPublisherLogo(url) || (imageUseCount.value[key] ?? 0) > 1 || GENERIC_IMAGE_RE.test(file)
}

/* ---------- Articles prêts à l'affichage (avec image garantie) ---------- */
const items = computed(() =>
  articles.value
    // Article dont l'image est le logo du média : retiré de la page
    // (19/11/2026, sur demande), pas remplacé par une photo de joueur.
    .filter((a) => !isPublisherLogo(a.imageUrl))
    .map((a) => {
      const player = findPlayer(a)
      const ownOk = !!a.imageUrl && !isGenericImage(a.imageUrl) && !failedImages.value.has(a.id)
      const playerOk = !!player?.photoUrl && !failedPlayerPhotos.value.has(player.id)
      const image = ownOk ? a.imageUrl : playerOk ? player.photoUrl : null
      return { ...a, player, tags: tagsFor(a, player), image, usesPlayerPhoto: !ownOk && playerOk }
    })
    .filter((a) => a.image),
)
function onImgError(item) {
  if (item.usesPlayerPhoto) {
    failedPlayerPhotos.value = new Set(failedPlayerPhotos.value).add(item.player.id)
  } else {
    failedImages.value = new Set(failedImages.value).add(item.id)
  }
}

/* ---------- Filtres ---------- */
const CATEGORIES = [
  { key: 'all', label: 'Tout' },
  { key: 'atp', label: 'ATP' },
  { key: 'wta', label: 'WTA' },
  { key: 'gc', label: 'Grands Chelems' },
]
const activeCat = ref('all')
const activeSource = ref(null)
const sources = computed(() => [...new Set(items.value.map((a) => a.sourceName).filter(Boolean))])
function pickCat(key) {
  activeCat.value = key
}
function pickSource(name) {
  activeSource.value = activeSource.value === name ? null : name
}
const isDefaultView = computed(() => activeCat.value === 'all' && !activeSource.value)
const filtered = computed(() =>
  items.value.filter(
    (a) =>
      (activeCat.value === 'all' || a.tags.includes(activeCat.value)) &&
      (!activeSource.value || a.sourceName === activeSource.value),
  ),
)

/* ---------- "À la une", carrousel, grille ---------- */
const hero = computed(() => {
  if (!isDefaultView.value || !items.value.length) return null
  const firstSix = items.value.slice(0, 6)
  return firstSix.find((a) => (imgWidths.value[a.image] ?? 0) >= 700) ?? items.value[0]
})
const rest = computed(() => items.value.filter((a) => a !== hero.value))
const rail = computed(() => (isDefaultView.value ? rest.value.slice(0, 6) : []))
const grid = computed(() => (isDefaultView.value ? rest.value.slice(6) : filtered.value))

// Mesure la taille réelle des premières images (max 2,5 s) avant d'afficher
// l'"À la une", pour choisir une image nette sans que la une "saute".
function measure(url) {
  return new Promise((resolve) => {
    const img = new Image()
    img.onload = () => {
      imgWidths.value = { ...imgWidths.value, [url]: img.naturalWidth }
      resolve()
    }
    img.onerror = () => resolve()
    img.src = url
  })
}
async function measureFirst() {
  const urls = items.value.slice(0, 6).map((a) => a.image)
  await Promise.race([Promise.all(urls.map(measure)), new Promise((r) => setTimeout(r, 2500))])
}

/* ---------- Chargement ---------- */
function membersOf(data) {
  return data['hydra:member'] ?? data['member'] ?? data
}
function nextOf(data) {
  return data['hydra:view']?.['hydra:next'] ?? data['view']?.['next'] ?? null
}
async function loadPlayers() {
  // Les ~120 joueurs les mieux classés suffisent pour reconnaître les noms
  // qui font l'actualité. Silencieux en cas d'échec : seules les photos de
  // repli et les liens "Profil de…" disparaissent.
  try {
    let path = '/api/players'
    const all = []
    for (let page = 0; page < 4 && path; page++) {
      const data = await api.get(path)
      all.push(...membersOf(data))
      path = nextOf(data)
    }
    players.value = all
  } catch {
    players.value = []
  }
}
async function loadInitial() {
  loading.value = true
  error.value = null
  try {
    const [data] = await Promise.all([api.get('/api/news_articles?itemsPerPage=36'), loadPlayers()])
    articles.value = membersOf(data)
    nextPagePath.value = nextOf(data)
    await measureFirst()
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}
async function loadMore() {
  if (!nextPagePath.value || loadingMore.value) return
  loadingMore.value = true
  try {
    const data = await api.get(nextPagePath.value)
    articles.value = [...articles.value, ...membersOf(data)]
    nextPagePath.value = nextOf(data)
  } catch {
    // On laisse le bouton en place pour réessayer.
  } finally {
    loadingMore.value = false
  }
}

// Date relative courte (fr).
function formatDate(iso) {
  const date = new Date(iso)
  const diffHours = (Date.now() - date.getTime()) / 3_600_000
  if (diffHours < 1) return 'À l’instant'
  if (diffHours < 24) return `Il y a ${Math.floor(diffHours)} h`
  const diffDays = Math.floor(diffHours / 24)
  if (diffDays < 7) return `Il y a ${diffDays} j`
  return date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
}

/* ---------- Parallaxe discrète de l'"À la une" ---------- */
const heroEl = ref(null)
const heroImg = ref(null)
let raf = 0
const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
function parallax() {
  raf = 0
  if (!heroEl.value || !heroImg.value) return
  const top = heroEl.value.getBoundingClientRect().top
  const y = Math.max(-60, Math.min(60, top * -0.12))
  heroImg.value.style.transform = `translate3d(0, ${y}px, 0) scale(1.1)`
}
function onScroll() {
  if (!raf) raf = requestAnimationFrame(parallax)
}

onMounted(() => {
  // Fond en dégradé propre à cette page (voir le bloc <style> non scopé en bas).
  document.documentElement.classList.add('is-news')
  loadInitial()
  if (!reducedMotion) window.addEventListener('scroll', onScroll, { passive: true })
})
onBeforeUnmount(() => {
  document.documentElement.classList.remove('is-news')
  window.removeEventListener('scroll', onScroll)
  cancelAnimationFrame(raf)
})

// Apparition au défilement (fondu + légère montée), décalée par carte.
const vReveal = {
  mounted(el, binding) {
    el.classList.add('reveal')
    if (typeof binding.value === 'number' && binding.value > 0) el.style.transitionDelay = binding.value + 'ms'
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
      { threshold: 0.12, rootMargin: '0px 0px -30px 0px' },
    )
    io.observe(el)
  },
}
</script>

<template>
  <section class="nw">
    <div class="nw-eyebrow" v-reveal><i></i>TENNIS · REVUE DE PRESSE</div>
    <h1 class="nw-title" v-reveal="60">Toute l’<b>actualité</b> du <b>tennis</b>, en <b>temps réel</b></h1>

    <!-- Chargement -->
    <template v-if="loading">
      <div class="nw-sk nw-sk-hero" aria-hidden="true"></div>
      <div class="nw-sk-row" aria-hidden="true">
        <div v-for="n in 4" :key="n" class="nw-sk nw-sk-chip"></div>
      </div>
      <div class="nw-sk-row" aria-hidden="true">
        <div v-for="n in 2" :key="n" class="nw-sk nw-sk-mini"></div>
      </div>
    </template>

    <div v-else-if="error" class="nw-state">
      <p>Impossible de charger l’actualité pour le moment.</p>
      <button type="button" class="nw-more" @click="loadInitial">Réessayer</button>
    </div>

    <div v-else-if="!items.length" class="nw-state">
      <p>Les premières actualités arrivent très bientôt — reviens un peu plus tard.</p>
    </div>

    <template v-else>
      <!-- ===== À la une ===== -->
      <a
        v-if="hero"
        ref="heroEl"
        class="nw-hero"
        :href="hero.sourceUrl"
        target="_blank"
        rel="noopener noreferrer"
        v-reveal="100"
      >
        <img
          ref="heroImg"
          class="nw-hero-img"
          :class="{ 'is-player': hero.usesPlayerPhoto }"
          :src="hero.image"
          :alt="hero.usesPlayerPhoto ? hero.player.fullName : ''"
          fetchpriority="high"
          @load="($event.target).classList.add('is-loaded')"
          @error="onImgError(hero)"
        />
        <span class="nw-hero-shade" aria-hidden="true"></span>
        <span class="nw-hero-top">
          <span class="nw-tag nw-tag--lime">À LA UNE</span>
          <span class="nw-tag"><i></i>{{ hero.sourceName }}</span>
        </span>
        <span class="nw-hero-body">
          <span class="nw-meta"><b>● {{ formatDate(hero.publishedAt) }}</b> · {{ tagLabel(hero.tags) }}</span>
          <span class="nw-hero-title">{{ hero.title }}</span>
          <span v-if="hero.excerpt" class="nw-hero-excerpt">{{ hero.excerpt }}</span>
          <span class="nw-pill"><span class="nw-ball" aria-hidden="true"></span>LIRE L’ARTICLE<span class="nw-pill-arrow" aria-hidden="true">↗</span></span>
        </span>
      </a>

      <!-- ===== Filtres ===== -->
      <div class="nw-chips" role="tablist" aria-label="Filtrer l’actualité" v-reveal="140">
        <button
          v-for="c in CATEGORIES"
          :key="c.key"
          type="button"
          class="nw-chip"
          :class="{ on: activeCat === c.key }"
          role="tab"
          :aria-selected="activeCat === c.key"
          @click="pickCat(c.key)"
        >
          {{ c.label }}
        </button>
        <span class="nw-chip-sep" aria-hidden="true"></span>
        <button
          v-for="s in sources"
          :key="s"
          type="button"
          class="nw-chip"
          :class="{ on: activeSource === s }"
          @click="pickSource(s)"
        >
          {{ s }}
        </button>
      </div>

      <!-- ===== Dernières actus (carrousel) ===== -->
      <template v-if="rail.length">
        <div class="nw-sec" v-reveal>
          <h2>Dernières <b>actus</b></h2>
        </div>
        <div class="nw-rail">
          <a
            v-for="(a, i) in rail"
            :key="a.id"
            class="nw-mini"
            :href="a.sourceUrl"
            target="_blank"
            rel="noopener noreferrer"
            v-reveal="i * 70"
          >
            <img
              class="nw-img"
              :class="{ 'is-player': a.usesPlayerPhoto }"
              :src="a.image"
              alt=""
              loading="lazy"
              @load="($event.target).classList.add('is-loaded')"
              @error="onImgError(a)"
            />
            <span class="nw-mini-shade" aria-hidden="true"></span>
            <span class="nw-tag nw-mini-tag"><i></i>{{ a.sourceName }}</span>
            <span class="nw-mini-body">
              <span class="nw-meta"><b>{{ formatDate(a.publishedAt) }}</b></span>
              <span class="nw-mini-title">{{ a.title }}</span>
            </span>
          </a>
        </div>
      </template>

      <!-- ===== Toutes les actus (grille) ===== -->
      <div class="nw-sec" v-reveal>
        <h2 v-if="isDefaultView">Toutes les <b>actus</b></h2>
        <h2 v-else><b>{{ filtered.length }}</b> actu{{ filtered.length > 1 ? 's' : '' }}</h2>
      </div>

      <p v-if="!grid.length" class="nw-state nw-state--small">
        Aucune actu pour ce filtre pour l’instant.
        <button type="button" class="nw-link-btn" @click="pickCat('all'); activeSource = null">Tout afficher</button>
      </p>

      <div class="nw-grid">
        <article v-for="(a, i) in grid" :key="a.id" class="nw-card" v-reveal="(i % 3) * 70">
          <a class="nw-card-main" :href="a.sourceUrl" target="_blank" rel="noopener noreferrer">
            <span class="nw-card-media">
              <img
                class="nw-img"
                :class="{ 'is-player': a.usesPlayerPhoto }"
                :src="a.image"
                alt=""
                loading="lazy"
                @load="($event.target).classList.add('is-loaded')"
                @error="onImgError(a)"
              />
              <span class="nw-tag nw-card-src"><i></i>{{ a.sourceName }}</span>
              <span class="nw-tag nw-card-time">{{ formatDate(a.publishedAt) }}</span>
            </span>
            <span class="nw-card-body">
              <span class="nw-card-cat">{{ tagLabel(a.tags) }}</span>
              <span class="nw-card-title">{{ a.title }}</span>
              <span v-if="a.excerpt" class="nw-card-excerpt">{{ a.excerpt }}</span>
            </span>
          </a>
          <div class="nw-card-foot">
            <a class="nw-read" :href="a.sourceUrl" target="_blank" rel="noopener noreferrer">Lire l’article <span aria-hidden="true">↗</span></a>
            <RouterLink v-if="a.player" class="nw-related" :to="{ name: 'player-profile', params: { id: a.player.id } }">
              Profil de {{ lastName(a.player.fullName) }} →
            </RouterLink>
            <RouterLink v-else-if="a.tags.includes('gc')" class="nw-related" to="/matchs">Voir les matchs →</RouterLink>
          </div>
        </article>
      </div>

      <button v-if="nextPagePath" type="button" class="nw-more" :disabled="loadingMore" @click="loadMore">
        {{ loadingMore ? 'Chargement…' : 'Charger plus' }}
      </button>

      <!-- ===== Bloc final : vers le tableau des matchs ===== -->
      <RouterLink to="/matchs" class="nw-cta" v-reveal>
        <img class="nw-cta-img" src="/images/courts-aerial.jpg" alt="" loading="lazy" />
        <span class="nw-cta-shade" aria-hidden="true"></span>
        <span class="nw-cta-body">
          <span class="nw-cta-title">Les <b>pronostics</b> de chaque <b>match</b>, au même endroit</span>
          <span class="nw-pill"><span class="nw-ball" aria-hidden="true"></span>TABLEAU DES MATCHS<span class="nw-pill-arrow" aria-hidden="true">↗</span></span>
        </span>
      </RouterLink>
    </template>
  </section>
</template>

<style scoped>
/* Palette Tennly : bleu nuit #07152D, blanc #FFFFFF, vert fluo #B6FF27,
   gris acier #8290A8. Thème clair ici ; thème bleu nuit (téléphone en mode
   sombre, html.theme-night) en fin de fichier. */
.nw {
  --lime: #b6ff27;
  --navy: #07152d;
  --steel: #8290a8;
  padding: 18px 0 40px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  color: var(--ink);
}

/* ---- Titre ---- */
.nw-eyebrow {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 4px 12px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.14em;
  color: var(--steel);
}
.nw-eyebrow i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--lime);
  box-shadow: 0 0 0 3px rgba(182, 255, 39, 0.25);
}
.nw-title {
  max-width: 13em;
  margin: 0 4px 22px;
  font-size: clamp(29px, 8vw, 54px);
  font-weight: 400;
  line-height: 1.12;
  letter-spacing: -0.02em;
  color: var(--grey);
}
.nw-title b {
  font-weight: 800;
  color: var(--ink);
}

/* ---- Étiquettes ---- */
.nw-tag {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 7px 12px;
  border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, 0.14);
  background: rgba(7, 21, 45, 0.62);
  -webkit-backdrop-filter: blur(10px);
  backdrop-filter: blur(10px);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.06em;
  white-space: nowrap;
}
.nw-tag i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--lime);
}
.nw-tag--lime {
  border: 0;
  background: var(--lime);
  color: var(--navy);
  letter-spacing: 0.1em;
}
.nw-meta {
  display: block;
  margin-bottom: 8px;
  font-size: 12px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.72);
}
.nw-meta b {
  font-weight: 700;
  color: var(--lime);
}

/* ---- Images : cadrage + apparition en fondu ---- */
.nw-img,
.nw-hero-img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 30%;
  opacity: 0;
  transition: opacity 0.6s ease, transform 0.7s var(--ease-premium, ease);
}
.nw-img.is-loaded,
.nw-hero-img.is-loaded {
  opacity: 1;
}
/* Photo officielle du joueur (souvent un portrait) : cadrée sur le visage. */
.nw-img.is-player,
.nw-hero-img.is-player {
  object-position: 50% 18%;
}

/* ---- À la une ---- */
.nw-hero {
  position: relative;
  display: block;
  height: 520px;
  border-radius: 28px;
  overflow: hidden;
  isolation: isolate;
  background: var(--navy);
  color: #fff;
  box-shadow: 0 30px 60px -30px rgba(7, 21, 45, 0.6);
}
.nw-hero-img {
  position: absolute;
  inset: -40px 0;
  height: calc(100% + 80px);
  transform: scale(1.1);
  will-change: transform;
  /* La parallaxe pilote transform image par image : pas de transition dessus. */
  transition: opacity 0.6s ease;
}
.nw-hero-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.2) 0%, rgba(7, 21, 45, 0) 28%, rgba(7, 21, 45, 0.78) 62%, #07152d 100%);
}
.nw-hero-top {
  position: absolute;
  top: 16px;
  left: 16px;
  right: 16px;
  display: flex;
  justify-content: space-between;
  gap: 8px;
}
.nw-hero-body {
  position: absolute;
  left: 20px;
  right: 20px;
  bottom: 20px;
  display: block;
}
.nw-hero-title {
  display: -webkit-box;
  -webkit-line-clamp: 4;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 10px;
  font-size: clamp(24px, 6.6vw, 38px);
  font-weight: 800;
  line-height: 1.15;
  letter-spacing: -0.015em;
}
.nw-hero-excerpt {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 18px;
  font-size: 14px;
  line-height: 1.45;
  color: rgba(255, 255, 255, 0.74);
}

/* ---- Pilule blanche + balle (comme le START de l'accueil) ---- */
.nw-pill {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 54px;
  border-radius: 999px;
  background: #fff;
  color: var(--navy);
  font-size: 15px;
  font-weight: 700;
  letter-spacing: 0.06em;
  transition: transform 0.25s ease;
}
.nw-ball {
  position: absolute;
  left: 8px;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 30%, #e6ff9a, #b6ff27 55%, #8fcf12);
  box-shadow: inset -3px -4px 8px rgba(0, 0, 0, 0.12);
  transition: transform 0.6s var(--ease-premium, ease);
}
.nw-pill-arrow {
  position: absolute;
  right: 22px;
  font-size: 18px;
  transition: transform 0.25s ease;
}
.nw-hero:hover .nw-ball,
.nw-cta:hover .nw-ball {
  transform: rotate(200deg);
}
.nw-hero:hover .nw-pill-arrow,
.nw-cta:hover .nw-pill-arrow {
  transform: translate(2px, -2px);
}
.nw-hero:active .nw-pill,
.nw-cta:active .nw-pill {
  transform: scale(0.98);
}

/* ---- Filtres ---- */
.nw-chips {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 24px calc(-1 * var(--page-gutter)) 0;
  padding: 2px var(--page-gutter);
  overflow-x: auto;
  scrollbar-width: none;
}
.nw-chips::-webkit-scrollbar {
  display: none;
}
.nw-chip {
  flex: none;
  padding: 10px 16px;
  border-radius: 999px;
  border: 1px solid var(--line);
  background: var(--card);
  color: var(--ink);
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
}
.nw-chip:active {
  transform: scale(0.96);
}
.nw-chip.on {
  border-color: var(--navy);
  background: var(--navy);
  color: #fff;
}
.nw-chip-sep {
  flex: none;
  width: 1px;
  height: 22px;
  margin: 0 4px;
  background: var(--line);
}

/* ---- Titres de section ---- */
.nw-sec {
  margin: 34px 4px 14px;
}
.nw-sec h2 {
  margin: 0;
  font-size: 22px;
  font-weight: 400;
  letter-spacing: -0.01em;
  color: var(--grey);
}
.nw-sec h2 b {
  font-weight: 800;
  color: var(--ink);
}

/* ---- Carrousel ---- */
.nw-rail {
  display: flex;
  gap: 12px;
  margin: 0 calc(-1 * var(--page-gutter));
  padding: 4px var(--page-gutter) 10px;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  scroll-padding: 0 var(--page-gutter);
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}
.nw-rail::-webkit-scrollbar {
  display: none;
}
.nw-mini {
  position: relative;
  flex: none;
  width: 250px;
  height: 310px;
  border-radius: 22px;
  overflow: hidden;
  isolation: isolate;
  background: var(--navy);
  color: #fff;
  scroll-snap-align: start;
}
.nw-mini-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0) 35%, rgba(7, 21, 45, 0.94) 100%);
}
.nw-mini-tag {
  position: absolute;
  top: 14px;
  left: 14px;
}
.nw-mini-body {
  position: absolute;
  left: 16px;
  right: 16px;
  bottom: 16px;
}
.nw-mini-title {
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 16px;
  font-weight: 700;
  line-height: 1.25;
}
.nw-mini:hover .nw-img.is-loaded,
.nw-mini:active .nw-img.is-loaded,
.nw-card:hover .nw-img.is-loaded,
.nw-card:active .nw-img.is-loaded {
  transform: scale(1.06);
}

/* ---- Grille ---- */
.nw-grid {
  display: grid;
  gap: 16px;
}
.nw-card {
  overflow: hidden;
  border-radius: 22px;
  background: var(--card);
  box-shadow: 0 2px 20px rgba(7, 21, 45, 0.06);
  transition: transform 0.35s var(--ease-premium, ease), box-shadow 0.35s ease;
}
.nw-card:hover {
  transform: translateY(-4px);
  box-shadow: 0 22px 44px -20px rgba(7, 21, 45, 0.28);
}
.nw-card-main {
  display: block;
  color: inherit;
}
.nw-card-media {
  position: relative;
  display: block;
  height: 210px;
  overflow: hidden;
  background: var(--navy);
}
.nw-card-src {
  position: absolute;
  top: 12px;
  left: 12px;
}
.nw-card-time {
  position: absolute;
  right: 12px;
  bottom: 12px;
}
.nw-card-body {
  display: block;
  padding: 16px 18px 0;
}
.nw-card-cat {
  display: block;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--steel);
}
.nw-card-title {
  display: block;
  margin: 8px 0;
  font-size: 18px;
  font-weight: 700;
  line-height: 1.25;
  color: var(--ink);
}
.nw-card-excerpt {
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
  font-size: 14px;
  line-height: 1.45;
  color: var(--grey);
}
.nw-card-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin: 14px 18px 0;
  padding: 12px 0 16px;
  border-top: 1px solid var(--line);
}
.nw-read {
  font-size: 13px;
  font-weight: 700;
  color: var(--navy);
}
.nw-related {
  padding: 6px 11px;
  border-radius: 999px;
  background: rgba(182, 255, 39, 0.22);
  color: var(--navy);
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

/* ---- Charger plus / états ---- */
.nw-more {
  display: block;
  margin: 24px auto 0;
  padding: 14px 30px;
  border-radius: 999px;
  border: 1.5px solid var(--line);
  background: none;
  color: var(--ink);
  font: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.25s ease, color 0.25s ease, border-color 0.25s ease;
}
.nw-more:hover:not(:disabled) {
  border-color: var(--navy);
  background: var(--navy);
  color: #fff;
}
.nw-more:disabled {
  opacity: 0.6;
  cursor: wait;
}
.nw-state {
  margin: 30px 4px;
  padding: 36px 20px;
  border: 1.5px dashed var(--line);
  border-radius: 22px;
  text-align: center;
  color: var(--grey);
}
.nw-state--small {
  margin-top: 0;
  padding: 24px 16px;
}
.nw-link-btn {
  display: block;
  margin: 10px auto 0;
  border: 0;
  background: none;
  color: var(--ink);
  font: inherit;
  font-weight: 700;
  text-decoration: underline;
  text-decoration-color: var(--lime);
  text-decoration-thickness: 3px;
  text-underline-offset: 4px;
  cursor: pointer;
}

/* ---- Bloc final ---- */
.nw-cta {
  position: relative;
  display: block;
  height: 270px;
  margin-top: 36px;
  border-radius: 28px;
  overflow: hidden;
  isolation: isolate;
  background: var(--navy);
  color: #fff;
}
.nw-cta-img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.nw-cta-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.2), rgba(7, 21, 45, 0.94));
}
.nw-cta-body {
  position: absolute;
  left: 18px;
  right: 18px;
  bottom: 18px;
}
.nw-cta-title {
  display: block;
  margin-bottom: 14px;
  font-size: 24px;
  font-weight: 300;
  line-height: 1.15;
  color: rgba(255, 255, 255, 0.75);
}
.nw-cta-title b {
  font-weight: 800;
  color: #fff;
}

/* ---- Squelettes ---- */
.nw-sk {
  border-radius: 22px;
  background: linear-gradient(90deg, rgba(7, 21, 45, 0.06), rgba(7, 21, 45, 0.12), rgba(7, 21, 45, 0.06)) 0 0 / 200% 100%;
  animation: nwShimmer 1.4s linear infinite;
}
.nw-sk-hero {
  height: 520px;
  border-radius: 28px;
}
.nw-sk-row {
  display: flex;
  gap: 10px;
  margin-top: 20px;
  overflow: hidden;
}
.nw-sk-chip {
  flex: none;
  width: 80px;
  height: 40px;
  border-radius: 999px;
}
.nw-sk-mini {
  flex: none;
  width: 250px;
  height: 310px;
}
@keyframes nwShimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Apparition au défilement ---- */
.reveal {
  opacity: 0;
  transform: translateY(18px);
  transition: opacity 0.7s var(--ease-premium, ease), transform 0.7s var(--ease-premium, ease);
}
.reveal.is-visible {
  opacity: 1;
  transform: none;
}

@media (prefers-reduced-motion: reduce) {
  .reveal,
  .nw-img,
  .nw-hero-img,
  .nw-card,
  .nw-ball {
    transition: none;
  }
  .reveal {
    opacity: 1;
    transform: none;
  }
  .nw-sk {
    animation: none;
  }
  .nw-mini:hover .nw-img.is-loaded,
  .nw-card:hover .nw-img.is-loaded,
  .nw-card:hover {
    transform: none;
  }
}

/* ---- Bureau ---- */
@media (min-width: 900px) {
  .nw {
    padding-top: 34px;
  }
  .nw-hero,
  .nw-sk-hero {
    height: 560px;
  }
  .nw-hero-body {
    left: 40px;
    bottom: 36px;
    max-width: 640px;
  }
  .nw-pill {
    max-width: 340px;
  }
  .nw-mini {
    width: 300px;
    height: 340px;
  }
  .nw-grid {
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
  }
  .nw-cta-body {
    left: 40px;
    bottom: 34px;
    max-width: 520px;
  }
  .nw-cta-title {
    font-size: 30px;
  }
}
@media (min-width: 600px) and (max-width: 899px) {
  .nw-grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

/* ===== Thème bleu nuit (téléphone en mode sombre) ===== */
html.theme-night .nw-chip {
  border-color: transparent;
  background: rgba(130, 144, 168, 0.16);
  color: #fff;
}
html.theme-night .nw-chip.on {
  background: #b6ff27;
  color: #07152d;
}
html.theme-night .nw-chip-sep {
  background: rgba(255, 255, 255, 0.14);
}
html.theme-night .nw-card {
  border: 1px solid rgba(255, 255, 255, 0.08);
  box-shadow: none;
}
html.theme-night .nw-card:hover {
  border-color: rgba(182, 255, 39, 0.3);
  box-shadow: 0 22px 44px -20px rgba(0, 0, 0, 0.7);
}
html.theme-night .nw-read {
  color: #b6ff27;
}
html.theme-night .nw-related {
  background: rgba(182, 255, 39, 0.12);
  color: #b6ff27;
}
html.theme-night .nw-more {
  border-color: rgba(255, 255, 255, 0.16);
  color: #fff;
}
html.theme-night .nw-more:hover:not(:disabled) {
  border-color: #b6ff27;
  background: #b6ff27;
  color: #07152d;
}
html.theme-night .nw-sk {
  background: linear-gradient(90deg, #0e2247, #163060, #0e2247) 0 0 / 200% 100%;
}
html.theme-night .nw-hero {
  box-shadow: 0 30px 60px -30px rgba(0, 0, 0, 0.8);
}
</style>

<style>
/* Fond en dégradé de la page Actualités (19/11/2026), palette Tennly.
   Non scopé car il s'applique à <body> (classe html.is-news posée par la
   page). Les ~220 premiers pixels restent de la couleur exacte du header
   (#F5F5F7 en clair, #07152D en sombre) : aucune démarcation en haut. */
html.is-news body {
  /* Accentué (19/11/2026) : halos plus forts et plus larges. */
  background:
    radial-gradient(95% 38% at 100% 30%, rgba(130, 144, 168, 0.5) 0%, rgba(130, 144, 168, 0) 70%),
    radial-gradient(90% 34% at 0% 55%, rgba(182, 255, 39, 0.32) 0%, rgba(182, 255, 39, 0) 70%),
    radial-gradient(100% 36% at 90% 85%, rgba(29, 52, 102, 0.3) 0%, rgba(29, 52, 102, 0) 70%),
    linear-gradient(180deg, #f5f5f7 0, #f5f5f7 220px, #e6edf8 45%, #d9e3f3 calc(100% - 280px), #d9e3f3 100%) #f5f5f7;
}
html.is-news.theme-night body {
  background:
    radial-gradient(95% 38% at 100% 30%, rgba(130, 144, 168, 0.4) 0%, rgba(130, 144, 168, 0) 70%),
    radial-gradient(90% 34% at 0% 55%, rgba(182, 255, 39, 0.2) 0%, rgba(182, 255, 39, 0) 70%),
    radial-gradient(100% 30% at 90% 72%, rgba(79, 124, 204, 0.55) 0%, rgba(79, 124, 204, 0) 70%),
    linear-gradient(180deg, #07152d 0, #07152d 220px, #12306a 48%, #0d2550 72%, #07152d calc(100% - 280px), #07152d 100%) #07152d;
}
</style>
