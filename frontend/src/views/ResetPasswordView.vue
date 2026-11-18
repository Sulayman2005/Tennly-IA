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
