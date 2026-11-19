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
    name: 'Circuit ATP',
    kicker: 'Circuit masculin',
    logo: '/logos/mono/atp.png',
    tour: 'atp',
    place: 'Le monde entier · toutes surfaces',
    text: 'Tous les tournois du circuit masculin suivis par Tennly : Masters 1000, ATP 500, ATP 250 et ATP Finals.',
    bg: 'linear-gradient(140deg, #07152d 0%, #1d3466 60%, #2e4ea0 100%)',
  },
  wta: {
    name: 'Circuit WTA',
    kicker: 'Circuit féminin',
    logo: '/logos/mono/wta.png',
    tour: 'wta',
    place: 'Le monde entier · toutes surfaces',
    text: 'Tous les tournois du circuit féminin suivis par Tennly : WTA 1000, WTA 500, WTA 250 et WTA Finals.',
    bg: 'linear-gradient(140deg, #1a0f3d 0%, #3d2a7a 60%, #6b3fa0 100%)',
  },
  ao: {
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
        <header class="cp-hero" :style="{ background: comp.bg }">
          <div class="cp-hero-logo">
            <img :src="comp.logo" :alt="comp.name" />
          </div>
          <p class="cp-kicker">{{ comp.kicker }}</p>
          <h1>{{ comp.name }}</h1>
          <p class="cp-place">{{ comp.place }}</p>
          <p class="cp-text">{{ comp.text }}</p>
          <div class="cp-pills">
            <span v-if="liveCount" class="cp-pill cp-pill--live"><i aria-hidden="true"></i>{{ liveCount }} en direct</span>
            <span v-if="current.length" class="cp-pill">{{ current.length }} match{{ current.length > 1 ? 's' : '' }} à venir</span>
            <span v-if="comp.next && !current.length" class="cp-pill">{{ comp.next }}</span>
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
  padding: 22px 22px 22px;
  color: #fff;
  box-shadow: 0 24px 50px -28px rgba(7, 21, 45, 0.55);
}
.cp-hero::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: radial-gradient(70% 60% at 85% 0%, rgba(255, 255, 255, 0.18), transparent 70%);
}
.cp-hero-logo {
  display: grid;
  place-items: center;
  width: 84px;
  height: 84px;
  margin-bottom: 18px;
  border-radius: 24px;
  background: rgba(255, 255, 255, 0.96);
  box-shadow: 0 12px 28px -14px rgba(0, 0, 0, 0.6);
}
.cp-hero-logo img {
  max-width: 62px;
  max-height: 46px;
  object-fit: contain;
}
.cp-kicker {
  margin: 0 0 6px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.72);
}
.cp-hero h1 {
  margin: 0;
  font-size: clamp(28px, 8vw, 40px);
  font-weight: 700;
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
  font-size: 14px;
  line-height: 1.5;
  color: rgba(255, 255, 255, 0.72);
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
  background: rgba(255, 255, 255, 0.16);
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
