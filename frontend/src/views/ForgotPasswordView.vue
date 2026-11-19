<script setup>
import { ref } from 'vue'
import { RouterLink } from 'vue-router'
import { api } from '@/api/client'

const email = ref('')
const submitting = ref(false)
const submitted = ref(false)
const errorMessage = ref('')

async function submit() {
  submitting.value = true
  errorMessage.value = ''
  try {
    // Le backend renvoie toujours le même message générique, que l'email
    // corresponde à un compte ou non (voir ForgotPasswordController) — on
    // affiche donc simplement l'état "envoyé", sans jamais confirmer ou
    // infirmer l'existence d'un compte pour cette adresse.
    await api.forgotPassword(email.value)
    submitted.value = true
  } catch {
    errorMessage.value = "Impossible d'envoyer l'email pour le moment, réessaie dans un instant."
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="reset-wrap">
    <div class="reset-card">
      <h1>Mot de passe oublié</h1>

      <template v-if="!submitted">
        <p class="lead">
          Indique l'adresse email de ton compte Tennly, on t'envoie un lien pour choisir un nouveau
          mot de passe.
        </p>
        <p v-if="errorMessage" class="error">{{ errorMessage }}</p>
        <form @submit.prevent="submit">
          <label>Adresse email<input v-model="email" type="email" required autofocus /></label>
          <button class="btn-primary" type="submit" :disabled="submitting">
            <span v-if="submitting" class="spinner" aria-hidden="true"></span>
            {{ submitting ? 'Envoi…' : 'Envoyer le lien' }}
          </button>
        </form>
      </template>

      <template v-else>
        <p class="lead">
          Si un compte existe avec cette adresse, un email vient d'être envoyé avec un lien pour
          réinitialiser ton mot de passe. Pense à vérifier tes spams s'il n'arrive pas d'ici
          quelques minutes.
        </p>
      </template>

      <RouterLink class="back-link" :to="{ name: 'connexion' }">← Retour à la connexion</RouterLink>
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
.back-link {
  display: inline-block;
  margin-top: 24px;
  font-size: 13px;
  font-weight: 600;
  color: var(--green);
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
html.theme-night label input:focus {
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.17);
}
html.theme-night .spinner {
  border-top-color: rgba(255, 255, 255, 0.14);
}
html.theme-night .back-link {
  color: #fff;
}
</style>
