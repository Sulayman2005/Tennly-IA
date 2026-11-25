import { describe, it, expect, beforeEach, vi } from 'vitest'
import { createAdConversions } from '../adConversions'

function fakeTracker() {
  return {
    load: vi.fn(() => true),
    revoke: vi.fn(),
    trackSignUp: vi.fn(() => true),
    trackPurchase: vi.fn(() => true),
  }
}

describe('adConversions', () => {
  let google
  let chatgpt
  let conversions

  beforeEach(() => {
    sessionStorage.clear()
    google = fakeTracker()
    chatgpt = fakeTracker()
    conversions = createAdConversions([google, chatgpt], window)
  })

  it('charge tous les outils de mesure', () => {
    conversions.load()

    expect(google.load).toHaveBeenCalledOnce()
    expect(chatgpt.load).toHaveBeenCalledOnce()
  })

  it("envoie l'inscription à chaque outil", () => {
    conversions.trackSignUp()

    expect(google.trackSignUp).toHaveBeenCalledOnce()
    expect(chatgpt.trackSignUp).toHaveBeenCalledOnce()
  })

  it("envoie l'achat noté avant Whop à chaque outil, une seule fois", () => {
    conversions.rememberPendingPurchase('starter')

    conversions.trackPendingPurchase()
    conversions.trackPendingPurchase()

    expect(google.trackPurchase).toHaveBeenCalledOnce()
    expect(google.trackPurchase).toHaveBeenCalledWith('starter')
    expect(chatgpt.trackPurchase).toHaveBeenCalledOnce()
    expect(chatgpt.trackPurchase).toHaveBeenCalledWith('starter')
  })

  it("n'envoie rien au retour de Whop si aucune formule n'a été notée", () => {
    conversions.trackPendingPurchase()

    expect(google.trackPurchase).not.toHaveBeenCalled()
    expect(chatgpt.trackPurchase).not.toHaveBeenCalled()
  })

  it('révoque les outils qui le permettent', () => {
    const withoutRevoke = { ...fakeTracker(), revoke: undefined }
    const mixed = createAdConversions([withoutRevoke, chatgpt], window)

    mixed.revoke()

    expect(chatgpt.revoke).toHaveBeenCalledOnce()
  })
})
