// Connexion avec Google / Apple côté navigateur (19/11/2026).
//
// Chaque fournisseur ouvre sa propre fenêtre officielle et renvoie un "ID
// token" que l'on transmet au backend (POST /api/auth/google|apple), qui le
// vérifie avant d'ouvrir la session (voir SocialLoginService.php).
// Tant que les identifiants ne sont pas renseignés (frontend/.env.local :
// VITE_GOOGLE_CLIENT_ID, VITE_APPLE_CLIENT_ID, VITE_APPLE_REDIRECT_URI), les
// boutons s'affichent comme "bientôt" et ne font rien.

export const GOOGLE_CLIENT_ID = import.meta.env.VITE_GOOGLE_CLIENT_ID || ''
export const APPLE_CLIENT_ID = import.meta.env.VITE_APPLE_CLIENT_ID || ''
export const APPLE_REDIRECT_URI = import.meta.env.VITE_APPLE_REDIRECT_URI || ''
export const googleEnabled = Boolean(GOOGLE_CLIENT_ID)
export const appleEnabled = Boolean(APPLE_CLIENT_ID && APPLE_REDIRECT_URI)

const scripts = {}
function loadScript(src) {
  if (!scripts[src]) {
    scripts[src] = new Promise((resolve, reject) => {
      const el = document.createElement('script')
      el.src = src
      el.async = true
      el.onload = resolve
      el.onerror = () => {
        delete scripts[src]
        reject(new Error('script'))
      }
      document.head.appendChild(el)
    })
  }
  return scripts[src]
}

/**
 * Affiche le bouton officiel Google dans `container` (obligatoire chez
 * Google pour la fenêtre de connexion) ; `onCredential(idToken)` est appelé
 * après le choix du compte.
 */
export async function renderGoogleButton(container, { onCredential, theme = 'outline', width = 320 }) {
  if (!googleEnabled || !container) return false
  await loadScript('https://accounts.google.com/gsi/client')
  const g = window.google?.accounts?.id
  if (!g) return false
  g.initialize({
    client_id: GOOGLE_CLIENT_ID,
    callback: (res) => res?.credential && onCredential(res.credential),
    ux_mode: 'popup',
    auto_select: false,
    cancel_on_tap_outside: true,
  })
  container.innerHTML = ''
  g.renderButton(container, {
    type: 'standard',
    theme,
    size: 'large',
    shape: 'pill',
    text: 'continue_with',
    logo_alignment: 'center',
    locale: 'fr',
    width,
  })
  return true
}

/**
 * Ouvre la fenêtre "Se connecter avec Apple" et renvoie
 * { idToken, firstName, lastName } (le nom n'est donné par Apple qu'à la
 * toute première connexion). Rejette si l'utilisateur ferme la fenêtre.
 */
export async function signInWithApple() {
  if (!appleEnabled) throw new Error('disabled')
  await loadScript('https://appleid.cdn-apple.com/appleauth/static/jsapi/appleid/1/fr_FR/appleid.auth.js')
  const AppleID = window.AppleID
  AppleID.auth.init({
    clientId: APPLE_CLIENT_ID,
    scope: 'name email',
    redirectURI: APPLE_REDIRECT_URI,
    usePopup: true,
  })
  const res = await AppleID.auth.signIn()
  return {
    idToken: res?.authorization?.id_token,
    firstName: res?.user?.name?.firstName ?? null,
    lastName: res?.user?.name?.lastName ?? null,
  }
}
