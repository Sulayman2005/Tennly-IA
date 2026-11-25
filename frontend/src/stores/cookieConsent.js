import { defineStore } from 'pinia'

const STORAGE_KEY = 'tennly.cookieConsent'

/**
 * Consentement cookies (RGPD) — un seul choix stocké en local, jamais envoyé
 * au backend (pas besoin de compte pour naviguer). Tant qu'aucun outil
 * d'analytics n'est réellement branché, `analytics` ne sert à rien de plus
 * que d'être lu plus tard : le jour où Google Analytics (ou équivalent) est
 * ajouté, son script ne doit être injecté que si `analytics === true` —
 * jamais avant que l'utilisateur ait donné son accord.
 */
export const useCookieConsentStore = defineStore('cookieConsent', {
  state: () => ({
    // null = aucun choix fait pour l'instant (la bannière doit s'afficher).
    choice: loadChoice(),
  }),
  getters: {
    hasDecided: (state) => state.choice !== null,
    analyticsAllowed: (state) => state.choice?.analytics === true,
    // Mesure des conversions Google Ads (voir utils/googleAds.js).
    adsAllowed: (state) => state.choice?.ads === true,
  },
  actions: {
    acceptAll() {
      this.setChoice({ analytics: true, ads: true })
    },
    refuseNonEssential() {
      this.setChoice({ analytics: false, ads: false })
    },
    setChoice(choice) {
      this.choice = { ...choice, decidedAt: new Date().toISOString() }
      localStorage.setItem(STORAGE_KEY, JSON.stringify(this.choice))
    },
    reset() {
      this.choice = null
      localStorage.removeItem(STORAGE_KEY)
    },
  },
})

function loadChoice() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (!raw) return null
    const choice = JSON.parse(raw)
    // Choix fait avant l'ajout de Google Ads (pas de clé `ads`) : il ne
    // couvrait pas la mesure publicitaire, on redemande via la bannière.
    return choice && 'ads' in choice ? choice : null
  } catch {
    return null
  }
}
