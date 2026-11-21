<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter, RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { api } from '@/api/client'

const router = useRouter()
const auth = useAuthStore()

const loading = ref(true)
const subscription = ref(null) // le plus récent abonnement du compte, actif ou non

// --- Profil (prénom / nom) --------------------------------------------
const profileForm = ref({ firstName: '', lastName: '' })
const savingProfile = ref(false)
const profileMessage = ref('')
const profileError = ref('')

// --- Mot de passe (utilisateur déjà connecté, voir ChangePasswordController,
// distinct du "mot de passe oublié" qui a son propre parcours par email) ---
const passwordForm = ref({ current: '', next: '', confirm: '' })
const savingPassword = ref(false)
const passwordMessage = ref('')
const passwordError = ref('')

// --- Résiliation d'abonnement -------------------------------------------
const askingCancelConfirm = ref(false) // confirmation à deux étapes plutôt qu'un window.confirm() natif
const cancelingSubscription = ref(false)
const cancelError = ref('')

const STATUS_LABELS = {
  trialing: "Période d'essai",
  active: 'Actif',
  past_due: 'Paiement en retard',
  canceled: 'Résilié',
}

const planPriceLabel = computed(() => {
  const plan = subscription.value?.plan
  if (!plan) return ''
  const amount = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: plan.currency || 'EUR' }).format(
    plan.priceCents / 100,
  )
  const per =
    { month: 'mois', monthly: 'mois', quarter: '3 mois', quarterly: '3 mois', year: 'an', yearly: 'an' }[plan.billingPeriod] ||
    plan.billingPeriod
  return `${amount} / ${per}`
})

function formatDate(isoString) {
  if (!isoString) return ''
  return new Date(isoString).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
}

async function loadAccount() {
  loading.value = true
  try {
    await auth.fetchCurrentUser()
    if (auth.user) {
      profileForm.value = { firstName: auth.user.firstName, lastName: auth.user.lastName }
    }
    // Le plus récent d'abord (trialing/active en priorité s'il y en a un) —
    // voir CurrentUserSubscriptionExtension côté backend, qui ne renvoie de
    // toute façon que les abonnements DU compte connecté.
    const subscriptions = await api.getMySubscriptions()
    subscription.value = subscriptions?.[0] ?? null
  } finally {
    loading.value = false
  }
}

onMounted(loadAccount)

async function saveProfile() {
  savingProfile.value = true
  profileMessage.value = ''
  profileError.value = ''
  try {
    await api.updateProfile(profileForm.value)
    await auth.fetchCurrentUser()
    profileMessage.value = 'Profil mis à jour.'
  } catch {
    profileError.value = 'Impossible de mettre à jour le profil pour le moment.'
  } finally {
    savingProfile.value = false
  }
}

async function savePassword() {
  passwordMessage.value = ''
  passwordError.value = ''

  if (passwordForm.value.next.length < 8) {
    passwordError.value = 'Le nouveau mot de passe doit faire au moins 8 caractères.'
    return
  }
  if (passwordForm.value.next !== passwordForm.value.confirm) {
    passwordError.value = 'Les deux mots de passe ne correspondent pas.'
    return
  }

  savingPassword.value = true
  try {
    await api.changePassword(passwordForm.value.current, passwordForm.value.next)
    passwordMessage.value = 'Mot de passe mis à jour.'
    passwordForm.value = { current: '', next: '', confirm: '' }
  } catch (e) {
    passwordError.value = e?.message || 'Mot de passe actuel incorrect.'
  } finally {
    savingPassword.value = false
  }
}

async function confirmCancelSubscription() {
  cancelingSubscription.value = true
  cancelError.value = ''
  try {
    await api.cancelSubscription()
    // Le webhook Whop (membership.cancel_at_period_end_changed, voir
    // WhopWebhookController côté backend) confirmera l'état exact juste
    // après, mais on rafraîchit tout de suite pour un retour instantané
    // dans l'UI plutôt que d'attendre.
    const subscriptions = await api.getMySubscriptions()
    subscription.value = subscriptions?.[0] ?? null
    askingCancelConfirm.value = false
  } catch (e) {
    cancelError.value = e?.message || 'Impossible de résilier ton abonnement pour le moment.'
  } finally {
    cancelingSubscription.value = false
  }
}

