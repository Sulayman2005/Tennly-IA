/**
 * Tag Google Ads (gtag.js) : suivi des inscriptions et des abonnements
 * venus des campagnes.
 *
 * RGPD / CNIL : ce module n'injecte RIEN tant que load() n'est pas appelé, et
 * App.vue ne l'appelle qu'après « Accepter » dans la bannière cookies
 * (cookieConsent.adsAllowed). Consent Mode v2 : comme le tag n'est chargé
 * qu'après accord, ad_storage/ad_user_data sont accordés ; la
 * personnalisation (remarketing) reste refusée, la bannière ne la mentionne pas.
 *
 * Configuration (Vite fige ces valeurs dans le bundle au build) :
 *   VITE_GOOGLE_ADS_ID              ex. AW-1234567890
 *   VITE_GOOGLE_ADS_SIGNUP_LABEL    libellé de la conversion « Inscription »
 *   VITE_GOOGLE_ADS_PURCHASE_LABEL  libellé de la conversion « Achat »
 * Sans VITE_GOOGLE_ADS_ID, tout est inactif (développement local).
 * Les pages passent par utils/adConversions.js, qui relaie aussi à ChatGPT Ads.
 */
import { PLAN_VALUES_EUR } from './planValues'

const GTAG_SRC = 'https://www.googletagmanager.com/gtag/js'

/**
 * @param {{ id?: string, signupLabel?: string, purchaseLabel?: string }} config
 * @param {Window} win
 */
export function createGoogleAds(config, win = window) {
  const id = config?.id ?? ''
  let loaded = false

  function gtag() {
    // gtag.js attend l'objet `arguments` lui-même, pas un tableau.
    // eslint-disable-next-line prefer-rest-params
    win.dataLayer.push(arguments)
  }

  function load() {
    if (!id) return false
    if (loaded) return true

    win.dataLayer = win.dataLayer || []
    win.gtag = gtag
    gtag('consent', 'default', {
      ad_storage: 'granted',
      ad_user_data: 'granted',
      ad_personalization: 'denied',
      analytics_storage: 'denied',
    })
    gtag('js', new Date())
    gtag('config', id)

    const script = win.document.createElement('script')
    script.async = true
    script.src = `${GTAG_SRC}?id=${encodeURIComponent(id)}`
    win.document.head.appendChild(script)

    loaded = true
    return true
  }

  function sendConversion(label, extra = {}) {
    if (!loaded || !label) return false
    gtag('event', 'conversion', { send_to: `${id}/${label}`, ...extra })
    return true
  }

  function trackSignUp() {
    return sendConversion(config?.signupLabel)
  }

  // La formule payée est retrouvée au retour de Whop par utils/adConversions.js.
  function trackPurchase(planCode) {
    const value = PLAN_VALUES_EUR[planCode]
    if (value === undefined) return false
    return sendConversion(config?.purchaseLabel, { value, currency: 'EUR' })
  }

  return { load, trackSignUp, trackPurchase }
}

export const googleAds = createGoogleAds({
  id: import.meta.env.VITE_GOOGLE_ADS_ID,
  signupLabel: import.meta.env.VITE_GOOGLE_ADS_SIGNUP_LABEL,
  purchaseLabel: import.meta.env.VITE_GOOGLE_ADS_PURCHASE_LABEL,
})
