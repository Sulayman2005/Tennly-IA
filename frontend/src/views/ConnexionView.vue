<script setup>
import { markWelcome } from '@/composables/useWelcome'
import { ref, computed, reactive, watch, nextTick, onMounted } from 'vue'
import { googleEnabled, appleEnabled, renderGoogleButton, signInWithApple } from '@/composables/useSocialLogin'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { adConversions } from '@/utils/adConversions'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

// Bug trouvé en travaillant sur le design (11/09/2026) : la page /inscription
// existe comme route dédiée (voir router/index.js) mais atterrissait toujours
// sur l'onglet "Connexion" — un lien "Créer un compte" venant d'ailleurs dans
// l'app ouvrait donc la page sur le mauvais onglet. /profil pointe aussi vers
// ce composant (fonctionnalité pas encore développée) : ce cas garde
// simplement l'onglet connexion par défaut.
const activeTab = ref(route.name === 'inscription' ? 'signup' : 'login')

const loginForm = reactive({ email: '', password: '' })
const signupForm = reactive({ firstName: '', lastName: '', email: '', password: '', acceptTerms: false })
const submitting = ref(false)
const errorMessage = ref('')

// Redirection après connexion/inscription : si l'utilisateur arrivait d'une
// page précise (ex. le lien "Déjà abonné ? Se connecter" ou "Débloquer
// l'analyse complète" depuis une fiche match — voir PaywallModal.vue et
// MatchDetailView.vue — ou "Se connecter" cliqué depuis une page donnée, voir
// App.vue), on le renvoie sur cette même page plutôt que sur une page par
// défaut. On n'accepte qu'un chemin relatif commençant par "/" (et jamais
// "//...", qui serait interprété comme une URL externe par le navigateur)
// pour ne jamais rediriger vers un site tiers à partir d'un ?redirect= qu'un
// utilisateur pourrait bricoler dans l'URL.
const explicitRedirect = computed(() => {
  const target = route.query.redirect
  return typeof target === 'string' && target.startsWith('/') && !target.startsWith('//') ? target : null
})

// Sans page précise à retrouver (ex. arrivée directe sur /connexion, pas de
// clic sur un match), un compte ROLE_ADMIN atterrit sur le tableau de bord
// back-office plutôt que sur la liste publique des matchs — c'est là que se
// trouvent toutes les stats de l'app (voir AdminDashboardView.vue) ; un
// utilisateur normal continue d'atterrir sur /matchs. auth.login()/register()
// attendent déjà fetchCurrentUser() en interne, donc auth.isAdmin reflète le
// bon compte au moment où cette fonction est appelée, juste après connexion.
// Connexion / inscription lancée depuis une analyse verrouillée (19/11/2026,
// sur demande) : fromAnalysis=1 (ou l'ancien autoPaywall=1 d'un lien déjà
// ouvert). Abonné ou admin -> retour direct sur le match ; sinon -> /matchs
// avec un message de bienvenue, et c'est en recliquant sur un match qu'il
// verra la fenêtre de paiement.
const fromAnalysis = computed(() => route.query.fromAnalysis === '1' || route.query.autoPaywall === '1')

// Retire les anciens paramètres techniques (plan, autoPaywall, fromAnalysis)
// d'un chemin de retour.
function cleanPath(path) {
  const [base, query = ''] = path.split('?')
  const params = new URLSearchParams(query)
  ;['plan', 'autoPaywall', 'fromAnalysis'].forEach((k) => params.delete(k))
  const rest = params.toString()
  return rest ? `${base}?${rest}` : base
}

function postLoginTarget() {
  // 21/11/2026 : après un clic sur un match, tout le monde revient sur le
  // tableau des matchs ; en recliquant sur le match, on voit le versus puis
  // la fenêtre « Débloque l'analyse complète » (paiement).
  if (fromAnalysis.value) {
    markWelcome()
    return '/matchs'
  }
  if (explicitRedirect.value) return cleanPath(explicitRedirect.value)
  return auth.isAdmin ? '/admin' : '/matchs'
}

/* ===== Connexion Apple / Google (21/11/2026, refonte de la page) =====
   Même fonctionnement que dans la fenêtre de paiement (PaywallModal.vue). */
