<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { api } from '@/api/client'
import { googleEnabled, appleEnabled, renderGoogleButton, signInWithApple } from '@/composables/useSocialLogin'
import { markWelcome } from '@/composables/useWelcome'
import { adConversions } from '@/utils/adConversions'

const emit = defineEmits(['close', 'logged-in'])
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

// 3 formules (17/11/2026, décision produit) -- les codes doivent rester
// synchronisés avec Plan::$code en base (voir backend/migrations/
// Version20261117100000.php). Les prix sont un simple affichage : c'est le
// plan Whop relié à chaque formule qui fixe le montant réellement facturé.
// `soon` marque un avantage pas encore disponible dans l'app : affiché
// honnêtement comme "bientôt" tant qu'il n'existe pas.
// 19/11/2026 : "Ultra VIP" renommée "VIP Premium" (nom affiché seulement,
// code 'ultra-vip' inchangé — voir Version20261119170000).
// 21/11/2026 (sur demande) : 3 formules — Starter (1 analyse par jour),
// Pro (illimité) et Pro Annuel (illimité, payé à l'année). Codes = Plan::$code
// (voir backend/migrations/Version20261121180000.php). Le montant réellement
// facturé est celui du tarif Whop relié à chaque formule.
const ALL_PLANS = [
  {
    code: 'starter',
    name: 'Starter',
    price: '10 €',
    period: '/mois',
    perks: [
      { label: '1 analyse complète par jour' },
      { label: 'Probabilités et facteurs clés du match' },
      { label: 'Stats des joueurs et face-à-face' },
    ],
  },
  {
    code: 'pro',
    name: 'Pro',
    price: '19 €',
    period: '/mois',
    badge: 'Populaire',
    perks: [
      { label: 'Analyses illimitées' },
      { label: 'Analyse complète détaillée de chaque match' },
      { label: 'Probabilités, radar et facteurs détaillés' },
      { label: 'Stats avancées et actualités' },
    ],
  },
  {
    code: 'pro-annuel',
    name: 'Pro Annuel',
    price: '99 €',
    period: '/an',
    note: 'Économise 129 € par an',
    perks: [
      { label: 'Tout Pro, analyses illimitées' },
      { label: 'Un seul paiement pour l’année' },
    ],
  },
]
// Un abonné Starter qui ouvre cette fenêtre veut passer à l'illimité :
// on ne lui repropose pas Starter.
const plans = computed(() => (auth.isStarter ? ALL_PLANS.filter((p) => p.code !== 'starter') : ALL_PLANS))
const selectedCode = ref('pro')
const selectedPlan = computed(() => plans.value.find((p) => p.code === selectedCode.value))

const props = defineProps({
  open: { type: Boolean, default: false },
  // 21/11/2026 : popup de connexion ouverte depuis le tableau des matchs —
  // fermable (croix, clic à côté) et on reste sur le tableau après connexion.
  closable: { type: Boolean, default: false },
})
function onOverlayClick(e) {
  if (props.closable && e.target === e.currentTarget) emit('close')
}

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
  // Les formules ne s'affichent qu'une fois connecté (voir le template).
  if (!auth.isAuthenticated) return

  if (!withdrawalWaiverAccepted.value) {
    errorMessage.value = 'Coche la case ci-dessous pour continuer — elle est obligatoire pour un accès immédiat.'
    return
  }

  errorMessage.value = ''
  startingCheckout.value = selectedCode.value
  try {
    const { checkoutUrl } = await api.createCheckoutSession(selectedCode.value, route.fullPath, withdrawalWaiverAccepted.value)
    // Relu au retour de Whop (?paiement=reussi) pour la conversion « Achat ».
    adConversions.rememberPendingPurchase(selectedCode.value)
    window.location.href = checkoutUrl
  } catch (e) {
    // 409 = formule pas encore reliée à Whop (message clair renvoyé par le backend).
    errorMessage.value = e?.status === 409 && e.message ? e.message : 'Impossible de démarrer le paiement pour le moment.'
    startingCheckout.value = null
  }
}


