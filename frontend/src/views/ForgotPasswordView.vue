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

      <RouterLink class="back-link" :to="{ name: 'connexion' }">Retour à la connexion</RouterLink>
    </div>
  </div>
</template>

<style scoped>
/* Refonte « feuille de match » (18/11/2026) : même formulaire que /connexion. */
.reset-wrap {
  max-width: 440px;
  margin: 56px auto 0;
}
h1 {
  margin: 0;
  padding-bottom: 12px;
  border-bottom: 2px solid var(--ink);
  font-stretch: 75%;
  font-weight: 800;
  font-size: var(--fs-2xl);
  text-transform: uppercase;
}
.lead {
  margin: 20px 0 0;
  color: var(--ink-2);
}
.lead a {
  color: var(--ink);
  font-weight: 650;
  text-decoration: underline;
  text-underline-offset: 3px;
}
.error {
  margin: 16px 0 0;
  padding: 10px 12px;
  border-radius: var(--r-control);
  background: #f8e4e1;
  color: var(--bad);
  font-weight: 600;
  font-size: var(--fs-sm);
}
form {
  display: flex;
  flex-direction: column;
  gap: 16px;
  margin-top: 20px;
}
label {
  display: flex;
  flex-direction: column;
  gap: 6px;
  font-size: var(--fs-sm);
  font-weight: 650;
}
input {
  min-height: 44px;
  padding: 10px 12px;
  border: 1px solid var(--rule-strong);
  border-radius: var(--r-control);
  background: var(--sheet);
  font-weight: 400;
  font-size: var(--fs-md);
}
input:focus {
  outline: 2px solid var(--ink);
  outline-offset: 0;
  border-color: var(--ink);
}
.btn-primary {
  width: 100%;
  min-height: 48px;
  margin-top: 16px;
}
form .btn-primary {
  margin-top: 4px;
}
.spinner {
  display: none;
}
.back-link {
  display: inline-block;
  margin-top: 24px;
  font-size: var(--fs-sm);
  font-weight: 600;
  color: var(--ink-2);
  text-decoration: underline;
  text-underline-offset: 3px;
}
</style>