const socialBusy = ref(null) // 'apple' | 'google'
const googleSlot = ref(null)
const googleReady = ref(false)
async function loginWithApple() {
  if (!appleEnabled || socialBusy.value) return
  errorMessage.value = ''
  socialBusy.value = 'apple'
  try {
    const res = await signInWithApple()
    if (!res.idToken) throw new Error('cancel')
    await auth.loginWithApple(res)
    router.push(postLoginTarget())
  } catch (e) {
    if (e?.error !== 'popup_closed_by_user' && e?.message !== 'cancel') {
      errorMessage.value = e?.message && e?.status ? e.message : 'Connexion avec Apple impossible pour le moment.'
    }
  } finally {
    socialBusy.value = null
  }
}
async function onGoogleCredential(credential) {
  errorMessage.value = ''
  socialBusy.value = 'google'
  try {
    await auth.loginWithGoogle(credential)
    router.push(postLoginTarget())
  } catch (e) {
    errorMessage.value = e?.message && e?.status ? e.message : 'Connexion avec Google impossible pour le moment.'
  } finally {
    socialBusy.value = null
  }
}
async function mountGoogle() {
  if (!googleEnabled) return
  await nextTick()
  if (!googleSlot.value) return
  const dark = document.documentElement.classList.contains('theme-night')
  const width = Math.min(360, Math.max(220, googleSlot.value.clientWidth || 320))
  try {
    googleReady.value = await renderGoogleButton(googleSlot.value, { onCredential: onGoogleCredential, theme: dark ? 'filled_black' : 'outline', width })
  } catch {
    googleReady.value = false
  }
}
onMounted(mountGoogle)
watch(activeTab, () => {
  errorMessage.value = ''
  mountGoogle()
})

async function submitLogin() {
  submitting.value = true
  errorMessage.value = ''
  try {
    await auth.login(loginForm.email, loginForm.password)
    router.push(postLoginTarget())
  } catch {
    errorMessage.value = 'Email ou mot de passe incorrect.'
  } finally {
    submitting.value = false
  }
}

