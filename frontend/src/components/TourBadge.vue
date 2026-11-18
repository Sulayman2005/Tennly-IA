<script setup>
// Petit badge "ATP"/"WTA" — sert uniquement à distinguer visuellement les
// deux circuits dans l'interface (voir ml-service/import_real_data.py et
// import_upcoming_matches.py pour la donnée elle-même, colonne player.tour).
// Un match n'oppose jamais un joueur ATP à une joueuse WTA (deux pools Elo
// totalement séparés), donc ce badge est purement informatif ici, jamais
// utilisé pour filtrer quoi que ce soit.
defineProps({
  tour: { type: String, required: true }, // 'atp' | 'wta'
  // À activer sur un fond déjà coloré/sombre (ex. MatchCard, dégradé vert) —
  // sinon les teintes bleu/rose ci-dessous deviennent illisibles.
  onDark: { type: Boolean, default: false },
})
</script>

<template>
  <span
    class="tour-badge"
    :class="[tour === 'wta' ? 'wta' : 'atp', { 'on-dark': onDark }]"
  >{{ tour === 'wta' ? 'WTA' : 'ATP' }}</span>
</template>

<style scoped>
.tour-badge {
  display: inline-flex;
  align-items: center;
  flex: none;
  padding: 0 4px;
  border: 1px solid var(--rule-strong);
  border-radius: 3px;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.04em;
  line-height: 1.5;
  color: var(--ink-2);
}
/* ATP et WTA se distinguent par le libellé ; la WTA en aplat encre pour
   rester lisible sans dépendre d'une couleur. */
.tour-badge.wta {
  background: var(--ink);
  border-color: var(--ink);
  color: var(--paper);
}
.tour-badge.on-dark {
  border-color: rgba(251, 250, 246, 0.5);
  background: transparent;
  color: var(--paper);
}
</style>