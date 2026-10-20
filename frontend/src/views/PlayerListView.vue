<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { api } from '@/api/client'
import TourBadge from '@/components/TourBadge.vue'
import { initials, avatarGradient, flagUrl, hasPhoto, handLabel } from '@/utils/playerVisuals'

// Liste de joueurs cliquable (demande CEO du 05/10/2026, relayée par
// Meshach : "liste de joueurs / joueuse"). GET /api/players existe déjà
// (ApiResource public sur Player::class, SearchFilter fullName=partial,
// utilisé jusqu'ici uniquement par ComparateurView.vue) — cette page ne
// fait qu'y donner un accès direct et parcourable, sans contexte de
// comparaison ni de match précis.
const players = ref([])
const loading = ref(true)
const error = ref(null)
const searchQuery = ref('')

const photoErrored = reactive(new Set())
function onPhotoError(playerId) {
  photoErrored.add(playerId)
}
function showPhoto(player) {
  return hasPhoto(player) && !photoErrored.has(player.id)
}

async function fetchAllPages(query) {
  let path = `/api/players${query}`
  const all = []
  while (path) {
    const data = await api.get(path)
    all.push(...(data['hydra:member'] ?? data['member'] ?? data))
    path = data['hydra:view']?.['hydra:next'] ?? data['view']?.['next'] ?? null
  }
  return all
}

async function loadPlayers() {
  loading.value = true
  error.value = null
  try {
    players.value = await fetchAllPages('?order[eloOverall]=desc&itemsPerPage=100')
  } catch (e) {
    error.value = e
  } finally {
    loading.value = false
  }
}

onMounted(loadPlayers)

// Recherche purement client (même principe que MatchesView.vue) : la liste
// complète est déjà chargée en mémoire, insensible à la casse/accents.
function normalizeSearch(str) {
  return (str ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
}
const filteredPlayers = computed(() => {
  const q = normalizeSearch(searchQuery.value)
  if (!q) return players.value
  return players.value.filter((p) => normalizeSearch(p.fullName).includes(q))
})
</script>

<template>
  <div class="player-list-page">
    <div class="header">
      <h1>Joueurs suivis</h1>
      <p class="sub">Classement Elo interne, toutes surfaces confondues. Clique un joueur pour sa fiche complète.</p>
      <input v-model="searchQuery" type="search" class="search-input" placeholder="Rechercher un joueur…" />
    </div>

    <div v-if="loading" class="state">Chargement…</div>
    <div v-else-if="error" class="state error">Impossible de charger la liste des joueurs.</div>
    <div v-else-if="!filteredPlayers.length" class="state">Aucun joueur ne correspond à cette recherche.</div>

    <div v-else class="player-grid">
      <RouterLink
        v-for="p in filteredPlayers"
        :key="p.id"
        :to="{ name: 'player-profile', params: { id: p.id } }"
        class="player-row"
      >
        <div class="avatar" :style="!showPhoto(p) ? avatarGradient(p.fullName) : null">
          <img v-if="showPhoto(p)" :src="p.photoUrl" class="avatar-photo" alt="" loading="lazy" @error="onPhotoError(p.id)" />
          <span v-else class="avatar-initials">{{ initials(p.fullName) }}</span>
          <img
            v-if="flagUrl(p.countryCode)"
            :src="flagUrl(p.countryCode)"
            class="avatar-flag"
            alt=""
            loading="lazy"
            @error="$event.target.style.display = 'none'"
          />
        </div>
        <div class="info">
          <div class="name-row">
            <span class="name">{{ p.fullName }}</span>
            <TourBadge :tour="p.tour" class="tour-badge" />
          </div>
          <div class="meta">
            {{ p.atpWtaRank ? `N°${p.atpWtaRank} mondial` : 'Non classé' }}
            <span v-if="handLabel(p.dominantHand)"> · {{ handLabel(p.dominantHand) }}</span>
          </div>
        </div>
        <div class="elo">
          <span class="elo-value">{{ Math.round(p.eloOverall) }}</span>
          <span class="elo-label">Elo</span>
        </div>
      </RouterLink>
    </div>
  </div>
</template>

<style scoped>
.player-list-page {
  max-width: 880px;
  margin: 0 auto;
  padding: 40px 20px 80px;
}
.header h1 {
  font-size: 28px;
  font-weight: 700;
  margin: 0 0 6px;
}
.header .sub {
  color: var(--grey);
  font-size: 14.5px;
  margin: 0 0 18px;
}
.search-input {
  width: 100%;
  padding: 12px 16px;
  border: 1px solid var(--line);
  border-radius: var(--radius-pill);
  font-size: 14.5px;
  background: var(--card);
}
.search-input:focus {
  outline: 2px solid var(--blue);
}

.state {
  text-align: center;
  color: var(--grey);
  padding: 60px 0;
  font-size: 14.5px;
}
.state.error {
  color: var(--red);
}

.player-grid {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 24px;
}
.player-row {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 12px 16px;
  background: var(--card);
  border-radius: var(--radius-card);
  transition: transform 0.15s var(--ease-premium, ease);
}
.player-row:hover {
  transform: translateY(-1px);
  box-shadow: var(--shadow-soft);
}

.avatar {
  position: relative;
  width: 48px;
  height: 48px;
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
  font-size: 15px;
}
.avatar-flag {
  position: absolute;
  bottom: -2px;
  right: -2px;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2px solid var(--card);
}

.info {
  flex: 1;
  min-width: 0;
}
.name-row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.name {
  font-weight: 600;
  font-size: 15px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.tour-badge {
  flex: none;
}
.meta {
  color: var(--grey);
  font-size: 13px;
  margin-top: 2px;
}

.elo {
  flex: none;
  text-align: right;
}
.elo-value {
  display: block;
  font-weight: 700;
  font-size: 16px;
}
.elo-label {
  display: block;
  font-size: 10.5px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--grey);
}
</style>