/* ===== Connexion dans la fenêtre (19/11/2026) =====
   Visiteur non connecté : on lui propose d'abord de se connecter (email,
   Apple, Google) ; dès que c'est fait, la même fenêtre affiche les formules.
   S'il est déjà abonné, on recharge la page pour afficher l'analyse. */
const loginEmail = ref('')
const loginPassword = ref('')
const loginBusy = ref(null) // 'email' | 'apple' | 'google'
const loginError = ref('')
const googleSlot = ref(null)
const googleReady = ref(false)
const showEmailForm = ref(false)
const emailInput = ref(null)
async function openEmailForm() {
  loginError.value = ''
  showEmailForm.value = true
  await nextTick()
  emailInput.value?.focus()
}

// Après connexion depuis cette fenêtre (19/11/2026, sur demande) :
//  - abonné (ou admin) : on recharge ce match, désormais débloqué ;
//  - sinon : on ferme la fenêtre et on l'emmène sur /matchs (message de
//    bienvenue, voir MatchesView). C'est en recliquant sur un match qu'il
//    verra la fenêtre de paiement (formules), puisqu'il est alors connecté.
async function afterLogin() {
  loginPassword.value = ''
  if (auth.hasActiveSubscription || auth.isAdmin) {
    window.location.reload()
    return
  }
  if (props.closable) {
    emit('logged-in')
    emit('close')
    return
  }
  markWelcome()
  emit('close')
  router.push('/matchs')
}
async function loginWithEmail() {
  if (!loginEmail.value || !loginPassword.value) {
    loginError.value = 'Renseigne ton email et ton mot de passe.'
    return
  }
  loginError.value = ''
  loginBusy.value = 'email'
  try {
    await auth.login(loginEmail.value.trim(), loginPassword.value)
    await afterLogin()
  } catch (e) {
    loginError.value = e?.status === 401 ? 'Email ou mot de passe incorrect.' : e?.status === 429 ? 'Trop d’essais. Réessaie dans quelques minutes.' : 'Connexion impossible pour le moment.'
  } finally {
    loginBusy.value = null
  }
}
async function loginWithApple() {
  if (!appleEnabled || loginBusy.value) return
  loginError.value = ''
  loginBusy.value = 'apple'
  try {
    const res = await signInWithApple()
    if (!res.idToken) throw new Error('cancel')
    await auth.loginWithApple(res)
    await afterLogin()
  } catch (e) {
    // Fenêtre Apple fermée par l'utilisateur : pas de message.
    if (e?.error !== 'popup_closed_by_user' && e?.message !== 'cancel') {
      loginError.value = e?.message && e?.status ? e.message : 'Connexion avec Apple impossible pour le moment.'
    }
  } finally {
    loginBusy.value = null
  }
}
async function onGoogleCredential(credential) {
  loginError.value = ''
  loginBusy.value = 'google'
  try {
    await auth.loginWithGoogle(credential)
    await afterLogin()
  } catch (e) {
    loginError.value = e?.message && e?.status ? e.message : 'Connexion avec Google impossible pour le moment.'
  } finally {
    loginBusy.value = null
  }
}
function goRegister() {
  // fromAnalysis=1 : après l'inscription, ConnexionView envoie sur /matchs
  // (ou sur ce match si le compte est déjà abonné).
  router.push({ name: 'inscription', query: { redirect: route.path, fromAnalysis: '1' } })
}
watch(
  () => [props.open, auth.isAuthenticated, showEmailForm.value],
  async ([isOpen, logged, emailForm]) => {
    if (!isOpen || logged || emailForm || !googleEnabled) return
    await nextTick()
    const dark = document.documentElement.classList.contains('theme-night')
    const width = Math.min(300, Math.max(220, googleSlot.value?.clientWidth || 280))
    try {
      googleReady.value = await renderGoogleButton(googleSlot.value, { onCredential: onGoogleCredential, theme: dark ? 'filled_black' : 'outline', width })
    } catch {
      googleReady.value = false
    }
  },
  { immediate: true },
)
</script>

