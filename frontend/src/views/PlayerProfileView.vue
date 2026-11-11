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

// Palmarès par surface (07/10/2026, refonte "plus premium") : wins_*/losses_*
// par surface existent déjà dans player_career_stats (voir
// PlayerCareerStatsController) mais n'étaient affichés nulle part — trois
// barres victoires/défaites plutôt que le seul total global ci-dessus.
// Carpet exclu (surface quasi disparue du circuit actuel, jamais montrée
// ailleurs sur le site — voir surfaceLabel()) pour ne pas gonfler la carte
// d'une ligne qui ne parlera à personne.
const careerSurfaces = computed(() => {
  const c = career.value
  if (!c) return []
  const rows = [
    { key: 'hard', label: 'Dur', wins: c.wins_hard, losses: c.losses_hard },
    { key: 'clay', label: 'Terre', wins: c.wins_clay, losses: c.losses_clay },
    { key: 'grass', label: 'Gazon', wins: c.wins_grass, losses: c.losses_grass },
  ]
  return rows
    .filter((r) => r.wins != null && r.losses != null && r.wins + r.losses > 0)
    .map((r) => ({ ...r, total: r.wins + r.losses, pct: Math.round((r.wins / (r.wins + r.losses)) * 100) }))
})

// Statistiques de service carrière (07/10/2026) : first_in_pct/first_won_pct/
// second_won_pct/bp_saved_pct existent déjà côté API, jamais affichés avant
// cette refonte — à ne pas confondre avec le "Profil de jeu" plus haut
// (serve_score/return_score de player_snapshot, une comparaison relative) :
// ici, de vrais pourcentages de carrière.
const careerServe = computed(() => {
  const c = career.value
  if (!c) return null
  const stats = [
    { key: 'first_in_pct', label: '1res balles passées' },
    { key: 'first_won_pct', label: 'Points gagnés sur 1re balle' },
    { key: 'second_won_pct', label: 'Points gagnés sur 2e balle' },
    { key: 'bp_saved_pct', label: 'Balles de break sauvées' },
  ]
    .filter((s) => c[s.key] != null)
    .map((s) => ({ ...s, value: c[s.key] }))
  return stats.length ? stats : null
})

const careerSpanLabel = computed(() => {
  const c = career.value
  if (!c?.span_first || !c?.span_last) return null
  return c.span_first === c.span_last ? `Depuis ${c.span_first}` : `${c.span_first} – ${c.span_last}`
})

