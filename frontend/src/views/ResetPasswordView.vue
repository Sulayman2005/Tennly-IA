<script setup>
import { ref, computed } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { api } from '@/api/client'

const route = useRoute()
const router = useRouter()

// Le token vient du lien reçu par email (voir PasswordResetService côté
// backend, qui construit exactement cette URL) — jamais saisi à la main.
const token = computed(() => (typeof route.query.token === 'string' ? route.query.token : ''))

const password = ref('')
const confirmPassword = ref('')
const submitting = ref(false)
const done = ref(false)
const errorMessage = ref('')

async function submit() {
  errorMessage.value = ''

  if (password.value.length < 8) {
    errorMessage.value = 'Le mot de passe doit faire au moins 8 caractères.'
    return
  }
  if (password.value !== confirmPassword.value) {
    errorMessage.value = 'Les deux mots de passe ne correspondent pas.'
    return
  }

  submitting.value = true
  try {
    await api.resetPassword(token.value, password.value)
    done.value = true
  } catch (e) {
    errorMessage.value = e?.message || 'Ce lien est invalide ou a expiré, redemande un email.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="reset-wrap">
    <div class="reset-card">
      <h1>Nouveau mot de passe</h1>

      <template v-if="!token">
        <p class="lead">
          Ce lien est incomplet. Redemande un email de réinitialisation depuis la page
          <RouterLink :to="{ name: 'forgot-password' }">mot de passe oublié</RouterLink>.
        </p>
      </template>

      <template v-else-if="!done">
        <p class="lead">Choisis un nouveau mot de passe pour ton compte Tennly.</p>
        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
        <form @submit.prevent="submit">
          <label>Nouveau mot de passe<input v-model="password" type="password" minlength="8" required autofocus /></label>
          <label>Confirme le mot de passe<input v-model="confirmPassword" type="password" minlength="8" required /></label>
          <button class="btn-primary" type="submit" :disabled="submitting">
            <span v-if="submitting" class="spinner" aria-hidden="true"></span>
            {{ submitting ? 'Mise à jour…' : 'Valider le nouveau mot de passe' }}
          </button>
        </form>
      </template>

      <template v-else>
        <p class="lead">Ton mot de passe a bien été mis à jour.</p>
        <button class="btn-primary" type="button" @click="router.push({ name: 'connexion' })">
          Aller à la connexion
        </button>
      </template>
    </div>
  </div>
</template>

<style scoped>
.reset-wrap {
  display: flex;
  justify-content: center;
  padding: 64px 16px 80px;
}
.reset-card {
  width: 100%;
  max-width: 420px;
  background: var(--card);
  border-radius: var(--radius-card);
  box-shadow: var(--shadow-soft);
  padding: 36px 32px;
}
.reset-card h1 {
  margin: 0 0 12px;
  font-size: 22px;
  color: var(--green);
}
.lead {
  margin: 0 0 24px;
  font-size: 14px;
  line-height: 1.6;
  color: var(--grey);
}
.lead a {
  color: var(--green);
  font-weight: 600;
  text-decoration: underline;
}
form {
  display: flex;
  flex-direction: column;
  gap: 16px;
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
  transition: border-color 0.25s var(--ease-premium), box-shadow 0.25s var(--ease-premium);
}
label input:focus {
  outline: none;
  border-color: var(--green);
  box-shadow: 0 0 0 3px rgba(12, 33, 72, 0.12);
}
.btn-primary {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  background: var(--green);
  width: 100%;
}
.btn-primary:disabled {
  opacity: 0.75;
  cursor: default;
}
.spinner {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  border: 2px solid rgba(255, 255, 255, 0.35);
  border-top-color: #fff;
  animation: spin 0.7s linear infinite;
}
@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
.error {
  background: rgba(255, 69, 58, 0.16);
  color: #ff7b72;
  padding: 10px 14px;
  border-radius: 10px;
  font-size: 13px;
  margin: 0 0 16px;
}
</style>

<!-- THEME-NIGHT:AUTO -->
<style scoped>
/* Thème bleu nuit (généré le 19/11/2026 à partir des styles ci-dessus) :
   actif quand <html> a la classe theme-night (voir composables/useTheme.js).
   Fonds clairs -> bleu nuit, textes foncés -> blanc, traits clairs -> blanc
   translucide. Ne pas modifier à la main : relancer le générateur,
   ou ajouter les retouches dans le bloc "Retouches manuelles" plus bas. */
html.theme-night .reset-card h1 {
  color: #fff;
}
html.theme-night .lead a {
  color: #fff;
}
html.theme-night label input:focus {
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.17);
}
html.theme-night .spinner {
  border-top-color: rgba(255, 255, 255, 0.14);
}
</style>
