<script setup>
import { ref } from 'vue'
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

// Formule unique (02/11/2026, décision produit : "je veux qu'un seul
// abonnement sur l'app") : code 'classique' -- doit rester synchronisé avec
// Plan::$code en base (voir backend/migrations/Version20261102090000.php,
// qui désactive VIP/VIP annuel et laisse Classique comme seule formule
// active). Prix 7,99 €/mois (ajusté le 03/11/2026 pour correspondre
// exactement au produit créé côté Whop -- voir Version20261103100000.php,
// Plan::$priceCents est un simple affichage, jamais envoyé à Whop).
const plan = { code: 'classique', price: '7,99 €', per: 'par mois' }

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
    router.push({ name: 'connexion', query: { redirect: route.fullPath, autoPaywall: '1' } })
    return
  }

  if (!withdrawalWaiverAccepted.value) {
    errorMessage.value = 'Coche la case ci-dessous pour continuer — elle est obligatoire pour un accès immédiat.'
    return
  }

  errorMessage.value = ''
  startingCheckout.value = plan.code
  try {
    const { checkoutUrl } = await api.createCheckoutSession(plan.code, route.fullPath, withdrawalWaiverAccepted.value)
    window.location.href = checkoutUrl
  } catch {
    errorMessage.value = 'Impossible de démarrer le paiement pour le moment.'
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
        <div class="plan-single">
          <div class="plan-info">
            <div class="price">{{ plan.price }}</div>
            <div class="per">{{ plan.per }}</div>
          </div>
          <ul class="plan-perks">
            <li>Accès complet à toutes les analyses</li>
            <li>Probabilités, radar et facteurs détaillés</li>
          </ul>
          <button
            :disabled="Boolean(startingCheckout)"
            @click="choosePlan()"
          >
            {{ startingCheckout ? 'Redirection…' : (auth.isAuthenticated ? "S'abonner" : 'Se connecter') }}
          </button>
        </div>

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
  background: rgba(4, 12, 12, 0.56);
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
  box-shadow: 0 32px 64px -20px rgba(2, 14, 14, 0.45);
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
    radial-gradient(130% 160% at 50% -20%, rgba(199, 255, 60, 0.28) 0%, transparent 60%),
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
  background: rgba(15, 61, 62, 0.06);
  color: var(--green);
  border: 1px solid rgba(15, 61, 62, 0.14);
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 12.5px;
  font-weight: 600;
  line-height: 1.5;
  margin-bottom: 16px;
}

/* Formule unique (02/11/2026) : une seule carte centrée, mise en avant
   avec le même dégradé --green/--lime que .plan.reco avait avant pour les
   3 formules -- il n'y a plus qu'une option, elle mérite le traitement
   "recommandé" par défaut. */
.plan-single {
  border-radius: 18px;
  padding: 22px 20px 20px;
  text-align: center;
  position: relative;
  margin: 4px 0 22px;
  background: linear-gradient(180deg, rgba(199, 255, 60, 0.1), transparent 60%);
  box-shadow: 0 0 0 1px var(--lime), 0 16px 30px -16px rgba(15, 61, 62, 0.32);
}
.plan-single .price {
  font-size: 32px;
  font-weight: 800;
  letter-spacing: -0.01em;
  color: var(--ink);
  font-variant-numeric: tabular-nums;
}
.plan-single .per {
  font-size: 12.5px;
  color: var(--grey);
  margin-bottom: 16px;
}
.plan-perks {
  list-style: none;
  margin: 0 0 18px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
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
.plan-single button {
  width: 100%;
  background: linear-gradient(135deg, var(--green), var(--lime) 130%);
  color: #052625;
  border: none;
  border-radius: 10px;
  padding: 13px;
  font-weight: 700;
  font-size: 14px;
  cursor: pointer;
  transition: opacity 0.15s ease, transform 0.15s ease;
}
.plan-single button:hover:not(:disabled) {
  transform: translateY(-1px);
  opacity: 0.92;
}
.plan-single button:disabled {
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
  background: rgba(15, 61, 62, 0.045);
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
  .plan-single {
    margin: 4px 0 18px;
  }
}
</style>
