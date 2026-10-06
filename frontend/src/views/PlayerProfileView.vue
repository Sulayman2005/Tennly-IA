<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { api, ApiError } from '@/api/client'
import TourBadge from '@/components/TourBadge.vue'
import { initials, avatarGradient, flagUrl, hasPhoto, handLabel } from '@/utils/playerVisuals'

// Fiche joueur (demande CEO du 05/10/2026, relayée par Meshach : "point
// fort point faible, carrière, cup tournois, fiche/carte joueur, clicable").
// Identité de base (GET /api/players/{id}) est publique, comme sur
// /matchs/comparateur — les cartes "forme du moment"/"palmarès carrière"
// réutilisent les endpoints déjà en place pour la fiche match
// (PlayerSnapshotController/PlayerCareerStatsController), eux réservés aux
// abonnés/admin : ici aussi, on les masque simplement (pas d'erreur) pour
// un visiteur non abonné, exactement comme MatchDetailView.vue le fait déjà.
//
// Refonte design + copywriting (06/10/2026, demande explicite "refait tout
// quoi de quand on voit les stats des joueurs") : l'ancienne fiche était une
// pile de cartes grises identiques, sans identité propre. L'entête reprend
// maintenant le même langage "premium" que .tournament-hero
// (TournamentDetailView.vue) et .match-card (MatchCard.vue) — dégradé de
// marque + halo + texture lignes de court — et le reste de la page gagne en
// lisibilité (comparaison service/retour sous forme de barres plutôt que
// deux pastilles de texte, résultats V/D codés par couleur).
const props = defineProps({ id: { type: [String, Number], required: true } })

const player = ref(null)
const career = ref(null)
const snapshot = ref(null)
const recentMatches = ref([])
const loading = ref(true)
const notFound = ref(false)

const photoErrored = reactive(new Set())
function onPhotoError() {
  photoErrored.add(props.id)
}
const showPhoto = computed(() => player.value && hasPhoto(player.value) && !photoErrored.has(props.id))

async function safeGet(path) {
  try {
    return await api.get(path)
  } catch (e) {
    if (e instanceof ApiError && (e.status === 404 || e.status === 401 || e.status === 403)) return null
    console.error(e)
    return null
  }
}

async function load() {
  loading.value = true
  notFound.value = false
  try {
    player.value = await api.get(`/api/players/${props.id}`)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) {
      notFound.value = true
      loading.value = false
      return
    }
    console.error(e)
  }

  const [careerData, snapData, matchesData] = await Promise.all([
    safeGet(`/api/players/${props.id}/career-stats`),
    safeGet(`/api/players/${props.id}/snapshot`),
    safeGet(`/api/players/${props.id}/matches`),
  ])
  career.value = careerData
  snapshot.value = snapData
  recentMatches.value = matchesData?.matches ?? []
  loading.value = false
}

onMounted(load)

// "Point fort / point faible" (demande CEO) : dérivé des vrais chiffres de
// player_snapshot (serve_score/return_score, déjà affichés en interne via
// le radar) plutôt qu'un texte générique — seulement affiché quand les deux
// chiffres sont connus, jamais deviné à partir d'un seul.
// servePct/returnPct ajoutés à la refonte du 06/10/2026 : simple proportion
// de l'un par rapport à l'autre (toujours = 100 ensemble), pour dessiner
// deux barres comparatives plutôt que deux pastilles de texte sans mesure —
// jamais présenté comme un pourcentage absolu/une note sur 100, uniquement
// une comparaison relative entre les deux.
const strengthsWeaknesses = computed(() => {
  const s = snapshot.value
  if (!s || s.serve_score == null || s.return_score == null) return null
  const strongServe = s.serve_score >= s.return_score
  const total = s.serve_score + s.return_score || 1
  return {
    strength: strongServe ? 'Service' : 'Retour',
    weakness: strongServe ? 'Retour' : 'Service',
    servePct: Math.round((s.serve_score / total) * 100),
    returnPct: Math.round((s.return_score / total) * 100),
    serveStronger: strongServe,
  }
})

const careerRecord = computed(() => {
  const c = career.value
  if (!c) return null
  const total = (c.wins ?? 0) + (c.losses ?? 0)
  if (!total) return null
  return { wins: c.wins, losses: c.losses, pct: Math.round((c.wins / total) * 1000) / 10 }
})

function formatDate(iso) {
  return new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' })
}
</script>

