/**
 * Point d'entrée unique des conversions publicitaires (Google Ads, ChatGPT
 * Ads) : les pages appellent ce module, qui relaie à chaque outil. Chaque
 * outil reste inactif tant que load() n'a pas été appelé, c'est-à-dire tant
 * que l'utilisateur n'a pas cliqué « Accepter » dans la bannière cookies.
 */
import { googleAds } from './googleAds'
import { chatgptAds } from './chatgptAds'

const PENDING_PURCHASE_KEY = 'tennly.pendingPurchasePlan'

/**
 * @param {Array<{ load: Function, trackSignUp: Function, trackPurchase: Function, revoke?: Function }>} trackers
 * @param {Window} win
 */
export function createAdConversions(trackers, win = window) {
  function load() {
    trackers.forEach((tracker) => tracker.load())
  }

  function revoke() {
    trackers.forEach((tracker) => tracker.revoke?.())
  }

  function trackSignUp() {
    trackers.forEach((tracker) => tracker.trackSignUp())
  }

  // Le paiement se fait chez Whop, qui renvoie sur la fiche du match avec
  // ?paiement=reussi sans dire quelle formule a été payée : on la note juste
  // avant la redirection (PaywallModal.vue) et on la relit au retour.
  function rememberPendingPurchase(planCode) {
    try {
      win.sessionStorage.setItem(PENDING_PURCHASE_KEY, planCode)
    } catch {
      // Stockage indisponible (navigation privée stricte) : l'achat ne sera
      // simplement pas compté, le paiement lui-même n'est pas affecté.
    }
  }

  function consumePendingPurchase() {
    try {
      const planCode = win.sessionStorage.getItem(PENDING_PURCHASE_KEY)
      win.sessionStorage.removeItem(PENDING_PURCHASE_KEY)
      return planCode
    } catch {
      return null
    }
  }

  // Lu une seule fois : un rechargement de la page de retour ne recompte pas.
  function trackPendingPurchase() {
    const planCode = consumePendingPurchase()
    if (!planCode) return
    trackers.forEach((tracker) => tracker.trackPurchase(planCode))
  }

  return { load, revoke, trackSignUp, rememberPendingPurchase, trackPendingPurchase }
}

export const adConversions = createAdConversions([googleAds, chatgptAds])
