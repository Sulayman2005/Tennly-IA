<script setup>
import { RouterLink } from 'vue-router'
</script>

<template>
  <div class="notfound-wrap">
    <div class="notfound-card">
      <p class="code">404</p>
      <h1>Cette page n'existe pas</h1>
      <p class="lead">
        Le lien est peut-être incorrect ou la page a été déplacée. Tu peux retrouver les matchs
        du moment ou revenir à l'accueil.
      </p>
      <div class="actions">
        <RouterLink class="btn-primary" :to="{ name: 'matches' }">Voir les matchs</RouterLink>
        <RouterLink class="back-link" :to="{ name: 'home' }">← Retour à l'accueil</RouterLink>
      </div>
    </div>
  </div>
</template>

<style scoped>
.notfound-wrap {
  display: flex;
  justify-content: center;
  padding: 64px 16px 80px;
}
.notfound-card {
  width: 100%;
  max-width: 420px;
  background: var(--card);
  border-radius: var(--radius-card);
  box-shadow: var(--shadow-soft);
  padding: 40px 32px;
  text-align: center;
}
.code {
  margin: 0 0 8px;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: var(--grey);
}
.notfound-card h1 {
  margin: 0 0 12px;
  font-size: 22px;
  color: var(--green);
}
.lead {
  margin: 0 0 28px;
  font-size: 14px;
  line-height: 1.6;
  color: var(--grey);
}
.actions {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 16px;
}
.btn-primary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--green);
  color: #fff;
  border-radius: 12px;
  padding: 12px 24px;
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
  transition: opacity 0.25s var(--ease-premium);
}
.btn-primary:hover {
  opacity: 0.9;
}
.back-link {
  font-size: 13px;
  font-weight: 600;
  color: var(--green);
}
</style>
