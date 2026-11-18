<script setup>
// Ligne de match « feuille de match » (refonte 18/11/2026) : deux joueurs
// empilés comme sur un tableau de score, puis le score réel ou la
// probabilité du favori. Toute la ligne ouvre l'analyse (emit('open')).
import { computed, reactive } from 'vue'
import TourBadge from '@/components/TourBadge.vue'
import SurfaceTag from '@/components/ui/SurfaceTag.vue'
import TIcon from '@/components/ui/TIcon.vue'
import { initials, avatarGradient, flagUrl, hasPhoto } from '@/utils/playerVisuals'
import { useFreeSampleStore } from '@/stores/freeSample'

const props = defineProps({
  match: { type: Object, required: true },
})
const emit = defineEmits(['open'])

// Le match offert est propre à chaque visiteur (voir stores/freeSample.js) :
// on compare à son assignation, jamais à match.freeSample seul.
const freeSampleStore = useFreeSampleStore()
freeSampleStore.fetchFreeSampleMatch()

const CONFIDENCE = { faible: 'Confiance faible', moyen: 'Confiance moyenne', eleve: 'Confiance élevée' }

// confidenceLevel n'est envoyé qu'aux abonnés et admins (groupe match:read:prediction).
const hasPrediction = computed(() => typeof props.match.prediction?.probabilityFavorite === 'number')
const isFinished = computed(() => ['finished', 'walkover'].includes(props.match.status))
const isOffered = computed(() => freeSampleStore.match?.id === props.match.id)

function isFavorite(player) {
  return props.match.prediction?.favoritePlayer?.id === player.id
}
function isWinner(player) {
  return props.match.winner?.id === player.id
}

const photoErrored = reactive(new Set())
function showPhoto(player) {
  return hasPhoto(player) && !photoErrored.has(player.id)
}

const timeLabel = computed(() => {
  const d = new Date(props.match.scheduledAt)
  return d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
})
const dateLabel = computed(() =>
  new Date(props.match.scheduledAt).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }),
)
const statusLabel = computed(() => {
  const s = props.match.status
  if (s === 'live') return 'En cours'
  if (s === 'walkover') return 'Forfait'
  if (s === 'finished') return 'Terminé'
  return timeLabel.value
})
const favoritePct = computed(() => Math.round((props.match.prediction?.probabilityFavorite ?? 0) * 100))
const players = computed(() => [props.match.playerA, props.match.playerB])
</script>

<template>
  <div
    class="match-card"
    :class="{ 'is-live': match.status === 'live', 'is-done': isFinished }"
    role="link"
    tabindex="0"
    :aria-label="`Voir l'analyse : ${match.playerA.fullName} contre ${match.playerB.fullName}`"
    @click="emit('open', match)"
    @keydown.enter="emit('open', match)"
  >
    <div class="mc-when">
      <span class="mc-status">{{ statusLabel }}</span>
      <span class="mc-date">{{ dateLabel }}</span>
    </div>

    <div class="mc-players">
      <div
        v-for="p in players"
        :key="p.id"
        class="mc-player"
        :class="{ 'is-winner': isWinner(p), 'is-loser': isFinished && match.winner && !isWinner(p), 'is-fav': isFavorite(p) }"
      >
        <span class="mc-avatar" :style="!showPhoto(p) ? avatarGradient(p.fullName) : null">
          <img v-if="showPhoto(p)" :src="p.photoUrl" alt="" loading="lazy" @error="photoErrored.add(p.id)" />
          <template v-else>{{ initials(p.fullName) }}</template>
        </span>
        <img
          v-if="flagUrl(p.countryCode)"
          :src="flagUrl(p.countryCode)"
          class="mc-flag"
          alt=""
          width="16"
          height="12"
          loading="lazy"
          @error="$event.target.style.display = 'none'"
        />
        <span class="mc-name">{{ p.fullName }}</span>
        <span class="mc-rank">{{ p.atpWtaRank ? `N°${p.atpWtaRank}` : 'NC' }}</span>
        <TIcon v-if="isWinner(p)" name="check" :size="14" class="mc-won" />
        <span v-if="isWinner(p)" class="visually-hidden">vainqueur</span>
      </div>
    </div>

    <div class="mc-meta">
      <span class="mc-event">
        <TourBadge :tour="match.playerA.tour" />
        {{ match.tournamentName }}<template v-if="match.round && match.round !== '?'"> · {{ match.round }}</template>
      </span>
      <SurfaceTag :surface="match.surface" />
    </div>

    <div class="mc-end">
      <span v-if="isFinished && match.scoreText" class="mc-score">{{ match.scoreText }}</span>
      <template v-else-if="hasPrediction">
        <span class="mc-proba">
          <b>{{ favoritePct }} %</b> {{ match.prediction.favoritePlayer.fullName.split(' ').at(-1) }}
        </span>
        <span class="mc-confidence">{{ CONFIDENCE[match.prediction.confidenceLevel] }}</span>
      </template>
      <span v-else-if="isOffered" class="mc-offered">Analyse offerte</span>
      <span v-else class="mc-locked"><TIcon name="lock" :size="14" />Abonnés</span>
    </div>
  </div>