async function submitSignup() {
  if (!signupForm.acceptTerms) {
    errorMessage.value = 'Merci d’accepter les CGU et la politique de confidentialité.'
    return
  }
  submitting.value = true
  errorMessage.value = ''
  try {
    // Créer un compte n'entraîne jamais de paiement (voir
    // UserRegistrationProcessor côté backend) : le paiement ne se déclenche
    // que plus tard, depuis la fiche d'un match, quand l'utilisateur veut
    // réellement voir l'analyse complète.
    await auth.register({
      email: signupForm.email,
      password: signupForm.password,
      firstName: signupForm.firstName,
      lastName: signupForm.lastName,
    })
    // Conversion « Inscription » (Google Ads, ChatGPT Ads ; sans effet sans consentement).
    adConversions.trackSignUp()
    router.push(postLoginTarget())
  } catch {
    errorMessage.value = "Impossible de créer le compte pour le moment."
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <!-- Refonte 21/11/2026 (sur demande « pas du tout en corrélation avec
       l'app ») : même langage que l'accueil et la fenêtre de paiement —
       photo Tennly, titre Montserrat fin/gras, boutons Apple / Google,
       pilules, palette bleu nuit / blanc / gris acier. -->
  <!-- 21/11/2026 : arrivée depuis un clic sur un match (fromAnalysis) ->
       uniquement la carte de connexion, sans la grande photo ni la liste. -->
  <div class="au" :class="{ 'au--compact': fromAnalysis }">
    <section v-if="!fromAnalysis" class="au-hero">
      <img class="au-hero-img" src="/images/hero-tennly3.webp" alt="" fetchpriority="high" />
      <span class="au-hero-shade" aria-hidden="true"></span>
      <div class="au-hero-text">
        <h1 v-if="activeTab === 'login'">Content de <b>te revoir</b></h1>
        <h1 v-else>Crée ton <b>compte</b></h1>
        <p>{{ activeTab === 'login' ? 'Retrouve tes analyses et ton abonnement.' : 'Gratuit, en une minute. Tu choisis ta formule seulement si tu veux l’analyse complète.' }}</p>
      </div>
    </section>

    <div class="au-card">
      <div class="au-tabs" role="tablist">
        <span class="au-thumb" :class="{ right: activeTab === 'signup' }" aria-hidden="true"></span>
        <button type="button" role="tab" :aria-selected="activeTab === 'login'" :class="{ on: activeTab === 'login' }" @click="activeTab = 'login'">Connexion</button>
        <button type="button" role="tab" :aria-selected="activeTab === 'signup'" :class="{ on: activeTab === 'signup' }" @click="activeTab = 'signup'">Créer un compte</button>
      </div>

      <p v-if="errorMessage" class="au-error" role="alert">{{ errorMessage }}</p>

      <!-- Apple / Google : connexion ET création de compte en un geste. -->
      <div class="au-social">
        <button type="button" class="au-btn au-btn--apple" :disabled="!appleEnabled || Boolean(socialBusy)" @click="loginWithApple">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16.37 12.62c-.02-2.2 1.8-3.26 1.88-3.31-1.03-1.5-2.62-1.7-3.18-1.73-1.35-.14-2.64.8-3.33.8-.69 0-1.74-.78-2.87-.76-1.47.02-2.83.86-3.59 2.18-1.53 2.66-.39 6.6 1.1 8.76.73 1.06 1.6 2.25 2.73 2.2 1.1-.04 1.51-.71 2.84-.71 1.32 0 1.7.71 2.86.69 1.18-.02 1.93-1.08 2.65-2.14.84-1.22 1.18-2.41 1.2-2.47-.03-.01-2.3-.88-2.32-3.5zM14.2 6.16c.6-.73 1.01-1.75.9-2.76-.87.04-1.92.58-2.54 1.31-.56.64-1.05 1.68-.92 2.67.97.08 1.96-.49 2.56-1.22z" /></svg>
          {{ socialBusy === 'apple' ? 'Connexion…' : 'Continuer avec Apple' }}
          <em v-if="!appleEnabled" class="au-soon">Bientôt</em>
        </button>
        <!-- 28/11/2026 : bouton Google au design Tennly. Le bouton officiel
             de Google (qui peut afficher « Continuer en tant que… ») est posé
             dessus, invisible : il reçoit le clic et ouvre la fenêtre Google. -->
        <div class="au-google-wrap" :class="{ 'is-busy': Boolean(socialBusy) }">
          <button type="button" class="au-btn au-btn--google" :disabled="!googleEnabled || !googleReady || Boolean(socialBusy)" tabindex="-1">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.27-4.74 3.27-8.1z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84A11 11 0 0 0 12 23z"/><path fill="#FBBC05" d="M5.84 14.1A6.6 6.6 0 0 1 5.5 12c0-.73.13-1.44.34-2.1V7.06H2.18A11 11 0 0 0 1 12c0 1.77.43 3.45 1.18 4.94l3.66-2.84z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15A10.6 10.6 0 0 0 12 1 11 11 0 0 0 2.18 7.06l3.66 2.84C6.71 7.31 9.14 5.38 12 5.38z"/></svg>
            {{ socialBusy === 'google' ? 'Connexion…' : 'Continuer avec Google' }}
            <em v-if="!googleEnabled" class="au-soon">Bientôt</em>
          </button>
          <div v-show="googleEnabled" ref="googleSlot" class="au-google"></div>
        </div>
      </div>

      <div class="au-or"><span>ou avec ton email</span></div>

      <form v-if="activeTab === 'login'" class="au-form" @submit.prevent="submitLogin">
        <label class="au-field">
          <span>Adresse email</span>
          <input v-model="loginForm.email" type="email" autocomplete="email" inputmode="email" placeholder="toi@exemple.fr" required />
        </label>
        <label class="au-field">
          <span>Mot de passe</span>
          <input v-model="loginForm.password" type="password" autocomplete="current-password" placeholder="••••••••" required />
        </label>
        <RouterLink class="au-forgot" :to="{ name: 'forgot-password' }">Mot de passe oublié ?</RouterLink>
        <button class="au-btn au-btn--main" type="submit" :disabled="submitting">
          <span v-if="submitting" class="au-spin" aria-hidden="true"></span>
          {{ submitting ? 'Connexion…' : 'Se connecter' }}
        </button>
      </form>

      <form v-else class="au-form" @submit.prevent="submitSignup">
        <div class="au-row">
          <label class="au-field">
            <span>Prénom</span>
            <input v-model="signupForm.firstName" type="text" autocomplete="given-name" required />
          </label>
          <label class="au-field">
            <span>Nom</span>
            <input v-model="signupForm.lastName" type="text" autocomplete="family-name" required />
          </label>
        </div>
        <label class="au-field">
          <span>Adresse email</span>
          <input v-model="signupForm.email" type="email" autocomplete="email" inputmode="email" placeholder="toi@exemple.fr" required />
        </label>
        <label class="au-field">
          <span>Mot de passe <small>(8 caractères minimum)</small></span>
          <input v-model="signupForm.password" type="password" autocomplete="new-password" minlength="8" required />
        </label>
        <label class="au-check">
          <input v-model="signupForm.acceptTerms" type="checkbox" />
          <span>J’accepte les <RouterLink to="/cgu">CGU</RouterLink> et la <RouterLink to="/confidentialite">politique de confidentialité</RouterLink></span>
        </label>
        <button class="au-btn au-btn--main" type="submit" :disabled="submitting">
          <span v-if="submitting" class="au-spin" aria-hidden="true"></span>
          {{ submitting ? 'Création…' : 'Créer mon compte' }}
        </button>
        <p class="au-fine">
          Nos analyses sont un outil d’aide à la décision : elles ne garantissent aucun gain. Joue de façon responsable.
        </p>
      </form>
    </div>

    <ul v-if="!fromAnalysis" class="au-points">
      <li><span><b>Données réelles</b> ATP et WTA, rien d’inventé</span></li>
      <li><span><b>Compte gratuit</b>, sans engagement</span></li>
      <li><span>Formules dès <b>10 €/mois</b>, résiliables à tout moment</span></li>
    </ul>
  </div>
</template>

<style scoped>
/* Palette Tennly : bleu nuit #07152D, blanc, gris acier #8290A8. */
.au {
  max-width: 460px;
  margin: 0 auto;
  padding: 14px 0 40px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
}
.au--compact {
  padding-top: 24px;
}
.au-hero {
  position: relative;
  overflow: hidden;
  height: 230px;
  border-radius: 28px;
  background: #07152d;
  color: #fff;
  animation: auUp 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.au-hero-img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 50% 14%;
}
.au-hero-shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(7, 21, 45, 0) 30%, rgba(7, 21, 45, 0.92) 100%);
}
.au-hero-text {
  position: absolute;
  left: 20px;
  right: 20px;
  bottom: 18px;
}
.au-hero-text h1 {
  margin: 0;
  font-size: 28px;
  font-weight: 400;
  letter-spacing: -0.02em;
  line-height: 1.1;
}
.au-hero-text h1 b {
  font-weight: 800;
}
.au-hero-text p {
  margin: 6px 0 0;
  font-size: 13.5px;
  line-height: 1.4;
  color: rgba(255, 255, 255, 0.78);
}

.au-card {
  margin-top: 14px;
  padding: 16px 18px 20px;
  border-radius: 28px;
  background: var(--card);
  box-shadow: 0 2px 20px rgba(7, 21, 45, 0.06);
  animation: auUp 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) 0.08s both;
}

