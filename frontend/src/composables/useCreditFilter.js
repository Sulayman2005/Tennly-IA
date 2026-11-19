// Filtre "Crédit" de la page des matchs (19/11/2026) : le bouton est dans le
// header (App.vue), la liste dans MatchesView.vue — état partagé entre les deux.
// Le système de crédits n'existe pas encore : activé, la page affiche
// honnêtement "Les matchs à crédit arrivent bientôt".
import { ref } from 'vue'

const creditOnly = ref(false)

export function useCreditFilter() {
  return { creditOnly }
}
