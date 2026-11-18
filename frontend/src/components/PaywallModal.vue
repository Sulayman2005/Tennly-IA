<script setup>
import { ref, computed } from 'vue'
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
    code: 'classique',
    name: 'Classique',
    price: '7,99 €',
    perks: [{ label: 'Le favori de chaque match' }, { label: 'Probabilités, radar et facteurs détaillés' }],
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
    perks: [
      { label: 'Tout VIP (classique + grosses cotes)' },
      { label: '1 mois de Tennly offert à un ami', soon: true },
    ],
  },
]
// Formule présélectionnée : celle choisie avant de se connecter (?plan=...,
// voir choosePlan), sinon Classique.
const selectedCode = ref(plans.some((p) => p.code === route.query.plan) ? route.query.plan : 'classique')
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
</script>

<template>
  <!-- Croix + fermeture au clic extérieur retirées (19/09/2026, sur demande
       explicite "je veux la même chose que débloque l'analyse") : ce popup
       doit se comporter comme l'annonce "Débloque l'analyse complète" dans
       MatchDetailView.vue — impossible à fermer sans choisir une formule
       (le composant garde son emit('close') défini au cas où un futur appel
       voudrait le fermer par programme, mais plus aucun contrôle dans ce
       template n'en déclenche l'émission). -->
  <div v-if="open" class="overlay">
    <div class="modal">

      <!-- Bandeau "hero" sombre (même dégradé --green/--green2 + halo que
           MatchCard.vue / MatchDetailView.vue) : la popup qui invite à
           payer mérite le même effet "wow" que le reste de la page match
           plutôt que le bloc de texte plat qu'elle avait avant, tandis que
           le corps (formules, case CGV) reste sur fond clair pour que les
           mentions légales restent parfaitement lisibles. -->
      <div class="modal-hero">
        <span class="lock-tag">🔒 Contenu réservé aux abonnés</span>
        <h3>Débloquez l'analyse complète de ce match</h3>
        <p>Probabilités détaillées, comparatif des facteurs et analyse IA complète — débloque ton accès pour continuer.</p>
      </div>

      <div class="modal-body">
        <p v-if="!auth.isAuthenticated" class="login-hint">
          Connecte-toi ou crée un compte pour continuer — c'est gratuit, tu ne
          paies qu'au moment de choisir une formule.
        </p>
        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
        <!-- 3 formules (17/11/2026) : on choisit une carte, puis un seul bouton. -->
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
              <span class="plan-radio" aria-hidden="true"></span>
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
        <button class="plan-cta" :disabled="Boolean(startingCheckout)" @click="choosePlan()">
          {{
            startingCheckout
              ? 'Redirection…'
              : auth.isAuthenticated
                ? `S'abonner · ${selectedPlan.name} ${selectedPlan.price}/mois`
                : 'Se connecter pour continuer'
          }}
        </button>

        <label v-if="auth.isAuthenticated" class="waiver">
          <input v-model="withdrawalWaiverAccepted" type="checkbox" />
          <!-- Texte regroupé dans un seul <span> (19/09/2026, correctif) :
               le conteneur .waiver est en display:flex — laissé tel quel,
               le texte brut + le <RouterLink> au milieu formaient plusieurs
               "flex items" séparés au lieu d'un seul paragraphe, ce qui
               cassait le retour à la ligne naturel et faisait rétrécir le
               lien "voir les CGV" sur plusieurs lignes verticales. Un seul
               <span> autour de tout le texte règle ça : la case à cocher et
               ce span sont les deux seuls enfants flex. -->
          <span>
            Je demande l'exécution immédiate de mon abonnement et je renonce en conséquence à mon droit de rétractation
            de 14 jours (<RouterLink to="/cgv">voir les CGV</RouterLink>).
          </span>
        </label>

        <div class="foot">Résiliable à tout moment en un clic. Aucun engagement caché.</div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  background: rgba(7, 21, 45, 0.56);
  backdrop-filter: blur(3px);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
  overflow-y: auto;
  z-index: 50;
  box-sizing: border-box;
}

