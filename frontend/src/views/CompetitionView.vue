<script setup>
// Page d'une compétition (17/11/2026) : ouverte depuis le bandeau de logos du
// tableau des matchs. Même design que le tableau (carte en tête, cartes de
// match bleu nuit). Données réelles : matchs de cette compétition en base
// (GET /api/tennis_matches), rien d'inventé ; si aucun match n'est en base,
// la page le dit et affiche la date de la prochaine édition.
import { ref, computed, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { api } from '@/api/client'
import MatchCard from '@/components/MatchCard.vue'

const route = useRoute()
const router = useRouter()

// search : texte cherché dans le nom du tournoi (filtre "partial" côté API).
// tour : pour les circuits ATP / WTA, on filtre sur le circuit du joueur.
const COMPETITIONS = {
  atp: {
    image: '/images/courts-aerial.jpg',
    name: 'Circuit ATP',
    kicker: 'Circuit masculin',
    logo: '/logos/mono/atp.png',
    tour: 'atp',
    place: 'Le monde entier · toutes surfaces',
    text: 'Tous les tournois du circuit masculin suivis par Tennly : Masters 1000, ATP 500, ATP 250 et ATP Finals.',
    bg: 'linear-gradient(140deg, #07152d 0%, #1d3466 60%, #2e4ea0 100%)',
  },
  wta: {
    image: '/images/hero-motion-navy.jpg',
    name: 'Circuit WTA',
    kicker: 'Circuit féminin',
    logo: '/logos/mono/wta.png',
    tour: 'wta',
    place: 'Le monde entier · toutes surfaces',
    text: 'Tous les tournois du circuit féminin suivis par Tennly : WTA 1000, WTA 500, WTA 250 et WTA Finals.',
    bg: 'linear-gradient(140deg, #1a0f3d 0%, #3d2a7a 60%, #6b3fa0 100%)',
  },
  ao: {
    image: '/images/hero-trophee.jpg',
    name: 'Australian Open',
    kicker: 'Grand Chelem',
    logo: '/logos/mono/ao.png',
    search: 'Australian',
    place: 'Melbourne · Dur',
    next: 'Prochaine édition dès le 17 janvier 2027',
    text: "Le premier Grand Chelem de l'année, en plein été austral.",
    bg: 'linear-gradient(140deg, #04213f 0%, #0b4f9c 60%, #2a8de0 100%)',
  },
  rg: {
    image: 'https://images.pexels.com/photos/5739115/pexels-photo-5739115.jpeg?auto=compress&cs=tinysrgb&w=1920',
    imagePos: 'center 45%',
    name: 'Roland-Garros',
    kicker: 'Grand Chelem',
    logo: '/logos/mono/rg.png',
    search: 'Roland',
    place: 'Paris · Terre battue',
    next: 'Prochaine édition dès le 23 mai 2027',
    text: 'Le temple de la terre battue, le Grand Chelem le plus physique.',
    bg: 'linear-gradient(140deg, #3d1d0c 0%, #8a431d 60%, #c1652e 100%)',
  },
  wm: {
    image: null, // pas de photo libre : court en gazon dessiné et animé
    name: 'Wimbledon',
    kicker: 'Grand Chelem',
    logo: '/logos/mono/wm.png',
    search: 'Wimbledon',
    place: 'Londres · Gazon',
    next: 'Prochaine édition dès le 28 juin 2027',
    text: 'Le plus ancien tournoi du monde, seul Grand Chelem sur gazon.',
    bg: 'linear-gradient(140deg, #1f0f38 0%, #3b2466 50%, #0c2148 100%)',
  },
  us: {
    image: 'https://images.pexels.com/photos/171568/pexels-photo-171568.jpeg?auto=compress&cs=tinysrgb&w=1920',
    imagePos: 'center 60%',
    name: 'US Open',
    kicker: 'Grand Chelem',
    logo: '/logos/mono/us.png',
    search: 'US Open',
    place: 'New York · Dur',
    next: 'Prochaine édition dès le 29 août 2027',
    text: 'Le dernier Grand Chelem de la saison, sous les lumières de New York.',
    bg: 'linear-gradient(140deg, #050f2e 0%, #13306e 60%, #1d4fa8 100%)',
  },
}

const comp = computed(() => COMPETITIONS[route.params.slug] ?? null)
const matches = ref([])
const loading = ref(true)
const error = ref(false)

const members = (d) => d?.['hydra:member'] ?? d?.member ?? d ?? []

async function load() {
  const c = comp.value
  matches.value = []
  error.value = false
  if (!c) {
    loading.value = false
    return
  }
  loading.value = true
  try {
    if (c.search) {
      const q = encodeURIComponent(c.search)
      const data = await api.get(`/api/tennis_matches?tournamentName=${q}&order[scheduledAt]=desc&order[id]=desc&itemsPerPage=80`)
      matches.value = members(data)
    } else {
      const since = new Date()
      since.setHours(0, 0, 0, 0)
      since.setDate(since.getDate() - 3)
      const [live, upcoming, finished] = await Promise.all([
        api.get('/api/tennis_matches?status=live&order[scheduledAt]=asc&itemsPerPage=50'),
        api.get(`/api/tennis_matches?status=scheduled&scheduledAt[strictly_after]=${encodeURIComponent(since.toISOString())}&order[scheduledAt]=asc&itemsPerPage=80`),
        api.get('/api/tennis_matches?status[]=finished&status[]=walkover&order[scheduledAt]=desc&order[id]=desc&itemsPerPage=80'),
      ])
      matches.value = [...members(live), ...members(upcoming), ...members(finished)].filter(
        (m) => (m.playerA?.tour ?? '').toLowerCase() === c.tour,
      )
    }
  } catch {
    error.value = true
  } finally {
    loading.value = false
  }
}
watch(() => route.params.slug, load, { immediate: true })

const isDone = (m) => m.status === 'finished' || m.status === 'walkover'
const current = computed(() =>
  matches.value.filter((m) => !isDone(m)).sort((a, b) => new Date(a.scheduledAt) - new Date(b.scheduledAt)),
)
const results = computed(() =>
  matches.value
    .filter(isDone)
    .sort((a, b) => new Date(b.scheduledAt) - new Date(a.scheduledAt))
    .slice(0, 20),
)
const liveCount = computed(() => matches.value.filter((m) => m.status === 'live').length)
const tournamentNames = computed(() => [...new Set(matches.value.map((m) => m.tournamentName).filter(Boolean))].slice(0, 8))

function openMatch(m) {
  router.push({ name: 'match-detail', params: { id: m.id } })
}
</script>

<template>
  <section class="cp">
    <div class="cp-inner">
      <RouterLink to="/matchs" class="cp-back"><span aria-hidden="true">←</span> Tableau des matchs</RouterLink>

      <template v-if="comp">
        <!-- Carte d'en-tête : même forme que celle du tableau des matchs -->
        <!-- Carte d'en-tête (21/11/2026) : même style que la carte « à la une »
             du tableau des matchs — photo en haut (zoom lent), texte sur fond
             bleu nuit en dessous. Wimbledon : court en gazon dessiné et animé. -->
        <header class="cp-hero" :key="route.params.slug">
          <div class="cp-media">
            <img v-if="comp.image" :src="comp.image" alt="" class="cp-photo" :style="{ objectPosition: comp.imagePos || 'center' }" />
            <svg v-else class="cp-grass" viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
              <defs>
                <linearGradient id="cpGrass" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0" stop-color="#2f7a3a" />
                  <stop offset="1" stop-color="#1d5a2a" />
                </linearGradient>
                <pattern id="cpStripes" width="44" height="220" patternUnits="userSpaceOnUse">
                  <rect width="22" height="220" fill="rgba(255,255,255,0.06)" />
                </pattern>
              </defs>
              <rect width="400" height="220" fill="url(#cpGrass)" />
              <rect class="cp-stripes" x="-44" width="488" height="220" fill="url(#cpStripes)" />
              <g class="cp-lines" fill="none" stroke="rgba(255,255,255,0.9)" stroke-width="2.2">
                <rect x="70" y="40" width="260" height="140" />
                <line x1="70" y1="58" x2="330" y2="58" />
                <line x1="70" y1="162" x2="330" y2="162" />
                <line x1="125" y1="58" x2="125" y2="162" />
                <line x1="275" y1="58" x2="275" y2="162" />
                <line x1="125" y1="110" x2="275" y2="110" />
              </g>
              <line x1="200" y1="32" x2="200" y2="188" stroke="#fff" stroke-width="3" />
              <circle class="cp-ball" r="5" fill="#d7ff3a">
                <animateMotion dur="3.2s" repeatCount="indefinite" path="M95 150 Q200 20 305 70 Q200 150 95 150" />
              </circle>
            </svg>
            <div class="cp-media-fade"></div>
            <div class="cp-hero-logo">
              <img :src="comp.logo" :alt="comp.name" />
            </div>
          </div>
          <div class="cp-body">
            <p class="cp-kicker">{{ comp.kicker }}</p>
            <h1>{{ comp.name }}</h1>
            <p class="cp-place">{{ comp.place }}</p>
            <p class="cp-text">{{ comp.text }}</p>
            <div class="cp-pills">
              <span v-if="liveCount" class="cp-pill cp-pill--live"><i aria-hidden="true"></i>{{ liveCount }} en direct</span>
              <span v-if="current.length" class="cp-pill">{{ current.length }} match{{ current.length > 1 ? 's' : '' }} à venir</span>
              <span v-if="comp.next && !current.length" class="cp-pill">{{ comp.next }}</span>
            </div>
          </div>
        </header>

        <!-- Tournois de ce circuit présents dans la base (ATP / WTA) -->
        <div v-if="!comp.search && tournamentNames.length" class="cp-chips">
          <RouterLink
            v-for="t in tournamentNames"
            :key="t"
            :to="{ name: 'tournament-detail', params: { name: t } }"
            class="cp-chip"
          >
            {{ t }}
          </RouterLink>
        </div>

        <div v-if="loading" aria-hidden="true">
          <div v-for="n in 3" :key="n" class="cp-skeleton"></div>
        </div>
        <p v-else-if="error" class="cp-state">Impossible de charger les matchs pour le moment.</p>
        <template v-else>
          <h2 class="cp-h2">En cours et à venir</h2>
          <div v-if="current.length">
            <div v-for="(m, i) in current" :key="m.id" class="cp-item" :style="{ animationDelay: Math.min(i, 8) * 0.05 + 's' }">
              <MatchCard :match="m" @open="openMatch" />
            </div>
          </div>
          <p v-else class="cp-state">
            Aucun match de cette compétition en ce moment.<template v-if="comp.next"> {{ comp.next }}.</template>
          </p>

          <template v-if="results.length">
            <h2 class="cp-h2">Derniers résultats</h2>
            <div v-for="(m, i) in results" :key="m.id" class="cp-item" :style="{ animationDelay: Math.min(i, 8) * 0.05 + 's' }">
              <MatchCard :match="m" @open="openMatch" />
            </div>
          </template>
        </template>
      </template>

      <p v-else class="cp-state">Cette compétition n'existe pas.</p>
    </div>
  </section>
</template>

<style scoped>
.cp {
  --navy: #07152d;
  --lime: #8290a8;
  position: relative;
  width: 100vw;
  left: 50%;
  margin-left: -50vw;
  padding: 12px 0 56px;
  background: var(--bg);
  color: var(--ink);
  min-height: 100vh;
}
.cp-inner {
  max-width: 760px;
  margin: 0 auto;
  padding: 0 14px;
}
.cp-back {
  display: inline-flex;
  gap: 8px;
  margin: 4px 4px 14px;
  font-size: 14px;
  font-weight: 600;
  color: var(--grey);
}
.cp-back:hover {
  color: var(--ink);
}
.cp-hero {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  border-radius: 28px;
  background: #0e2247;
  color: #fff;
  box-shadow: 0 24px 50px -28px rgba(7, 21, 45, 0.6);
  animation: cpHeroIn 0.6s cubic-bezier(0.22, 1, 0.36, 1) both;
}
@keyframes cpHeroIn {
  from { opacity: 0; transform: translateY(14px) scale(0.98); }
  to { opacity: 1; transform: none; }
}
.cp-media {
  position: relative;
  height: 210px;
  overflow: hidden;
}
.cp-photo,
.cp-grass {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  animation: cpKenBurns 14s ease-in-out infinite alternate;
}
@keyframes cpKenBurns {
  from { transform: scale(1.02); }
  to { transform: scale(1.12) translate(-1.5%, -1.5%); }
}
.cp-stripes {
  animation: cpMow 8s linear infinite;
}
@keyframes cpMow {
  to { transform: translateX(44px); }
}
.cp-lines {
  stroke-dasharray: 1200;
  stroke-dashoffset: 1200;
  animation: cpDraw 1.6s 0.3s ease-out forwards;
}
@keyframes cpDraw {
  to { stroke-dashoffset: 0; }
}
.cp-ball {
  filter: drop-shadow(0 3px 3px rgba(0, 0, 0, 0.35));
}
.cp-media-fade {
  position: absolute;
  inset: auto 0 0;
  height: 60%;
  background: linear-gradient(180deg, transparent, #0e2247);
  pointer-events: none;
}
.cp-hero-logo {
  position: absolute;
  top: 14px;
  left: 14px;
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  border-radius: 18px;
  background: rgba(7, 21, 45, 0.45);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.18);
}
.cp-hero-logo img {
  max-width: 40px;
  max-height: 32px;
  object-fit: contain;
  filter: brightness(0) invert(1);
}
.cp-body {
  position: relative;
  padding: 4px 22px 22px;
}
.cp-body > * {
  animation: cpUpText 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.cp-body > :nth-child(2) { animation-delay: 0.06s; }
.cp-body > :nth-child(3) { animation-delay: 0.12s; }
.cp-body > :nth-child(4) { animation-delay: 0.18s; }
.cp-body > :nth-child(5) { animation-delay: 0.24s; }
@keyframes cpUpText {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: none; }
}
.cp-kicker {
  margin: 0 0 6px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.16em;
  text-transform: uppercase;
  color: #8290a8;
}
.cp-hero h1 {
  margin: 0;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  font-size: clamp(28px, 8vw, 40px);
  font-weight: 800;
  letter-spacing: -0.02em;
}
.cp-place {
  margin: 6px 0 0;
  font-size: 14px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.85);
}
.cp-text {
  max-width: 34em;
  margin: 10px 0 0;
  padding-top: 12px;
  border-top: 1px solid rgba(255, 255, 255, 0.1);
  font-size: 14px;
  line-height: 1.5;
  color: rgba(255, 255, 255, 0.72);
}
@media (prefers-reduced-motion: reduce) {
  .cp-hero,
  .cp-photo,
  .cp-grass,
  .cp-stripes,
  .cp-body > * {
    animation: none;
  }
  .cp-lines {
    animation: none;
    stroke-dashoffset: 0;
  }
}
.cp-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 16px;
}
.cp-pill {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 8px 14px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.12);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.14);
  backdrop-filter: blur(8px);
  font-size: 13px;
  font-weight: 700;
}
.cp-pill--live {
  background: var(--lime);
  color: var(--navy);
}
.cp-pill--live i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #e5484d;
}
.cp-chips {
  display: flex;
  gap: 10px;
  margin: 18px -14px 0;
  padding: 0 14px 4px;
  overflow-x: auto;
  scrollbar-width: none;
}
.cp-chips::-webkit-scrollbar {
  display: none;
}
.cp-chip {
  flex: none;
  display: inline-flex;
  align-items: center;
  height: 46px;
  padding: 0 20px;
  border-radius: 999px;
  background: #fff;
  color: var(--ink);
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  box-shadow: 0 1px 2px rgba(7, 21, 45, 0.06), inset 0 0 0 1px rgba(7, 21, 45, 0.07);
}
.cp-h2 {
  margin: 28px 4px 14px;
  font-size: 20px;
  font-weight: 700;
  letter-spacing: -0.01em;
}
.cp-item {
  animation: cpUp 0.45s ease both;
}
.cp-state {
  margin: 0;
  padding: 18px 8px 8px;
  color: var(--grey);
  font-size: 15px;
}
.cp-skeleton {
  height: 170px;
  margin: 18px 0 0;
  border-radius: 20px;
  background: linear-gradient(90deg, #eef1f6, #f7f9fc, #eef1f6) 0 0 / 200% 100%;
  animation: cpShimmer 1.4s linear infinite;
}
@keyframes cpUp {
  from { opacity: 0; transform: translateY(14px); }
  to { opacity: 1; transform: none; }
}
@keyframes cpShimmer {
  to { background-position: -200% 0; }
}
@media (min-width: 900px) {
  .cp {
    padding-top: 28px;
  }
  .cp-hero {
    padding: 30px 32px;
  }
}
@media (prefers-reduced-motion: reduce) {
  .cp-item,
  .cp-skeleton {
    animation: none;
  }
}
</style>

<style scoped>
/* Thème bleu nuit : la page laisse voir le dégradé de <body> au lieu d'un
   fond uni, pour qu'il n'y ait pas de démarcation avec le footer (19/11/2026). */
html.theme-night .cp {
  background: transparent;
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .cp-hero {
  box-shadow: 0 24px 50px -28px rgba(0, 0, 0, 0.7);
}
html.theme-night .cp-hero-logo {
  background: rgba(14, 34, 71, 0.96);
}
html.theme-night .cp-chip {
  background: #0e2247;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.13), inset 0 0 0 1px rgba(255, 255, 255, 0.12);
}
html.theme-night .cp-skeleton {
  background: linear-gradient(90deg, #152b52, #0e2247, #152b52) 0 0 / 200% 100%;
}
</style>