/* Onglets : pilule qui glisse. */
.au-tabs {
  position: relative;
  display: grid;
  grid-template-columns: 1fr 1fr;
  padding: 4px;
  border-radius: 999px;
  background: rgba(7, 21, 45, 0.06);
}
.au-thumb {
  position: absolute;
  top: 4px;
  bottom: 4px;
  left: 4px;
  width: calc(50% - 4px);
  border-radius: 999px;
  background: #07152d;
  transition: transform 0.35s cubic-bezier(0.2, 0.8, 0.2, 1);
}
.au-thumb.right {
  transform: translateX(100%);
}
.au-tabs button {
  position: relative;
  z-index: 1;
  height: 42px;
  border: 0;
  background: none;
  font: inherit;
  font-size: 14px;
  font-weight: 700;
  color: var(--grey);
  cursor: pointer;
  transition: color 0.25s ease;
}
.au-tabs button.on {
  color: #fff;
}

.au-error {
  margin: 14px 0 0;
  padding: 10px 14px;
  border-radius: 14px;
  background: rgba(215, 0, 21, 0.08);
  color: #c4262e;
  font-size: 13px;
  font-weight: 600;
}

.au-social {
  display: grid;
  gap: 10px;
  margin-top: 16px;
}
.au-google-wrap {
  position: relative;
}
.au-google-wrap .au-btn--google:disabled {
  opacity: 1;
}
.au-google {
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
.au-google-wrap.is-busy .au-google {
  pointer-events: none;
}
.au-btn {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  width: 100%;
  height: 50px;
  border-radius: 999px;
  border: 0;
  font: inherit;
  font-size: 15px;
  font-weight: 700;
  cursor: pointer;
  transition: transform 0.15s ease, box-shadow 0.2s ease, opacity 0.2s ease;
}
.au-btn:active:not(:disabled) {
  transform: scale(0.98);
}
.au-btn:disabled {
  cursor: default;
  opacity: 0.72;
}
.au-btn svg {
  width: 18px;
  height: 18px;
  flex: none;
}
.au-btn--apple {
  background: linear-gradient(180deg, #1c1c1e, #000);
  color: #fff;
}
.au-btn--apple svg {
  fill: currentColor;
}
.au-btn--google {
  border: 1px solid rgba(7, 21, 45, 0.12);
  background: #fff;
  color: #07152d;
}
html.theme-night .au-btn--google {
  border-color: transparent;
}
.au-soon {
  padding: 2px 7px;
  border-radius: 999px;
  background: rgba(130, 144, 168, 0.18);
  font-size: 10.5px;
  font-style: normal;
  font-weight: 700;
  color: inherit;
  opacity: 0.85;
}
.au-btn--main {
  margin-top: 6px;
  background: #07152d;
  color: #fff;
  box-shadow: 0 14px 30px -16px rgba(7, 21, 45, 0.6);
}

.au-or {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 18px 0 4px;
  font-size: 12px;
  font-weight: 600;
  color: var(--grey);
}
.au-or::before,
.au-or::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--line);
}