@keyframes modalIn {
  from {
    opacity: 0;
    transform: translateY(14px) scale(0.98);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}
.modal {
  background: var(--card);
  border-radius: 24px;
  max-width: 520px;
  width: 100%;
  max-height: calc(100vh - 40px);
  overflow-y: auto;
  overflow-x: hidden;
  position: relative;
  box-sizing: border-box;
  margin: auto;
  box-shadow: 0 32px 64px -20px rgba(7, 21, 45, 0.45);
  animation: modalIn 0.32s cubic-bezier(0.16, 1, 0.3, 1) both;
}
@media (prefers-reduced-motion: reduce) {
  .modal {
    animation: none;
  }
}


/* Même traitement visuel "wow" que MatchCard.vue / .face-off
   (MatchDetailView.vue) : dégradé teal → vert profond avec un halo lime en
   irradiation depuis le haut, plutôt que le bandeau de texte plat que cette
   popup avait avant. */
.modal-hero {
  position: relative;
  overflow: hidden;
  isolation: isolate;
  padding: 30px 32px 26px;
  color: #fff;
  background:
    radial-gradient(130% 160% at 50% -20%, rgba(130, 144, 168, 0.28) 0%, transparent 60%),
    linear-gradient(135deg, var(--green), var(--green2));
}
.modal-hero h3 {
  margin: 0 0 8px;
  font-size: 21px;
  font-weight: 800;
  letter-spacing: -0.01em;
}
.modal-hero p {
  margin: 0;
  font-size: 13.5px;
  line-height: 1.5;
  color: rgba(255, 255, 255, 0.82);
}
.lock-tag {
  display: inline-flex;
  align-items: center;
  background: rgba(255, 255, 255, 0.16);
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  padding: 5px 12px;
  border-radius: 999px;
  margin-bottom: 14px;
}

.modal-body {
  padding: 28px 32px 32px;
}

.login-hint {
  background: rgba(12, 33, 72, 0.06);
  color: var(--green);
  border: 1px solid rgba(12, 33, 72, 0.14);
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 12.5px;
  font-weight: 600;
  line-height: 1.5;
  margin-bottom: 16px;
}

/* 3 formules (17/11/2026) : cartes sélectionnables + un seul bouton. */
.plans {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 4px 0 14px;
}
.plan {
  position: relative;
  display: block;
  width: 100%;
  text-align: left;
  padding: 14px 16px;
  border-radius: 16px;
  border: 1.5px solid var(--line);
  background: transparent;
  color: var(--ink);
  font: inherit;
  cursor: pointer;
  transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}
.plan:hover {
  border-color: rgba(130, 144, 168, 0.5);
}
.plan.selected {
  border-color: var(--lime);
  background: linear-gradient(180deg, rgba(130, 144, 168, 0.1), transparent 70%);
  box-shadow: 0 14px 28px -18px rgba(130, 144, 168, 0.6);
}
.plan:focus-visible {
  outline: 2px solid var(--lime);
  outline-offset: 2px;
}
.plan-badge {
  position: absolute;
  top: -9px;
  right: 14px;
  padding: 3px 10px;
  border-radius: 999px;
  background: var(--lime);
  color: #07152d;
  font-size: 10.5px;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}
.plan-head {
  display: flex;
  align-items: center;
  gap: 10px;
}
.plan-radio {
  width: 18px;
  height: 18px;
  flex: none;
  border-radius: 50%;
  border: 2px solid var(--grey);
}
.plan.selected .plan-radio {
  border-color: var(--lime);
  background: radial-gradient(circle, var(--lime) 0 45%, transparent 50%);
}
.plan-name {
  flex: 1;
  font-size: 15px;
  font-weight: 800;
}
.plan-price {
  font-size: 18px;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}
.plan-price small {
  font-size: 11.5px;
  font-weight: 600;
  color: var(--grey);
}
.plan-perks {
  list-style: none;
  margin: 8px 0 0 28px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.plan-perks li {
  font-size: 12.5px;
  color: var(--ink);
  font-weight: 600;
}
.plan-perks li::before {
  content: '✓ ';
  color: var(--green);
  font-weight: 800;
}
.soon {
  margin-left: 6px;
  padding: 1px 7px;
  border-radius: 999px;
  border: 1px solid var(--line);
  font-size: 10px;
  font-style: normal;
  font-weight: 700;
  color: var(--grey);
  vertical-align: 1px;
}
.plan-cta {
  width: 100%;
  margin-bottom: 16px;
  background: #07152d;
  color: #fff;
  border: none;
  border-radius: 12px;
  padding: 14px;
  font-weight: 800;
  font-size: 14px;
  cursor: pointer;
  transition: opacity 0.15s ease, transform 0.15s ease;
}
.plan-cta:hover:not(:disabled) {
  transform: translateY(-1px);
  opacity: 0.92;
}
.plan-cta:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  transform: none;
}
.waiver {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  font-size: 11.5px;
  color: var(--grey);
  line-height: 1.5;
  padding: 12px 14px;
  border-radius: 12px;
  background: rgba(12, 33, 72, 0.045);
  border: 1px solid var(--line);
  margin-bottom: 16px;
}

.waiver input {
  margin-top: 2px;
  flex: none;
}

.waiver :deep(a) {
  color: var(--ink);
  text-decoration: underline;
  font-weight: 600;
}

.foot {
  text-align: center;
  font-size: 12px;
  color: var(--grey);
}
.error {
  background: rgba(255, 69, 58, 0.16);
  color: #ff7b72;
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 13px;
  margin-bottom: 16px;
}

@media (max-width: 560px) {
  .modal-hero {
    padding: 26px 20px 22px;
  }
  .modal-body {
    padding: 22px 20px 24px;
  }
}

/* Formule VIP (recommandée) toujours encadrée en bleu nuit, même quand
   elle n'est pas sélectionnée (18/11/2026). */
.plan.recommended {
  border: 2px solid #07152d;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0.05), transparent 70%);
  box-shadow: 0 16px 30px -20px rgba(7, 21, 45, 0.55);
}
.plan.recommended .plan-badge {
  background: #07152d;
  color: #fff;
}
</style>
