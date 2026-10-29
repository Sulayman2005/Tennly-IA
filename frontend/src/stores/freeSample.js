import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api, ApiError } from '@/api/client'

/**
 * Essai gratuit, passe "un match différent par visiteur" (29/10/2026) : un
 * visiteur (même anonyme) se voit assigner, une seule fois, UN match tiré
 * au hasard parmi ceux marqués éligibles par un admin (TennisMatch::$freeSample
 * — un POOL désormais, plus un match unique global, voir
 * AdminMatchAnalysisView.vue côté backend). L'assignation est mémorisée
 * côté serveur via un cookie anonyme (voir GetFreeSampleMatchController /
 * FreeTrialAssignment) : rappeler GET /api/free-sample-match renvoie
 * toujours LE MÊME match pour ce visiteur, jamais un nouveau tirage.
 *
 * Ce store centralise l'appel pour que toute l'app (HomeView.vue,
 * MatchCard.vue, MatchDetailView.vue) partage la même info — un seul fetch
 * réseau, et surtout la même réponse partout : comparer `match.id` à
 * `freeSample.match?.id` est désormais la SEULE façon correcte de savoir si
 * UN match précis est le match gratuit DE CE visiteur (TennisMatch::$freeSample
 * brut ne le dit plus, il ne reflète que l'appartenance au pool — voir son
 * commentaire côté backend).
 */
export const useFreeSampleStore = defineStore('freeSample', () => {
  const match = ref(null)
  const loaded = ref(false)
  let inFlight = null

  function fetchFreeSampleMatch() {
    if (loaded.value) return Promise.resolve(match.value)
    if (!inFlight) {
      inFlight = api
        .get('/api/free-sample-match')
        .then((data) => {
          match.value = data
        })
        .catch((e) => {
          // 404 : état normal tant qu'aucun match n'est éligible (voir
          // GetFreeSampleMatchController) — comme avant, silencieux, pas
          // d'erreur affichée. Toute autre erreur (réseau...) laisse match
          // à null sans bloquer le reste de la page.
          match.value = null
          if (!(e instanceof ApiError && 404 === e.status)) {
            // rien de plus à faire ici — silencieux par design.
          }
        })
        .finally(() => {
          loaded.value = true
          inFlight = null
        })
    }
    return inFlight
  }

  return { match, loaded, fetchFreeSampleMatch }
})
