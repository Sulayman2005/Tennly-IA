// Message de bienvenue affiché une seule fois sur /matchs juste après une
// connexion / inscription lancée depuis une analyse verrouillée (19/11/2026).
// Un simple drapeau en sessionStorage plutôt qu'un paramètre d'URL : l'URL
// reste propre et le message ne revient pas si on recharge la page.
const KEY = 'tennly-welcome'

export function markWelcome() {
  try {
    sessionStorage.setItem(KEY, '1')
  } catch {
    // Navigation privée stricte : pas de message, rien de grave.
  }
}

export function consumeWelcome() {
  try {
    const v = sessionStorage.getItem(KEY) === '1'
    sessionStorage.removeItem(KEY)
    return v
  } catch {
    return false
  }
}
