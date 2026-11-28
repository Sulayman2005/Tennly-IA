/**
 * Client HTTP minimal pour l'API Symfony/API Platform.
 * Pas de dépendance externe (axios, etc.) — fetch natif suffit pour ce MVP.
 */

const ACCESS_TOKEN_KEY = 'tennly.accessToken'
const REFRESH_TOKEN_KEY = 'tennly.refreshToken'

function getAccessToken() {
  return sessionStorage.getItem(ACCESS_TOKEN_KEY)
}

function setTokens({ token, refresh_token }) {
  if (token) sessionStorage.setItem(ACCESS_TOKEN_KEY, token)
  if (refresh_token) sessionStorage.setItem(REFRESH_TOKEN_KEY, refresh_token)
}

function clearTokens() {
  sessionStorage.removeItem(ACCESS_TOKEN_KEY)
  sessionStorage.removeItem(REFRESH_TOKEN_KEY)
}

/**
 * Appel générique à l'API. `path` commence par /api/... (proxifié vers
 * Symfony en dev, voir vite.config.js).
 */
async function request(path, { method = 'GET', body, headers = {}, auth = true } = {}) {
  const finalHeaders = {
    'Content-Type': 'application/ld+json',
    Accept: 'application/ld+json',
    ...headers,
  }

  if (auth) {
    const token = getAccessToken()
    if (token) finalHeaders.Authorization = `Bearer ${token}`
  }

  const response = await fetch(path, {
    method,
    headers: finalHeaders,
    body: body ? JSON.stringify(body) : undefined,
  })

  if (response.status === 401 && auth) {
    // Le JWT a expiré : on tente un rafraîchissement silencieux une seule fois.
    const refreshed = await tryRefreshToken()
    if (refreshed) {
      return request(path, { method, body, headers, auth })
    }
    clearTokens()
  }

  if (!response.ok) {
    const problem = await response.json().catch(() => null)
    throw new ApiError(response.status, problem?.detail || problem?.message || response.statusText, problem)
  }

  if (response.status === 204) return null

  return response.json()
}

async function tryRefreshToken() {
  const refreshToken = sessionStorage.getItem(REFRESH_TOKEN_KEY)
  if (!refreshToken) return false

  try {
    const res = await fetch('/api/token/refresh', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ refresh_token: refreshToken }),
    })
    if (!res.ok) return false
    const data = await res.json()
    setTokens(data)
    return true
  } catch {
    return false
  }
}

export class ApiError extends Error {
  constructor(status, message, problem) {
    super(message)
    this.status = status
    this.problem = problem
  }
}