<template>
  <!-- 19/11/2026 (sur demande) : fenêtre des formules remise comme avant
       (cadenas, « Débloque l'analyse complète », VIP / VIP Premium) ; les
       visiteurs non connectés voient d'abord la connexion Apple / Google /
       mail. Toujours impossible à fermer sans choisir. -->
  <div v-if="open" class="overlay" @click="onOverlayClick">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="pw-title">
      <button v-if="closable" type="button" class="pw-close" aria-label="Fermer" @click="emit('close')">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
      </button>
      <!-- ===== 1. Connexion (visiteur non connecté) =====
           19/11/2026 (sur demande) : plus de titre ni de formulaire affiché
           d'office. Apple et Google en premier, puis "Se connecter par mail"
           qui déplie le formulaire email / mot de passe. -->
      <template v-if="!auth.isAuthenticated">
        <h3 id="pw-title" class="sr-only">Connecte-toi pour débloquer l’analyse</h3>
        <div class="modal-body login-body">
          <p v-if="loginError" class="error" role="alert">{{ loginError }}</p>

          <div v-if="!showEmailForm" class="social">
            <button type="button" class="social-btn social-btn--apple" :disabled="!appleEnabled || Boolean(loginBusy)" @click="loginWithApple">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16.37 12.62c-.02-2.2 1.8-3.26 1.88-3.31-1.03-1.5-2.62-1.7-3.18-1.73-1.35-.14-2.64.8-3.33.8-.69 0-1.74-.78-2.87-.76-1.47.02-2.83.86-3.59 2.18-1.53 2.66-.39 6.6 1.1 8.76.73 1.06 1.6 2.25 2.73 2.2 1.1-.04 1.51-.71 2.84-.71 1.32 0 1.7.71 2.86.69 1.18-.02 1.93-1.08 2.65-2.14.84-1.22 1.18-2.41 1.2-2.47-.03-.01-2.3-.88-2.32-3.5zM14.2 6.16c.6-.73 1.01-1.75.9-2.76-.87.04-1.92.58-2.54 1.31-.56.64-1.05 1.68-.92 2.67.97.08 1.96-.49 2.56-1.22z" /></svg>
              {{ loginBusy === 'apple' ? 'Connexion…' : 'Continuer avec Apple' }}
              <em v-if="!appleEnabled" class="soon">Bientôt</em>
            </button>

            <!-- 26/11/2026 : bouton Google au design Tennly (pilule sombre comme
                 Apple). Le bouton officiel Google est posé dessus, invisible,
                 et reçoit le clic : c'est lui qui ouvre la fenêtre Google. -->
            <div class="google-wrap" :class="{ 'is-busy': Boolean(loginBusy) }">
              <button type="button" class="social-btn social-btn--google" :disabled="!googleEnabled || !googleReady || Boolean(loginBusy)" tabindex="-1">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.27-4.74 3.27-8.1z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84A11 11 0 0 0 12 23z"/><path fill="#FBBC05" d="M5.84 14.1A6.6 6.6 0 0 1 5.5 12c0-.73.13-1.44.34-2.1V7.06H2.18A11 11 0 0 0 1 12c0 1.77.43 3.45 1.18 4.94l3.66-2.84z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15A10.6 10.6 0 0 0 12 1 11 11 0 0 0 2.18 7.06l3.66 2.84C6.71 7.31 9.14 5.38 12 5.38z"/></svg>
                {{ loginBusy === 'google' ? 'Connexion…' : 'Continuer avec Google' }}
                <em v-if="!googleEnabled" class="soon">Bientôt</em>
              </button>
              <div v-show="googleEnabled" ref="googleSlot" class="google-slot"></div>
            </div>

            <button type="button" class="social-btn social-btn--mail" :disabled="Boolean(loginBusy)" @click="openEmailForm">
              <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3" /><path d="M4 7l8 6 8-6" /></svg>
              Se connecter par mail
            </button>
          </div>

          <form v-else class="login-form" @submit.prevent="loginWithEmail">
            <label class="field">
              <span>Adresse email</span>
              <input ref="emailInput" v-model="loginEmail" type="email" autocomplete="email" inputmode="email" placeholder="toi@exemple.fr" required />
            </label>
            <label class="field">
              <span>Mot de passe</span>
              <input v-model="loginPassword" type="password" autocomplete="current-password" placeholder="••••••••" required />
            </label>
            <RouterLink to="/mot-de-passe-oublie" class="forgot">Mot de passe oublié ?</RouterLink>
            <button type="submit" class="social-btn social-btn--submit" :disabled="Boolean(loginBusy)">
              {{ loginBusy === 'email' ? 'Connexion…' : 'Se connecter' }}
            </button>
            <button type="button" class="link-btn back-btn" @click="showEmailForm = false; loginError = ''">← Autres options</button>
          </form>

          <p class="signup">
            Pas encore de compte ?
            <button type="button" class="link-btn" @click="goRegister">Créer un compte gratuitement</button>
          </p>
          <p class="honest">Avec Apple ou Google, Tennly ne reçoit que ton nom et ton email, et ne publie jamais rien en ton nom.</p>
          <p class="legal">
            <RouterLink to="/cgu">CGU</RouterLink>
            <span aria-hidden="true">·</span>
            <RouterLink to="/confidentialite">Confidentialité</RouterLink>
          </p>
        </div>
      </template>

      <!-- ===== 2. Formules (connecté) ===== -->
      <template v-else>
      <header class="pw-head">
        <span class="pw-lock" aria-hidden="true">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5" stroke="currentColor" stroke-width="1.8"/><path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        </span>
        <h3 id="pw-title">Débloque l'analyse complète</h3>
        <p>Probabilités détaillées, comparatif des facteurs et analyse complète de ce match.</p>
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
              <span class="plan-price">{{ p.price }}<small>{{ p.period }}</small></span>
            </span>
            <span v-if="p.note" class="plan-note">{{ p.note }}</span>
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
                ? `Continuer · ${selectedPlan.name} ${selectedPlan.price}${selectedPlan.period}`
                : 'Se connecter pour continuer'
          }}
        </button>
        <p class="plan-terms">
          Sans engagement · renouvellement automatique{{ selectedPlan.period === '/an' ? ' chaque année' : ' chaque mois' }}.
          Résiliable à tout moment depuis <RouterLink :to="{ name: 'profil' }">Mon compte</RouterLink>.
        </p>
      </div>
      </template>
    </div>
  </div>
