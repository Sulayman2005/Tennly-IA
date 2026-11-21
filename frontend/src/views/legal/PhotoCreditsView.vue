<script setup>
import { ref, computed, onMounted } from 'vue'

/**
 * Crédits photos (21/11/2026) — obligatoire : les photos des joueurs viennent
 * de Wikimedia Commons sous licences Creative Commons (CC BY, CC BY-SA...),
 * qui exigent de citer l'auteur, la licence et la source.
 *
 * Données : /uploads/players/credits.json, écrit par
 * ml-service/import_player_photos_sport.py à chaque photo choisie
 * ({ id: { name, file, author, license, source } }). Rien n'est saisi à la main.
 */
const credits = ref([])
const loading = ref(true)
const failed = ref(false)
const query = ref('')

function norm(s) {
  return (s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
}

onMounted(async () => {
  try {
    const res = await fetch('/uploads/players/credits.json', { cache: 'no-cache' })
    if (!res.ok) throw new Error(String(res.status))
    const data = await res.json()
    credits.value = Object.values(data ?? {})
      .filter((c) => c && c.name && c.source)
      .sort((a, b) => a.name.localeCompare(b.name, 'fr'))
  } catch {
    failed.value = true
  } finally {
    loading.value = false
  }
})

const shown = computed(() => {
  const q = norm(query.value.trim())
  return q ? credits.value.filter((c) => norm(c.name).includes(q)) : credits.value
})
</script>

<template>
  <div class="pc">
    <h1>Crédits <b>photos</b></h1>
    <p class="pc-lead">
      Les photos des joueurs viennent de <a href="https://commons.wikimedia.org" target="_blank" rel="noopener noreferrer">Wikimedia Commons</a>,
      la photothèque libre de Wikipédia. Elles sont publiées par leurs auteurs sous licence libre
      (Creative Commons ou domaine public) : merci à eux. Chaque photo est citée ci-dessous avec son auteur,
      sa licence et un lien vers sa page d’origine. Les photos sont recadrées pour l’affichage.
    </p>
    <p class="pc-lead pc-lead--small">
      Les photos des joueurs sans crédit dans cette liste proviennent de la page Wikipédia du joueur : leur auteur et
      leur licence sont indiqués sur la page Wikimedia Commons de l’image. Tu es l’auteur d’une photo et tu souhaites
      une correction ou un retrait ? Écris-nous depuis la page <RouterLink to="/mentions-legales">Mentions légales</RouterLink>.
    </p>

    <label class="pc-search">
      <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M21 21l-4.3-4.3" /></svg>
      <input v-model="query" type="search" placeholder="Chercher un joueur…" aria-label="Chercher un joueur" />
    </label>

    <p v-if="loading" class="pc-state">Chargement des crédits…</p>
    <p v-else-if="failed" class="pc-state">Les crédits ne sont pas disponibles pour le moment.</p>
    <p v-else-if="!shown.length" class="pc-state">Aucun joueur trouvé.</p>

    <ul v-else class="pc-list">
      <li v-for="c in shown" :key="c.source">
        <span class="pc-name">{{ c.name }}</span>
        <span class="pc-meta">
          Photo : {{ c.author || 'auteur indiqué sur la page source' }}<template v-if="c.license"> · {{ c.license }}</template>
          · <a :href="c.source" target="_blank" rel="noopener noreferrer">Wikimedia Commons ↗</a>
        </span>
      </li>
    </ul>
    <p v-if="!loading && !failed" class="pc-count">{{ credits.length }} photos créditées</p>
  </div>
</template>

<style scoped>
.pc {
  max-width: 760px;
  margin: 0 auto;
  padding: 24px 0 40px;
  font-family: 'Montserrat', 'Inter', system-ui, sans-serif;
  color: var(--ink);
}
h1 {
  margin: 0 0 12px;
  font-size: clamp(28px, 7vw, 40px);
  font-weight: 400;
  letter-spacing: -0.02em;
}
h1 b {
  font-weight: 800;
}
.pc-lead {
  margin: 0 0 10px;
  font-size: 14.5px;
  line-height: 1.55;
  color: var(--grey);
}
.pc-lead--small {
  font-size: 13px;
}
.pc-lead a {
  font-weight: 700;
  color: var(--ink);
}
.pc-search {
  display: flex;
  align-items: center;
  gap: 10px;
  margin: 20px 0 14px;
  padding: 0 16px;
  height: 48px;
  border-radius: 999px;
  background: var(--card);
  box-shadow: inset 0 0 0 1px var(--line);
}
.pc-search svg {
  width: 18px;
  height: 18px;
  flex: none;
  fill: none;
  stroke: var(--grey);
  stroke-width: 2;
  stroke-linecap: round;
}
.pc-search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  font: inherit;
  font-size: 15px;
  color: var(--ink);
  outline: none;
}
.pc-list {
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: 22px;
  background: var(--card);
  box-shadow: 0 2px 20px rgba(7, 21, 45, 0.06);
  overflow: hidden;
}
.pc-list li {
  display: grid;
  gap: 3px;
  padding: 12px 18px;
  border-bottom: 1px solid var(--line);
}
.pc-list li:last-child {
  border-bottom: 0;
}
.pc-name {
  font-size: 14.5px;
  font-weight: 700;
}
.pc-meta {
  font-size: 12.5px;
  line-height: 1.45;
  color: var(--grey);
  overflow-wrap: anywhere;
}
.pc-meta a {
  font-weight: 700;
  color: var(--ink);
  white-space: nowrap;
}
.pc-state,
.pc-count {
  margin: 16px 4px;
  font-size: 13px;
  color: var(--grey);
}
html.theme-night .pc-list {
  box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.07);
}
</style>
