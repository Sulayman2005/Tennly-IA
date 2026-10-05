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
const strengthsWeaknesses = computed(() => {
  const s = snapshot.value
  if (!s || s.serve_score == null || s.return_score == null) return null
  const strongServe = s.serve_score >= s.return_score
  return {
    strength: strongServe ? 'Service' : 'Retour',
    weakness: strongServe ? 'Retour' : 'Service',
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
      <div class="header card">
        <div class="avatar" :style="!showPhoto ? avatarGradient(player.fullName) : null">
          <img v-if="showPhoto" :src="player.photoUrl" class="avatar-photo" alt="" loading="lazy" @error="onPhotoError" />
          <span v-else class="avatar-initials">{{ initials(player.fullName) }}</span>
          <img
            v-if="flagUrl(player.countryCode)"
            :src="flagUrl(player.countryCode)"
            class="avatar-flag"
            alt=""
            loading="lazy"
            @error="$event.target.style.display = 'none'"
          />
        </div>
        <div class="identity">
          <div class="name-row">
            <h1>{{ player.fullName }}</h1>
            <TourBadge :tour="player.tour" />
          </div>
          <div class="meta">
            {{ player.atpWtaRank ? `N°${player.atpWtaRank} mondial` : 'Non classé' }}
            <span v-if="handLabel(player.dominantHand)"> · {{ handLabel(player.dominantHand) }}</span>
          </div>
          <div class="elo-row">
            <span class="elo-chip">Elo global <b>{{ Math.round(player.eloOverall) }}</b></span>
            <span class="elo-chip">Dur <b>{{ Math.round(player.eloHard) }}</b></span>
            <span class="elo-chip">Terre <b>{{ Math.round(player.eloClay) }}</b></span>
            <span class="elo-chip">Gazon <b>{{ Math.round(player.eloGrass) }}</b></span>
          </div>
        </div>
      </div>

      <div v-if="strengthsWeaknesses" class="card">
        <h3>Point fort · Point faible</h3>
        <div class="strengths-row">
          <div class="strength-pill ok">✓ {{ strengthsWeaknesses.strength }}</div>
          <div class="strength-pill warn">△ {{ strengthsWeaknesses.weakness }}</div>
        </div>
      </div>

      <div v-if="careerRecord" class="card">
        <h3>Carrière</h3>
        <div class="career-row">
          <div class="career-stat">
            <span class="career-value">{{ careerRecord.wins }}V-{{ careerRecord.losses }}D</span>
            <span class="career-label">Bilan ({{ careerRecord.pct }}%)</span>
          </div>
          <div v-if="career.titles != null" class="career-stat">
            <span class="career-value">{{ career.titles }}</span>
            <span class="career-label">Titres</span>
          </div>
          <div v-if="career.aces_per_match != null" class="career-stat">
            <span class="career-value">{{ career.aces_per_match }}</span>
            <span class="career-label">Aces / match</span>
          </div>
        </div>
      </div>

      <div v-else class="card unlock-card">
        <h3>Palmarès carrière</h3>
        <p class="sub">Analyse complète réservée aux abonnés et à l'admin.</p>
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
              <span class="match-opponent">
                {{ m.won === true ? '✓' : m.won === false ? '✗' : '·' }}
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

.header {
  display: flex;
  align-items: center;
  gap: 20px;
}
.avatar {
  position: relative;
  width: 84px;
  height: 84px;
  border-radius: 50%;
  flex: none;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}
.avatar-photo {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.avatar-initials {
  color: #fff;
  font-weight: 700;
  font-size: 24px;
}
.avatar-flag {
  position: absolute;
  bottom: -2px;
  right: -2px;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  border: 3px solid var(--card);
}
.name-row {
  display: flex;
  align-items: center;
  gap: 10px;
}
.name-row h1 {
  font-size: 24px;
  margin: 0;
}
.meta {
  color: var(--grey);
  font-size: 14px;
  margin-top: 4px;
}
.elo-row {
  display: flex;
  gap: 8px;
  margin-top: 10px;
  flex-wrap: wrap;
}
.elo-chip {
  font-size: 12px;
  color: var(--grey);
  background: #fff;
  border-radius: var(--radius-pill);
  padding: 4px 10px;
}
.elo-chip b {
  color: var(--ink);
}

.strengths-row {
  display: flex;
  gap: 10px;
}
.strength-pill {
  flex: 1;
  text-align: center;
  padding: 10px;
  border-radius: 14px;
  font-weight: 600;
  font-size: 14px;
}
.strength-pill.ok {
  color: #1f7d33;
  background: #e6f9ea;
}
.strength-pill.warn {
  color: #b3261e;
  background: #fdecea;
}

.career-row {
  display: flex;
  gap: 24px;
  flex-wrap: wrap;
}
.career-stat {
  display: flex;
  flex-direction: column;
}
.career-value {
  font-size: 20px;
  font-weight: 700;
}
.career-label {
  font-size: 12px;
  color: var(--grey);
}

.unlock-card .sub {
  color: var(--grey);
  font-size: 13.5px;
  margin: 0;
}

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
  justify-content: space-between;
  gap: 10px;
  padding: 10px 0;
  border-bottom: 1px solid var(--line);
  font-size: 13.5px;
  cursor: pointer;
}
.match-row:last-child {
  border-bottom: none;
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
</style>