// Forme du moment (07/10/2026, refonte "plus premium") : player_snapshot
// alimente déjà le radar comparatif et le modèle de prédiction en interne
// (voir le docstring de PlayerSnapshotController côté backend) mais aucun
// de ces vrais chiffres n'était jusqu'ici affiché sur la fiche joueur,
// hormis serve_score/return_score déjà utilisés ci-dessus pour
// strengthsWeaknesses. Unités exactes (voir
// ml-service/import_upcoming_matches.py) : momentum = variation de points
// Elo sur les 8 derniers matchs (N_MOMENTUM_MATCHES) ; recent_form/
// upset_rate/winrate_vs_* = taux de victoire (0–1) ; days_rest = jours ;
// fatigue_minutes = minutes jouées sur les 10 derniers jours
// (FATIGUE_WINDOW_DAYS). upset_rate/winrate_vs_* peuvent être absents (calcul
// qui exige au moins 3 matchs du type concerné, voir le script Python) —
// jamais remplacés par une estimation.
const momentumLabel = computed(() => {
  const m = snapshot.value?.momentum
  if (m == null) return null
  const rounded = Math.round(m)
  return { value: rounded, positive: rounded >= 0, text: `${rounded >= 0 ? '+' : ''}${rounded} pts Elo sur ses 8 derniers matchs` }
})
const recentFormPct = computed(() => {
  const f = snapshot.value?.recent_form
  return f == null ? null : Math.round(f * 100)
})
const daysRestLabel = computed(() => {
  const d = snapshot.value?.days_rest
  if (d == null) return null
  return d <= 1 ? "Entré en jeu aujourd'hui/hier" : `${Math.round(d)} jours de repos`
})
const fatigueLabel = computed(() => {
  const m = snapshot.value?.fatigue_minutes
  return m == null ? null : `${Math.round(m)} min jouées (10 derniers jours)`
})
const upsetRatePct = computed(() => {
  const u = snapshot.value?.upset_rate
  return u == null ? null : Math.round(u * 100)
})
const handMatchups = computed(() => {
  const s = snapshot.value
  if (!s) return []
  const rows = [
    { key: 'winrate_vs_left', label: 'Face aux gauchers', value: s.winrate_vs_left },
    { key: 'winrate_vs_right', label: 'Face aux droitiers', value: s.winrate_vs_right },
  ]
  return rows.filter((r) => r.value != null).map((r) => ({ ...r, pct: Math.round(r.value * 100) }))
})
const hasFormCard = computed(
  () => Boolean(momentumLabel.value || recentFormPct.value != null || daysRestLabel.value || fatigueLabel.value || upsetRatePct.value != null || handMatchups.value.length),
)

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

      <!-- Forme du moment (07/10/2026, refonte "plus premium") : mêmes
           données que le radar comparatif interne, affichées ici pour la
           première fois sous forme de petites tuiles chiffrées. Chaque
           tuile est indépendamment optionnelle (upset_rate/winrate_vs_*
           peuvent manquer, voir script) pour ne jamais afficher une case
           vide. -->
      <div v-if="hasFormCard" class="card">
        <h3>Forme du moment</h3>
        <p class="profile-sub">Dynamique récente, calculée sur les vrais matchs déjà joués.</p>
        <div class="form-tiles">
          <div v-if="momentumLabel" class="form-tile">
            <span class="form-tile-value" :class="momentumLabel.positive ? 'up' : 'down'">{{ momentumLabel.value >= 0 ? '+' : '' }}{{ momentumLabel.value }}</span>
            <span class="form-tile-label">Points Elo sur ses 8 derniers matchs</span>
          </div>
          <div v-if="recentFormPct != null" class="form-tile">
            <span class="form-tile-value">{{ recentFormPct }}%</span>
            <span class="form-tile-label">Victoires sur ses matchs récents</span>
          </div>
          <div v-if="daysRestLabel" class="form-tile">
            <span class="form-tile-value">{{ Math.round(snapshot.days_rest) }}<small>j</small></span>
            <span class="form-tile-label">Repos depuis son dernier match</span>
          </div>
          <div v-if="fatigueLabel" class="form-tile">
            <span class="form-tile-value">{{ Math.round(snapshot.fatigue_minutes) }}<small>min</small></span>
            <span class="form-tile-label">Jouées sur les 10 derniers jours</span>
          </div>
          <div v-if="upsetRatePct != null" class="form-tile">
            <span class="form-tile-value">{{ upsetRatePct }}%</span>
            <span class="form-tile-label">Victoires contre un adversaire mieux classé</span>
          </div>
          <div v-for="h in handMatchups" :key="h.key" class="form-tile">
            <span class="form-tile-value">{{ h.pct }}%</span>
            <span class="form-tile-label">{{ h.label }}</span>
          </div>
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

        <!-- Par surface (07/10/2026) : wins_*/losses_* par surface, jamais
             montrés avant cette refonte — trois barres victoires sur le
             même langage visuel que .profile-bars plus haut. -->
        <div v-if="careerSurfaces.length" class="career-surfaces">
          <div v-for="s in careerSurfaces" :key="s.key" class="profile-bar-row">
            <div class="pb-label">
              <span>{{ s.label }}</span>
              <b>{{ s.wins }}V · {{ s.losses }}D</b>
            </div>
            <div class="pb-track">
              <div class="pb-fill accent" :style="{ width: s.pct + '%' }"></div>
            </div>
          </div>
        </div>

        <!-- Statistiques de service (07/10/2026) : first_in_pct/
             first_won_pct/second_won_pct/bp_saved_pct, jamais montrés
             avant cette refonte. -->
        <div v-if="careerServe" class="career-serve">
          <div v-for="s in careerServe" :key="s.key" class="serve-stat">
            <span class="serve-stat-value">{{ s.value }}%</span>
            <span class="serve-stat-label">{{ s.label }}</span>
          </div>
        </div>

        <div v-if="careerSpanLabel" class="career-span">{{ careerSpanLabel }}</div>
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

/* -- Forme du moment -- */
.form-tiles {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 14px;
}
.form-tile {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 12px 14px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.06);
}
.form-tile-value {
  font-size: 20px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.01em;
  color: var(--ink);
}
.form-tile-value small {
  font-size: 13px;
  font-weight: 700;
  margin-left: 1px;
}
.form-tile-value.up {
  color: var(--green);
}
.form-tile-value.down {
  color: var(--red);
}
.form-tile-label {
  font-size: 11.5px;
  color: var(--grey);
  line-height: 1.35;
}

/* -- Palmarès carrière -- */
.career-row {
  display: flex;
  align-items: center;
  gap: 24px;
  flex-wrap: wrap;
}
.career-surfaces {
  display: flex;
  flex-direction: column;
  gap: 12px;
  margin-top: 20px;
  padding-top: 18px;
  border-top: 1px solid var(--line);
}
.career-serve {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 12px;
  margin-top: 18px;
  padding-top: 18px;
  border-top: 1px solid var(--line);
}
.serve-stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.serve-stat-value {
  font-size: 18px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: var(--ink);
}
.serve-stat-label {
  font-size: 11px;
  color: var(--grey);
  line-height: 1.3;
}
.career-span {
  margin-top: 16px;
  font-size: 12px;
  color: var(--grey);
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
  background: rgba(255, 255, 255, 0.06);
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
  background: rgba(52, 199, 89, 0.16);
  color: #5fe08a;
}
.result-chip.loss {
  background: rgba(255, 69, 58, 0.16);
  color: #ff7b72;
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