<template>
  <div class="player-profile-page">
    <div v-if="loading" class="state">Chargement…</div>
    <div v-else-if="notFound" class="state error">Joueur introuvable.</div>

    <template v-else-if="player">
      <!-- Entête premium (06/10/2026, v2 — "fond photo plein cadre", retour
           explicite après une 1ère version en dégradé uni jugée pas assez
           premium) : même recette que .tournament-hero.has-photo
           (TournamentDetailView.vue) — la photo du joueur en plein cadre,
           voile sombre dessus pour la lisibilité, texture lignes de court
           très discrète. Pas de photo exploitable (hasPhoto/onPhotoError,
           voir script) : repli sur le dégradé de marque --green/--green2 +
           avatar à initiales, jamais un fond blanc plat. -->
      <div class="player-hero" :class="{ 'has-photo': showPhoto }">
        <img v-if="showPhoto" :src="player.photoUrl" class="ph-photo" alt="" loading="lazy" @error="onPhotoError" />
        <div class="ph-content">
          <div class="ph-top">
            <div v-if="!showPhoto" class="avatar-fallback" :style="avatarGradient(player.fullName)">
              <span class="avatar-initials">{{ initials(player.fullName) }}</span>
            </div>
            <div class="identity">
              <div class="name-row">
                <img
                  v-if="flagUrl(player.countryCode)"
                  :src="flagUrl(player.countryCode)"
                  class="ph-flag"
                  alt=""
                  loading="lazy"
                  @error="$event.target.style.display = 'none'"
                />
                <h1>{{ player.fullName }}</h1>
                <TourBadge :tour="player.tour" onDark />
              </div>
              <div class="meta">
                {{ player.atpWtaRank ? `N°${player.atpWtaRank} mondial` : 'Non classé' }}
                <span v-if="handLabel(player.dominantHand)"> · {{ handLabel(player.dominantHand) }}</span>
              </div>
            </div>
          </div>
          <div class="elo-row">
            <div class="elo-main">
              <span class="elo-main-value">{{ Math.round(player.eloOverall) }}</span>
              <span class="elo-main-label">Elo global</span>
            </div>
            <div class="elo-surfaces">
              <span class="elo-chip">Dur <b>{{ Math.round(player.eloHard) }}</b></span>
              <span class="elo-chip">Terre <b>{{ Math.round(player.eloClay) }}</b></span>
              <span class="elo-chip">Gazon <b>{{ Math.round(player.eloGrass) }}</b></span>
            </div>
          </div>
        </div>
      </div>

      <div v-if="strengthsWeaknesses" class="card">
        <h3>Profil de jeu</h3>
        <p class="profile-sub">Service et retour, l'un par rapport à l'autre.</p>
        <div class="profile-bars">
          <div class="profile-bar-row">
            <div class="pb-label">
              <span>Service</span>
              <b :class="{ accent: strengthsWeaknesses.serveStronger }">{{ strengthsWeaknesses.servePct }}%</b>
            </div>
            <div class="pb-track">
              <div class="pb-fill" :class="{ accent: strengthsWeaknesses.serveStronger }" :style="{ width: strengthsWeaknesses.servePct + '%' }"></div>
            </div>
          </div>
          <div class="profile-bar-row">
            <div class="pb-label">
              <span>Retour</span>
              <b :class="{ accent: !strengthsWeaknesses.serveStronger }">{{ strengthsWeaknesses.returnPct }}%</b>
            </div>
            <div class="pb-track">
              <div class="pb-fill" :class="{ accent: !strengthsWeaknesses.serveStronger }" :style="{ width: strengthsWeaknesses.returnPct + '%' }"></div>
            </div>
          </div>
        </div>
        <div class="profile-tag">
          <b>{{ strengthsWeaknesses.strength }}</b> plutôt que {{ strengthsWeaknesses.weakness.toLowerCase() }} : son jeu penche de ce côté-là.
        </div>
      </div>

      <div v-if="careerRecord" class="card">
        <h3>Palmarès carrière</h3>
        <div class="career-row">
          <div class="career-stat career-stat-main">
            <span class="career-value">{{ careerRecord.pct }}<small>%</small></span>
            <span class="career-label">{{ careerRecord.wins }} victoires · {{ careerRecord.losses }} défaites</span>
          </div>
          <div v-if="career.titles != null" class="career-divider" aria-hidden="true"></div>
          <div v-if="career.titles != null" class="career-stat">
            <span class="career-value">{{ career.titles }}</span>
            <span class="career-label">{{ career.titles > 1 ? 'Titres remportés' : 'Titre remporté' }}</span>
          </div>
          <div v-if="career.aces_per_match != null" class="career-divider" aria-hidden="true"></div>
          <div v-if="career.aces_per_match != null" class="career-stat">
            <span class="career-value">{{ career.aces_per_match }}</span>
            <span class="career-label">Aces par match</span>
          </div>
        </div>
      </div>

      <div v-else class="card unlock-card">
        <div class="unlock-eyebrow"><i></i>RÉSERVÉ AUX ABONNÉS</div>
        <h3>Débloque le palmarès complet</h3>
        <p class="sub">Victoires, titres et aces par match — l'analyse complète est réservée aux abonnés et à l'admin.</p>
      </div>

      <div v-if="recentMatches.length" class="card">
        <h3>Derniers matchs</h3>
        <ul class="matches-list">
          <li v-for="m in recentMatches" :key="m.id">
            <!-- div + @click (pas de RouterLink englobant) : contient déjà
                 deux liens imbriqués (adversaire, tournoi) — un <a> dans un
                 <a> est invalide en HTML et casse le rendu, voir le même
                 choix sur MatchCard.vue (.match-card + emit('open')). -->
            <div class="match-row" @click="$router.push({ name: 'match-detail', params: { id: m.id } })">
              <span class="result-chip" :class="m.won === true ? 'win' : m.won === false ? 'loss' : 'pending'">{{ m.won === true ? 'V' : m.won === false ? 'D' : '·' }}</span>
              <span class="match-opponent">
                vs <RouterLink :to="{ name: 'player-profile', params: { id: m.opponent.id } }" class="opponent-link" @click.stop>{{ m.opponent.fullName }}</RouterLink>
              </span>
              <span class="match-tournament">
                <RouterLink :to="{ name: 'tournament-detail', params: { name: m.tournamentName } }" class="tournament-link" @click.stop>{{ m.tournamentName }}</RouterLink>
              </span>
              <span class="match-date">{{ formatDate(m.scheduledAt) }}</span>
            </div>
          </li>
        </ul>
      </div>
    </template>
  </div>
