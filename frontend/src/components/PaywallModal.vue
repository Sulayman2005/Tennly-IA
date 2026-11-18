<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { api } from '@/api/client'

defineProps({
  open: { type: Boolean, default: false },
})
const emit = defineEmits(['close'])
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

// 3 formules (17/11/2026, décision produit) -- les codes doivent rester
// synchronisés avec Plan::$code en base (voir backend/migrations/
// Version20261117100000.php). Les prix sont un simple affichage : c'est le
// plan Whop relié à chaque formule qui fixe le montant réellement facturé.
// `soon` marque un avantage pas encore disponible dans l'app : affiché
// honnêtement comme "bientôt" tant qu'il n'existe pas.
const plans = [
  {
    code: 'vip',
    name: 'VIP',
    price: '19,99 €',
    badge: 'Recommandé',
    perks: [
      { label: 'Le favori de chaque match' },
      { label: 'Probabilités, radar et facteurs détaillés' },
      { label: 'La sélection des grosses cotes', soon: true },
    ],
  },
  {
    code: 'ultra-vip',
    name: 'Ultra VIP',
    price: '49,99 €',
    perks: [
      { label: 'Tout VIP' },
      { label: '1 mois de Tennly offert à un ami', soon: true },
    ],
  },
]
// Formule présélectionnée : celle choisie avant de se connecter (?plan=...,
// voir choosePlan), sinon Classique.
const selectedCode = ref(plans.some((p) => p.code === route.query.plan) ? route.query.plan : 'vip')
const selectedPlan = computed(() => plans.find((p) => p.code === selectedCode.value))

const startingCheckout = ref(null)
const errorMessage = ref('')

// Case à cocher obligatoire (CGV article 4) : l'abonnement donne un accès
// immédiat, donc la loi (art. L221-28 13° du Code de la consommation)
// exige une renonciation EXPRESSE au droit de rétractation de 14 jours pour
// pouvoir l'écarter légalement — pas de case pré-cochée, jamais implicite.
const withdrawalWaiverAccepted = ref(false)

/**
 * Migration Stripe -> Whop (fin septembre 2026) : il faut désormais être
 * connecté AVANT de payer (voir CheckoutSessionController côté backend, qui
 * exige à nouveau ROLE_USER). Un visiteur non connecté qui choisit une
 * formule est renvoyé vers /connexion avec un retour automatique sur ce
 * même match (?redirect=..., mécanisme déjà utilisé par router/index.js
 * pour /profil et les routes admin) plutôt que vers le paiement — il lui
 * suffira de recliquer sur sa formule une fois connecté.
 *
 * Ancien comportement (décision produit du 03/09/2026, désormais révolu) :
 * le paiement démarrait directement même sans connexion, Stripe Checkout
 * collectant lui-même l'email du payeur (composant PostPaymentModal.vue
 * devenu mort à cette migration, supprimé le 03/11/2026).
 */
// Ajoute ?plan=<code> au chemin de retour pour retrouver la formule choisie
// après connexion/inscription.
function withPlan(path, code) {
  const [base, query = ''] = path.split('?')
  const params = new URLSearchParams(query)
  params.set('plan', code)
  return `${base}?${params.toString()}`
}

async function choosePlan() {
  if (!auth.isAuthenticated) {
    // autoPaywall=1 (03/11/2026, sur demande explicite "renvoie directement
    // sur la page de paiement et pas sur la page se connecter encore") :
    // signale à ConnexionView puis à MatchDetailView qu'il faut rouvrir ce
    // popup tout de suite après connexion/inscription, sans repasser par le
    // popup "débloquer l'analyse" ni l'écran versus -- voir ces deux fichiers
    // pour la suite du mécanisme. La case de renonciation au droit de
    // rétractation reste quand même à cocher manuellement ensuite (jamais
    // pré-cochée, voir withdrawalWaiverAccepted plus haut) : on accélère le
    // parcours, on ne saute jamais une étape légale.
    router.push({ name: 'connexion', query: { redirect: withPlan(route.fullPath, selectedCode.value), autoPaywall: '1' } })
    return
  }

  if (!withdrawalWaiverAccepted.value) {
    errorMessage.value = 'Coche la case ci-dessous pour continuer — elle est obligatoire pour un accès immédiat.'
    return
  }

  errorMessage.value = ''
  startingCheckout.value = selectedCode.value
  try {
    const { checkoutUrl } = await api.createCheckoutSession(selectedCode.value, route.fullPath, withdrawalWaiverAccepted.value)
    window.location.href = checkoutUrl
  } catch (e) {
    // 409 = formule pas encore reliée à Whop (message clair renvoyé par le backend).
    errorMessage.value = e?.status === 409 && e.message ? e.message : 'Impossible de démarrer le paiement pour le moment.'
    startingCheckout.value = null
  }
}

