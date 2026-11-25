import { describe, it, expect, beforeEach } from 'vitest'
import { createGoogleAds } from '../googleAds'

const CONFIG = { id: 'AW-123', signupLabel: 'signupLbl', purchaseLabel: 'purchaseLbl' }

function freshWindow() {
  document.head.innerHTML = ''
  sessionStorage.clear()
  delete window.dataLayer
  delete window.gtag
  return window
}

// gtag() pousse l'objet `arguments` dans dataLayer : on le convertit en tableau.
function calls(win) {
  return (win.dataLayer ?? []).map((entry) => Array.from(entry))
}

describe('googleAds', () => {
  let win

  beforeEach(() => {
    win = freshWindow()
  })

  it("n'injecte rien tant que load() n'a pas été appelé (pas de consentement)", () => {
    createGoogleAds(CONFIG, win)

    expect(document.querySelector('script[src*="googletagmanager"]')).toBeNull()
    expect(win.dataLayer).toBeUndefined()
  })

  it("injecte le script gtag une seule fois avec l'identifiant AW", () => {
    const ads = createGoogleAds(CONFIG, win)

    expect(ads.load()).toBe(true)
    expect(ads.load()).toBe(true)

    const scripts = document.querySelectorAll('script[src*="googletagmanager"]')
    expect(scripts).toHaveLength(1)
    expect(scripts[0].src).toContain('id=AW-123')
    expect(scripts[0].async).toBe(true)
    expect(calls(win)).toContainEqual(['config', 'AW-123'])
  })

  it('accorde le consentement publicitaire (Consent Mode v2) avant le config', () => {
    const ads = createGoogleAds(CONFIG, win)
    ads.load()

    const all = calls(win)
    const consentIndex = all.findIndex((c) => c[0] === 'consent' && c[1] === 'default')
    const configIndex = all.findIndex((c) => c[0] === 'config')
    expect(all[consentIndex][2]).toMatchObject({ ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'denied' })
    expect(consentIndex).toBeLessThan(configIndex)
  })

  it("ne fait rien si l'identifiant AW n'est pas configuré", () => {
    const ads = createGoogleAds({ id: '' }, win)

    expect(ads.load()).toBe(false)
    expect(document.querySelector('script')).toBeNull()
    expect(ads.trackSignUp()).toBe(false)
  })

  it("n'envoie aucune conversion si le tag n'est pas chargé", () => {
    const ads = createGoogleAds(CONFIG, win)

    expect(ads.trackSignUp()).toBe(false)
    expect(win.dataLayer).toBeUndefined()
  })

  it("envoie la conversion d'inscription avec son libellé", () => {
    const ads = createGoogleAds(CONFIG, win)
    ads.load()

    expect(ads.trackSignUp()).toBe(true)
    expect(calls(win)).toContainEqual(['event', 'conversion', { send_to: 'AW-123/signupLbl' }])
  })

  it("envoie la conversion d'achat avec le prix de la formule payée", () => {
    const ads = createGoogleAds(CONFIG, win)
    ads.load()
    ads.rememberPendingPurchase('vip')

    expect(ads.trackPendingPurchase()).toBe(true)
    expect(calls(win)).toContainEqual([
      'event',
      'conversion',
      { send_to: 'AW-123/purchaseLbl', value: 19.99, currency: 'EUR' },
    ])
  })

  it("ne compte l'achat qu'une fois (rechargement de la page de retour)", () => {
    const ads = createGoogleAds(CONFIG, win)
    ads.load()
    ads.rememberPendingPurchase('classique')

    expect(ads.trackPendingPurchase()).toBe(true)
    expect(ads.trackPendingPurchase()).toBe(false)
  })

  it('ignore une formule inconnue', () => {
    const ads = createGoogleAds(CONFIG, win)
    ads.load()
    ads.rememberPendingPurchase('inconnue')

    expect(ads.trackPendingPurchase()).toBe(false)
  })

  it("n'envoie pas l'achat sans libellé de conversion d'achat", () => {
    const ads = createGoogleAds({ id: 'AW-123', signupLabel: 'signupLbl' }, win)
    ads.load()
    ads.rememberPendingPurchase('vip')

    expect(ads.trackPendingPurchase()).toBe(false)
  })
})
