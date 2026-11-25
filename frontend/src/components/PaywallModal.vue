<script setup>
import { ref, computed } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { api } from '@/api/client'
import { googleAds } from '@/utils/googleAds'
import TIcon from '@/components/ui/TIcon.vue'

defineProps({
  open: { type: Boolean, default: false },
})
// Gardé pour une fermeture par programme : décision produit (19/09/2026), la
// fenêtre ne se ferme pas sans choisir une formule.
defineEmits(['close'])
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

// 3 formules (17/11/2026). Les codes suivent Plan::$code en base ; les prix
// sont un affichage, le plan Whop relié fixe le montant facturé. `soon` =
// avantage pas encore disponible, affiché comme tel.
const plans = [
  {
    code: 'classique',
    name: 'Classique',
    price: '7,99 €',
    perks: [{ label: 'Le favori et ses chances, sur chaque match' }, { label: 'Les raisons du favori, critère par critère' }],
  },
  {
    code: 'vip',
    name: 'VIP',
    price: '19,99 €',
    badge: 'Recommandé',
    perks: [{ label: 'Tout Classique' }, { label: 'La sélection des grosses cotes', soon: true }],
  },
  {
    code: 'ultra-vip',
    name: 'Ultra VIP',
    price: '49,99 €',
    perks: [{ label: 'Tout VIP' }, { label: '1 mois offert à un ami', soon: true }],
  },
]
// Formule présélectionnée : celle choisie avant connexion (?plan=), sinon Classique.
const selectedCode = ref(plans.some((p) => p.code === route.query.plan) ? route.query.plan : 'classique')
const selectedPlan = computed(() => plans.find((p) => p.code === selectedCode.value))

const startingCheckout = ref(null)
const errorMessage = ref('')

// Renonciation EXPRESSE au droit de rétractation (CGV art. 4, art. L221-28 13°
// du Code de la consommation) : jamais pré-cochée.
const withdrawalWaiverAccepted = ref(false)

// Il faut être connecté avant de payer (CheckoutSessionController). Un
// visiteur est envoyé vers /connexion avec retour sur ce match et
// autoPaywall=1 pour rouvrir cette fenêtre juste après.
function withPlan(path, code) {
  const [base, query = ''] = path.split('?')
  const params = new URLSearchParams(query)
  params.set('plan', code)
  return `${base}?${params.toString()}`
}

async function choosePlan() {
  if (!auth.isAuthenticated) {
    router.push({ name: 'connexion', query: { redirect: withPlan(route.fullPath, selectedCode.value), autoPaywall: '1' } })
    return
  }

  if (!withdrawalWaiverAccepted.value) {
    errorMessage.value = "Coche la case au-dessus du bouton : elle est obligatoire pour un accès immédiat."
    return
  }

  errorMessage.value = ''
  startingCheckout.value = selectedCode.value
  try {
    const { checkoutUrl } = await api.createCheckoutSession(selectedCode.value, route.fullPath, withdrawalWaiverAccepted.value)
    // Relu au retour de Whop (?paiement=reussi) pour la conversion « Achat ».
    googleAds.rememberPendingPurchase(selectedCode.value)
    window.location.href = checkoutUrl
  } catch (e) {
    // 409 = formule pas encore reliée à Whop (message clair renvoyé par le backend).
    errorMessage.value =
      e?.status === 409 && e.message ? e.message : "Le paiement n'a pas pu démarrer. Réessaie dans un instant."
    startingCheckout.value = null
  }
}
</script>