function logout() {
  auth.logout()
  router.push({ name: 'home' })
}
</script>

<template>
  <div class="account-wrap">
    <h1>Mon compte</h1>

    <div v-if="loading" class="loading">Chargement…</div>

    <template v-else>
      <!-- Profil -->
      <section class="card">
        <h2>Profil</h2>
        <p v-if="profileMessage" class="success">{{ profileMessage }}</p>
        <p v-if="profileError" class="error">{{ profileError }}</p>
        <form @submit.prevent="saveProfile">
          <div class="row">
            <label>Prénom<input v-model="profileForm.firstName" type="text" required /></label>
            <label>Nom<input v-model="profileForm.lastName" type="text" required /></label>
          </div>
          <label>Adresse email<input :value="auth.user?.email" type="email" disabled /></label>
          <button class="btn-primary" type="submit" :disabled="savingProfile">
            {{ savingProfile ? 'Enregistrement…' : 'Enregistrer' }}
          </button>
        </form>
      </section>

      <!-- Abonnement -->
      <section class="card">
        <h2>Abonnement</h2>

        <div v-if="!subscription" class="no-subscription">
          <p>Tu n'as pas encore d'abonnement actif.</p>
          <RouterLink class="btn-primary" :to="{ name: 'matches' }">Voir les matchs</RouterLink>
        </div>

        <div v-else class="subscription-card">
          <div class="sub-head">
            <span class="plan-name">{{ subscription.plan?.name }}</span>
            <span class="status-pill" :class="subscription.status">{{ STATUS_LABELS[subscription.status] || subscription.status }}</span>
          </div>
          <p v-if="subscription.complimentary" class="plan-price">Accès offert par Tennly</p>
          <p v-else class="plan-price">{{ planPriceLabel }}</p>

          <p v-if="subscription.complimentary" class="renew-notice">
            Aucun prélèvement : cet accès t'a été offert<template v-if="subscription.currentPeriodEnd">
            jusqu'au {{ formatDate(subscription.currentPeriodEnd) }}</template>.
          </p>

          <p v-else-if="subscription.cancelAtPeriodEnd" class="cancel-notice">
            Ton abonnement se termine le <strong>{{ formatDate(subscription.currentPeriodEnd) }}</strong> — tu
            gardes l'accès complet jusque-là.
          </p>
          <p v-else-if="subscription.status === 'canceled'" class="cancel-notice">
            Résilié le {{ formatDate(subscription.canceledAt) }}.
          </p>
          <p v-else-if="subscription.currentPeriodEnd" class="renew-notice">
            Prochain prélèvement le {{ formatDate(subscription.currentPeriodEnd) }}.
          </p>
          <p v-if="!subscription.complimentary && !subscription.cancelAtPeriodEnd && subscription.status !== 'canceled'" class="sub-terms">
            Sans engagement · renouvellement automatique · résiliable à tout moment, tu gardes l'accès jusqu'à la fin de la période payée.
          </p>

          <p v-if="cancelError" class="error">{{ cancelError }}</p>

          <template v-if="!subscription.complimentary && !subscription.cancelAtPeriodEnd && subscription.status !== 'canceled'">
            <button v-if="!askingCancelConfirm" class="btn-text-danger" type="button" @click="askingCancelConfirm = true">
              Résilier mon abonnement
            </button>
            <div v-else class="cancel-confirm">
              <p>
                Tu garderas l'accès jusqu'au {{ formatDate(subscription.currentPeriodEnd) }}, puis l'abonnement
                ne sera pas renouvelé. Confirmer ?
              </p>
              <div class="cancel-actions">
                <button class="btn-secondary" type="button" :disabled="cancelingSubscription" @click="askingCancelConfirm = false">
                  Annuler
                </button>
                <button class="btn-danger" type="button" :disabled="cancelingSubscription" @click="confirmCancelSubscription">
                  {{ cancelingSubscription ? 'Résiliation…' : 'Confirmer la résiliation' }}
                </button>
              </div>
            </div>
          </template>
        </div>
      </section>

      <!-- Mot de passe -->
      <section class="card">
        <h2>Mot de passe</h2>
        <p v-if="passwordMessage" class="success">{{ passwordMessage }}</p>
        <p v-if="passwordError" class="error">{{ passwordError }}</p>
        <form @submit.prevent="savePassword">
          <label>Mot de passe actuel<input v-model="passwordForm.current" type="password" required /></label>
          <div class="row">
            <label>Nouveau mot de passe<input v-model="passwordForm.next" type="password" minlength="8" required /></label>
            <label>Confirme le mot de passe<input v-model="passwordForm.confirm" type="password" minlength="8" required /></label>
          </div>
          <button class="btn-primary" type="submit" :disabled="savingPassword">
            {{ savingPassword ? 'Mise à jour…' : 'Changer le mot de passe' }}
          </button>
        </form>
      </section>

      <button class="logout-link" type="button" @click="logout">Se déconnecter</button>
    </template>
  </div>