</template>

<style scoped>
.player-profile-page {
  max-width: 760px;
  margin: 0 auto;
  padding: 40px 20px 80px;
  display: flex;
  flex-direction: column;
  gap: 18px;
}
.state {
  text-align: center;
  color: var(--grey);
  padding: 60px 0;
}
.state.error {
  color: var(--red);
}
.card {
  background: var(--card);
  border-radius: var(--radius-card);
  box-shadow: var(--shadow-soft);
  padding: 24px;
}
.card h3 {
  margin: 0 0 14px;
  font-size: 15px;
}

/* -- Entête premium : photo plein cadre -- */
.player-hero {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  border-radius: var(--radius-card);
  min-height: 240px;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
  padding: 26px 26px 22px;
  color: #fff;
  background: linear-gradient(135deg, var(--green), var(--green2));
  box-shadow: var(--shadow-elevated);
}
.ph-photo {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center 22%;
  z-index: -2;
}
/* Voile sombre au-dessus de la photo (pas sur le repli dégradé, qui est déjà
   assez sombre tout seul) : garde le texte lisible quelle que soit la photo
   — même principe que .tournament-hero.has-photo. */
.player-hero.has-photo::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: linear-gradient(180deg, rgba(8, 14, 14, 0.1) 0%, rgba(6, 10, 10, 0.88) 100%);
}
.player-hero::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 0;
  opacity: 0.06;
  background-image: repeating-linear-gradient(115deg, #fff 0 1.5px, transparent 1.5px 26px);
  pointer-events: none;
}
.ph-content {
  position: relative;
  z-index: 1;
}
.ph-top {
  display: flex;
  align-items: center;
  gap: 16px;
}
.avatar-fallback {
  width: 64px;
  height: 64px;
  border-radius: 50%;
  flex: none;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.3);
}
.avatar-initials {
  color: #fff;
  font-weight: 700;
  font-size: 20px;
}
.ph-flag {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  flex: none;
  box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.5);
}
.name-row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}
.name-row h1 {
  font-size: 26px;
  margin: 0;
  letter-spacing: -0.01em;
  text-shadow: 0 2px 12px rgba(0, 0, 0, 0.25);
}
.meta {
  color: rgba(255, 255, 255, 0.78);
  font-size: 14px;
  margin-top: 4px;
}
.elo-row {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  margin-top: 20px;
  padding-top: 18px;
  border-top: 1px solid rgba(255, 255, 255, 0.2);
}
.elo-main {
  display: flex;
  align-items: baseline;
  gap: 6px;
  flex: none;
}
.elo-main-value {
  font-size: 26px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.01em;
}
.elo-main-label {
  font-size: 12px;
  color: rgba(255, 255, 255, 0.65);
}
.elo-surfaces {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}
.elo-chip {
  font-size: 12px;
  color: rgba(255, 255, 255, 0.82);
  background: rgba(255, 255, 255, 0.12);
  border-radius: var(--radius-pill);
  padding: 5px 12px;
  font-variant-numeric: tabular-nums;
}
.elo-chip b {
  color: #fff;
}

