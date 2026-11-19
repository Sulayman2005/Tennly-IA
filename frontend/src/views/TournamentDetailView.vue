<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { api, ApiError } from '@/api/client'
import { initials, avatarGradient, flagUrl, surfaceLabel, tournamentHero } from '@/utils/playerVisuals'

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

// Entête "premium" (demande explicite du 06/10/2026) : couleur signature du
// Grand Chelem si c'en est un, sinon dégradé de la surface du tournoi — voir
// tournamentHero() dans playerVisuals.js, qui centralise ce choix pour
// rester cohérent avec le reste du site (cartes de match, badges Grand
// Chelem de la page d'accueil).
const hero = computed(() => tournamentHero(tournament.value))
const heroEyebrow = computed(() => {
  if (hero.value.isGrandSlam) return 'Grand Chelem'
  const s = tournament.value?.surfaces?.[0]
  return s ? surfaceLabel(s) : 'Tournoi'
})

// Regroupement par tour (07/10/2026, refonte "plus premium") : la liste de
// matchs était une pile plate, peu lisible dès qu'un tournoi a plusieurs
// tours. Regroupée ici par round réel (m.round, donnée déjà présente —
// aucune invention), dans l'ordre d'arrivée (déjà trié par date croissante
// côté backend) plutôt qu'un ordre de tournoi reconstitué qu'on ne connaît
// pas toujours avec certitude. Les matchs sans round connu ("?"/vide)
// tombent dans un groupe "Autres matchs" plutôt que d'être mélangés à un
// faux intitulé.
const matchesByRound = computed(() => {
  const matches = tournament.value?.matches ?? []
  const groups = []
  const indexByLabel = new Map()
  for (const m of matches) {
    const label = m.round && m.round !== '?' ? m.round : 'Autres matchs'
    if (!indexByLabel.has(label)) {
      indexByLabel.set(label, groups.length)
      groups.push({ label, matches: [] })
    }
    groups[indexByLabel.get(label)].matches.push(m)
  }
  return groups
})

const statusLabel = {
  live: 'En cours',
  scheduled: 'À venir',
  finished: 'Terminé',
  walkover: 'Forfait',
}
</script>