</template>

<style scoped>
.account-wrap {
  max-width: 640px;
  margin: 0 auto;
  padding: 48px 16px 80px;
  display: flex;
  flex-direction: column;
  gap: 24px;
}
.account-wrap > h1 {
  margin: 0;
  font-size: 28px;
  color: var(--green);
}
.loading {
  color: var(--grey);
  font-size: 14px;
}
.card {
  background: var(--card);
  border-radius: var(--radius-card);
  box-shadow: var(--shadow-soft);
  padding: 28px;
}
.card h2 {
  margin: 0 0 18px;
  font-size: 17px;
}
form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
}
@media (max-width: 560px) {
  .row {
    grid-template-columns: 1fr;
  }
}
label {
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
}
label input {
  border: 1px solid var(--line);
  background: var(--bg);
  border-radius: 12px;
  padding: 12px 14px;
  font-size: 14px;
  font-weight: 400;
}
label input:focus {
  outline: none;
  border-color: var(--green);
  box-shadow: 0 0 0 3px rgba(12, 33, 72, 0.12);
}
label input:disabled {
  color: var(--grey);
  cursor: not-allowed;
}
.btn-primary {
  align-self: flex-start;
  background: var(--green);
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.success {
  background: rgba(93, 111, 143, 0.16);
  color: #8290a8;
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 13px;
  margin: 0;
}
.error {
  background: rgba(255, 69, 58, 0.16);
  color: #ff7b72;
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 13px;
  margin: 0;
}
.no-subscription {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 14px;
  color: var(--grey);
  font-size: 14px;
}
.sub-head {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 4px;
}
.plan-name {
  font-size: 18px;
  font-weight: 700;
}
.status-pill {
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  padding: 4px 10px;
  border-radius: var(--radius-pill);
  background: rgba(93, 111, 143, 0.16);
  color: #8290a8;
}
.status-pill.past_due {
  background: rgba(255, 159, 10, 0.16);
  color: #ffc766;
}
.status-pill.canceled {
  background: var(--line);
  color: var(--grey);
}
.plan-price {
  margin: 0 0 14px;
  color: var(--grey);
  font-size: 14px;
}
.sub-terms {
  margin: 4px 0 12px;
  font-size: 12.5px;
  line-height: 1.45;
  opacity: 0.7;
}

.cancel-notice {
  font-size: 13px;
  color: var(--amber);
  background: rgba(255, 159, 10, 0.16);
  padding: 10px 14px;
  border-radius: 10px;
  margin: 0 0 14px;
}
.renew-notice {
  font-size: 13px;
  color: var(--grey);
  margin: 0 0 14px;
}
.btn-text-danger {
  border: none;
  background: none;
  color: var(--red);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  padding: 0;
}
.cancel-confirm {
  background: rgba(255, 69, 58, 0.16);
  border-radius: 12px;
  padding: 16px;
  font-size: 13px;
  color: #ffb3ad;
}
.cancel-confirm p {
  margin: 0 0 12px;
}
.cancel-actions {
  display: flex;
  gap: 10px;
}
.btn-secondary {
  border: 1px solid var(--line);
  background: var(--bg);
  border-radius: var(--radius-pill);
  padding: 10px 18px;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}
.btn-danger {
  border: none;
  background: var(--red);
  color: #fff;
  border-radius: var(--radius-pill);
  padding: 10px 18px;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}
.btn-secondary:disabled,
.btn-danger:disabled {
  opacity: 0.7;
  cursor: default;
}
.logout-link {
  align-self: center;
  border: none;
  background: none;
  color: var(--grey);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  text-decoration: underline;
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .account-wrap > h1 {
  color: #fff;
}
html.theme-night label input:focus {
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.17);
}
</style>