/* -- Profil de jeu (service / retour) -- */
.profile-sub {
  margin: -8px 0 16px;
  font-size: 13px;
  color: var(--grey);
}
.profile-bars {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.profile-bar-row {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.pb-label {
  display: flex;
  justify-content: space-between;
  font-size: 13.5px;
  font-weight: 600;
}
.pb-label b {
  font-variant-numeric: tabular-nums;
  color: var(--grey);
  font-weight: 700;
}
.pb-label b.accent {
  color: var(--green);
}
.pb-track {
  height: 8px;
  border-radius: 999px;
  background: var(--line);
  overflow: hidden;
}
.pb-fill {
  height: 100%;
  border-radius: 999px;
  background: var(--grey);
  transition: width 0.5s var(--ease-premium);
}
.pb-fill.accent {
  background: linear-gradient(90deg, var(--green), var(--lime));
}
.profile-tag {
  margin-top: 16px;
  padding-top: 14px;
  border-top: 1px solid var(--line);
  font-size: 13px;
  color: var(--grey);
}
.profile-tag b {
  color: var(--ink);
}

/* -- Palmarès carrière -- */
.career-row {
  display: flex;
  align-items: center;
  gap: 24px;
  flex-wrap: wrap;
}
.career-stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.career-value {
  font-size: 22px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.01em;
}
.career-stat-main .career-value {
  font-size: 28px;
  color: var(--green);
}
.career-value small {
  font-size: 15px;
  font-weight: 700;
}
.career-label {
  font-size: 12.5px;
  color: var(--grey);
}
.career-divider {
  width: 1px;
  align-self: stretch;
  background: var(--line);
}

/* -- Palmarès verrouillé -- */
.unlock-card .unlock-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: var(--grey);
  margin-bottom: 10px;
}
.unlock-card .unlock-eyebrow i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--amber);
  flex: none;
}
.unlock-card h3 {
  margin: 0 0 6px;
  font-size: 17px;
}
.unlock-card .sub {
  color: var(--grey);
  font-size: 13.5px;
  margin: 0;
  line-height: 1.5;
}

/* -- Derniers matchs -- */
.matches-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.match-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 8px;
  margin: 0 -8px;
  border-radius: 12px;
  border-bottom: 1px solid var(--line);
  font-size: 13.5px;
  cursor: pointer;
  transition: background 0.15s ease;
}
.match-row:hover {
  background: #fff;
}
.match-row:last-child {
  border-bottom: none;
}
.result-chip {
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  font-size: 11px;
  font-weight: 800;
}
.result-chip.win {
  background: #e6f9ea;
  color: #1f7d33;
}
.result-chip.loss {
  background: #fdecea;
  color: #b3261e;
}
.result-chip.pending {
  background: var(--line);
  color: var(--grey);
}
.match-opponent {
  flex: 1;
  min-width: 0;
}
.match-tournament {
  color: var(--grey);
  flex: none;
}
.match-date {
  color: var(--grey);
  flex: none;
  font-size: 12px;
}
.opponent-link:hover,
.tournament-link:hover {
  text-decoration: underline;
}

@media (max-width: 560px) {
  .player-hero {
    min-height: 200px;
    padding: 20px 18px 18px;
  }
  .avatar-fallback {
    width: 52px;
    height: 52px;
  }
  .name-row h1 {
    font-size: 21px;
  }
  .match-tournament {
    display: none;
  }
}
</style>