// Preuve de confiance (18/11/2026) : taux de réussite RÉEL du modèle, lu dans
// GET /api/stats (jamais un chiffre saisi à la main). Rien n'est affiché si
// l'API ne répond pas ou n'a pas encore assez de matchs.
const reliability = ref(null)
onMounted(async () => {
  // Priorité : taux de réussite RÉEL quand le modèle est confiant (proba
  // >= 70 %), calculé comme sur l'accueil à partir de /api/model-reliability.
  try {
    const data = await api.get('/api/model-reliability')
    const buckets = (data.calibrationBuckets ?? []).filter((b) => b.rangeMin >= 0.7 && b.sampleSize > 0)
    const count = buckets.reduce((acc, b) => acc + b.sampleSize, 0)
    if (count >= 50) {
      const rate = buckets.reduce((acc, b) => acc + b.sampleSize * b.actualWinRate, 0) / count
      reliability.value = {
        rate: (rate <= 1 ? rate * 100 : rate).toLocaleString('fr-FR', { maximumFractionDigits: 1 }),
        label: `de réussite quand l'IA est confiante · ${count.toLocaleString('fr-FR')} matchs`,
      }
      return
    }
  } catch {
    // on retombe sur le taux global ci-dessous
  }
  try {
    const d = await api.get('/api/stats')
    if (d?.successRateLast90Days != null && (d.analyzedMatchesCount ?? 0) > 0) {
      reliability.value = {
        rate: Number(d.successRateLast90Days).toLocaleString('fr-FR', { maximumFractionDigits: 1 }),
        label: `de favoris justes sur 90 jours · ${Number(d.analyzedMatchesCount).toLocaleString('fr-FR')} matchs analysés`,
      }
    }
  } catch {
    reliability.value = null
  }
})
</script>

