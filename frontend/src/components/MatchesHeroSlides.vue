<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'
import { competitionImage } from '@/utils/competitionImages'

/**
 * Diaporama en fond du bloc "Tableau des matchs" (19/11/2026, sur demande).
 * Diapositives : 1) le terrain (toujours là) ; 2) 2-3 actus avec photo ;
 * 3) 2-3 compétitions en cours / à venir. Uniquement des données réelles :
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
const comps = ref([])

const slides = computed(() => {
  // Ordre : terrain, puis on alterne actus et compétitions.
  const out = [COURT]
  const n = Math.max(news.value.length, comps.value.length)
  for (let i = 0; i < n; i++) {
    if (news.value[i]) out.push(news.value[i])
    if (comps.value[i]) out.push(comps.value[i])
  }
  return out
})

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
defineExpose({ next, prev, hold, release })

/* ---- Données ---- */
const LOGO_RE = /medias\.lequipe\.fr\/img-photo-png\//i
const GENERIC_RE = /logo|default|placeholder|fallback|partage|share|og[-_]?image|no[-_]?image/i
async function loadNews() {
  try {
    const data = await api.get('/api/news_articles?itemsPerPage=12')
    const rows = (data['hydra:member'] ?? data['member'] ?? data) || []
    const list = rows.filter((a) => a.imageUrl && a.title && a.sourceUrl && !LOGO_RE.test(a.imageUrl))
    const counts = {}
    list.forEach((a) => {
      const k = a.imageUrl.split('?')[0]
      counts[k] = (counts[k] ?? 0) + 1
    })
    news.value = list
      .filter((a) => counts[a.imageUrl.split('?')[0]] === 1 && !GENERIC_RE.test(a.imageUrl.split('?')[0].split('/').pop()))
      .slice(0, 3)
      .map((a) => ({ key: `n${a.id}`, type: 'news', img: a.imageUrl, title: a.title, source: a.sourceName, url: a.sourceUrl }))
  } catch {
    news.value = []
  }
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
    comps.value = rows
      .filter((r) => r.name && r.startDate && r.endDate && r.endDate.slice(0, 10) >= today)
      .sort((a, b) => a.startDate.localeCompare(b.startDate))
      .slice(0, 3)
      .map((r) => ({
        key: `c${r.id ?? r.name}`,
        type: 'comp',
        img: competitionImage(r.name, r.surface, r.slug),
        title: r.name,
        place: r.place,
        dates: range(r.startDate.slice(0, 10), r.endDate.slice(0, 10)),
        ongoing: r.startDate.slice(0, 10) <= today,
      }))
  } catch {
    comps.value = []
  }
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
  await Promise.all([loadNews(), loadComps()])
  restart()
})
onBeforeUnmount(() => {
  clearTimeout(timer)
  clearTimeout(resumeTimer)
  io?.disconnect()
  document.removeEventListener('visibilitychange', onVisibility)
})

const active = computed(() => slides.value[current.value] ?? COURT)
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
        :class="{ 'is-court': s.type === 'court' }"
        :src="s.img"
        alt=""
        :fetchpriority="i === 0 ? 'high' : 'low'"
        @error="$event.target.style.visibility = 'hidden'"
      />
    </div>
    <div class="hs-shade" aria-hidden="true"></div>

    <!-- Légende cliquable de la diapositive (actu / compétition) -->
    <Transition name="hs-cap" mode="out-in">
      <a
        v-if="active.type === 'news'"
        :key="active.key"
        class="hs-cap"
        :href="active.url"
        target="_blank"
        rel="noopener noreferrer"
      >
        <span class="hs-tag">Actu<template v-if="active.source"> · {{ active.source }}</template></span>
        <span class="hs-title">{{ active.title }}</span>
      </a>
      <RouterLink
        v-else-if="active.type === 'comp'"
        :key="active.key"
        class="hs-cap"
        :to="{ name: 'tournament-detail', params: { name: active.title } }"
      >
        <span class="hs-tag" :class="{ 'hs-tag--lime': active.ongoing }">
          <i v-if="active.ongoing"></i>{{ active.ongoing ? 'En cours' : active.dates }}
        </span>
        <span class="hs-title">{{ active.title }}<small v-if="active.place"> · {{ active.place }}</small></span>
      </RouterLink>
    </Transition>

    <div v-if="slides.length > 1" class="hs-dots" role="tablist" aria-label="Diapositives">
      <button
        v-for="(s, i) in slides"
        :key="s.key"
        type="button"
        role="tab"
        class="hs-dot"
        :class="{ on: i === current }"
        :aria-selected="i === current"
        :aria-label="`Diapositive ${i + 1}`"
        @click.stop="go(i)"
      ></button>
    </div>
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
  background: #b6ff27;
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

/* Indicateurs, tout en bas du bloc. */
.hs-dots {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 4px;
  z-index: 1;
  display: flex;
  justify-content: center;
  gap: 5px;
}
.hs-dot {
  width: 6px;
  height: 4px;
  padding: 0;
  border: 0;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.4);
  cursor: pointer;
  transition: width 0.3s ease, background 0.3s ease;
}
.hs-dot.on {
  width: 18px;
  background: #b6ff27;
}

@media (prefers-reduced-motion: reduce) {
  .hs-slide {
    transition: none;
  }
  .hs-slide.on .hs-img {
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
