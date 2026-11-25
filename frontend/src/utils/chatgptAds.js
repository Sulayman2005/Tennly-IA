/**
 * Pixel de mesure ChatGPT Ads (OpenAI) : suivi des inscriptions et des
 * abonnements venus des annonces ChatGPT.
 * Doc : https://developers.openai.com/ads/measurement-pixel
 *
 * RGPD / CNIL : comme utils/googleAds.js, ce module n'injecte RIEN tant que
 * load() n'est pas appelé, et App.vue ne l'appelle qu'après « Accepter » dans
 * la bannière cookies (cookieConsent.adsAllowed). Le pixel dépose deux
 * cookies propriétaires (__oppref : identifiant de clic, 30 jours ; __obref :
 * identifiant de navigateur, 365 jours) ; revoke() les supprime.
 *
 * Configuration (Vite fige cette valeur dans le bundle au build) :
 *   VITE_CHATGPT_ADS_PIXEL_ID   identifiant du pixel (Ads Manager > Conversions)
 * Sans VITE_CHATGPT_ADS_PIXEL_ID, tout est inactif (développement local).
 */
import { PLAN_VALUES_EUR } from './planValues'

const SDK_SRC = 'https://bzrcdn.openai.com/sdk/oaiq.min.js'

/**
 * @param {{ pixelId?: string }} config
 * @param {Window} win
 */
export function createChatgptAds(config, win = window) {
  const pixelId = config?.pixelId ?? ''
  // loaded : consentement en cours ; sdkInjected : SDK déjà ajouté à la page
  // (un nouvel accord après un retrait ne doit pas l'injecter une 2e fois).
  let loaded = false
  let sdkInjected = false

  // File d'attente officielle : les appels sont mémorisés jusqu'à ce que le
  // SDK soit téléchargé, qui les rejoue ensuite.
  function installQueue() {
    if (win.oaiq) return
    const queue = function () {
      // eslint-disable-next-line prefer-rest-params
      queue.q.push(arguments)
    }
    queue.q = []
    win.oaiq = queue
  }

  function load() {
    if (!pixelId) return false
    if (loaded) return true

    installQueue()
    win.oaiq('consent', true)
    loaded = true
    if (sdkInjected) return true

    win.oaiq('init', { pixelId })
    const script = win.document.createElement('script')
    script.async = true
    script.src = SDK_SRC
    win.document.head.appendChild(script)
    sdkInjected = true
    return true
  }

  // Retrait du consentement : le pixel n'envoie plus rien et efface ses cookies.
  function revoke() {
    if (!loaded) return
    win.oaiq('consent', false)
    loaded = false
  }

  function measure(eventName, data) {
    if (!loaded) return false
    win.oaiq('measure', eventName, data)
    return true
  }

  function trackSignUp() {
    return measure('registration_completed', { type: 'customer_action' })
  }

  // Montants en centimes (unités mineures ISO 4217), comme l'exige le pixel.
  function trackPurchase(planCode) {
    const value = PLAN_VALUES_EUR[planCode]
    if (value === undefined) return false
    return measure('subscription_created', {
      type: 'plan_enrollment',
      plan_id: planCode,
      amount: Math.round(value * 100),
      currency: 'EUR',
    })
  }

  return { load, revoke, trackSignUp, trackPurchase }
}

export const chatgptAds = createChatgptAds({
  pixelId: import.meta.env.VITE_CHATGPT_ADS_PIXEL_ID,
})