<template>
  <!-- Refonte 18/11/2026 ("plus de trust", style Apple du reste du site) :
       feuille blanche épurée, titre bleu nuit, preuve chiffrée réelle,
       formules claires (VIP encadrée), bouton bleu nuit et rangée de
       garanties (paiement sécurisé, sans engagement, accès immédiat — toutes
       conformes aux CGV). Toujours impossible à fermer sans choisir. -->
  <div v-if="open" class="overlay">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="pw-title">
      <header class="pw-head">
        <span class="pw-lock" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5" stroke="currentColor" stroke-width="1.8"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </span>
        <h3 id="pw-title">Débloque l'analyse complète</h3>
        <p>Probabilités détaillées, comparatif des facteurs et analyse IA de ce match.</p>

        <RouterLink v-if="reliability" to="/fiabilite" class="pw-proof">
          <b>{{ reliability.rate }} %</b>
          <span>{{ reliability.label }}</span>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 6l6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </RouterLink>
      </header>

      <div class="modal-body">
        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>

        <div class="plans" role="radiogroup" aria-label="Choisis ta formule">
          <button
            v-for="p in plans"
            :key="p.code"
            type="button"
            role="radio"
            class="plan"
            :class="{ selected: selectedCode === p.code, recommended: Boolean(p.badge) }"
            :aria-checked="selectedCode === p.code"
            @click="selectedCode = p.code; errorMessage = ''"
          >
            <span v-if="p.badge" class="plan-badge">{{ p.badge }}</span>
            <span class="plan-head">
              <span class="plan-radio" aria-hidden="true">
                <svg v-if="selectedCode === p.code" width="12" height="12" viewBox="0 0 24 24" fill="none"><path d="M5 12.5l4.2 4.2L19 7" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
              </span>
              <span class="plan-name">{{ p.name }}</span>
              <span class="plan-price">{{ p.price }}<small>/mois</small></span>
            </span>
            <ul class="plan-perks">
              <li v-for="perk in p.perks" :key="perk.label">
                {{ perk.label }}<em v-if="perk.soon" class="soon">Bientôt</em>
              </li>
            </ul>
          </button>
        </div>

        <label v-if="auth.isAuthenticated" class="waiver">
          <input v-model="withdrawalWaiverAccepted" type="checkbox" />
          <span>
            Je demande l'exécution immédiate de mon abonnement et je renonce en conséquence à mon droit de rétractation
            de 14 jours (<RouterLink to="/cgv">voir les CGV</RouterLink>).
          </span>
        </label>

        <button class="plan-cta" :disabled="Boolean(startingCheckout)" @click="choosePlan()">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5" stroke="currentColor" stroke-width="2"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
          {{
            startingCheckout
              ? 'Redirection vers le paiement…'
              : auth.isAuthenticated
                ? `Continuer · ${selectedPlan.name} ${selectedPlan.price}/mois`
                : 'Se connecter pour continuer'
          }}
        </button>
        <p v-if="!auth.isAuthenticated" class="login-hint">
          Création de compte gratuite. Tu ne paies qu'au moment de valider ta formule.
        </p>

        <ul class="trust">
          <li>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3l7 3v5.5c0 4.3-3 8.1-7 9.5-4-1.4-7-5.2-7-9.5V6l7-3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8.8 12.2l2.2 2.2 4.3-4.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span>Paiement sécurisé<small>via Whop</small></span>
          </li>
          <li>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="1.8"/><path d="M12 7.5V12l3 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
            <span>Sans engagement<small>résiliable à tout moment</small></span>
          </li>
          <li>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M13 3L5 13.5h6L10 21l8-10.5h-6L13 3z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
            <span>Accès immédiat<small>dès le paiement validé</small></span>
          </li>
        </ul>
        <p class="foot">Tennly ne stocke jamais tes coordonnées bancaires.</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 50;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  overflow-y: auto;
  box-sizing: border-box;
  background: rgba(7, 21, 45, 0.35);
  backdrop-filter: blur(14px) saturate(1.2);
  -webkit-backdrop-filter: blur(14px) saturate(1.2);
}
@keyframes modalIn {
  from { opacity: 0; transform: translateY(16px) scale(0.98); }
  to { opacity: 1; transform: none; }
}
.modal {
  position: relative;
  width: 100%;
  max-width: 440px;
  max-height: calc(100vh - 40px);
  margin: auto;
  overflow-y: auto;
  overflow-x: hidden;
  box-sizing: border-box;
  border-radius: 28px;
  background: #fff;
  color: #07152d;
  box-shadow: 0 40px 80px -30px rgba(7, 21, 45, 0.45), 0 0 0 1px rgba(7, 21, 45, 0.04);
  animation: modalIn 0.35s cubic-bezier(0.16, 1, 0.3, 1) both;
}
@media (prefers-reduced-motion: reduce) {
  .modal { animation: none; }
}