.au-form {
  display: grid;
  gap: 12px;
  margin-top: 10px;
}
.au-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 10px;
}
.au-field {
  min-width: 0;
  display: grid;
  gap: 6px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--ink);
}
.au-field small {
  font-weight: 500;
  color: var(--grey);
}
.au-field input {
  box-sizing: border-box;
  width: 100%;
  min-width: 0;
  height: 50px;
  padding: 0 16px;
  border-radius: 16px;
  border: 1px solid var(--line);
  background: rgba(7, 21, 45, 0.03);
  font: inherit;
  font-size: 15px;
  font-weight: 500;
  color: var(--ink);
  outline: none;
  transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
.au-field input::placeholder {
  color: rgba(130, 144, 168, 0.75);
}
.au-field input:focus {
  border-color: rgba(7, 21, 45, 0.35);
  box-shadow: 0 0 0 3px rgba(7, 21, 45, 0.08);
}
.au-forgot {
  justify-self: end;
  margin-top: -4px;
  font-size: 12.5px;
  font-weight: 700;
  color: var(--ink);
}
.au-check {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  font-size: 12.5px;
  line-height: 1.45;
  color: var(--grey);
}
.au-check input {
  flex: none;
  width: 18px;
  height: 18px;
  margin-top: 1px;
  accent-color: #07152d;
}
.au-check a {
  font-weight: 700;
  color: var(--ink);
}
.au-fine {
  margin: 2px 0 0;
  font-size: 11.5px;
  line-height: 1.45;
  text-align: center;
  color: var(--grey);
}
.au-spin {
  width: 16px;
  height: 16px;
  border-radius: 50%;
  border: 2px solid rgba(255, 255, 255, 0.35);
  border-top-color: #fff;
  animation: auSpin 0.8s linear infinite;
}
@keyframes auSpin {
  to { transform: rotate(360deg); }
}

.au-points {
  display: grid;
  gap: 8px;
  margin: 18px 6px 0;
  padding: 0;
  list-style: none;
  font-size: 13px;
  color: var(--grey);
}
.au-points li {
  display: flex;
  align-items: center;
  gap: 10px;
}
.au-points li::before {
  content: '';
  flex: none;
  width: 18px;
  height: 18px;
  border-radius: 50%;
  background: #07152d url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M5 12.5l4.2 4.2L19 7' fill='none' stroke='white' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center / 12px no-repeat;
}
.au-points b {
  color: var(--ink);
  font-weight: 700;
}

@keyframes auUp {
  from { opacity: 0; transform: translateY(14px); }
  to { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .au-hero,
  .au-card,
  .au-spin {
    animation: none;
  }
  .au-thumb {
    transition: none;
  }
}
@media (min-width: 900px) {
  .au {
    padding-top: 28px;
  }
  .au-hero {
    height: 260px;
  }
}

/* ===== Mode sombre (bleu nuit) ===== */
html.theme-night .au-card {
  background: #0e2247;
  box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.07);
}
html.theme-night .au-tabs {
  background: rgba(255, 255, 255, 0.07);
}
html.theme-night .au-thumb {
  background: #fff;
}
html.theme-night .au-tabs button.on {
  color: #07152d;
}
html.theme-night .au-btn--apple {
  background: linear-gradient(180deg, #fff, #e9ebef);
  color: #000;
}
html.theme-night .au-btn--main {
  background: #fff;
  color: #07152d;
  box-shadow: none;
}
html.theme-night .au-btn--main .au-spin {
  border-color: rgba(7, 21, 45, 0.25);
  border-top-color: #07152d;
}
html.theme-night .au-field input {
  background: rgba(255, 255, 255, 0.05);
  border-color: rgba(255, 255, 255, 0.12);
}
html.theme-night .au-field input:focus {
  border-color: rgba(255, 255, 255, 0.4);
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.1);
}
html.theme-night .au-check input {
  accent-color: #fff;
}
html.theme-night .au-points li::before {
  background-color: #3f66ad;
}
html.theme-night .au-error {
  background: rgba(255, 107, 107, 0.12);
  color: #ff8a8a;
}
</style>
