import { describe, it, expect, beforeEach } from 'vitest'
import { createChatgptAds } from '../chatgptAds'

const CONFIG = { pixelId: 'px_123' }

function freshWindow() {
  document.head.innerHTML = ''
  delete window.oaiq
  return window
}

// La file oaiq stocke l'objet `arguments` de chaque appel : on le convertit en tableau.
function calls(win) {
  return (win.oaiq?.q ?? []).map((entry) => Array.from(entry))
}

describe('chatgptAds', () => {
  let win

  beforeEach(() => {
    win = freshWindow()
  })

  it("n'injecte rien tant que load() n'a pas été appelé (pas de consentement)", () => {
    createChatgptAds(CONFIG, win)

    expect(document.querySelector('script[src*="bzrcdn.openai.com"]')).toBeNull()
    expect(win.oaiq).toBeUndefined()
  })

  it('injecte le SDK une seule fois et initialise le pixel', () => {
    const ads = createChatgptAds(CONFIG, win)

    expect(ads.load()).toBe(true)
    expect(ads.load()).toBe(true)

    const scripts = document.querySelectorAll('script[src*="bzrcdn.openai.com"]')
    expect(scripts).toHaveLength(1)
    expect(scripts[0].src).toBe('https://bzrcdn.openai.com/sdk/oaiq.min.js')
    expect(scripts[0].async).toBe(true)
    expect(calls(win)).toContainEqual(['init', { pixelId: 'px_123' }])
  })

  it("accorde le consentement de mesure avant l'init", () => {
    const ads = createChatgptAds(CONFIG, win)
    ads.load()

    const all = calls(win)
    const consentIndex = all.findIndex((c) => c[0] === 'consent' && c[1] === true)
    const initIndex = all.findIndex((c) => c[0] === 'init')
    expect(consentIndex).toBeGreaterThanOrEqual(0)
    expect(consentIndex).toBeLessThan(initIndex)
  })

  it("ne fait rien si l'identifiant du pixel n'est pas configuré", () => {
    const ads = createChatgptAds({ pixelId: '' }, win)

    expect(ads.load()).toBe(false)
    expect(document.querySelector('script')).toBeNull()
    expect(ads.trackSignUp()).toBe(false)
  })

  it("n'envoie aucune conversion si le pixel n'est pas chargé", () => {
    const ads = createChatgptAds(CONFIG, win)

    expect(ads.trackSignUp()).toBe(false)
    expect(ads.trackPurchase('pro')).toBe(false)
    expect(win.oaiq).toBeUndefined()
  })

  it("envoie l'événement d'inscription (registration_completed)", () => {
    const ads = createChatgptAds(CONFIG, win)
    ads.load()

    expect(ads.trackSignUp()).toBe(true)
    expect(calls(win)).toContainEqual(['measure', 'registration_completed', { type: 'customer_action' }])
  })

  it("envoie l'abonnement avec la formule et le prix en centimes (subscription_created)", () => {
    const ads = createChatgptAds(CONFIG, win)
    ads.load()

    expect(ads.trackPurchase('pro')).toBe(true)
    expect(calls(win)).toContainEqual([
      'measure',
      'subscription_created',
      { type: 'plan_enrollment', plan_id: 'pro', amount: 1900, currency: 'EUR' },
    ])
  })

  it('ignore une formule inconnue', () => {
    const ads = createChatgptAds(CONFIG, win)
    ads.load()

    expect(ads.trackPurchase('inconnue')).toBe(false)
  })

  it('retire le consentement (et les cookies du pixel) si on le révoque', () => {
    const ads = createChatgptAds(CONFIG, win)
    ads.load()

    ads.revoke()

    expect(calls(win)).toContainEqual(['consent', false])
    expect(ads.trackSignUp()).toBe(false)
  })

  it('réaccepter après un retrait réactive le pixel sans recharger le SDK', () => {
    const ads = createChatgptAds(CONFIG, win)
    ads.load()
    ads.revoke()

    expect(ads.load()).toBe(true)

    expect(document.querySelectorAll('script[src*="bzrcdn.openai.com"]')).toHaveLength(1)
    expect(calls(win).at(-1)).toEqual(['consent', true])
    expect(ads.trackSignUp()).toBe(true)
  })
})