<template>
  <div class="tournament-page">
    <div v-if="loading" class="state">Chargement…</div>
    <div v-else-if="loadError" class="state error">Impossible de charger ce tournoi.</div>

    <template v-else-if="tournament">
      <!-- Entête premium (06/10/2026, demande explicite "fond très premium,
           Roland-Garros/Grand Chelem, design épuré") : remplace l'ancienne
           carte blanche plate par un bandeau plein cadre coloré à l'identité
           du tournoi (voir hero ci-dessus) — même langage visuel que les
           cartes de match (halo radial + texture "lignes de court" très
           discrète, voir .match-card dans MatchCard.vue) plutôt qu'une
           nouvelle esthétique inventée ici. -->
      <div class="tournament-hero" :class="{ 'has-photo': hero.img }" :style="hero.vars">
        <div class="th-content">
          <div class="th-eyebrow">
            <span v-if="hero.isGrandSlam" class="th-seal">{{ hero.mono }}</span>
            <i v-else></i>
            {{ heroEyebrow }}
          </div>
          <h1>{{ tournament.name }}</h1>
          <div v-if="hasData" class="th-meta">
            <span v-if="dateRangeLabel" class="th-chip">{{ dateRangeLabel }}</span>
            <span v-for="s in tournament.surfaces" :key="s" class="th-chip">{{ surfaceLabel(s) }}</span>
            <span class="th-chip th-chip-accent">{{ tournament.matchCount }} match{{ tournament.matchCount > 1 ? 's' : '' }} suivi{{ tournament.matchCount > 1 ? 's' : '' }}</span>
          </div>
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
              <span v-if="p.atpWtaRank" class="chip-rank">N°{{ p.atpWtaRank }}</span>
              <img v-if="flagUrl(p.countryCode)" :src="flagUrl(p.countryCode)" class="chip-flag" alt="" loading="lazy" />
            </RouterLink>
          </div>
        </div>

        <div class="card">
          <h3>Matchs</h3>
          <div v-for="group in matchesByRound" :key="group.label" class="round-group">
            <div class="round-head">{{ group.label }}</div>
            <ul class="matches-list">
              <li v-for="m in group.matches" :key="m.id">
                <RouterLink :to="{ name: 'match-detail', params: { id: m.id } }" class="match-row">
                  <span class="match-status" :class="'st-' + m.status">{{ statusLabel[m.status] ?? m.status }}</span>
                  <span class="match-players">
                    <span :class="{ win: m.winnerId === m.playerA.id }">{{ m.playerA.fullName }}</span>
                    <span class="vs">vs</span>
                    <span :class="{ win: m.winnerId === m.playerB.id }">{{ m.playerB.fullName }}</span>
                  </span>
                  <span v-if="m.scoreText" class="match-score">{{ m.scoreText }}</span>
                  <span class="match-date">{{ formatDate(m.scheduledAt) }}</span>
                </RouterLink>
              </li>
            </ul>
          </div>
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
/* Entête premium — voir commentaire dans le template. Même recette que
   .match-card (MatchCard.vue) : dégradé propre au tournoi + halo radial +
   texture "lignes de court" à 7% d'opacité, jamais un aplat de couleur plat. */
.tournament-hero {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  border-radius: var(--radius-card);
  padding: 52px 40px 36px;
  color: #fff;
  background:
    radial-gradient(130% 160% at 105% -10%, var(--surface-glow) 0%, transparent 55%),
    linear-gradient(135deg, var(--surface-from), var(--surface-to));
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.16);
}
.tournament-hero::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 0;
  opacity: 0.07;
  background-image: repeating-linear-gradient(115deg, #fff 0 1.5px, transparent 1.5px 26px);
  pointer-events: none;
}
/* Fond photo plein cadre — "sur toute la page" (06/10/2026, demande
   explicite après une 1ère version en carte arrondie confinée à 860px,
   jugée pas assez forte) : même technique de "breakout" que .hero-carousel
   sur la page d'accueil (100vw + marges négatives calées sur le centre de
   la fenêtre, voir HomeView.vue) — la photo déborde du conteneur 860px de
   .tournament-page et occupe toute la largeur de l'écran, pas juste une
   carte arrondie. margin-top négatif = annule le padding-top de
   .tournament-page pour que la photo parte du tout haut de la page, collée
   au bandeau de nav. Le dégradé sombre se poursuit jusqu'au blanc de la
   page (var(--bg)) : la photo s'estompe en douceur dans le reste du
   contenu plutôt qu'une coupure nette — d'où le padding-bottom généreux,
   pour que le texte reste dans la zone encore assez sombre avant ce
   fondu. Le dégradé uni (.tournament-hero de base, ci-dessus) reste le
   fallback pour tout tournoi qui n'est pas un Grand Chelem (pas de photo
   vérifiée disponible) — cette règle ne s'applique qu'avec .has-photo. */
.tournament-hero.has-photo {
  position: relative;
  width: 100vw;
  left: 50%;
  right: 50%;
  margin-left: -50vw;
  margin-right: -50vw;
  margin-top: -40px;
  border-radius: 0;
  min-height: 460px;
  justify-content: flex-end;
  display: flex;
  flex-direction: column;
  padding: 120px 0 72px;
  box-shadow: none;
  background-image:
    linear-gradient(180deg, rgba(7, 21, 45, 0.08) 0%, rgba(7, 21, 45, 0.58) 62%, var(--bg, #fff) 100%),
    radial-gradient(130% 160% at 105% -10%, var(--surface-glow) 0%, transparent 55%),
    var(--hero-img);
  background-size:
    cover,
    auto,
    cover;
  background-position:
    center,
    center,
    center 35%;
  background-repeat: no-repeat;
}
.th-content {
  position: relative;
  z-index: 1;
}
.tournament-hero.has-photo .th-content {
  max-width: 820px;
  margin: 0 auto;
  padding: 0 20px;
  width: 100%;
}
.th-eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  opacity: 0.85;
  margin-bottom: 16px;
}
.th-eyebrow i {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--lime);
  flex: none;
}
/* Écusson "GC" façon médaille — même recette que .comp-badge b sur la page
   d'accueil (double anneau blanc puis teinté) pour rester cohérent avec les
   badges Grand Chelem déjà cliquables là-bas. */