export const api = {
  get: (path) => request(path),

  /**
   * POST /api/track — compte une page vue pour les statistiques admin
   * (28/11/2026, voir TrackPageViewController). Sans cookie ni compte ;
   * `keepalive` laisse partir l'envoi même si la page change aussitôt.
   * Une erreur est ignorée : une statistique ne bloque jamais le site.
   */
  track(path, referrer) {
    try {
      fetch('/api/track', {
        method: 'POST',
        // Compte connecté : le jeton permet le suivi par compte (créateurs).
        headers: { 'Content-Type': 'application/json', ...(getAccessToken() ? { Authorization: `Bearer ${getAccessToken()}` } : {}) },
        body: JSON.stringify({ path, referrer: referrer || null }),
        keepalive: true,
      }).catch(() => {})
    } catch {
      /* rien */
    }
  },
  post: (path, body, opts = {}) => request(path, { method: 'POST', body, ...opts }),
  patch: (path, body) => request(path, { method: 'PATCH', body, headers: { 'Content-Type': 'application/merge-patch+json' } }),

  /** POST /api/login_check — email/mot de passe, voir section 3.9. */
  async login(email, password) {
    const data = await request('/api/login_check', {
      method: 'POST',
      body: { email, password },
      headers: { 'Content-Type': 'application/json' },
      auth: false,
    })
    setTokens(data)
    return data
  },

  /**
   * POST /api/register — crée un compte, sans déclencher aucun paiement (voir
   * UserRegistrationProcessor côté backend). Le paiement se démarre
   * séparément via createCheckoutSession(), au moment où l'utilisateur choisit
   * une formule depuis la popup paywall d'un match précis.
   */
  // Connexion avec Google / Apple (19/11/2026) : même réponse que
  // /api/login_check ({ token, refresh_token }), voir SocialLoginController.
  async loginWithGoogle(credential) {
    const data = await request('/api/auth/google', { method: 'POST', body: { credential }, auth: false })
    setTokens(data)
    return data
  },

  async loginWithApple({ idToken, firstName = null, lastName = null }) {
    const data = await request('/api/auth/apple', { method: 'POST', body: { idToken, firstName, lastName }, auth: false })
    setTokens(data)
    return data
  },

  async register({ email, password, firstName, lastName }) {
    return request('/api/register', {
      method: 'POST',
      body: { email, plainPassword: password, firstName, lastName },
      auth: false,
    })
  },

  /**
   * POST /api/forgot-password — page "Mot de passe oublié"
   * (ForgotPasswordView.vue). Public (`auth: false`) : appelé justement par
   * quelqu'un qui n'est pas connecté.
   */
  async forgotPassword(email) {
    return request('/api/forgot-password', { method: 'POST', body: { email }, auth: false })
  },

  /**
   * POST /api/reset-password — page "Réinitialiser mon mot de passe"
   * (ResetPasswordView.vue), atteinte via le lien reçu par email. Public :
   * la seule preuve d'identité est le token du lien, voir
   * ResetPasswordController côté backend.
   */
  async resetPassword(token, newPassword) {
    return request('/api/reset-password', { method: 'POST', body: { token, newPassword }, auth: false })
  },

  /** GET /api/subscriptions — abonnement(s) du compte connecté (page "Mon compte"). */
  async getMySubscriptions() {
    const data = await request('/api/subscriptions')
    return data['hydra:member'] ?? data['member'] ?? data
  },

  /** PATCH /api/account/profile — page "Mon compte" (AccountView.vue). */
  async updateProfile({ firstName, lastName }) {
    return request('/api/account/profile', {
      method: 'PATCH',
      body: { firstName, lastName },
      headers: { 'Content-Type': 'application/json' },
    })
  },

  /**
   * POST /api/account/change-password — page "Mon compte", utilisateur déjà
   * connecté qui connaît son mot de passe actuel (voir forgotPassword() /
   * resetPassword() ci-dessus pour le cas où il l'a oublié).
   */
  async changePassword(currentPassword, newPassword) {
    return request('/api/account/change-password', {
      method: 'POST',
      body: { currentPassword, newPassword },
      headers: { 'Content-Type': 'application/json' },
    })
  },

  /**
   * POST /api/account/cancel-subscription — page "Mon compte". Résilie "à la
   * fin de la période en cours" (voir CancelSubscriptionController côté
   * backend) : l'accès reste actif jusqu'à `currentPeriodEnd`.
   */
  async cancelSubscription() {
    return request('/api/account/cancel-subscription', { method: 'POST' })
  },

  /**
   * POST /api/checkout-sessions — démarre un paiement Whop pour la formule
   * choisie (voir CheckoutSessionController côté backend). Migration Stripe
   * -> Whop (fin septembre 2026) : nécessite désormais d'être connecté —
   * PaywallModal.vue renvoie vers /connexion avant d'appeler cette méthode
   * si ce n'est pas le cas. `redirectPath` est le chemin du match qui a
   * déclenché le paiement : Whop y renvoie l'utilisateur une fois le
   * paiement confirmé, au lieu d'une page générique.
   */
  async createCheckoutSession(planCode, redirectPath, withdrawalWaiverAccepted) {
    return request('/api/checkout-sessions', {
      method: 'POST',
      body: { planCode, redirectPath, withdrawalWaiverAccepted },
    })
  },

  /**
   * GET /api/reviews — avis approuvés (section "Communauté", HomeView.vue)
   * si appelé sans être connecté admin ; TOUS les avis (pending/approved/
   * rejected) si appelé par un compte ROLE_ADMIN (voir
   * PublishedReviewExtension côté backend) — utilisé tel quel par
   * AdminReviewsView.vue pour la modération.
   */
  async getReviews() {
    const data = await request('/api/reviews?itemsPerPage=100', { auth: true })
    return data['hydra:member'] ?? data['member'] ?? data
  },

  /**
   * POST /api/reviews — dépôt d'un avis public (formulaire "Laisser un
   * avis", HomeView.vue). Public (`auth: false`) : n'importe quel visiteur
   * peut déposer un avis, pas de compte requis (voir
   * SubmitReviewController côté backend). `website` est le champ honeypot,
   * toujours vide pour un vrai visiteur (voir le formulaire, input masqué).
   */
  async submitReview({ authorName, rating, comment, website = '' }) {
    return request('/api/reviews', {
      method: 'POST',
      body: { authorName, rating, comment, website },
      headers: { 'Content-Type': 'application/json' },
      auth: false,
    })
  },

  /** POST /api/admin/reviews/{id}/approve — back-office, page "Avis". */
  async approveReview(id) {
    return request(`/api/admin/reviews/${id}/approve`, { method: 'POST' })
  },

  /** POST /api/admin/reviews/{id}/reject — back-office, page "Avis". */
  async rejectReview(id) {
    return request(`/api/admin/reviews/${id}/reject`, { method: 'POST' })
  },

  /** DELETE /api/admin/reviews/{id} — back-office, page "Avis". */
  async deleteReview(id) {
    return request(`/api/admin/reviews/${id}`, { method: 'DELETE' })
  },

  logout() {
    clearTokens()
  },

  isAuthenticated() {
    return Boolean(getAccessToken())
  },
}
