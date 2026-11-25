import { describe, it, expect, beforeEach } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useCookieConsentStore } from '../cookieConsent'

describe('cookieConsent', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
  })

  it('refuse la mesure publicitaire tant que rien n’est choisi', () => {
    const consent = useCookieConsentStore()

    expect(consent.hasDecided).toBe(false)
    expect(consent.adsAllowed).toBe(false)
  })

  it('« Accepter » autorise mesure d’audience et mesure publicitaire', () => {
    const consent = useCookieConsentStore()
    consent.acceptAll()

    expect(consent.analyticsAllowed).toBe(true)
    expect(consent.adsAllowed).toBe(true)
  })

  it('« Refuser » bloque la mesure publicitaire', () => {
    const consent = useCookieConsentStore()
    consent.refuseNonEssential()

    expect(consent.adsAllowed).toBe(false)
  })

  it('un ancien accord, donné avant l’ajout de Google Ads, ne vaut pas accord publicitaire', () => {
    localStorage.setItem('tennly.cookieConsent', JSON.stringify({ analytics: true, decidedAt: '2026-11-01' }))
    setActivePinia(createPinia())
    const consent = useCookieConsentStore()

    expect(consent.adsAllowed).toBe(false)
    expect(consent.hasDecided).toBe(false)
  })
})