.th-seal {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 22px;
  height: 22px;
  padding: 0 6px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.2);
  box-shadow:
    inset 0 1px 1px rgba(255, 255, 255, 0.4),
    inset 0 -1px 2px rgba(0, 0, 0, 0.2),
    0 0 0 1px rgba(255, 255, 255, 0.35);
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: -0.01em;
}
.tournament-hero h1 {
  margin: 0 0 20px;
  font-size: clamp(28px, 4.2vw, 40px);
  font-weight: 800;
  letter-spacing: -0.02em;
  text-wrap: balance;
}
.th-meta {
  display: flex;
  gap: 10px;
  flex-wrap: wrap;
  align-items: center;
}
.th-chip {
  display: inline-flex;
  align-items: center;
  padding: 6px 14px;
  border-radius: var(--radius-pill);
  background: rgba(255, 255, 255, 0.14);
  font-size: 13px;
  font-weight: 600;
}
.th-chip-accent {
  background: rgba(255, 255, 255, 0.24);
  font-weight: 700;
}
@media (max-width: 560px) {
  .tournament-hero {
    padding: 36px 22px 26px;
  }
  .tournament-hero.has-photo {
    min-height: 360px;
    padding: 72px 0 48px;
  }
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
  background: rgba(255, 255, 255, 0.06);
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
/* Classement (07/10/2026) : donnée déjà publique (GET /api/players),
   affichée ici pour donner un repère immédiat sur chaque vignette plutôt
   qu'un simple nom — mêmes couleurs discrètes que .meta sur la fiche
   joueur. */
.chip-rank {
  font-size: 11px;
  color: var(--grey);
  font-variant-numeric: tabular-nums;
}

/* Regroupement par tour (07/10/2026) : un en-tête discret par round plutôt
   qu'une pile plate de matchs sans repère — même esprit que les en-têtes de
   section du reste du site (eyebrow). */
.round-group + .round-group {
  margin-top: 18px;
}
.round-head {
  font-size: 11.5px;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--grey);
  margin-bottom: 8px;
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
/* Statut du match (07/10/2026) : remplace l'ancienne colonne "round" fixe
   (désormais portée par l'en-tête de groupe ci-dessus) — un badge compact
   plutôt qu'un texte plat, codé par couleur comme le reste du site
   (vert = en cours/live, même esprit que .result-chip.win). */
.match-status {
  flex: none;
  width: 72px;
  font-size: 11px;
  font-weight: 700;
  color: var(--grey);
}
.match-status.st-live {
  color: var(--green);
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
.match-score {
  flex: none;
  font-size: 12px;
  font-weight: 700;
  color: var(--ink);
  font-variant-numeric: tabular-nums;
}
.match-date {
  flex: none;
  color: var(--grey);
  font-size: 12px;
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .tournament-hero {
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
}
html.theme-night .tournament-hero.has-photo {
  background-image: linear-gradient(180deg, rgba(7, 21, 45, 0.08) 0%, rgba(7, 21, 45, 0.58) 62%, var(--bg, #0e2247) 100%),
    radial-gradient(130% 160% at 105% -10%, var(--surface-glow) 0%, transparent 55%),
    var(--hero-img);
}
html.theme-night .th-seal {
  box-shadow: inset 0 1px 1px rgba(255, 255, 255, 0.4),
    inset 0 -1px 2px rgba(0, 0, 0, 0.44),
    0 0 0 1px rgba(255, 255, 255, 0.35);
}
html.theme-night .match-status.st-live {
  color: #fff;
}
</style>