</template>

<style scoped>
.match-card {
  display: grid;
  grid-template-columns: 4.5rem minmax(0, 1.5fr) minmax(0, 1fr) 10rem;
  align-items: center;
  gap: 18px;
  padding: 14px 8px;
  border-bottom: 1px solid var(--rule);
  cursor: pointer;
  transition: background-color 0.15s ease;
}
.match-card:hover {
  background: var(--sheet);
}
.match-card:focus-visible {
  outline-offset: -2px;
}

.mc-when {
  display: flex;
  flex-direction: column;
  gap: 2px;
  font-size: var(--fs-sm);
}
.mc-status {
  font-weight: 700;
}
.mc-date {
  color: var(--ink-3);
  font-size: var(--fs-xs);
}
.is-live .mc-status {
  align-self: flex-start;
  padding: 1px 6px;
  border-radius: 3px;
  background: var(--lime);
}
.is-done .mc-status {
  color: var(--ink-3);
  font-weight: 600;
}

.mc-players {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}
.mc-player {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}
.mc-avatar {
  flex: none;
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 50%;
  overflow: hidden;
  background: var(--sunk);
  font-size: 10px;
  font-weight: 700;
}
.mc-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.mc-flag {
  flex: none;
  width: 16px;
  height: 12px;
  object-fit: cover;
  border-radius: 1px;
  box-shadow: 0 0 0 1px var(--rule);
}
.mc-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-weight: 550;
}
.mc-rank {
  flex: none;
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
.is-fav .mc-name,
.is-winner .mc-name {
  font-weight: 800;
}
.is-loser .mc-name {
  color: var(--ink-2);
}
.mc-won {
  color: var(--good);
}

.mc-meta {
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.mc-event {
  display: flex;
  align-items: center;
  gap: 6px;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.mc-end {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 3px;
  font-size: var(--fs-sm);
  text-align: right;
}
.mc-score {
  font-weight: 700;
  font-size: var(--fs-md);
}
.mc-proba b {
  padding: 2px 6px;
  border-radius: 3px;
  background: var(--lime);
  font-weight: 750;
}
.mc-confidence {
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
.mc-offered {
  padding: 2px 7px;
  border-radius: 3px;
  background: var(--lime);
  font-weight: 700;
}
.mc-locked {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: var(--ink-3);
}

@media (max-width: 760px) {
  .match-card {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas:
      'when end'
      'players players'
      'meta meta';
    gap: 8px 12px;
    padding: 14px 4px;
  }
  .mc-when {
    grid-area: when;
    flex-direction: row;
    align-items: center;
    gap: 8px;
  }
  .mc-players {
    grid-area: players;
  }
  .mc-meta {
    grid-area: meta;
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 12px;
  }
  .mc-end {
    grid-area: end;
    flex-direction: row;
    align-items: center;
    gap: 8px;
  }
}
</style>
