<script setup>
import { ref, computed, reactive } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { googleAds } from '@/utils/googleAds'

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
function postLoginTarget() {
  const target = explicitRedirect.value ?? (auth.isAdmin ? '/admin' : '/matchs')

  // autoPaywall=1 (03/11/2026, sur demande explicite) : repasse ce marqueur
  // sur l'URL de retour quand il vient de PaywallModal.vue, pour que
  // MatchDetailView rouvre directement le popup de paiement sans repasser
  // par le popup "débloquer l'analyse" ni l'écran versus -- voir ces deux
  // fichiers. On ne le propage que si on a bien une page précise à
  // retrouver (explicitRedirect), jamais vers /admin ou /matchs par défaut.
  if (explicitRedirect.value && route.query.autoPaywall === '1') {
    const separator = target.includes('?') ? '&' : '?'
    return `${target}${separator}autoPaywall=1`
  }

  return target
}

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
    // Conversion « Inscription » (sans effet si le tag n'est pas chargé).
    googleAds.trackSignUp()
    router.push(postLoginTarget())
  } catch {
    errorMessage.value = "Impossible de créer le compte pour le moment."
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="auth">
    <h1 class="visually-hidden">{{ activeTab === 'login' ? 'Connexion' : 'Créer un compte' }}</h1>
    <div class="tabs" role="tablist" aria-label="Connexion ou inscription">
      <button type="button" role="tab" :aria-selected="activeTab === 'login'" :class="{ active: activeTab === 'login' }" @click="activeTab = 'login'; errorMessage = ''">
        Connexion
      </button>
      <button type="button" role="tab" :aria-selected="activeTab === 'signup'" :class="{ active: activeTab === 'signup' }" @click="activeTab = 'signup'; errorMessage = ''">
        Créer un compte
      </button>
    </div>

    <p v-if="errorMessage" class="error" role="alert">{{ errorMessage }}</p>

    <form v-if="activeTab === 'login'" class="form" @submit.prevent="submitLogin">
      <p class="lead">Connecte-toi pour retrouver ton abonnement et les analyses complètes.</p>
      <label class="field">
        <span>Adresse e-mail</span>
        <input v-model="loginForm.email" class="t-field" type="email" autocomplete="email" required />
      </label>
      <label class="field">
        <span class="field-row">Mot de passe <RouterLink class="small-link" :to="{ name: 'forgot-password' }">Oublié ?</RouterLink></span>
        <input v-model="loginForm.password" class="t-field" type="password" autocomplete="current-password" required />
      </label>
      <button class="t-btn submit" type="submit" :disabled="submitting">
        {{ submitting ? 'Connexion…' : 'Se connecter' }}
      </button>
    </form>

    <form v-else class="form" @submit.prevent="submitSignup">
      <p class="lead">Le compte est gratuit. Tu ne paies que si tu prends un abonnement.</p>
      <div class="two">
        <label class="field">
          <span>Prénom</span>
          <input v-model="signupForm.firstName" class="t-field" type="text" autocomplete="given-name" required />
        </label>
        <label class="field">
          <span>Nom</span>
          <input v-model="signupForm.lastName" class="t-field" type="text" autocomplete="family-name" required />
        </label>
      </div>
      <label class="field">
        <span>Adresse e-mail</span>
        <input v-model="signupForm.email" class="t-field" type="email" autocomplete="email" required />
      </label>
      <label class="field">
        <span>Mot de passe <small>(8 caractères minimum)</small></span>
        <input v-model="signupForm.password" class="t-field" type="password" minlength="8" autocomplete="new-password" required />
      </label>
      <label class="check">
        <input v-model="signupForm.acceptTerms" type="checkbox" />
        <span>
          J'accepte les <RouterLink :to="{ name: 'cgu' }">CGU</RouterLink> et la
          <RouterLink :to="{ name: 'privacy' }">politique de confidentialité</RouterLink>.
        </span>
      </label>
      <button class="t-btn submit" type="submit" :disabled="submitting">
        {{ submitting ? 'Création du compte…' : 'Créer mon compte' }}
      </button>
      <p class="fine">
        Jeu responsable : les analyses Tennly aident à comprendre un match. Elles ne garantissent aucun gain.
      </p>
    </form>
  </div>
</template>

<style scoped>
.auth {
  max-width: 440px;
  margin: 56px auto 0;
}
.tabs {
  display: flex;
  border-bottom: 2px solid var(--ink);
}
.tabs button {
  flex: 1;
  padding: 0 0 12px;
  border: none;
  border-bottom: 4px solid transparent;
  margin-bottom: -2px;
  background: none;
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-xl);
  text-transform: uppercase;
  white-space: nowrap;
  color: var(--ink-3);
  cursor: pointer;
  text-align: left;
}
.tabs button.active {
  color: var(--ink);
  border-bottom-color: var(--lime);
}
.error {
  margin: 20px 0 0;
  padding: 10px 12px;
  border-radius: var(--r-control);
  background: #f8e4e1;
  color: var(--bad);
  font-weight: 600;
  font-size: var(--fs-sm);
}
.form {
  display: flex;
  flex-direction: column;
  gap: 16px;
  margin-top: 20px;
}
.lead {
  margin: 0 0 4px;
  color: var(--ink-2);
}
.field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: var(--fs-sm);
  font-weight: 650;
}
.field small {
  font-weight: 500;
  color: var(--ink-3);
}
.field-row {
  display: flex;
  justify-content: space-between;
}
.small-link {
  font-weight: 600;
  color: var(--ink-2);
  text-decoration: underline;
  text-underline-offset: 3px;
}
.two {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.check {
  display: flex;
  gap: 10px;
  font-size: var(--fs-sm);
  color: var(--ink-2);
}
.check input {
  flex: none;
  width: 18px;
  height: 18px;
  margin: 1px 0 0;
  accent-color: var(--ink);
}
.check a {
  color: var(--ink);
  text-decoration: underline;
  text-underline-offset: 2px;
}
.submit {
  width: 100%;
  min-height: 48px;
  margin-top: 4px;
}
.fine {
  margin: 0;
  font-size: var(--fs-xs);
  color: var(--ink-3);
}
@media (max-width: 420px) {
  .auth {
    margin-top: 32px;
  }
  .two {
    grid-template-columns: 1fr;
  }
}
</style>