</template>

<style scoped>
.pw-close {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 2;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: rgba(7, 21, 45, 0.06);
  color: #07152d;
  cursor: pointer;
}
:global(html.theme-night) .pw-close {
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
}
.pw-close svg {
  width: 16px;
  height: 16px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.4;
  stroke-linecap: round;
}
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
.plan-note {
  display: block;
  margin: 2px 0 4px 30px;
  font-size: 12px;
  font-weight: 700;
  color: #3f66ad;
}
html.theme-night .plan-note {
  color: #8fb0ff;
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
.plan-terms { margin: 10px 4px 0; font-size: 12px; line-height: 1.45; text-align: center; opacity: 0.7; }
.plan-terms a { color: inherit; text-decoration: underline; }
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

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .overlay {
  background: rgba(255, 255, 255, 0.45);
}
html.theme-night .modal {
  background: #0e2247;
  color: #ffffff;
  box-shadow: 0 40px 80px -30px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(255, 255, 255, 0.09);
}
html.theme-night .pw-lock {
  background: #1f3a6e;
}
html.theme-night .pw-head > p {
  color: #a9b4c8;
}
html.theme-night .pw-proof {
  background: #0e2247;
  color: #ffffff;
}
html.theme-night .pw-proof:hover {
  background: #152b52;
}
html.theme-night .pw-proof span {
  color: #a9b4c8;
}
html.theme-night .plan {
  border: 1.5px solid rgba(255, 255, 255, 0.14);
  background: #0e2247;
  color: #ffffff;
}
html.theme-night .plan:hover {
  border-color: rgba(255, 255, 255, 0.14);
}
html.theme-night .plan:focus-visible {
  outline: 3px solid rgba(255, 255, 255, 0.3);
}
html.theme-night .plan.recommended {
  border: 2px solid rgba(255, 255, 255, 0.85);
}
html.theme-night .plan.selected {
  border: 2px solid rgba(255, 255, 255, 0.85);
  background: #0e2247;
}
html.theme-night .plan-badge {
  background: #1f3a6e;
}
html.theme-night .plan-radio {
  border: 1.5px solid rgba(255, 255, 255, 0.14);
}
html.theme-night .plan.selected .plan-radio {
  border-color: rgba(255, 255, 255, 0.85);
  background: #1f3a6e;
}
html.theme-night .plan-perks li {
  color: #a9b4c8;
}
html.theme-night .plan-perks li::before {
  border-left: 2px solid rgba(255, 255, 255, 0.85);
  border-bottom: 2px solid rgba(255, 255, 255, 0.85);
}
html.theme-night .soon {
  background: #0e2247;
  color: #a9b4c8;
}
html.theme-night .plan-cta {
  background: #1f3a6e;
}
html.theme-night .login-hint {
  color: #a9b4c8;
}
html.theme-night .trust {
  border-top: 1px solid rgba(255, 255, 255, 0.14);
}
html.theme-night .trust li {
  color: #ffffff;
}
html.theme-night .trust svg {
  color: #ffffff;
}
html.theme-night .waiver {
  background: #0e2247;
  color: #a9b4c8;
}
html.theme-night .waiver input {
  accent-color: #ffffff;
}
html.theme-night .waiver :deep(a) {
  color: #ffffff;
}
html.theme-night .error {
  background: #0e2247;
}
</style>

<style scoped>
/* ===== Connexion (Apple / Google / mail) — 19/11/2026 ===== */
/* ---- Connexion ---- */
.login-form {
  display: grid;
  gap: 12px;
}
.field {
  display: grid;
  gap: 6px;
  font-size: 12.5px;
  font-weight: 600;
  color: #3a4560;
}
.field input {
  height: 48px;
  padding: 0 14px;
  border: 1.5px solid #e3e6ec;
  border-radius: 14px;
  background: #fff;
  color: #07152d;
  font: inherit;
  font-size: 16px; /* 16px : pas de zoom automatique sur iPhone */
  font-weight: 500;
  outline: none;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.field input:focus {
  border-color: #07152d;
  box-shadow: 0 0 0 3px rgba(182, 255, 39, 0.45);
}
.forgot {
  justify-self: end;
  margin-top: -4px;
  font-size: 12.5px;
  font-weight: 600;
  color: #07152d;
  text-decoration: underline;
  text-decoration-color: #b6ff27;
  text-decoration-thickness: 2px;
  text-underline-offset: 3px;
}
.or {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 18px 0;
  font-size: 12px;
  font-weight: 600;
  color: #8290a8;
}
.or::before,
.or::after {
  content: '';
  flex: 1;
  height: 1px;
  background: #e9ecf1;
}
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}
.login-body {
  padding-top: 26px;
}
/* Boutons de connexion : plus compacts et centrés (max 300 px), finitions
   "premium" (fine bordure, reflet, ombre douce). */
.social {
  display: grid;
  gap: 10px;
  justify-items: center;
}
.social-btn {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  width: 100%;
  max-width: 300px;
  height: 44px;
  margin: 0 auto;
  border-radius: 999px;
  font: inherit;
  font-size: 14px;
  font-weight: 600;
  letter-spacing: 0.005em;
  cursor: pointer;
  transition: transform 0.15s ease, opacity 0.15s ease, box-shadow 0.2s ease;
}
.social-btn:hover:not(:disabled) { box-shadow: 0 10px 24px -12px rgba(7, 21, 45, 0.45); }
.social-btn:active:not(:disabled) { transform: scale(0.98); }
.social-btn:disabled { cursor: default; opacity: 0.7; }
.social-btn svg { width: 18px; height: 18px; flex: none; }
.social-btn .soon { margin: 0 0 0 2px; }
/* Apple : noir (fond clair) / blanc (fond sombre), selon leurs règles. */
.social-btn--apple {
  border: 0;
  background: linear-gradient(180deg, #1c1c1e, #000);
  color: #fff;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12);
}
.social-btn--apple svg { fill: currentColor; }
.social-btn--google {
  border: 0;
  background: linear-gradient(180deg, #1f1f22, #131314);
  color: #fff;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.1);
}
.social-btn--mail {
  border: 1px solid rgba(7, 21, 45, 0.16);
  background: transparent;
  color: #07152d;
}
.social-btn--mail svg {
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}
.social-btn--submit {
  max-width: none;
  border: 0;
  background: #07152d;
  color: #fff;
}
.link-btn.back-btn {
  justify-self: center;
  font-size: 13px;
  font-weight: 600;
  text-decoration: none;
}
.google-wrap {
  position: relative;
  width: 100%;
  max-width: 300px;
  margin: 0 auto;
}
.google-wrap .social-btn--google:disabled { opacity: 1; }
.google-wrap:hover .social-btn--google:not(:disabled) { box-shadow: 0 10px 24px -12px rgba(7, 21, 45, 0.45); }
.google-slot {
  position: absolute;
  inset: 0;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: 999px;
  opacity: 0.01;
}
.google-wrap.is-busy .google-slot { pointer-events: none; }
.signup {
  margin: 18px 0 0;
  text-align: center;
  font-size: 13px;
  color: #5f6b80;
}
.link-btn {
  border: 0;
  padding: 0;
  background: none;
  color: #07152d;
  font: inherit;
  font-weight: 700;
  text-decoration: underline;
  text-decoration-color: #b6ff27;
  text-decoration-thickness: 2px;
  text-underline-offset: 3px;
  cursor: pointer;
}

.honest {
  margin: 14px 0 0;
  font-size: 11.5px;
  line-height: 1.45;
  text-align: center;
  color: #8290a8;
}
.legal {
  display: flex;
  justify-content: center;
  gap: 8px;
  margin: 8px 0 0;
  font-size: 11.5px;
  color: #8290a8;
}
.legal a {
  color: inherit;
  text-decoration: underline;
}
html.theme-night .honest,
html.theme-night .legal { color: #8290a8; }
html.theme-night .error { background: rgba(255, 92, 108, 0.14); color: #ff8a96; }

/* Thème bleu nuit */
html.theme-night .field { color: #c3cbd9; }
html.theme-night .field input {
  border-color: rgba(255, 255, 255, 0.16);
  background: rgba(255, 255, 255, 0.05);
  color: #fff;
}
html.theme-night .field input::placeholder { color: #6f7d96; }
html.theme-night .field input:focus { border-color: #b6ff27; box-shadow: 0 0 0 3px rgba(182, 255, 39, 0.2); }
html.theme-night .forgot,
html.theme-night .link-btn { color: #fff; }
html.theme-night .or { color: #8290a8; }
html.theme-night .or::before,
html.theme-night .or::after { background: rgba(255, 255, 255, 0.12); }
html.theme-night .social-btn--apple { background: linear-gradient(180deg, #fff, #e9ebef); color: #000; box-shadow: none; }
html.theme-night .social-btn--mail { border-color: rgba(255, 255, 255, 0.22); color: #fff; }
html.theme-night .social-btn--mail:hover:not(:disabled) { border-color: #b6ff27; box-shadow: 0 0 0 3px rgba(182, 255, 39, 0.12); }
html.theme-night .social-btn--submit { background: #b6ff27; color: #07152d; }
html.theme-night .social-btn--google { background: linear-gradient(180deg, #1f1f22, #131314); color: #fff; box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.1); }
html.theme-night .signup { color: #9aa6bb; }
</style>