/* En-tête */
.pw-head {
  padding: 30px 26px 6px;
  text-align: center;
}
.pw-lock {
  display: inline-grid;
  place-items: center;
  width: 46px;
  height: 46px;
  border-radius: 14px;
  background: #07152d;
  color: #fff;
  margin-bottom: 14px;
}
.pw-head h3 {
  margin: 0;
  font-size: 24px;
  line-height: 1.15;
  font-weight: 800;
  letter-spacing: -0.025em;
  text-wrap: balance;
}
.pw-head > p {
  margin: 8px auto 0;
  max-width: 320px;
  font-size: 14px;
  line-height: 1.45;
  color: #5f6b80;
}
.pw-proof {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 18px 0 0;
  padding: 11px 14px;
  border-radius: 14px;
  background: #f5f5f7;
  color: #07152d;
  text-align: left;
  text-decoration: none;
  transition: background 0.15s ease;
}
.pw-proof:hover { background: #eef0f4; }
.pw-proof b {
  font-size: 18px;
  font-weight: 800;
  letter-spacing: -0.02em;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.pw-proof span {
  flex: 1;
  font-size: 12.5px;
  line-height: 1.35;
  color: #5f6b80;
}
.pw-proof svg { color: #8290a8; flex: none; }

/* Corps */
.modal-body {
  padding: 20px 22px 24px;
}
.plans {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-bottom: 16px;
}
.plan {
  position: relative;
  display: block;
  width: 100%;
  padding: 15px 16px 14px;
  border-radius: 18px;
  border: 1.5px solid #e3e6ec;
  background: #fff;
  color: #07152d;
  font: inherit;
  text-align: left;
  cursor: pointer;
  transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}
.plan:hover { border-color: #c4cad6; }
.plan:focus-visible { outline: 3px solid rgba(7, 21, 45, 0.25); outline-offset: 2px; }
.plan.recommended {
  border: 2px solid #07152d;
  box-shadow: 0 18px 34px -24px rgba(7, 21, 45, 0.6);
}
.plan.selected {
  border: 2px solid #07152d;
  background: #f7f8fb;
}
.plan-badge {
  position: absolute;
  top: -10px;
  right: 16px;
  padding: 3px 10px;
  border-radius: 999px;
  background: #07152d;
  color: #fff;
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}
.plan-head {
  display: flex;
  align-items: center;
  gap: 11px;
}
.plan-radio {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  flex: none;
  border-radius: 50%;
  border: 1.5px solid #c4cad6;
  transition: background 0.15s ease, border-color 0.15s ease;
}
.plan.selected .plan-radio {
  border-color: #07152d;
  background: #07152d;
}
.plan-name {
  font-size: 17px;
  font-weight: 800;
  letter-spacing: -0.01em;
}
.plan-price {
  margin-left: auto;
  font-size: 18px;
  font-weight: 800;
  letter-spacing: -0.02em;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.plan-price small {
  margin-left: 2px;
  font-size: 12px;
  font-weight: 600;
  color: #8290a8;
}
.plan-perks {
  list-style: none;
  margin: 9px 0 0 33px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.plan-perks li {
  position: relative;
  padding-left: 18px;
  font-size: 13px;
  line-height: 1.4;
  color: #3a4558;
  font-weight: 500;
}
.plan-perks li::before {
  content: '';
  position: absolute;
  left: 0;
  top: 4px;
  width: 11px;
  height: 7px;
  border-left: 2px solid #07152d;
  border-bottom: 2px solid #07152d;
  transform: rotate(-45deg);
}
.soon {
  margin-left: 6px;
  padding: 1px 7px;
  border-radius: 999px;
  background: #f0f2f6;
  font-size: 10.5px;
  font-style: normal;
  font-weight: 700;
  color: #5f6b80;
  vertical-align: 1px;
  white-space: nowrap;
}

/* Bouton principal */
.plan-cta {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  width: 100%;
  min-height: 54px;
  padding: 14px 18px;
  border: none;
  border-radius: 16px;
  background: #07152d;
  color: #fff;
  font: inherit;
  font-size: 15.5px;
  font-weight: 700;
  letter-spacing: -0.005em;
  cursor: pointer;
  box-shadow: 0 14px 28px -16px rgba(7, 21, 45, 0.7);
  transition: transform 0.15s ease, opacity 0.15s ease;
}
.plan-cta:hover:not(:disabled) { transform: translateY(-1px); }
.plan-cta:active:not(:disabled) { transform: scale(0.99); }
.plan-cta:disabled { opacity: 0.6; cursor: not-allowed; }
.login-hint {
  margin: 10px 0 0;
  text-align: center;
  font-size: 12.5px;
  color: #5f6b80;
}

/* Garanties */
.trust {
  list-style: none;
  margin: 20px 0 0;
  padding: 16px 0 0;
  border-top: 1px solid #eceef2;
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
}
.trust li {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  text-align: center;
  color: #07152d;
}
.trust svg { color: #07152d; }
.trust span {
  font-size: 12px;
  font-weight: 700;
  line-height: 1.25;
}
.trust small {
  display: block;
  margin-top: 2px;
  font-size: 11px;
  font-weight: 500;
  color: #8290a8;
}
.foot {
  margin: 14px 0 0;
  text-align: center;
  font-size: 11.5px;
  color: #8290a8;
}

/* Case légale */
.waiver {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-bottom: 14px;
  padding: 12px 14px;
  border-radius: 14px;
  background: #f5f5f7;
  font-size: 11.5px;
  line-height: 1.5;
  color: #5f6b80;
}
.waiver input {
  flex: none;
  margin-top: 2px;
  accent-color: #07152d;
}
.waiver :deep(a) {
  color: #07152d;
  font-weight: 600;
  text-decoration: underline;
}
.error {
  margin: 0 0 14px;
  padding: 10px 14px;
  border-radius: 12px;
  background: #fff1f0;
  color: #c4291c;
  font-size: 13px;
}

@media (max-width: 560px) {
  .overlay { padding: 12px; }
  .pw-head { padding: 26px 20px 4px; }
  .pw-head h3 { font-size: 22px; }
  .modal-body { padding: 18px 16px 22px; }
}
</style>
