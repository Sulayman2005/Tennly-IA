<script setup>
// Fenêtre « Tu veux voir l'analyse complète ? » (21/11/2026, inspirée de la
// démo Visifoot envoyée) : s'ouvre après l'écran versus sur un match
// verrouillé, AVANT les formules. Uniquement des données réelles :
//  - preuve : précision réelle du modèle (GET /api/stats), masquée si absente ;
//  - liste : les sections qui existent vraiment dans l'analyse complète ;
//  - compte à rebours : date réelle du match.
// Le bouton ouvre ensuite la fenêtre des formules (PaywallModal) via 'unlock'.
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { api } from '@/api/client'

const props = defineProps({
  open: { type: Boolean, default: false },
  match: { type: Object, default: null },
  ctaLabel: { type: String, default: "Débloquer l'analyse complète" },
})
const emit = defineEmits(['close', 'unlock'])

const UNLOCKS = [
  { icon: '🎯', label: 'Probabilité de victoire de chaque joueur' },
  { icon: '📊', label: 'Comparatif sur 6 critères clés' },
  { icon: '📈', label: 'Forme et statistiques des joueurs' },
  { icon: '🤝', label: 'Face-à-face et parcours en carrière' },
  { icon: '💡', label: 'Pourquoi ce pronostic, expliqué' },
  { icon: '✅', label: 'Fiabilité réelle du modèle' },
]

// Preuve réelle : précision du modèle sur 7 jours (ou 90 jours à défaut).
const proof = ref(null)
let proofLoaded = false
async function loadProof() {
  if (proofLoaded) return
  proofLoaded = true
  try {
    const d = await api.get('/api/stats')
    const week = (d.analyzedMatchesLast7Days ?? 0) > 0 && d.successRateLast7Days != null
    const rate = week ? d.successRateLast7Days : d.successRateLast90Days
    const n = week ? d.analyzedMatchesLast7Days : d.analyzedMatchesCount
    if (rate != null && n) {
      proof.value = {
        rate: Number(rate).toFixed(1).replace('.', ',') + ' %',
        n: new Intl.NumberFormat('fr-FR').format(n),
        when: week ? 'ces 7 derniers jours' : 'ces 90 derniers jours',
      }
    }
  } catch {
    proof.value = null
  }
}

// Compte à rebours réel jusqu'au début du match.
const now = ref(Date.now())
let timer = null
watch(
  () => props.open,
  (o) => {
    clearInterval(timer)
    if (o) {
      loadProof()
      now.value = Date.now()
      timer = setInterval(() => (now.value = Date.now()), 30000)
    }
  },
  { immediate: true },
)
onBeforeUnmount(() => clearInterval(timer))

const players = computed(() => (props.match ? `${props.match.playerA.fullName} vs ${props.match.playerB.fullName}` : ''))
const countdown = computed(() => {
  const m = props.match
  if (!m) return null
  if (m.status === 'live') return { label: 'est en cours', value: 'En direct', live: true }
  if (m.status !== 'scheduled') return null
  const diff = new Date(m.scheduledAt).getTime() - now.value
  if (!(diff > 0)) return { label: 'commence', value: 'Très bientôt' }
  const d = Math.floor(diff / 86400000)
  const h = Math.floor((diff % 86400000) / 3600000)
  const min = Math.floor((diff % 3600000) / 60000)
  return { label: 'commence dans', value: d > 0 ? `${d}j ${h}h` : h > 0 ? `${h}h ${min}min` : `${min} min` }
})
</script>

<template>
  <Transition name="us">
    <div v-if="open" class="us-overlay" @click.self="emit('close')">
      <div class="us-sheet" role="dialog" aria-modal="true" aria-labelledby="us-title">
        <button type="button" class="us-close" aria-label="Fermer" @click="emit('close')">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>

        <p v-if="proof" class="us-proof">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M15 7h6v6" /></svg>
          <span><b>{{ proof.rate }}</b> de précision sur {{ proof.n }} matchs {{ proof.when }}</span>
        </p>

        <h2 id="us-title" class="us-title">Tu veux voir l’analyse <b>complète</b> ?</h2>
        <p v-if="match" class="us-sub">{{ players }}</p>

        <div class="us-list">
          <p class="us-list-head">Ce que tu vas débloquer</p>
          <ul>
            <li v-for="(u, i) in UNLOCKS" :key="u.label" :style="{ animationDelay: 0.12 + i * 0.05 + 's' }">
              <svg class="us-lock" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2.5" /><path d="M8 11V8a4 4 0 0 1 8 0v3" /></svg>
              <span class="us-emoji" aria-hidden="true">{{ u.icon }}</span>
              {{ u.label }}
            </li>
          </ul>
        </div>

        <div v-if="countdown" class="us-count" :class="{ live: countdown.live }">
          <span class="us-count-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8" /><path d="M12 9v4l2.5 2.5M9 2h6" /></svg>
          </span>
          <span class="us-count-text">
            <span>{{ players }} {{ countdown.label }}</span>
            <b>{{ countdown.value }}</b>
          </span>
        </div>

        <button type="button" class="us-cta" @click="emit('unlock')">
          {{ ctaLabel }}
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17L17 7M9 7h8v8" /></svg>
        </button>
        <p class="us-fine">Accès immédiat · sans engagement · résiliable à tout moment</p>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