<template>
  <div v-if="open" class="overlay">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="paywall-title">
      <header class="modal-head">
        <p class="lock"><TIcon name="lock" :size="14" />Réservé aux abonnés</p>
        <h2 id="paywall-title">Choisis une formule pour lire l'analyse</h2>
        <p class="sub">Les chances de chaque joueur et leurs raisons, sur tous les matchs ATP et WTA.</p>
      </header>

      <div class="modal-body">
        <p v-if="!auth.isAuthenticated" class="hint">
          Il faut un compte (gratuit) pour s'abonner. Tu le crées à l'étape suivante, puis tu reviens ici.
        </p>

        <div class="plans" role="radiogroup" aria-label="Formules">
          <button
            v-for="p in plans"
            :key="p.code"
            type="button"
            role="radio"
            class="plan"
            :class="{ selected: selectedCode === p.code }"
            :aria-checked="selectedCode === p.code"
            @click="selectedCode = p.code; errorMessage = ''"
          >
            <span class="plan-head">
              <span class="plan-radio" aria-hidden="true"></span>
              <span class="plan-name">{{ p.name }}</span>
              <span v-if="p.badge" class="plan-badge">{{ p.badge }}</span>
              <span class="plan-price">{{ p.price }}<small> / mois</small></span>
            </span>
            <ul class="plan-perks">
              <li v-for="perk in p.perks" :key="perk.label">
                {{ perk.label }}<em v-if="perk.soon" class="soon">bientôt</em>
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

        <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

        <button type="button" class="t-btn t-btn--lime cta" :disabled="Boolean(startingCheckout)" @click="choosePlan()">
          {{
            startingCheckout
              ? 'Redirection vers le paiement…'
              : auth.isAuthenticated
                ? `S'abonner : ${selectedPlan.name}, ${selectedPlan.price} / mois`
                : 'Créer un compte ou se connecter'
          }}
        </button>

        <p class="foot">Sans engagement. Résiliable depuis ton compte, en un clic.</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  z-index: 100;
  display: grid;
  place-items: center;
  padding: 20px;
  background: rgba(7, 21, 45, 0.55);
  overflow-y: auto;
  animation: fade 0.2s ease;
}
@keyframes fade {
  from {
    opacity: 0;
  }
}
.modal {
  width: min(520px, 100%);
  background: var(--paper);
  border-radius: var(--r-panel);
  box-shadow: var(--overlay-shadow);
  animation: rise 0.28s var(--ease-out);
}
@keyframes rise {
  from {
    transform: translateY(12px);
    opacity: 0;
  }
}
.modal-head {
  padding: 24px 24px 18px;
  border-bottom: 2px solid var(--ink);
}
.lock {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin: 0 0 10px;
  font-size: var(--fs-sm);
  font-weight: 700;
  color: var(--ink-2);
}
h2 {
  margin: 0;
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-2xl);
  line-height: 1.05;
  text-transform: uppercase;
}
.sub {
  margin: 10px 0 0;
  color: var(--ink-2);
}
.modal-body {
  padding: 20px 24px 22px;
}
.hint {
  margin: 0 0 16px;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.plans {
  display: flex;
  flex-direction: column;
  border: 1px solid var(--rule-strong);
  border-radius: var(--r-panel);
  overflow: hidden;
}
.plan {
  display: block;
  width: 100%;
  padding: 14px 16px;
  border: none;
  border-bottom: 1px solid var(--rule);
  background: var(--sheet);
  text-align: left;
  cursor: pointer;
  transition: background-color 0.15s ease;
}
.plan:last-child {
  border-bottom: none;
}
.plan:hover {
  background: var(--sunk);
}
.plan.selected {
  background: var(--lime-soft);
}
.plan-head {
  display: flex;
  align-items: center;
  gap: 10px;
}
.plan-radio {
  flex: none;
  width: 18px;
  height: 18px;
  border: 1.5px solid var(--ink-3);
  border-radius: 50%;
}
.plan.selected .plan-radio {
  border-color: var(--ink);
  background: radial-gradient(circle, var(--ink) 0 4px, transparent 4.5px);
}
.plan-name {
  font-weight: 750;
  font-size: var(--fs-lg);
}
.plan-badge {
  padding: 0 6px;
  border-radius: 3px;
  background: var(--ink);
  color: var(--paper);
  font-size: var(--fs-xs);
  font-weight: 700;
}
.plan-price {
  margin-left: auto;
  font-stretch: 80%;
  font-weight: 800;
  font-size: var(--fs-lg);
}
.plan-price small {
  font-stretch: 100%;
  font-weight: 500;
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
.plan-perks {
  margin: 6px 0 0 28px;
  padding: 0;
  list-style: none;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.plan-perks li + li {
  margin-top: 2px;
}
.soon {
  margin-left: 6px;
  padding: 0 5px;
  border: 1px solid var(--rule-strong);
  border-radius: 3px;
  font-style: normal;
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
.waiver {
  display: flex;
  gap: 10px;
  margin-top: 16px;
  font-size: var(--fs-sm);
  color: var(--ink-2);
  cursor: pointer;
}
.waiver input {
  flex: none;
  width: 18px;
  height: 18px;
  margin: 1px 0 0;
  accent-color: var(--ink);
}
.waiver a {
  text-decoration: underline;
  text-underline-offset: 2px;
}
.error {
  margin: 14px 0 0;
  padding: 10px 12px;
  border-radius: var(--r-control);
  background: #f8e4e1;
  color: var(--bad);
  font-size: var(--fs-sm);
  font-weight: 600;
}
.cta {
  width: 100%;
  margin-top: 16px;
  min-height: 48px;
}
.foot {
  margin: 12px 0 0;
  text-align: center;
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
</style>
