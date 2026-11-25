import { defineStore } from 'pinia'

const STORAGE_KEY = 'tennly.cookieConsent'
// À incrémenter quand la bannière ajoute un outil : un accord donné pour
// l'ancienne liste ne couvre pas le nouvel outil, on redemande.
// 2 = ajout de ChatGPT Ads.
const CONSENT_VERSION = 2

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
    // Mesure des conversions Google Ads et ChatGPT Ads (voir utils/adConversions.js).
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
      this.choice = { ...choice, version: CONSENT_VERSION, decidedAt: new Date().toISOString() }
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
    // Choix fait avec une bannière plus ancienne (outil publicitaire manquant) : il ne
    // couvrait pas la mesure publicitaire, on redemande via la bannière.
    return choice?.version === CONSENT_VERSION ? choice : null
  } catch {
    return null
  }
}