.us-overlay {
  position: fixed;
  inset: 0;
  z-index: 60;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(7, 21, 45, 0.45);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
}
@media (min-width: 640px) {
  .us-overlay {
    align-items: center;
    padding: 20px;
  }
}
.us-sheet {
  position: relative;
  width: 100%;
  max-width: 460px;
  max-height: calc(100vh - 24px);
  overflow-y: auto;
  box-sizing: border-box;
  padding: 22px 20px calc(18px + env(safe-area-inset-bottom));
  border-radius: 28px 28px 0 0;
  background:
    radial-gradient(120% 60% at 100% 0%, rgba(79, 142, 247, 0.16), transparent 60%),
    #0b1b3a;
  color: #fff;
  box-shadow: 0 -20px 60px -20px rgba(0, 0, 0, 0.6), inset 0 0 0 1px rgba(255, 255, 255, 0.06);
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
}
@media (min-width: 640px) {
  .us-sheet {
    border-radius: 28px;
  }
}
.us-close {
  position: absolute;
  top: 14px;
  right: 14px;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.1);
  color: #fff;
  cursor: pointer;
}
.us-close svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.4;
  stroke-linecap: round;
}

/* Preuve réelle (précision du modèle) */
.us-proof {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: fit-content;
  max-width: calc(100% - 48px);
  margin: 2px auto 16px;
  padding: 9px 14px;
  border-radius: 999px;
  background: rgba(43, 212, 127, 0.1);
  box-shadow: inset 0 0 0 1px rgba(43, 212, 127, 0.3);
  font-size: 12px;
  font-weight: 600;
  line-height: 1.3;
  color: rgba(255, 255, 255, 0.88);
  text-align: center;
}
.us-proof b {
  color: #2bd47f;
  font-weight: 800;
}
.us-proof svg {
  flex: none;
  width: 16px;
  height: 16px;
  fill: none;
  stroke: #2bd47f;
  stroke-width: 2.2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.us-title {
  margin: 0;
  padding: 0 18px;
  font-size: clamp(22px, 6.4vw, 26px);
  font-weight: 300;
  line-height: 1.2;
  letter-spacing: -0.02em;
  text-align: center;
}
.us-title b {
  font-weight: 800;
}
.us-sub {
  margin: 8px 0 0;
  font-size: 13px;
  font-weight: 500;
  text-align: center;
  color: #8290a8;
}

/* Liste « ce que tu vas débloquer » */
.us-list {
  margin-top: 18px;
  padding: 14px 16px 6px;
  border-radius: 20px;
  background: rgba(255, 255, 255, 0.04);
  box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.06);
}
.us-list-head {
  margin: 0 0 6px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: #8290a8;
}
.us-list ul {
  margin: 0;
  padding: 0;
  list-style: none;
}
.us-list li {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 0;
  border-top: 1px solid rgba(255, 255, 255, 0.05);
  font-size: 13.5px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.9);
  animation: usItem 0.45s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.us-list li:first-child {
  border-top: 0;
}
@keyframes usItem {
  from { opacity: 0; transform: translateX(-8px); }
  to { opacity: 1; transform: none; }
}
.us-lock {
  flex: none;
  width: 15px;
  height: 15px;
  fill: none;
  stroke: #8290a8;
  stroke-width: 2;
  stroke-linecap: round;
}
.us-emoji {
  flex: none;
  font-size: 15px;
}

/* Compte à rebours réel */
.us-count {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 12px;
  padding: 14px 16px;
  border-radius: 20px;
  background: linear-gradient(135deg, rgba(255, 159, 67, 0.16), rgba(255, 69, 58, 0.08));
  box-shadow: inset 0 0 0 1px rgba(255, 159, 67, 0.25);
}
.us-count-icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  background: rgba(255, 159, 67, 0.16);
}
.us-count-icon svg {
  width: 20px;
  height: 20px;
  fill: none;
  stroke: #ffb066;
  stroke-width: 2;
  stroke-linecap: round;
}
.us-count-text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  font-size: 12.5px;
  font-weight: 600;
  line-height: 1.3;
  color: rgba(255, 255, 255, 0.85);
}
.us-count-text b {
  font-size: 18px;
  font-weight: 800;
  color: #ffb066;
}
.us-count.live .us-count-text b {
  color: #ff6b61;
}

.us-cta {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 56px;
  margin-top: 16px;
  border: 0;
  border-radius: 999px;
  background: #fff;
  color: #07152d;
  font-family: inherit;
  font-size: 15px;
  font-weight: 800;
  cursor: pointer;
  animation: usPulse 2.4s ease-in-out infinite;
}
.us-cta svg {
  position: absolute;
  right: 22px;
  width: 18px;
  height: 18px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.4;
  stroke-linecap: round;
  stroke-linejoin: round;
}
@keyframes usPulse {
  0%, 100% { box-shadow: 0 0 0 0 rgba(255, 255, 255, 0.35); }
  50% { box-shadow: 0 0 0 8px rgba(255, 255, 255, 0); }
}
.us-fine {
  margin: 10px 0 0;
  font-size: 11.5px;
  text-align: center;
  color: #8290a8;
}

/* Apparition : la fenêtre monte du bas */
.us-enter-active,
.us-leave-active {
  transition: opacity 0.3s ease;
}
.us-enter-active .us-sheet,
.us-leave-active .us-sheet {
  transition: transform 0.45s cubic-bezier(0.22, 1, 0.36, 1);
}
.us-enter-from,
.us-leave-to {
  opacity: 0;
}
.us-enter-from .us-sheet,
.us-leave-to .us-sheet {
  transform: translateY(40px);
}
@media (prefers-reduced-motion: reduce) {
  .us-cta,
  .us-list li {
    animation: none;
  }
}
</style>
