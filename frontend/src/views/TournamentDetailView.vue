<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { api, ApiError } from '@/api/client'
import { initials, avatarGradient, flagUrl, surfaceLabel } from '@/utils/playerVisuals'

// Fiche tournoi (demande CEO du 05/10/2026, relayée par Meshach : "chaque
// tournois, détaillé — date de tournois, joueur qui s'y participe").
// GET /api/tournaments/{name} est public et reconstruit cette fiche à la
// volée en regroupant les TennisMatch dont le tournamentName correspond
// (il n'existe pas d'entité Tournament en base) — voir
// backend/src/State/TournamentDetailProvider.php. Peut renvoyer
// matchCount=0 (ex. lien depuis un badge d'accueil pour un tournoi pas
// encore importé) : affiché comme état "pas encore de données", jamais
// une erreur.
const props = defineProps({ name: { type: String, required: true } })

const tournament = ref(null)
const loading = ref(true)
const loadError = ref(false)

async function load() {
  loading.value = true
  loadError.value = false
  try {
    tournament.value = await api.get(`/api/tournaments/${encodeURIComponent(props.name)}`)
  } catch (e) {
    if (e instanceof ApiError) {
      loadError.value = true
    } else {
      console.error(e)
      loadError.value = true
    }
  } finally {
    loading.value = false
  }
}

onMounted(load)
// Navigation d'une fiche tournoi à une autre (lien tournoi sur une carte
// match) : le composant est réutilisé par vue-router (même route dynamique),
// onMounted ne se redéclenche donc pas tout seul — il faut observer {name}.
watch(() => props.name, load)

const hasData = computed(() => tournament.value && tournament.value.matchCount > 0)

function formatDate(iso) {
  if (!iso) return null
  return new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' })
}
const dateRangeLabel = computed(() => {
  const t = tournament.value
  if (!t?.dateStart) return null
  const start = formatDate(t.dateStart)
  const end = formatDate(t.dateEnd)
  return start === end ? start : `${start} – ${end}`
})
</script>

<template>
  <div class="tournament-page">
    <div v-if="loading" class="state">Chargement…</div>
    <div v-else-if="loadError" class="state error">Impossible de charger ce tournoi.</div>

    <template v-else-if="tournament">
      <div class="header card">
        <h1>{{ tournament.name }}</h1>
        <div v-if="hasData" class="meta">
          <span v-if="dateRangeLabel">{{ dateRangeLabel }}</span>
          <span v-for="s in tournament.surfaces" :key="s" class="surface-chip">{{ surfaceLabel(s) }}</span>
          <span class="match-count">{{ tournament.matchCount }} match{{ tournament.matchCount > 1 ? 's' : '' }} suivi{{ tournament.matchCount > 1 ? 's' : '' }}</span>
        </div>
      </div>

      <div v-if="!hasData" class="card empty-state">
        <p>Pas encore de match suivi pour ce tournoi dans notre base.</p>
      </div>

      <template v-else>
        <div v-if="tournament.players.length" class="card">
          <h3>Joueurs présents ({{ tournament.players.length }})</h3>
          <div class="players-grid">
            <RouterLink
              v-for="p in tournament.players"
              :key="p.id"
              :to="{ name: 'player-profile', params: { id: p.id } }"
              class="player-chip"
            >
              <div class="chip-avatar" :style="!p.photoUrl ? avatarGradient(p.fullName) : null">
                <img v-if="p.photoUrl" :src="p.photoUrl" alt="" loading="lazy" @error="$event.target.style.display = 'none'" />
                <span v-else>{{ initials(p.fullName) }}</span>
              </div>
              <span class="chip-name">{{ p.fullName }}</span>
              <img v-if="flagUrl(p.countryCode)" :src="flagUrl(p.countryCode)" class="chip-flag" alt="" loading="lazy" />
            </RouterLink>
          </div>
        </div>

        <div class="card">
          <h3>Matchs</h3>
          <ul class="matches-list">
            <li v-for="m in tournament.matches" :key="m.id">
              <RouterLink :to="{ name: 'match-detail', params: { id: m.id } }" class="match-row">
                <span class="match-round">{{ m.round && m.round !== '?' ? m.round : '—' }}</span>
                <span class="match-players">
                  <span :class="{ win: m.winnerId === m.playerA.id }">{{ m.playerA.fullName }}</span>
                  <span class="vs">vs</span>
                  <span :class="{ win: m.winnerId === m.playerB.id }">{{ m.playerB.fullName }}</span>
                </span>
                <span class="match-date">{{ formatDate(m.scheduledAt) }}</span>
              </RouterLink>
            </li>
          </ul>
        </div>
      </template>
    </template>
  </div>
</template>

<style scoped>
.tournament-page {
  max-width: 860px;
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
.header h1 {
  margin: 0 0 8px;
  font-size: 26px;
}
.meta {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  align-items: center;
  color: var(--grey);
  font-size: 13.5px;
}
.surface-chip,
.match-count {
  background: #fff;
  border-radius: var(--radius-pill);
  padding: 3px 10px;
  font-size: 12px;
}

.empty-state p {
  margin: 0;
  color: var(--grey);
  text-align: center;
}

.players-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
.player-chip {
  display: flex;
  align-items: center;
  gap: 8px;
  background: #fff;
  border-radius: var(--radius-pill);
  padding: 6px 12px 6px 6px;
  font-size: 13px;
  font-weight: 500;
}
.player-chip:hover {
  text-decoration: underline;
}
.chip-avatar {
  width: 26px;
  height: 26px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  color: #fff;
  font-size: 10px;
  font-weight: 700;
  flex: none;
}
.chip-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.chip-flag {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  flex: none;
}

.matches-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
}
.match-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid var(--line);
  font-size: 13.5px;
}
.match-row:hover {
  text-decoration: underline;
}
.match-row:last-child {
  border-bottom: none;
}
.match-round {
  flex: none;
  width: 90px;
  color: var(--grey);
  font-size: 12px;
}
.match-players {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}
.match-players .vs {
  color: var(--grey);
  font-size: 11px;
}
.match-players .win {
  font-weight: 700;
}
.match-date {
  flex: none;
  color: var(--grey);
  font-size: 12px;
}
</style>
